<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Relay;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Một cuộc gọi tới nhà cung cấp
 */
final class Call
{
    /** @var array<string, string> */
    public array $headers = ['Content-Type' => 'application/json'];
    /** @var string[] Địa chỉ đã kiểm tra của tên miền, theo dạng CURLOPT_RESOLVE */
    public array $pins = [];
    /** @var array<string, string> Header của câu trả lời, tên viết thường, có sau khi gọi send() */
    public array $heard = [];
    private ?Extras $extras = null;

    public function __construct(public string $url, public string $body = '', public string $method = 'POST')
    {
    }

    public static function get(string $url, string $bearer = ''): self
    {
        $call = new self($url, '', 'GET');
        $call->headers = $bearer === '' ? [] : ['Authorization' => 'Bearer ' . $bearer];

        return $call;
    }

    public function with(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function without(string $name): self
    {
        foreach (array_keys($this->headers) as $k) {
            if (strcasecmp((string) $k, $name) === 0) {
                unset($this->headers[$k]);
            }
        }

        return $this;
    }

    /**
     * Đi theo đường riêng của kênh: proxy, phiên bản HTTP, chứng chỉ, và header kênh ghi đè
     */
    public function via(Channel $c): self
    {
        $this->extras = $c->extras();
        $this->headers = $this->extras->headers($this->headers, trim($c->key));

        return $this;
    }

    /**
     * Header không được có ký tự xuống dòng hay ký tự điều khiển
     */
    public static function clean(string $value): bool
    {
        return $value !== '' && !preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $value);
    }

    /**
     * @param int $seconds Tổng thời gian tối đa, 0 là không giới hạn
     */
    public function handle(int $connect = 10, int $seconds = 0): \CurlHandle
    {
        $lines = ['Expect:'];
        foreach ($this->headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $ch = curl_init($this->url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $this->method, CURLOPT_HTTPHEADER => $lines, CURLOPT_CONNECTTIMEOUT => $connect, CURLOPT_TIMEOUT => $seconds,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_ENCODING => '', CURLOPT_TCP_KEEPALIVE => 1
        ]);
        $this->pins && curl_setopt($ch, CURLOPT_RESOLVE, $this->pins);
        $this->extras?->tune($ch);
        if ($this->method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $this->body);
        }

        return $ch;
    }

    /**
     * Gọi rồi chờ cả câu trả lời
     *
     * @return array{0: int, 1: string} Mã trạng thái (0 khi không kết nối được) và nội dung
     */
    public function send(int $seconds = 30, int $most = 10485760): array
    {
        $ch = $this->handle(10, $seconds);
        $body = '';
        $this->heard = [];
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $line) {
            [$name, $value] = explode(':', $line, 2) + ['', ''];
            $this->heard[strtolower(trim($name))] = trim($value);

            return strlen($line);
        });
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use (&$body, $most) {
            $body .= $chunk;

            return strlen($body) > $most ? 0 : strlen($chunk);
        });
        curl_exec($ch);
        $status = curl_errno($ch) ? 0 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $status = $this->extras?->code($status) ?? $status;
        curl_close($ch);

        return [$status, $body];
    }
}
