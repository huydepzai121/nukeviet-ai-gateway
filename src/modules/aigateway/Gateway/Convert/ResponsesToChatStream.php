<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Convert;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Sự kiện stream của Responses API -> chunk OpenAI chat.completion.chunk.
 * Chuyển từ 9Router v0.6.5 (open-sse/translator/response/openai-responses.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class ResponsesToChatStream
{
    private string $id;
    private string $model;
    private int $created;
    private bool $includeUsage;
    private Usage $usage;
    /** item_id => index trong tool_calls */
    private array $calls = [];
    private int $count = 0;
    /** index đã nhận tham số */
    private array $filled = [];
    private bool $finished = false;

    public function __construct(string $model, bool $includeUsage, Usage $usage)
    {
        $this->id = 'chatcmpl-' . bin2hex(random_bytes(12));
        $this->model = $model;
        $this->created = time();
        $this->includeUsage = $includeUsage;
        $this->usage = $usage;
    }

    private function chunk(array $delta, ?string $finish = null): array
    {
        return [
            'id' => $this->id,
            'object' => 'chat.completion.chunk',
            'created' => $this->created,
            'model' => $this->model,
            'choices' => [['index' => 0, 'delta' => empty($delta) ? new \stdClass() : $delta, 'finish_reason' => $finish]]
        ];
    }

    /**
     * @return array Danh sách chunk (mảng) cần gửi
     */
    public function feed(array $data): array
    {
        $type = $data['type'] ?? '';
        $delta = is_string($data['delta'] ?? null) ? $data['delta'] : '';
        $item = $data['item'] ?? [];
        $isCall = in_array($item['type'] ?? '', ['function_call', 'custom_tool_call'], true);
        switch ($type) {
            case 'response.output_text.delta':
                return $delta === '' ? [] : [$this->chunk(['content' => $delta])];
            case 'response.reasoning_summary_text.delta':
                return $delta === '' ? [] : [$this->chunk(['reasoning_content' => $delta])];
            case 'response.output_item.added':
                if (!$isCall) {
                    return [];
                }
                $callId = (string) (($item['call_id'] ?? '') ?: 'call_' . bin2hex(random_bytes(12)));
                $key = (string) (($item['id'] ?? '') ?: (($data['item_id'] ?? '') ?: $callId));
                $this->calls[$key] ??= $this->count++;

                return [$this->chunk(['tool_calls' => [[
                    'index' => $this->calls[$key],
                    'id' => $callId,
                    'type' => 'function',
                    'function' => ['name' => (string) ($item['name'] ?? ''), 'arguments' => '']
                ]]])];
            case 'response.function_call_arguments.delta':
            case 'response.custom_tool_call_input.delta':
                return $delta === '' ? [] : [$this->arguments((string) ($data['item_id'] ?? ''), $delta)];
            case 'response.output_item.done':
                // Có nơi chỉ gửi tham số một lần ở đây, không gửi từng mẩu
                $key = (string) (($item['id'] ?? '') ?: ($data['item_id'] ?? ''));
                $args = $item['arguments'] ?? '';
                if (!$isCall or !is_string($args) or $args === '' or isset($this->filled[$this->index($key)])) {
                    return [];
                }

                return [$this->arguments($key, $args)];
            case 'response.completed':
            case 'response.done':
            case 'response.incomplete':
                return $this->finish($data['response'] ?? []);
            case 'error':
            case 'response.failed':
                if ($this->finished) {
                    return [];
                }
                $this->finished = true;

                return [$this->chunk(['content' => '[Error] ' . self::errorText($data)], 'stop')];
        }

        return [];
    }

    public static function errorText(array $data): string
    {
        $error = $data['error'] ?? ($data['response']['error'] ?? []);

        return (string) ($error['message'] ?? ($data['message'] ?? 'Upstream stream error'));
    }

    private function index(string $key): int
    {
        return $this->calls[$key] ?? max(0, $this->count - 1);
    }

    private function arguments(string $key, string $args): array
    {
        $index = $this->index($key);
        $this->filled[$index] = true;

        return $this->chunk(['tool_calls' => [['index' => $index, 'function' => ['arguments' => $args]]]]);
    }

    /**
     * Gửi finish_reason và usage (nếu client yêu cầu)
     */
    public function finish(array $response = []): array
    {
        if ($this->finished) {
            return [];
        }
        $this->finished = true;
        $out = [$this->chunk([], ResponsesReplies::finish($response, $this->count > 0))];
        if ($this->includeUsage) {
            $prompt = $this->usage->input + $this->usage->cacheRead;
            $out[] = ['choices' => [], 'usage' => [
                'prompt_tokens' => $prompt,
                'completion_tokens' => $this->usage->output,
                'total_tokens' => $prompt + $this->usage->output,
                'prompt_tokens_details' => ['cached_tokens' => $this->usage->cacheRead]
            ]] + $this->chunk([]);
        }

        return $out;
    }
}
