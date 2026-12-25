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
 * Chuyển đổi body request giữa chuẩn OpenAI Chat Completions và Anthropic Messages
 */
class Requests
{
    /**
     * OpenAI Chat Completions -> Anthropic Messages
     */
    public static function openaiToAnthropic(array $req, int $defaultMaxTokens): array
    {
        $out = [
            'model' => (string) ($req['model'] ?? ''),
            'max_tokens' => (int) ($req['max_completion_tokens'] ?? ($req['max_tokens'] ?? $defaultMaxTokens))
        ];
        if ($out['max_tokens'] <= 0) {
            $out['max_tokens'] = $defaultMaxTokens;
        }

        $system = [];
        $messages = [];
        foreach ((array) ($req['messages'] ?? []) as $msg) {
            $role = $msg['role'] ?? 'user';
            if ($role === 'system' or $role === 'developer') {
                $text = self::openaiText($msg['content'] ?? '');
                $text !== '' && $system[] = $text;
                continue;
            }
            if ($role === 'tool' or $role === 'function') {
                $block = [
                    'type' => 'tool_result',
                    'tool_use_id' => (string) ($msg['tool_call_id'] ?? ($msg['name'] ?? '')),
                    'content' => self::openaiText($msg['content'] ?? '')
                ];
                self::push($messages, 'user', [$block]);
                continue;
            }
            if ($role === 'assistant') {
                $blocks = [];
                $text = self::openaiText($msg['content'] ?? '');
                $text !== '' && $blocks[] = ['type' => 'text', 'text' => $text];
                foreach ((array) ($msg['tool_calls'] ?? []) as $tc) {
                    $args = json_decode((string) ($tc['function']['arguments'] ?? ''), true);
                    $blocks[] = [
                        'type' => 'tool_use',
                        'id' => (string) ($tc['id'] ?? ('toolu_' . bin2hex(random_bytes(8)))),
                        'name' => (string) ($tc['function']['name'] ?? ''),
                        'input' => is_array($args) && !empty($args) ? $args : new \stdClass()
                    ];
                }
                if (!empty($blocks)) {
                    self::push($messages, 'assistant', $blocks);
                }
                continue;
            }
            // user
            $blocks = self::openaiUserBlocks($msg['content'] ?? '');
            if (!empty($blocks)) {
                self::push($messages, 'user', $blocks);
            }
        }

        if (!empty($req['response_format']['type']) and $req['response_format']['type'] !== 'text') {
            $hint = 'Respond only with a valid JSON object, without markdown fences.';
            if (!empty($req['response_format']['json_schema']['schema'])) {
                $hint .= ' The JSON must match this schema: ' . json_encode($req['response_format']['json_schema']['schema'], JSON_UNESCAPED_UNICODE);
            }
            $system[] = $hint;
        }
        if (!empty($system)) {
            $out['system'] = implode("\n\n", $system);
        }
        $out['messages'] = $messages;

        if (!empty($req['tools'])) {
            $tools = [];
            foreach ($req['tools'] as $tool) {
                if (($tool['type'] ?? 'function') !== 'function' or empty($tool['function']['name'])) {
                    continue;
                }
                $schema = $tool['function']['parameters'] ?? null;
                if (empty($schema)) {
                    $schema = ['type' => 'object', 'properties' => new \stdClass()];
                }
                $t = ['name' => $tool['function']['name'], 'input_schema' => $schema];
                !empty($tool['function']['description']) && $t['description'] = $tool['function']['description'];
                $tools[] = $t;
            }
            !empty($tools) && $out['tools'] = $tools;
        }
        if (isset($req['tool_choice']) and !empty($out['tools'])) {
            $tc = $req['tool_choice'];
            if (is_string($tc)) {
                $map = ['auto' => 'auto', 'required' => 'any', 'none' => 'none'];
                $out['tool_choice'] = ['type' => $map[$tc] ?? 'auto'];
            } elseif (!empty($tc['function']['name'])) {
                $out['tool_choice'] = ['type' => 'tool', 'name' => $tc['function']['name']];
            }
        }
        if (isset($req['parallel_tool_calls']) and $req['parallel_tool_calls'] === false and !empty($out['tools'])) {
            $out['tool_choice'] = ($out['tool_choice'] ?? ['type' => 'auto']) + ['disable_parallel_tool_use' => true];
        }
        if (isset($req['temperature'])) {
            $out['temperature'] = max(0, min(1, (float) $req['temperature']));
        }
        if (isset($req['top_p'])) {
            $out['top_p'] = (float) $req['top_p'];
        }
        if (!empty($req['stop'])) {
            $out['stop_sequences'] = array_values(array_filter((array) $req['stop'], 'is_string'));
        }
        if (!empty($req['stream'])) {
            $out['stream'] = true;
        }
        if (!empty($req['user']) and is_string($req['user'])) {
            $out['metadata'] = ['user_id' => substr($req['user'], 0, 200)];
        }
        if (!empty($req['reasoning_effort']) and in_array($req['reasoning_effort'], ['minimal', 'low', 'medium', 'high'], true)) {
            $budget = ['minimal' => 1024, 'low' => 2048, 'medium' => 8192, 'high' => 24576][$req['reasoning_effort']];
            $out['thinking'] = ['type' => 'enabled', 'budget_tokens' => $budget];
            $out['max_tokens'] = max($out['max_tokens'], $budget + 4096);
            unset($out['temperature'], $out['top_p']);
        }

        return $out;
    }

