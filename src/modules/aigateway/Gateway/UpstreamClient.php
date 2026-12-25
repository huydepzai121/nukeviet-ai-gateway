<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Gọi upstream bằng cURL, đọc dữ liệu theo luồng
 */
class UpstreamClient
{
    public const ERROR_BODY_LIMIT = 65536;

    /**
     * @param callable $onData function(string $chunk): bool, trả false để ngắt kết nối (client đã thoát)
     * @return array status, headers, body (khi lỗi hoặc không stream), errno, error
     */
    public static function send(string $url, array $headers, string $body, int $timeout, ?callable $onData = null): array
    {
        $result = ['status' => 0, 'headers' => [], 'body' => '', 'errno' => 0, 'error' => '', 'aborted' => false];
        $ch = curl_init($url);
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = $k . ': ' . $v;
        }
        $h[] = 'Expect:';
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $h,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => max(10, $timeout),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',
            CURLOPT_TCP_KEEPALIVE => 1,
            CURLOPT_BUFFERSIZE => 4096,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$result) {
                $len = strlen($line);
                if (preg_match('#^HTTP/[\d.]+\s+(\d{3})#', $line, $m)) {
                    $result['status'] = (int) $m[1];
                    $result['headers'] = [];
                } elseif (($p = strpos($line, ':')) !== false) {
                    $result['headers'][strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                }

                return $len;
            },
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$result, $onData) {
                $len = strlen($chunk);
                if ($result['status'] >= 200 and $result['status'] < 300 and $onData !== null) {
                    if ($onData($chunk) === false) {
                        $result['aborted'] = true;

                        return 0;
                    }

                    return $len;
                }
                if (strlen($result['body']) < self::ERROR_BODY_LIMIT or ($result['status'] >= 200 and $result['status'] < 300)) {
                    $result['body'] .= $chunk;
                }

                return $len;
            }
        ]);
        curl_exec($ch);
        $result['errno'] = curl_errno($ch);
        $result['error'] = curl_error($ch);
        if (!$result['status']) {
            $result['status'] = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        }
        curl_close($ch);
        if ($result['aborted']) {
            $result['errno'] = 0;
        }

        return $result;
    }

    /**
     * Gọi nhiều upstream cùng lúc, không stream.
     * Khi đủ $minOk kết quả tốt thì chỉ chờ thêm $graceMs, tổng thời gian không quá $hardMs.
     *
     * @param string[] $seats Tên các lượt gọi
     * @param callable $next function(string $seat): ?array, trả url, headers, body, timeout của lần thử tiếp theo, null là hết
     * @param callable $done function(string $seat, array $res): string, trả ok|retry|fail
     */
    public static function pool(array $seats, callable $next, callable $done, int $minOk, int $graceMs, int $hardMs): void
    {
        $mh = curl_multi_init();
        $active = [];
        $deadline = microtime(true) + $hardMs / 1000;
        $start = function (string $seat) use ($mh, $next, &$active, $deadline) {
            $prep = $next($seat);
            if ($prep === null) {
                return;
            }
            $h = ['Expect:'];
            foreach ($prep['headers'] as $k => $v) {
                $h[] = $k . ': ' . $v;
            }
            $ch = curl_init($prep['url']);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $prep['body'],
                CURLOPT_HTTPHEADER => $h,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => max(1, min((int) $prep['timeout'], (int) ceil($deadline - microtime(true)))),
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_ENCODING => ''
            ]);
            curl_multi_add_handle($mh, $ch);
            $active[spl_object_id($ch)] = [$seat, $ch];
        };
        foreach ($seats as $seat) {
            $start($seat);
        }
        $ok = 0;
        while (!empty($active) and microtime(true) < $deadline) {
            curl_multi_exec($mh, $running);
            while ($info = curl_multi_info_read($mh)) {
                $ch = $info['handle'];
                [$seat] = $active[spl_object_id($ch)];
                unset($active[spl_object_id($ch)]);
                $state = $done($seat, [
                    'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
                    'body' => (string) curl_multi_getcontent($ch),
                    'errno' => (int) $info['result'],
                    'error' => curl_error($ch)
                ]);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
                if ($state === 'retry') {
                    $start($seat);
                } elseif ($state === 'ok' and ++$ok === $minOk) {
                    $deadline = min($deadline, microtime(true) + $graceMs / 1000);
                }
            }
            if (!empty($active)) {
                curl_multi_select($mh, 0.2);
            }
        }
        foreach ($active as [, $ch]) {
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
    }

    /**
     * GET đơn giản (dùng cho nút kiểm tra upstream)
     */
    public static function get(string $url, array $headers, int $timeout = 20): array
    {
        $ch = curl_init($url);
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = $k . ': ' . $v;
        }
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => $h,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_ENCODING => ''
        ]);
        $body = (string) curl_exec($ch);
        $out = ['status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'body' => $body, 'errno' => curl_errno($ch), 'error' => curl_error($ch)];
        curl_close($ch);

        return $out;
    }

    /**
     * Rút thông điệp lỗi từ body của upstream
     */
    public static function errorMessage(string $body, int $status): string
    {
        $json = json_decode($body, true);
        if (is_array($json)) {
            $json = isset($json[0]) && is_array($json[0]) ? $json[0] : $json;
            $msg = $json['error']['message'] ?? ($json['message'] ?? ($json['Message'] ?? ($json['error'] ?? '')));
            if (is_string($msg) and $msg !== '') {
                return mb_substr($msg, 0, 500);
            }
        }
        $body = trim(strip_tags($body));

        return $body !== '' ? mb_substr($body, 0, 300) : ('HTTP ' . $status);
    }
}
