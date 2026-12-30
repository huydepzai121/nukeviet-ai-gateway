<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Console;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Câu trả lời của API console, cùng khuôn dạng với New API
 */
final class Reply
{
    /** @var array<string, string> */
    public array $headers = [];

    private ?\Closure $write = null;

    public function __construct(public int $status, public string $body, public string $type = 'application/json; charset=utf-8')
    {
    }

    public static function encode($value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function json(int $status, array $value): self
    {
        return new self($status, self::encode($value));
    }

    /**
     * {"success":true,"message":"","data":...}
     */
    public static function data($data, string $message = ''): self
    {
        return self::json(200, ['data' => $data, 'message' => $message, 'success' => true]);
    }

    public static function ok(string $message = ''): self
    {
        return self::json(200, ['message' => $message, 'success' => true]);
    }

    /**
     * Từ chối: New API trả mã 200 kèm success=false
     */
    public static function refuse(string $message, int $status = 200): self
    {
        return self::json($status, ['message' => $message, 'message_key' => $message, 'success' => false]);
    }

    /**
     * Từ chối kèm mã để giao diện biết phải làm gì tiếp
     */
    public static function problem(string $code, string $message, int $status = 200): self
    {
        return self::json($status, ['code' => $code, 'message' => $message, 'message_key' => $message, 'success' => false]);
    }

    public static function unauthorized(string $message = 'Unauthorized, invalid access token'): self
    {
        return self::problem('AUTH_UNAUTHORIZED', $message, 401);
    }

    public static function forbidden(): self
    {
        return self::problem('AUTH_FORBIDDEN', 'Forbidden, insufficient privileges', 403);
    }

    public static function missing(string $route): self
    {
        return self::json(404, ['error' => ['message' => 'Invalid URL (' . $route . ')', 'type' => 'invalid_request_error', 'param' => '', 'code' => '']]);
    }

    /**
     * Chuyển người dùng sang một trang của NukeViet, ví dụ khi phải bật xác thực 2 bước. Tệp shim.js của giao diện xử lý
     */
    public static function redirect(string $url, string $message): self
    {
        $r = self::json(200, ['message' => $message, 'message_key' => $message, 'redirect' => $url, 'success' => false]);
        $r->headers['X-Aigw-Action'] = 'redirect';

        return $r;
    }

    /**
     * Câu trả lời dài, viết dần ra khi gửi
     */
    public static function stream(string $type, \Closure $write): self
    {
        $r = new self(200, '', $type);
        $r->write = $write;

        return $r;
    }

    public function with(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: ' . $this->type);
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . str_replace(["\r", "\n"], '', $value));
        }
        if ($this->write === null and !function_exists('fastcgi_finish_request')) {
            // Không có PHP-FPM thì trình duyệt biết đã hết nhờ độ dài
            header('Content-Length: ' . strlen($this->body));
        }
        echo $this->body;
        $this->write && ($this->write)();
    }

    /**
     * Bên gọi đã nhận đủ câu trả lời, phần sau chạy tiếp mà không bắt họ chờ
     */
    public static function letGo(): void
    {
        ignore_user_abort(true);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level()) {
            ob_end_flush();
        }
        flush();
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
    }
}