    /**
     * Anthropic Messages -> OpenAI Chat Completions
     *
     * @param string $provider openai dùng max_completion_tokens, nơi khác dùng max_tokens
     * @param bool $keepCache Giữ cache_control cho nhà cung cấp chuẩn OpenAI có nhận (Alibaba)
     */
    public static function anthropicToOpenai(array $req, string $provider, bool $keepCache = false): array
    {
        $messages = [];
        $system = $req['system'] ?? '';
        if (is_array($system)) {
            $system = ($keepCache and self::cached($system)) ? self::cachedParts($system) : self::anthropicText($system);
        }
        if ($system !== '' and $system !== []) {
            $messages[] = ['role' => 'system', 'content' => $system];
        }

        foreach ((array) ($req['messages'] ?? []) as $msg) {
            $role = ($msg['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user';
            $content = $msg['content'] ?? '';
            if (is_string($content)) {
                $messages[] = ['role' => $role, 'content' => $content];
                continue;
            }
            if ($role === 'assistant') {
                $text = '';
                $toolCalls = [];
                foreach ($content as $block) {
                    $type = $block['type'] ?? '';
                    if ($type === 'text') {
                        $text .= $block['text'] ?? '';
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
                $m = ['role' => 'assistant', 'content' => $text === '' ? null : $text];
                !empty($toolCalls) && $m['tool_calls'] = $toolCalls;
                if ($m['content'] !== null or !empty($toolCalls)) {
                    $messages[] = $m;
                }
                continue;
            }
            // user: tool_result phải đứng ngay sau tin assistant có tool_calls
            $parts = [];
            $hasImage = false;
            foreach ($content as $block) {
                $type = $block['type'] ?? '';
                if ($type === 'tool_result') {
                    $resultText = is_array($block['content'] ?? null) ? self::anthropicText($block['content']) : (string) ($block['content'] ?? '');
                    if (!empty($block['is_error'])) {
                        $resultText = '[error] ' . $resultText;
                    }
                    $messages[] = ['role' => 'tool', 'tool_call_id' => (string) ($block['tool_use_id'] ?? ''), 'content' => $resultText];
                } elseif ($type === 'text') {
                    $parts[] = ['type' => 'text', 'text' => (string) ($block['text'] ?? '')] + ($keepCache && !empty($block['cache_control']) ? ['cache_control' => $block['cache_control']] : []);
                } elseif ($type === 'image') {
                    $src = $block['source'] ?? [];
                    if (($src['type'] ?? '') === 'base64') {
                        $url = 'data:' . ($src['media_type'] ?? 'image/png') . ';base64,' . ($src['data'] ?? '');
                    } else {
                        $url = (string) ($src['url'] ?? '');
                    }
                    if ($url !== '') {
                        $parts[] = ['type' => 'image_url', 'image_url' => ['url' => $url]];
                        $hasImage = true;
                    }
                } elseif ($type === 'document' and ($block['source']['type'] ?? '') === 'text') {
                    $parts[] = ['type' => 'text', 'text' => (string) ($block['source']['data'] ?? '')];
                }
            }
            if (!empty($parts)) {
                if ($hasImage or ($keepCache and self::cached($parts))) {
                    $messages[] = ['role' => 'user', 'content' => $parts];
                } else {
                    $messages[] = ['role' => 'user', 'content' => implode("\n", array_column($parts, 'text'))];
                }
            }
        }

        $out = ['model' => (string) ($req['model'] ?? ''), 'messages' => $messages];
        $maxTokens = (int) ($req['max_tokens'] ?? 0);
        if ($maxTokens > 0) {
            $out[$provider === 'openai' ? 'max_completion_tokens' : 'max_tokens'] = $maxTokens;
        }
        if (!empty($req['tools'])) {
            $tools = [];
            foreach ($req['tools'] as $tool) {
                // Bỏ qua công cụ phía server của Anthropic (web_search, bash...) vì không có schema
                if (empty($tool['name']) or (!isset($tool['input_schema']) and isset($tool['type']) and $tool['type'] !== 'custom')) {
                    continue;
                }
                $fn = ['name' => $tool['name'], 'parameters' => $tool['input_schema'] ?? ['type' => 'object', 'properties' => new \stdClass()]];
                !empty($tool['description']) && $fn['description'] = $tool['description'];
                $tools[] = ['type' => 'function', 'function' => $fn];
            }
            !empty($tools) && $out['tools'] = $tools;
        }
        if (!empty($req['tool_choice']['type']) and !empty($out['tools'])) {
            $tc = $req['tool_choice'];
            if ($tc['type'] === 'tool' and !empty($tc['name'])) {
                $out['tool_choice'] = ['type' => 'function', 'function' => ['name' => $tc['name']]];
            } else {
                $out['tool_choice'] = ['auto' => 'auto', 'any' => 'required', 'none' => 'none'][$tc['type']] ?? 'auto';
            }
            if (!empty($tc['disable_parallel_tool_use'])) {
                $out['parallel_tool_calls'] = false;
            }
        }
        if (isset($req['temperature'])) {
            $out['temperature'] = (float) $req['temperature'];
        }
        if (isset($req['top_p'])) {
            $out['top_p'] = (float) $req['top_p'];
        }
        if (!empty($req['stop_sequences'])) {
            $out['stop'] = array_values($req['stop_sequences']);
        }
        if (!empty($req['stream'])) {
            $out['stream'] = true;
            $out['stream_options'] = ['include_usage' => true];
        }
        if (!empty($req['metadata']['user_id'])) {
            $out['user'] = substr(hash('sha256', (string) $req['metadata']['user_id']), 0, 32);
        }
        if (($req['thinking']['type'] ?? '') === 'enabled' and in_array($provider, ['openai', 'gemini'], true)) {
            $budget = (int) ($req['thinking']['budget_tokens'] ?? 0);
            $out['reasoning_effort'] = $budget < 4096 ? 'low' : ($budget < 16384 ? 'medium' : 'high');
            unset($out['temperature'], $out['top_p']);
        }

        return $out;
    }

    /**
     * Gộp tin nhắn liên tiếp cùng vai trò
     */
    private static function push(array &$messages, string $role, array $blocks): void
    {
        $last = count($messages) - 1;
        if ($last >= 0 and $messages[$last]['role'] === $role) {
            $messages[$last]['content'] = array_merge($messages[$last]['content'], $blocks);

            return;
        }
        $messages[] = ['role' => $role, 'content' => $blocks];
    }

    /**
     * Nội dung tin user OpenAI -> block Anthropic
     */
    private static function openaiUserBlocks($content): array
    {
        if (is_string($content)) {
            return $content === '' ? [] : [['type' => 'text', 'text' => $content]];
        }
        $blocks = [];
        foreach ((array) $content as $part) {
            $type = $part['type'] ?? '';
            if ($type === 'text' or $type === 'input_text') {
                $blocks[] = ['type' => 'text', 'text' => (string) ($part['text'] ?? '')];
            } elseif ($type === 'image_url') {
                $url = is_array($part['image_url'] ?? null) ? (string) ($part['image_url']['url'] ?? '') : (string) ($part['image_url'] ?? '');
                if (preg_match('/^data:([^;]+);base64,(.+)$/s', $url, $m)) {
                    $blocks[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $m[1], 'data' => $m[2]]];
                } elseif ($url !== '') {
                    $blocks[] = ['type' => 'image', 'source' => ['type' => 'url', 'url' => $url]];
                }
            } elseif ($type === 'file' and !empty($part['file']['file_data']) and preg_match('/^data:application\/pdf;base64,(.+)$/s', $part['file']['file_data'], $m)) {
                $blocks[] = ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $m[1]]];
            }
        }

        return $blocks;
    }

    /**
     * Lấy text từ content OpenAI (chuỗi hoặc mảng part)
     */
    public static function openaiText($content): string
    {
        if (is_string($content)) {
            return $content;
        }
        $text = [];
        foreach ((array) $content as $part) {
            if (is_string($part)) {
                $text[] = $part;
            } elseif (isset($part['text'])) {
                $text[] = (string) $part['text'];
            }
        }

        return implode("\n", $text);
    }

    /**
     * Có block nào đánh dấu cache không
     */
    private static function cached(array $blocks): bool
    {
        foreach ($blocks as $block) {
            if (!empty($block['cache_control'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Các block text kèm dấu cache
     */
    private static function cachedParts(array $blocks): array
    {
        $parts = [];
        foreach ($blocks as $block) {
            if (($block['text'] ?? '') !== '') {
                $parts[] = ['type' => 'text', 'text' => (string) $block['text']] + (empty($block['cache_control']) ? [] : ['cache_control' => $block['cache_control']]);
            }
        }

        return $parts;
    }

    /**
     * Lấy text từ mảng block Anthropic
     */
    public static function anthropicText(array $blocks): string
    {
        $text = [];
        foreach ($blocks as $block) {
            if (is_string($block)) {
                $text[] = $block;
            } elseif (($block['type'] ?? '') === 'text') {
                $text[] = (string) ($block['text'] ?? '');
            }
        }

        return implode("\n", $text);
    }
}
