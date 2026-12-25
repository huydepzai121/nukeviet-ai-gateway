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
 * Chuyển đổi response không streaming giữa hai chuẩn
 */
class Responses
{
    public const STOP_A2O = [
        'end_turn' => 'stop',
        'stop_sequence' => 'stop',
        'max_tokens' => 'length',
        'tool_use' => 'tool_calls',
        'pause_turn' => 'stop',
        'refusal' => 'content_filter'
    ];

    public const STOP_O2A = [
        'stop' => 'end_turn',
        'length' => 'max_tokens',
        'tool_calls' => 'tool_use',
        'function_call' => 'tool_use',
        'content_filter' => 'refusal'
    ];

    /**
     * Anthropic message -> OpenAI chat.completion
     */
    public static function anthropicToOpenai(array $resp, string $model): array
    {
        $text = '';
        $reasoning = '';
        $toolCalls = [];
        foreach ((array) ($resp['content'] ?? []) as $block) {
            $type = $block['type'] ?? '';
            if ($type === 'text') {
                $text .= $block['text'] ?? '';
            } elseif ($type === 'thinking') {
                $reasoning .= $block['thinking'] ?? '';
            } elseif ($type === 'tool_use') {
                $toolCalls[] = [
                    'id' => (string) ($block['id'] ?? ''),
                    'type' => 'function',
                    'function' => [
                        'name' => (string) ($block['name'] ?? ''),
                        'arguments' => json_encode(empty($block['input']) ? new \stdClass() : $block['input'], JSON_UNESCAPED_UNICODE)
                    ]
                ];
            }
        }
        $message = ['role' => 'assistant', 'content' => $text === '' && !empty($toolCalls) ? null : $text];
        $reasoning !== '' && $message['reasoning_content'] = $reasoning;
        !empty($toolCalls) && $message['tool_calls'] = $toolCalls;

        $u = $resp['usage'] ?? [];
        $cacheRead = (int) ($u['cache_read_input_tokens'] ?? 0);
        $prompt = (int) ($u['input_tokens'] ?? 0) + $cacheRead + (int) ($u['cache_creation_input_tokens'] ?? 0);
        $completion = (int) ($u['output_tokens'] ?? 0);

        return [
            'id' => 'chatcmpl-' . preg_replace('/^msg_/', '', (string) ($resp['id'] ?? bin2hex(random_bytes(12)))),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => $model,
            'choices' => [[
                'index' => 0,
                'message' => $message,
                'finish_reason' => self::STOP_A2O[$resp['stop_reason'] ?? 'end_turn'] ?? 'stop'
            ]],
            'usage' => [
                'prompt_tokens' => $prompt,
                'completion_tokens' => $completion,
                'total_tokens' => $prompt + $completion,
                'prompt_tokens_details' => ['cached_tokens' => $cacheRead]
            ]
        ];
    }

    /**
     * OpenAI chat.completion -> Anthropic message
     */
    public static function openaiToAnthropic(array $resp, string $model): array
    {
        $choice = $resp['choices'][0] ?? [];
        $msg = $choice['message'] ?? [];
        $content = [];
        $reasoning = $msg['reasoning_content'] ?? ($msg['reasoning'] ?? '');
        if (is_string($reasoning) and $reasoning !== '') {
            $content[] = ['type' => 'thinking', 'thinking' => $reasoning, 'signature' => ''];
        }
        $text = Requests::openaiText($msg['content'] ?? '');
        if ($text !== '') {
            $content[] = ['type' => 'text', 'text' => $text];
        }
        foreach ((array) ($msg['tool_calls'] ?? []) as $tc) {
            $args = json_decode((string) ($tc['function']['arguments'] ?? ''), true);
            $content[] = [
                'type' => 'tool_use',
                'id' => (string) ($tc['id'] ?? ('toolu_' . bin2hex(random_bytes(8)))),
                'name' => (string) ($tc['function']['name'] ?? ''),
                'input' => is_array($args) && !empty($args) ? $args : new \stdClass()
            ];
        }
        if (empty($content)) {
            $content[] = ['type' => 'text', 'text' => ''];
        }
        $usage = Usage::fromOpenai($resp['usage'] ?? []);

        return [
            'id' => 'msg_' . preg_replace('/^chatcmpl-/', '', (string) ($resp['id'] ?? bin2hex(random_bytes(12)))),
            'type' => 'message',
            'role' => 'assistant',
            'model' => $model,
            'content' => $content,
            'stop_reason' => self::STOP_O2A[$choice['finish_reason'] ?? 'stop'] ?? 'end_turn',
            'stop_sequence' => null,
            'usage' => [
                'input_tokens' => $usage['input'],
                'output_tokens' => $usage['output'],
                'cache_creation_input_tokens' => 0,
                'cache_read_input_tokens' => $usage['cache_read']
            ]
        ];
    }

