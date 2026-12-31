<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Media;

use NukeViet\Module\aigateway\Gateway\ApiError;
use NukeViet\Module\aigateway\Gateway\UpstreamClient;
use NukeViet\Module\aigateway\Relay\Extras;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Một lượt gọi endpoint ảnh, giọng nói, video, tìm kiếm của nhà cung cấp.
 * Mọi lỗi của nhà cung cấp được ném thành ApiError với mã HTTP gốc.
 */
class Call
{
    /** Mã nhà cung cấp trong danh mục, rỗng là upstream tự khai báo */
    public string $id;
    public string $url;
    /** Base URL quản trị viên đã lưu */
    public string $base;
    public string $model;
    public string $key;
    /** Mã dự án Google Cloud, chỉ có với Vertex AI */
    public string $project = '';
    /** Phần media tương ứng trong ProviderData */
    public array $cfg;
    public int $timeout;
    private array $extra;
    /** @var callable */
    private $http;
    private ?Extras $extras;

    /**
     * @param array $up Upstream đã qua ProviderCatalog::adapt
     * @param array $extra Header bổ sung của quản trị viên
     * @param callable|null $http Thay cho UpstreamClient::request khi kiểm thử
     */
    public function __construct(array $up, string $key, array $extra, ?callable $http = null)
    {
        $this->id = (string) $up['media_id'];
        $this->url = (string) $up['media_url'];
        $this->base = rtrim((string) $up['base_url'], '/');
        $this->model = (string) $up['upstream_model'];
        $this->cfg = (array) $up['media'];
        $this->timeout = max(30, (int) $up['timeout']);
        $this->key = $key;
        $this->extra = $extra;
        $this->extras = $up['extras'] ?? null;
        $this->http = $http ?? [UpstreamClient::class, 'request'];
    }

    public function bearer(): array
    {
        return $this->key === '' ? [] : ['Authorization' => 'Bearer ' . $this->key];
    }

    /**
     * @param string|null $body null thì không gửi thân request
     * @return array status, headers, body
     */
    public function request(string $method, string $url, array $headers, ?string $body = null, int $timeout = 0): array
    {
        $headers += $this->extra;
        $headers = $this->extras?->headers($headers, $this->key) ?? $headers;
        foreach ($headers as $k => $v) {
            // Header chỉ nhận ký tự Latin-1
            $headers[$k] = trim((string) preg_replace('/[^\x20-\x7E]/', '', (string) $v));
        }
        $res = ($this->http)($method, $url, $headers, $body, $timeout ?: $this->timeout, [], $this->extras);
        if ($res['errno'] !== 0) {
            throw new ApiError($res['errno'] === CURLE_OPERATION_TIMEDOUT ? 504 : 502, 'api_error', $this->hide('Upstream connection error: ' . $res['error']));
        }

        return $res;
    }

    /**
     * POST JSON, trả nguyên câu trả lời kể cả khi lỗi
     */
    public function post(string $url, array $headers, $body, int $timeout = 0): array
    {
        return $this->request('POST', $url, ['Content-Type' => 'application/json'] + $headers, self::encode($body), $timeout);
    }

    /**
     * Ném lỗi khi nhà cung cấp không trả 2xx
     */
    public function check(array $res): array
    {
        if ($res['status'] < 200 or $res['status'] >= 300) {
            throw $this->error($res);
        }

        return $res;
    }

    public function error(array $res, int $status = 0): ApiError
    {
        return new ApiError($status ?: ((int) $res['status'] ?: 502), 'api_error', $this->hide(UpstreamClient::errorMessage((string) $res['body'], (int) $res['status'])));
    }

    /**
     * @throws ApiError
     */
    public function decode(array $res): array
    {
        $json = json_decode((string) $this->check($res)['body'], true);
        if (!is_array($json)) {
            throw self::bad('Upstream returned an invalid response');
        }

        return $json;
    }

    /**
     * Gọi lặp tới khi công việc ở nhà cung cấp xong, tối đa 120 giây
     *
     * @param callable $step fn(): ?array, null là chưa xong
     */
    public function poll(callable $step, string $timeoutMessage, int $intervalMs = 1500): array
    {
        $deadline = microtime(true) + 120;
        while (microtime(true) < $deadline) {
            usleep($intervalMs * 1000);
            $out = $step();
            if ($out !== null) {
                return $out;
            }
        }

        throw new ApiError(504, 'api_error', $timeoutMessage);
    }

    /**
     * Tải ảnh từ một địa chỉ công khai
     */
    public function download(string $url): string
    {
        $pin = PublicUrl::check($url);
        $res = ($this->http)('GET', $url, [], null, 30, $pin);
        if ($res['errno'] !== 0 or $res['status'] < 200 or $res['status'] >= 300) {
            throw self::bad('Failed to fetch image: ' . $res['status']);
        }

        return (string) $res['body'];
    }

    /**
     * Che khóa của upstream trong thông báo lỗi gửi cho khách
     */
    public function hide(string $text): string
    {
        $text = (string) preg_replace('/Bearer\s+[A-Za-z0-9._~+\/=-]{8,}/i', 'Bearer [redacted]', $text);

        return strlen($this->key) >= 8 ? str_replace($this->key, '[redacted]', $text) : $text;
    }

    public static function encode($body): string
    {
        return (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function bad(string $message): ApiError
    {
        return new ApiError(502, 'api_error', $message);
    }

    public static function invalid(string $message): ApiError
    {
        return new ApiError(400, 'invalid_request_error', $message);
    }

    /**
     * Dựng thân multipart/form-data
     *
     * @param array $parts [[tên, giá trị, tên tệp|null, mime|null], ...]
     * @return array [body, content type]
     */
    public static function multipart(array $parts): array
    {
        $boundary = '----aigw' . bin2hex(random_bytes(12));
        $body = '';
        foreach ($parts as $part) {
            [$name, $value, $file, $mime] = $part + [2 => null, 3 => null];
            $clean = fn ($s) => str_replace(["\r", "\n", '"'], ['', '', '%22'], (string) $s);
            $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"" . $clean($name) . '"';
            if ($file !== null) {
                $body .= '; filename="' . $clean($file) . "\"\r\nContent-Type: " . ($clean($mime) ?: 'application/octet-stream');
            }
            $body .= "\r\n\r\n" . $value . "\r\n";
        }

        return [$body . '--' . $boundary . "--\r\n", 'multipart/form-data; boundary=' . $boundary];
    }
}
