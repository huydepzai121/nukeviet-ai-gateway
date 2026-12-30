<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Gateway\Convert\Dialect;
use NukeViet\Module\aigateway\Sieves\Sieves;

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

    /** Định dạng riêng của client Gemini, Ollama. null thì gửi nguyên câu trả lời */
    public ?Dialect $dialect = null;

    /** Các plugin đọc câu trả lời trước khi nó tới client, kèm định dạng và mã yêu cầu để báo khi chúng dừng nó */
    public ?Sieves $sieves = null;
    public string $way = '';
    public string $rid = '';

    /**
     * Thời gian tối đa giữ luồng để chờ nội dung, quá hạn thì gửi luôn (giống 9Router)
     */
    private const HOLD_SECONDS = 45;

    /** Đang giữ luồng trong bộ đệm, chưa gửi gì cho client */
    public bool $holding = false;
    /** Lý do kết thúc đọc được trong lúc giữ luồng (chỉ quan tâm content_filter) */
    public string $heldFinish = '';
    private string $held = '';
    private float $holdStart = 0;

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
        header('Access-Control-Allow-Headers: Authorization, Content-Type, x-api-key, x-goog-api-key, idempotency-key, anthropic-version, anthropic-beta, openai-beta, x-stainless-arch, x-stainless-lang, x-stainless-os, x-stainless-package-version, x-stainless-runtime, x-stainless-runtime-version, x-stainless-retry-count, x-stainless-timeout, session_id, x-session-id');
        header('Access-Control-Max-Age: 86400');
    }

    public function json(int $status, $data, array $headers = []): void
    {
        if ($this->started) {
            return;
        }
        $this->discard();
        $this->started = true;
        $ear = $status === 200 ? $this->sieves?->ear : null;
        if ($ear !== null) {
            $data = $ear->all(is_string($data) ? $data : Json::encode($data));
            if ($data === null) {
                [$status, $data] = [$ear->stop->status(), $ear->stop->answer($this->way, true, $this->rid)];
            }
        }
        if ($this->dialect !== null) {
            $arr = json_decode(is_string($data) ? $data : Json::encode($data), true);
            $data = is_array($arr) ? (string) json_encode($this->dialect->json($status, $arr), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $data;
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        foreach ($headers as $h) {
            header($h);
        }
        echo is_string($data) ? $data : Json::encode($data);
        $this->flush();
    }

    /**
     * Trả dữ liệu với kiểu nội dung bất kỳ: ảnh, âm thanh, phụ đề
     */
    public function send(string $type, string $body): void
    {
        if ($this->started) {
            return;
        }
        $this->started = true;
        http_response_code(200);
        header('Content-Type: ' . str_replace(["\r", "\n"], '', $type));
        header('Cache-Control: no-store');
        header('Content-Length: ' . strlen($body));
        echo $body;
        $this->flush();
    }

    /**
     * Giữ luồng SSE trong bộ đệm cho tới khi thấy nội dung thật (chữ hoặc gọi công cụ).
     * Nhờ vậy combo còn đổi được sang model khác khi model hiện tại trả 200 nhưng rỗng.
     */
    public function hold(): void
    {
        if (!$this->started) {
            $this->holding = true;
            $this->held = '';
            $this->heldFinish = '';
            $this->holdStart = microtime(true);
        }
    }

    public function hasHeld(): bool
    {
        return $this->holding and $this->held !== '';
    }

    /**
     * Gửi phần đang giữ cho client và thôi giữ luồng
     */
    public function release(): void
    {
        if (!$this->holding) {
            return;
        }
        $this->holding = false;
        $text = $this->held;
        $this->held = '';
        if ($text !== '') {
            $this->raw($text);
        }
    }

    /**
     * Bỏ phần đang giữ
     */
    public function discard(): void
    {
        $this->holding = false;
        $this->held = '';
    }

    /**
     * Sự kiện (theo định dạng của client) có nội dung dùng được không. Suy luận (reasoning) không tính là nội dung
     */
    private function hasContent(array $d): bool
    {
        $type = $d['type'] ?? null;
        if (is_string($type) and !isset($d['choices'])) {
            if ($type === 'message_delta' and ($d['delta']['stop_reason'] ?? '') === 'refusal') {
                $this->heldFinish = 'content_filter';
            } elseif ($type === 'response.incomplete' and ($d['response']['incomplete_details']['reason'] ?? '') === 'content_filter') {
                $this->heldFinish = 'content_filter';
            }

            return match ($type) {
                'content_block_delta' => ($d['delta']['text'] ?? '') !== '' || ($d['delta']['partial_json'] ?? '') !== '',
                'content_block_start' => ($d['content_block']['type'] ?? '') === 'tool_use' || ($d['content_block']['text'] ?? '') !== '',
                'response.output_text.delta', 'response.function_call_arguments.delta', 'response.custom_tool_call_input.delta' => ($d['delta'] ?? '') !== '',
                'response.output_text.done' => ($d['text'] ?? '') !== '',
                'response.output_item.added', 'response.output_item.done' => in_array($d['item']['type'] ?? '', ['function_call', 'custom_tool_call'], true),
                default => false
            };
        }
        foreach ((array) ($d['choices'] ?? []) as $c) {
            if (($c['finish_reason'] ?? '') === 'content_filter') {
                $this->heldFinish = 'content_filter';
            }
            $delta = $c['delta'] ?? ($c['message'] ?? []);
            if (!empty($delta['tool_calls']) or !in_array($delta['content'] ?? null, [null, '', []], true)) {
                return true;
            }
        }

        return false;
    }

    private function startSse(): void
    {
        if ($this->started) {
            return;
        }
        $this->started = true;
        $this->firstByteAt = (int) (microtime(true) * 1000);
        http_response_code(200);
        header('Content-Type: ' . ($this->dialect->type ?? 'text/event-stream; charset=utf-8'));
        header('Cache-Control: no-cache');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
    }

    /**
     * Gửi một sự kiện SSE. $data là mảng (sẽ encode) hoặc chuỗi JSON gốc
     */
    public function event(?string $event, $data): void
    {
        $payload = is_string($data) ? $data : Json::encode($data);
        $this->raw(($event !== null ? 'event: ' . $event . "\n" : '') . 'data: ' . $payload . "\n\n");
        if ($this->holding) {
            $arr = is_array($data) ? $data : json_decode($payload, true);
            if ((is_array($arr) and $this->hasContent($arr)) or microtime(true) - $this->holdStart > self::HOLD_SECONDS) {
                $this->release();
            }
        }
    }

    public function raw(string $text): void
    {
        if ($this->holding) {
            $this->held .= $text;

            return;
        }
        $this->startSse();
        $this->say($this->sieves?->ear === null ? $text : $this->sieves->ear->flow($text, false, $this->way, $this->rid));
    }

    private function say(string $text): void
    {
        if ($text !== '') {
            echo $this->dialect === null ? $text : $this->dialect->stream($text);
            $this->flush();
        }
    }

    /**
     * Gửi phần cuối luồng của định dạng riêng, gọi khi đã nhận đủ câu trả lời
     */
    public function finish(): void
    {
        if ($this->sieves?->ear !== null and $this->started and !$this->aborted) {
            $this->say($this->sieves->ear->flow('', true, $this->way, $this->rid));
        }
        if ($this->dialect !== null and $this->started and !$this->aborted) {
            echo $this->dialect->finish();
            $this->flush();
        }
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
