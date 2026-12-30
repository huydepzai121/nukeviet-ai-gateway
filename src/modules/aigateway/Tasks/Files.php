<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Tasks;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Fence;

/**
 * Chuyển nguyên tệp kết quả từ nhà cung cấp tới người gọi, không giữ lại trên máy chủ
 */
final class Files
{
    private const MOST_TURNS = 5;
    /** Header nói về tệp, chỉ những cái này được chuyển đi */
    private const KEPT = ['Content-Type', 'Content-Length', 'Content-Range', 'Accept-Ranges', 'ETag', 'Last-Modified', 'Content-Disposition'];

    public function __construct(private Core $core, private array $headers)
    {
    }

    /**
     * Cuộc gọi tới một địa chỉ không do quản trị nhập, null khi cấu hình chống SSRF không cho
     */
    public static function outside(Core $core, string $url): ?Call
    {
        $at = parse_url($url);
        $scheme = strtolower((string) ($at['scheme'] ?? ''));
        $host = trim((string) ($at['host'] ?? ''), '[]');
        if ($host === '' or !in_array($scheme, ['http', 'https'], true) or isset($at['user'])) {
            return null;
        }
        $port = $at['port'] ?? ($scheme === 'https' ? 443 : 80);
        $fence = Fence::of($core->options);
        if ($fence->hostProblem($host, $port) !== '') {
            return null;
        }
        $call = Call::get($url);
        if ($fence->resolved and filter_var($host, FILTER_VALIDATE_IP) === false) {
            $ips = gethostbynamel($host) ?: [];
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $row) {
                isset($row['ipv6']) && $ips[] = $row['ipv6'];
            }
            foreach ($ips as $ip) {
                if ($fence->ipProblem($ip, $host) !== '') {
                    return null;
                }
            }
            if (!$ips) {
                return null;
            }
            // Gọi đúng địa chỉ vừa kiểm tra, để tên miền không đổi sang địa chỉ khác giữa chừng
            $call->pins = [$host . ':' . $port . ':' . implode(',', array_map(fn ($ip) => str_contains($ip, ':') ? '[' . $ip . ']' : $ip, $ips))];
        }

        return $call;
    }

    /**
     * @param bool $picture Ảnh Midjourney, chỉ nhận mã 200; tệp khác nhận cả từng phần
     */
    public function pass(Call $call, bool $picture): void
    {
        foreach (['Range', 'If-Range', 'If-None-Match', 'If-Modified-Since'] as $name) {
            $v = trim($this->headers[strtolower($name)] ?? '');
            !$picture && Call::clean($v) && $call->with($name, $v);
        }
        for ($turn = 0;; ++$turn) {
            [$status, $begun, $to] = $this->once($call, $picture);
            if ($begun) {
                return;
            }
            if ($to === '' or $turn >= self::MOST_TURNS or !($next = self::outside($this->core, $to))) {
                break;
            }
            // Khóa của kênh chỉ dành cho nhà cung cấp, không gửi theo khi bị chuyển đi nơi khác
            $next->headers = array_intersect_key($call->headers, ['Range' => 1, 'If-Range' => 1, 'If-None-Match' => 1, 'If-Modified-Since' => 1]);
            $call = $next;
        }
        ($picture ? Results::pictureLost($status) : Results::lost($status))->send();
    }

    /**
     * @return array{0: int, 1: bool, 2: string} Mã trạng thái, đã gửi cho người gọi chưa, và địa chỉ được chuyển tới
     */
    private function once(Call $call, bool $picture): array
    {
        $ch = $call->handle(10, 0);
        $heard = [];
        $status = 0;
        $begun = false;
        $fine = $picture ? [200] : [200, 206, 304, 416];
        $begin = function () use (&$heard, &$status, &$begun, $picture, $fine): bool {
            if ($begun or !in_array($status, $fine, true)) {
                return $begun;
            }
            $begun = true;
            http_response_code($status);
            foreach (['Set-Cookie', 'Expires', 'Pragma'] as $name) {
                header_remove($name);
            }
            foreach (self::KEPT as $name) {
                isset($heard[strtolower($name)]) && header($name . ': ' . $heard[strtolower($name)]);
            }
            $picture && !isset($heard['content-type']) && header('Content-Type: image/jpeg');
            header("Content-Security-Policy: sandbox; default-src 'none'");
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');
            header('Cache-Control: ' . ($picture ? 'public, max-age=300' : 'private, no-store'));
            // Nginx không giữ lại cả tệp rồi mới gửi
            header('X-Accel-Buffering: no');

            return true;
        };
        curl_setopt_array($ch, [
            // Giữ nguyên từng byte của tệp để độ dài và phần được hỏi vẫn đúng
            CURLOPT_ENCODING => null, CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 60,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$heard, &$status) {
                if (preg_match('#^HTTP/[\d.]+ (\d+)#', $line, $m)) {
                    [$status, $heard] = [(int) $m[1], []];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $heard[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use ($begin) {
                if (!$begin()) {
                    return 0;
                }
                echo $chunk;
                flush();

                return connection_aborted() ? 0 : strlen($chunk);
            }
        ]);
        set_time_limit(0);
        while (ob_get_level()) {
            ob_end_clean();
        }
        curl_exec($ch);
        $lost = curl_errno($ch) !== 0;
        $to = $status >= 300 && $status < 400 && $status !== 304 ? (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL) : '';
        curl_close($ch);
        if (!$begun and !$lost) {
            $begin();
        }

        return [$status === 0 || ($lost && $status === 200) ? 502 : $status, $begun, $to];
    }
}