    /**
     * Ghép luồng chat.completion.chunk thành một câu trả lời đầy đủ
     */
    public static function joinOpenaiStream(string $sse): array
    {
        $out = ['id' => '', 'object' => 'chat.completion', 'created' => time(), 'model' => ''];
        $message = ['role' => 'assistant', 'content' => ''];
        $calls = [];
        $finish = 'stop';
        foreach (preg_split('/\r?\n/', $sse) as $line) {
            if (!str_starts_with($line, 'data:')) {
                continue;
            }
            $data = json_decode(trim(substr($line, 5)), true);
            if (!is_array($data)) {
                continue;
            }
            foreach (['id', 'created', 'model'] as $field) {
                !empty($data[$field]) && $out[$field] = $data[$field];
            }
            !empty($data['usage']) && $out['usage'] = $data['usage'];
            $choice = $data['choices'][0] ?? [];
            $delta = $choice['delta'] ?? [];
            $message['content'] .= is_string($delta['content'] ?? null) ? $delta['content'] : '';
            $reasoning = self::reasoningText($delta);
            if ($reasoning !== '') {
                $message['reasoning_content'] = ($message['reasoning_content'] ?? '') . $reasoning;
            }
            foreach ($delta['tool_calls'] ?? [] as $call) {
                $i = (int) ($call['index'] ?? 0);
                $calls[$i] ??= ['id' => '', 'type' => 'function', 'function' => ['name' => '', 'arguments' => '']];
                !empty($call['id']) && $calls[$i]['id'] = $call['id'];
                $calls[$i]['function']['name'] .= $call['function']['name'] ?? '';
                $calls[$i]['function']['arguments'] .= $call['function']['arguments'] ?? '';
            }
            !empty($choice['finish_reason']) && $finish = $choice['finish_reason'];
        }
        if (!empty($calls)) {
            ksort($calls);
            $message['tool_calls'] = array_values($calls);
            $message['content'] === '' && $message['content'] = null;
        }

        return $out + ['choices' => [['index' => 0, 'message' => $message, 'finish_reason' => $finish]]];
    }

    /**
     * Phần suy nghĩ trong một mẩu luồng, mỗi nhà cung cấp đặt tên trường một kiểu
     */
    public static function reasoningText(array $delta): string
    {
        foreach (['reasoning_content', 'reasoning'] as $field) {
            if (is_string($delta[$field] ?? null) and $delta[$field] !== '') {
                return $delta[$field];
            }
        }
        $text = '';
        foreach (is_array($delta['reasoning_details'] ?? null) ? $delta['reasoning_details'] : [] as $d) {
            $text .= is_string($d) ? $d : (string) (($d['text'] ?? '') ?: ($d['content'] ?? ''));
        }

        return $text;
    }

    /**
     * Chép phần suy nghĩ sang reasoning_content cho client chuẩn OpenAI
     */
    public static function liftReasoning(array $data, string $raw): string
    {
        $changed = false;
        foreach ($data['choices'] ?? [] as $i => $choice) {
            $text = self::reasoningText((array) ($choice['delta'] ?? []));
            if ($text !== '' and empty($choice['delta']['reasoning_content'])) {
                $data['choices'][$i]['delta']['reasoning_content'] = $text;
                $changed = true;
            }
        }

        return $changed ? Json::encode($data) : $raw;
    }
}
