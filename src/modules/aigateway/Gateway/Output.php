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
 * Ghi dữ liệu trả về cho client: JSON hoặc SSE
 */
class Output
{
    public bool $started = false;
    public bool $aborted = false;
    public int $firstByteAt = 0;

    public static function prepare(): void
    {
        ignore_user_abort(true);
        @set_time_limit(0);
        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', '0');
        @ini_set('implicit_flush', '1');
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
    }

    public static function cors(): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, x-api-key, x-goog-api-key, anthropic-version, anthropic-beta, openai-beta, x-stainless-arch, x-stainless-lang, x-stainless-os, x-stainless-package-version, x-stainless-runtime, x-stainless-runtime-version, x-stainless-retry-count, x-stainless-timeout, session_id, x-session-id');
        header('Access-Control-Max-Age: 86400');
    }

    public function json(int $status, $data, array $headers = []): void
    {
        if ($this->started) {
            return;
        }
        $this->started = true;
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        foreach ($headers as $h) {
            header($h);
        }
        echo is_string($data) ? $data : Json::encode($data);
        $this->flush();
    }

    private function startSse(): void
    {
        if ($this->started) {
            return;
        }
        $this->started = true;
        $this->firstByteAt = (int) (microtime(true) * 1000);
        http_response_code(200);
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
    }

    /**
     * Gửi một sự kiện SSE. $data là mảng (sẽ encode) hoặc chuỗi JSON gốc
     */
    public function event(?string $event, $data): void
    {
        $this->startSse();
        $payload = is_string($data) ? $data : Json::encode($data);
        echo ($event !== null ? 'event: ' . $event . "\n" : '') . 'data: ' . $payload . "\n\n";
        $this->flush();
    }

    public function raw(string $text): void
    {
        $this->startSse();
        echo $text;
        $this->flush();
    }

    private function flush(): void
    {
        @flush();
        if (connection_aborted()) {
            $this->aborted = true;
        }
    }

    /**
     * Lỗi theo định dạng của client
     */
    public function error(string $format, int $status, string $type, string $message): void
    {
        if ($format === 'anthropic') {
            $body = ['type' => 'error', 'error' => ['type' => $type, 'message' => $message]];
        } else {
            $map = [
                'authentication_error' => 'invalid_api_key',
                'permission_error' => 'permission_denied',
                'rate_limit_error' => 'rate_limit_exceeded',
                'billing_error' => 'insufficient_quota',
                'not_found_error' => 'model_not_found',
                'overloaded_error' => 'server_overloaded'
            ];
            $body = ['error' => ['message' => $message, 'type' => $type, 'code' => $map[$type] ?? $type]];
        }
        if ($this->started) {
            // Đã gửi stream, báo lỗi bằng sự kiện
            $this->event($format === 'anthropic' ? 'error' : null, $body);

            return;
        }
        if ($format !== 'anthropic' and $status === 529) {
            $status = 503;
        }
        $this->json($status, $body);
    }
}
