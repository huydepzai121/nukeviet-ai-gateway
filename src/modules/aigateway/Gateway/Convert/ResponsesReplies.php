<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Convert;

use NukeViet\Module\aigateway\Gateway\Json;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Chuyển đổi câu trả lời không stream giữa OpenAI Responses và Chat Completions.
 * Chuyển từ 9Router v0.6.5 (open-sse/handlers/chatCore/nonStreamingHandler.js, sseToJsonHandler.js, transformer/streamToJsonConverter.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class ResponsesReplies
{
    /**
     * Item gọi công cụ, trả lại đúng tên và loại mà client đã khai báo
     *
     * @param array $names Kết quả của ResponsesRequests::toChat()
     */
    public static function toolItem(string $callId, string $name, string $args, array $names): array
    {
        $own = $names['ns'][$name] ?? null;
        $custom = $own !== null ? $own['type'] === 'custom' : isset($names['custom'][$name]);
        $item = [
            'type' => $custom ? 'custom_tool_call' : 'function_call',
            'id' => ($custom ? 'ctc_' : 'fc_') . $callId,
            'call_id' => $callId,
            'name' => $own['name'] ?? $name
        ];
        $own !== null && $item['namespace'] = $own['namespace'];
        if (!$custom) {
            return $item + ['arguments' => $args];
        }
        $parsed = json_decode($args, true);

        return $item + ['input' => is_string($parsed['input'] ?? null) ? $parsed['input'] : $args];
    }

    /**
     * chat.completion -> response
     */
    public static function fromChat(array $resp, string $model, array $names): array
    {
        $choice = $resp['choices'][0] ?? [];
        $msg = $choice['message'] ?? [];
        $output = [];
        $reasoning = Responses::reasoningText($msg);
        if ($reasoning !== '') {
            $output[] = ['type' => 'reasoning', 'summary' => [['type' => 'summary_text', 'text' => $reasoning]]];
        }
        $text = Requests::openaiText($msg['content'] ?? '');
        if ($text !== '') {
            $output[] = ['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text, 'annotations' => []]]];
        }
        foreach ((array) ($msg['tool_calls'] ?? []) as $call) {
            $args = $call['function']['arguments'] ?? '';
            $output[] = self::toolItem((string) ($call['id'] ?? ''), (string) ($call['function']['name'] ?? ''), is_string($args) ? $args : Json::encode($args), $names);
        }
        $id = preg_replace('/^chatcmpl-/', '', (string) ($resp['id'] ?? ''));

        return [
            'id' => 'resp_' . ($id !== '' ? $id : bin2hex(random_bytes(12))),
            'object' => 'response',
            'created_at' => (int) (($resp['created'] ?? 0) ?: time()),
            'model' => $model,
            'background' => false,
            'error' => null
        ] + self::status($choice['finish_reason'] ?? null) + ['output' => $output, 'usage' => self::usage($resp['usage'] ?? []) ?? ['input_tokens' => 0, 'output_tokens' => 0, 'total_tokens' => 0]];
    }

    /**
     * Trạng thái của response theo lý do dừng của Chat Completions
     */
    public static function status(?string $finish): array
    {
        $reason = ['length' => 'max_output_tokens', 'content_filter' => 'content_filter'][$finish ?? ''] ?? null;

        return $reason === null ? ['status' => 'completed'] : ['status' => 'incomplete', 'incomplete_details' => ['reason' => $reason]];
    }

    /**
     * Usage của Chat Completions -> Responses, null nếu chưa có số thật
     */
    public static function usage($usage): ?array
    {
        $in = $usage['input_tokens'] ?? ($usage['prompt_tokens'] ?? null);
        $out = $usage['output_tokens'] ?? ($usage['completion_tokens'] ?? null);
        if (!is_int($in) or !is_int($out) or $in + $out <= 0) {
            return null;
        }
        $data = ['input_tokens' => $in, 'output_tokens' => $out, 'total_tokens' => $in + $out];
        $cached = $usage['input_tokens_details']['cached_tokens'] ?? ($usage['prompt_tokens_details']['cached_tokens'] ?? null);
        $thought = $usage['output_tokens_details']['reasoning_tokens'] ?? ($usage['completion_tokens_details']['reasoning_tokens'] ?? null);
        is_int($cached) && $data['input_tokens_details'] = ['cached_tokens' => $cached];
        is_int($thought) && $data['output_tokens_details'] = ['reasoning_tokens' => $thought];

        return $data;
    }

    /**
     * response -> chat.completion. Lấy tin nhắn cuối cùng có chữ, giống 9Router
     */
    public static function toChat(array $resp, string $model): array
    {
        $text = '';
        $reasoning = [];
        $calls = [];
        foreach ((array) ($resp['output'] ?? []) as $item) {
            $type = $item['type'] ?? '';
            if ($type === 'message') {
                $parts = array_filter((array) ($item['content'] ?? []), fn ($c) => ($c['type'] ?? '') === 'output_text');
                $found = implode('', array_map(fn ($c) => (string) ($c['text'] ?? ''), $parts));
                $text = $found !== '' ? $found : $text;
            } elseif ($type === 'reasoning') {
                foreach ((array) ($item['summary'] ?? []) as $part) {
                    !empty($part['text']) && $reasoning[] = $part['text'];
                }
            } elseif ($type === 'function_call') {
                $args = $item['arguments'] ?? '';
                $calls[] = [
                    'id' => (string) (($item['call_id'] ?? '') ?: 'call_' . bin2hex(random_bytes(12))),
                    'type' => 'function',
                    'function' => ['name' => (string) ($item['name'] ?? ''), 'arguments' => is_string($args) ? $args : Json::encode($args)]
                ];
            }
        }
        $message = ['role' => 'assistant', 'content' => $text === '' && !empty($calls) ? null : $text];
        !empty($reasoning) && $message['reasoning_content'] = implode("\n", $reasoning);
        !empty($calls) && $message['tool_calls'] = $calls;

        return [
            'id' => (string) (($resp['id'] ?? '') ?: 'chatcmpl-' . bin2hex(random_bytes(12))),
            'object' => 'chat.completion',
            'created' => (int) (($resp['created_at'] ?? 0) ?: time()),
            'model' => $model,
            'choices' => [['index' => 0, 'message' => $message, 'finish_reason' => self::finish($resp, !empty($calls))]],
            'usage' => self::chatUsage($resp['usage'] ?? [])
        ];
    }

    public static function finish(array $resp, bool $hasCalls): string
    {
        if ($hasCalls) {
            return 'tool_calls';
        }

        return ['max_output_tokens' => 'length', 'content_filter' => 'content_filter'][$resp['incomplete_details']['reason'] ?? ''] ?? 'stop';
    }

    public static function chatUsage(array $u): array
    {
        $in = (int) ($u['input_tokens'] ?? 0);
        $out = (int) ($u['output_tokens'] ?? 0);
        $cached = (int) ($u['input_tokens_details']['cached_tokens'] ?? 0);

        return ['prompt_tokens' => $in, 'completion_tokens' => $out, 'total_tokens' => $in + $out]
            + ($cached > 0 ? ['prompt_tokens_details' => ['cached_tokens' => $cached]] : []);
    }

    /**
     * Ghép luồng sự kiện Responses thành một response đầy đủ
     */
    public static function joinStream(string $sse): array
    {
        $resp = ['id' => '', 'object' => 'response', 'created_at' => time(), 'status' => 'completed', 'output' => []];
        $items = [];
        foreach (preg_split('/\r?\n/', $sse) as $line) {
            $data = str_starts_with($line, 'data:') ? json_decode(trim(substr($line, 5)), true) : null;
            if (!is_array($data)) {
                continue;
            }
            $type = $data['type'] ?? '';
            if ($type === 'response.output_item.done') {
                $items[(int) ($data['output_index'] ?? count($items))] = $data['item'] ?? [];
            } elseif ($type === 'error' or $type === 'response.failed') {
                return ['error' => $data['error'] ?? ($data['response']['error'] ?? ['message' => (string) ($data['message'] ?? 'Upstream stream error')])];
            } elseif (is_array($data['response'] ?? null)) {
                $resp = $data['response'] + $resp;
            }
        }
        ksort($items);
        if (!empty($items)) {
            $resp['output'] = array_values($items);
        }

        return $resp;
    }
}
