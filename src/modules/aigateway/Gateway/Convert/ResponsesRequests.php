<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Convert;

use NukeViet\Module\aigateway\Gateway\ApiError;
use NukeViet\Module\aigateway\Gateway\Json;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Chuyển đổi body request giữa OpenAI Responses và Chat Completions.
 * Chuyển từ 9Router v0.6.5 (open-sse/translator/request/openai-responses.js, translator/formats/responsesApi.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class ResponsesRequests
{
    private const MAX_NAME = 128;
    private const MAX_CALL_ID = 64;

    /**
     * Trường chỉ có ở Responses, nhà cung cấp Chat Completions chặt chẽ sẽ từ chối
     */
    private const ONLY_RESPONSES = ['input', 'instructions', 'include', 'prompt_cache_key', 'store', 'reasoning', 'client_metadata', 'text', 'truncation',
        'previous_response_id', 'conversation', 'background', 'metadata', 'prompt', 'max_tool_calls', 'stream_options', 'max_output_tokens'];

    /**
     * Responses -> Chat Completions
     *
     * @param array|null $names Ghi ra cách khôi phục tên công cụ: custom => [tên => true], ns => [tên gọi => [namespace, name, type]]
     * @throws ApiError
     */
    public static function toChat(array $req, ?array &$names = null): array
    {
        $names = ['custom' => [], 'ns' => []];
        $input = self::normalizeInput($req['input'] ?? null);
        if ($input === null) {
            if (isset($req['messages'])) {
                return $req;
            }
            throw new ApiError(400, 'invalid_request_error', 'Missing required field: input');
        }
        $tools = is_array($req['tools'] ?? null) ? array_values($req['tools']) : [];
        foreach ($input as $item) {
            if (($item['type'] ?? '') === 'additional_tools' and is_array($item['tools'] ?? null)) {
                array_push($tools, ...array_values($item['tools']));
            }
        }
        $aliases = [];
        $reserved = [];
        $flat = self::flattenTools($tools, $names['ns'], $aliases, $reserved);
        $rename = function ($namespace, string $name) use (&$aliases, &$reserved): string {
            return self::alias($namespace, $name, $aliases, $reserved);
        };
        $choice = self::toolChoice($req['tool_choice'] ?? null, $names['ns'], $rename);

        $out = array_diff_key($req, array_flip(self::ONLY_RESPONSES));
        $out['messages'] = self::messages($input, $rename);
        if (!empty($req['instructions'])) {
            array_unshift($out['messages'], ['role' => 'system', 'content' => $req['instructions']]);
        }

        unset($out['tools'], $out['tool_choice']);
        foreach ($flat as $tool) {
            $tool = self::chatTool($tool, $names['custom']);
            $tool !== null && $out['tools'][] = $tool;
        }
        if (empty($out['tools'])) {
            unset($out['parallel_tool_calls']);
        } elseif ($choice !== null) {
            $out['tool_choice'] = $choice;
        }
        if (isset($req['max_output_tokens'])) {
            $out['max_tokens'] ??= $req['max_output_tokens'];
        }
        if (is_string($req['reasoning']['effort'] ?? null)) {
            $out['reasoning_effort'] = $req['reasoning']['effort'];
        }
        $format = $req['text']['format'] ?? null;
        if (($format['type'] ?? '') === 'json_schema') {
            $out['response_format'] = ['type' => 'json_schema', 'json_schema' => array_intersect_key($format, array_flip(['name', 'description', 'schema', 'strict']))];
        } elseif (($format['type'] ?? '') === 'json_object') {
            $out['response_format'] = ['type' => 'json_object'];
        }

        return $out;
    }

    /**
     * Danh sách item của input: chuỗi thành một tin nhắn, mảng rỗng thành một tin nhắn giữ chỗ
     */
    private static function normalizeInput($input): ?array
    {
        if (is_string($input) or $input === []) {
            $text = (is_string($input) and trim($input) !== '') ? $input : '...';

            return [['type' => 'message', 'role' => 'user', 'content' => [['type' => 'input_text', 'text' => $text]]]];
        }

        return is_array($input) ? array_values(array_filter($input, 'is_array')) : null;
    }

    private static function validName($name): bool
    {
        return is_string($name) and trim($name) !== '';
    }

    /**
     * Mở các nhóm công cụ (namespace) thành công cụ phẳng, đặt tên gọi riêng cho từng công cụ trong nhóm
     *
     * @throws ApiError
     */
    private static function flattenTools(array $tools, array &$ns, array &$aliases, array &$reserved): array
    {
        foreach ($tools as $tool) {
            $name = ($tool['type'] ?? '') === 'namespace' ? null : (($tool['function']['name'] ?? '') ?: ($tool['name'] ?? null));
            self::validName($name) && $reserved[$name] = true;
        }
        $flat = [];
        $spellings = [];
        $remember = function (string $spelling, ?string $alias) use (&$spellings) {
            $spellings[$spelling] = array_key_exists($spelling, $spellings) ? null : $alias;
        };
        foreach ($tools as $group) {
            if (($group['type'] ?? '') !== 'namespace') {
                $flat[] = $group;
                continue;
            }
            if (!self::validName($group['name'] ?? null) or !is_array($group['tools'] ?? null)) {
                continue;
            }
            foreach ($group['tools'] as $tool) {
                $type = $tool['type'] ?? '';
                if (!in_array($type, ['function', 'custom'], true) or !self::validName($tool['name'] ?? null)) {
                    continue;
                }
                $name = self::alias($group['name'], $tool['name'], $aliases, $reserved);
                if (isset($ns[$name])) {
                    if ($ns[$name]['type'] !== $type) {
                        throw new ApiError(400, 'invalid_request_error', 'Conflicting tool declarations: ' . $group['name'] . '.' . $tool['name']);
                    }
                    continue;
                }
                $ns[$name] = ['namespace' => $group['name'], 'name' => $tool['name'], 'type' => $type];
                $remember($group['name'] . '.' . $tool['name'], $name);
                $remember($tool['name'], $group['name'] === 'functions' ? $name : null);
                $flat[] = array_filter([
                    'type' => $type,
                    'name' => $name,
                    'parameters' => $tool['parameters'] ?? null,
                    'strict' => $tool['strict'] ?? null,
                    'format' => $tool['format'] ?? null,
                    'description' => implode("\n\n", array_filter(['Namespace: ' . $group['name'] . '.', $group['description'] ?? '', $tool['description'] ?? '']))
                ], fn ($v) => $v !== null);
            }
        }
        // Chỉ nhận các cách viết không gây nhầm khi nhà cung cấp trả lại tên gốc
        foreach ($spellings as $spelling => $alias) {
            if ($alias !== null and !isset($reserved[$spelling])) {
                $ns[$spelling] = $ns[$alias];
                $aliases["\0" . $spelling] = $alias;
            }
        }

        return $flat;
    }

    private static function alias($namespace, string $name, array &$aliases, array &$reserved): string
    {
        if (!self::validName($namespace)) {
            return $aliases["\0" . $name] ?? $name;
        }
        $key = json_encode([$namespace, $name], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (isset($aliases[$key])) {
            return $aliases[$key];
        }
        $label = substr((string) preg_replace('/[^a-zA-Z0-9_-]/u', '_', $name), 0, 28);
        $attempt = 0;
        do {
            $alias = 'ns_' . $label . '_' . substr(hash('sha256', $key . ':' . $attempt++), 0, 24);
        } while (isset($reserved[$alias]));
        $reserved[$alias] = true;

        return $aliases[$key] = $alias;
    }

    /**
     * @return array|string|null
     * @throws ApiError
     */
    private static function toolChoice($choice, array $ns, callable $rename)
    {
        if (!is_array($choice)) {
            return $choice;
        }
        if (!in_array($choice['type'] ?? '', ['function', 'custom'], true)) {
            // Công cụ dựng sẵn của OpenAI, Chat Completions không có
            return null;
        }
        $requested = ($choice['name'] ?? '') ?: ($choice['function']['name'] ?? null);
        if (self::validName($requested)) {
            $name = $rename($choice['namespace'] ?? null, $requested);
            if ((empty($choice['namespace']) and !isset($ns[$name])) or ($ns[$name]['type'] ?? '') === $choice['type']) {
                return ['type' => 'function', 'function' => ['name' => $name]];
            }
        }
        throw new ApiError(400, 'invalid_request_error', 'Invalid tool_choice');
    }

    private static function messages(array $input, callable $rename): array
    {
        $messages = [];
        $calls = null;
        $reasoning = '';
        $flush = function () use (&$messages, &$calls) {
            if ($calls !== null and !empty($calls['tool_calls'])) {
                $messages[] = $calls;
            }
            $calls = null;
        };
        foreach ($input as $item) {
            switch ($item['type'] ?? (empty($item['role']) ? '' : 'message')) {
                case 'message':
                    $flush();
                    $role = $item['role'] ?? 'user';
                    $msg = ['role' => $role === 'developer' ? 'system' : $role, 'content' => self::chatContent($item['content'] ?? '')];
                    if ($role === 'assistant' and $reasoning !== '') {
                        $msg['reasoning_content'] = $reasoning;
                    }
                    $reasoning = '';
                    $messages[] = $msg;
                    break;
                case 'function_call':
                case 'custom_tool_call':
                    if ($calls === null) {
                        $calls = ['role' => 'assistant', 'content' => null, 'tool_calls' => []];
                        $reasoning !== '' && $calls['reasoning_content'] = $reasoning;
                        $reasoning = '';
                    }
                    if (!self::validName($item['name'] ?? null)) {
                        break;
                    }
                    if ($item['type'] === 'custom_tool_call') {
                        $args = ['input' => is_string($item['input'] ?? null) ? $item['input'] : Json::encode($item['input'] ?? '')];
                    } else {
                        $args = $item['arguments'] ?? new \stdClass();
                    }
                    $calls['tool_calls'][] = [
                        'id' => (string) ($item['call_id'] ?? ''),
                        'type' => 'function',
                        'function' => ['name' => $rename($item['namespace'] ?? null, $item['name']), 'arguments' => is_string($args) ? $args : Json::encode($args)]
                    ];
                    break;
                case 'function_call_output':
                case 'custom_tool_call_output':
                    $flush();
                    $output = $item['output'] ?? '';
                    $messages[] = ['role' => 'tool', 'tool_call_id' => (string) ($item['call_id'] ?? ''), 'content' => is_string($output) ? $output : Json::encode($output)];
                    break;
                case 'reasoning':
                    // Giữ lại để gắn vào lượt trả lời kế tiếp
                    $text = self::joinText($item['summary'] ?? null) ?: self::joinText($item['content'] ?? null);
                    if ($text !== '') {
                        $reasoning = $reasoning === '' ? $text : $reasoning . "\n" . $text;
                    }
                    break;
            }
        }
        $flush();

        return $messages;
    }

    private static function joinText($parts): string
    {
        $texts = is_array($parts) ? array_map(fn ($p) => is_string($p['text'] ?? null) ? $p['text'] : '', $parts) : [];

        return implode("\n", array_filter($texts, fn ($t) => $t !== ''));
    }

    private static function chatContent($content)
    {
        if (!is_array($content)) {
            return $content;
        }

        return array_map(function ($c) {
            $type = $c['type'] ?? '';
            if ($type === 'input_text' or $type === 'output_text') {
                return ['type' => 'text', 'text' => (string) ($c['text'] ?? '')];
            }
            if ($type === 'input_image') {
                return ['type' => 'image_url', 'image_url' => ['url' => ($c['image_url'] ?? '') ?: ($c['file_id'] ?? ''), 'detail' => ($c['detail'] ?? '') ?: 'auto']];
            }
            if ($type === 'input_file') {
                return ['type' => 'file', 'file' => array_intersect_key($c, array_flip(['file_data', 'filename', 'file_id']))];
            }

            return $c;
        }, array_values($content));
    }

    /**
     * Khai báo công cụ Responses -> Chat. Công cụ dựng sẵn không có tên thì bỏ
     */
    private static function chatTool($tool, array &$custom): ?array
    {
        $type = $tool['type'] ?? '';
        if (!is_array($tool) or !in_array($type, ['', 'function', 'custom'], true)) {
            return null;
        }
        if (!empty($tool['function'])) {
            return $tool;
        }
        if (!self::validName($tool['name'] ?? null)) {
            return null;
        }
        $description = (string) ($tool['description'] ?? '');
        if ($type === 'custom') {
            // Chat Completions không có công cụ nhận văn bản tự do: khai báo thành hàm có một tham số input
            $custom[$tool['name']] = true;
            $hint = implode("\n", array_filter([$tool['format']['syntax'] ?? '', $tool['format']['definition'] ?? '']));

            return ['type' => 'function', 'function' => [
                'name' => $tool['name'],
                'description' => implode("\n\n", array_filter([$description, $hint])),
                'parameters' => [
                    'type' => 'object',
                    'properties' => ['input' => ['type' => 'string', 'description' => 'Raw freeform input for this custom tool']],
                    'required' => ['input'],
                    'additionalProperties' => false
                ]
            ]];
        }

        return ['type' => 'function', 'function' => [
            'name' => $tool['name'],
            'description' => $description,
            'parameters' => self::parameters($tool['parameters'] ?? null)
        ] + (isset($tool['strict']) ? ['strict' => $tool['strict']] : [])];
    }

    private static function parameters($params): array
    {
        if (empty($params)) {
            return ['type' => 'object', 'properties' => new \stdClass()];
        }
        if (($params['type'] ?? '') === 'object' and empty($params['properties'])) {
            $params['properties'] = new \stdClass();
        }

        return $params;
    }

    /**
     * Chat Completions -> Responses. Luôn xin luồng và không lưu ở nhà cung cấp, giống 9Router
     */
    public static function fromChat(array $req): array
    {
        $out = ['model' => $req['model'] ?? '', 'input' => [], 'stream' => true, 'store' => false];
        if (!empty($req['input']) and empty($req['messages'])) {
            // Cursor gửi sẵn body Responses vào /chat/completions
            $out = ['stream' => true] + $req;
            $max = $req['max_output_tokens'] ?? ($req['max_completion_tokens'] ?? ($req['max_tokens'] ?? null));
            $max !== null && $out['max_output_tokens'] = $max;
            unset($out['max_tokens'], $out['max_completion_tokens'], $out['stream_options']);

            return $out;
        }
        $instructions = null;
        foreach ((array) ($req['messages'] ?? []) as $msg) {
            $role = $msg['role'] ?? '';
            if ($role === 'system' or $role === 'developer') {
                $instructions ??= self::instructions($msg['content'] ?? '');
            } elseif ($role === 'user' or $role === 'assistant') {
                $reasoning = $role === 'assistant' ? self::reasoningItem($msg) : null;
                $reasoning !== null && $out['input'][] = $reasoning;
                $content = self::responsesContent($msg['content'] ?? null, $role === 'user' ? 'input_text' : 'output_text');
                if (!empty($content)) {
                    $out['input'][] = ['type' => 'message', 'role' => $role, 'content' => $content];
                }
                foreach ($role === 'assistant' ? (array) ($msg['tool_calls'] ?? []) : [] as $call) {
                    $name = is_string($call['function']['name'] ?? null) ? trim($call['function']['name']) : '';
                    if ($name !== '') {
                        $out['input'][] = [
                            'type' => 'function_call',
                            'call_id' => self::callId($call['id'] ?? null),
                            'name' => mb_substr($name, 0, self::MAX_NAME),
                            'arguments' => self::arguments($call['function']['arguments'] ?? null)
                        ];
                    }
                }
            } elseif ($role === 'tool') {
                $out['input'][] = ['type' => 'function_call_output', 'call_id' => self::callId($msg['tool_call_id'] ?? null), 'output' => self::output($msg['content'] ?? null)];
            }
        }
        $out['instructions'] = $instructions ?? '';
        if (empty($out['input'])) {
            $out['input'] = self::normalizeInput([]);
        }

        if (is_array($req['tools'] ?? null)) {
            $out['tools'] = [];
            foreach ($req['tools'] as $tool) {
                if (($tool['type'] ?? '') !== 'function') {
                    $out['tools'][] = $tool;
                    continue;
                }
                $name = is_string($tool['function']['name'] ?? null) ? trim($tool['function']['name']) : '';
                if ($name !== '') {
                    $out['tools'][] = [
                        'type' => 'function',
                        'name' => mb_substr($name, 0, self::MAX_NAME),
                        'description' => (string) ($tool['function']['description'] ?? ''),
                        'parameters' => self::parameters($tool['function']['parameters'] ?? null)
                    ] + (isset($tool['function']['strict']) ? ['strict' => $tool['function']['strict']] : []);
                }
            }
            if (isset($req['tool_choice']) and !empty($out['tools'])) {
                $name = $req['tool_choice']['function']['name'] ?? '';
                $out['tool_choice'] = $name === '' ? $req['tool_choice'] : ['type' => 'function', 'name' => $name];
            }
        }
        $format = $req['response_format'] ?? null;
        if (($format['type'] ?? '') === 'json_schema' and !empty($format['json_schema'])) {
            $out['text'] = ['format' => ['type' => 'json_schema'] + $format['json_schema']];
        } elseif (($format['type'] ?? '') === 'json_object') {
            $out['text'] = ['format' => ['type' => 'json_object']];
        }
        $max = $req['max_output_tokens'] ?? ($req['max_completion_tokens'] ?? ($req['max_tokens'] ?? null));
        $max !== null && $out['max_output_tokens'] = $max;
        foreach (['temperature', 'top_p', 'reasoning', 'service_tier', 'prompt_cache_key', 'parallel_tool_calls'] as $field) {
            isset($req[$field]) && $out[$field] = $req[$field];
        }
        if (isset($req['reasoning_effort'])) {
            $out['reasoning'] = ['effort' => $req['reasoning_effort'], 'summary' => 'auto'];
        }

        return $out;
    }

    private static function instructions($content): string
    {
        if (is_string($content)) {
            return $content;
        }
        $texts = [];
        foreach (is_array($content) ? $content : [] as $c) {
            $texts[] = is_string($c['text'] ?? null) ? $c['text'] : (is_string($c['content'] ?? null) ? $c['content'] : '');
        }

        return implode("\n", array_filter($texts, fn ($t) => $t !== ''));
    }

    /**
     * Gửi lại phần suy nghĩ của lượt trước, vì nhà cung cấp không lưu hội thoại
     */
    private static function reasoningItem(array $msg): ?array
    {
        $encrypted = '';
        foreach ([$msg['encrypted_content'] ?? null, $msg['reasoning_encrypted_content'] ?? null, $msg['reasoning']['encrypted_content'] ?? null] as $v) {
            if (is_string($v) and $v !== '') {
                $encrypted = $v;
                break;
            }
        }
        $text = '';
        if (is_string($msg['reasoning_content'] ?? null) and trim($msg['reasoning_content']) !== '') {
            $text = $msg['reasoning_content'];
        } elseif (is_string($msg['reasoning'] ?? null) and trim($msg['reasoning']) !== '') {
            $text = $msg['reasoning'];
        } elseif (is_array($msg['reasoning_details'] ?? null)) {
            $text = self::instructions($msg['reasoning_details']);
        }
        if ($encrypted === '' and $text === '') {
            return null;
        }

        return ['type' => 'reasoning']
            + ($text === '' ? [] : ['summary' => [['type' => 'summary_text', 'text' => $text]]])
            + ($encrypted === '' ? [] : ['encrypted_content' => $encrypted]);
    }

    private static function responsesContent($content, string $type): array
    {
        if (is_string($content)) {
            return [['type' => $type, 'text' => $content]];
        }

        return array_map(function ($c) use ($type) {
            $kind = $c['type'] ?? '';
            if ($kind === 'text') {
                return ['type' => $type, 'text' => (string) ($c['text'] ?? '')];
            }
            if ($kind === 'image_url') {
                $url = is_string($c['image_url'] ?? null) ? $c['image_url'] : ($c['image_url']['url'] ?? '');

                return ['type' => 'input_image', 'image_url' => $url, 'detail' => (is_array($c['image_url']) ? ($c['image_url']['detail'] ?? '') : '') ?: 'auto'];
            }
            if ($kind === 'file' and is_array($c['file'] ?? null)) {
                return ['type' => 'input_file'] + $c['file'];
            }
            if ($kind === 'input_image') {
                return $c;
            }
            $text = ($c['text'] ?? '') ?: (($c['content'] ?? '') ?: $c);

            return ['type' => $type, 'text' => is_string($text) ? $text : Json::encode($text)];
        }, is_array($content) ? array_values($content) : []);
    }

    private static function callId($id): string
    {
        return is_string($id) && $id !== '' ? substr($id, 0, self::MAX_CALL_ID) : 'call_' . bin2hex(random_bytes(12));
    }

    /**
     * Tham số công cụ phải là một chuỗi JSON hợp lệ
     */
    private static function arguments($value): string
    {
        if (is_string($value) and $value !== '') {
            json_decode($value);

            return json_last_error() === JSON_ERROR_NONE ? $value : '{}';
        }

        return $value === null || $value === '' || $value === [] ? '{}' : Json::encode($value);
    }

    private static function output($value): string
    {
        if (is_array($value) and array_is_list($value)) {
            return implode('', array_map(fn ($c) => is_string($c['text'] ?? null) ? $c['text'] : Json::encode($c), $value));
        }

        return is_string($value) ? $value : ($value === null ? '' : Json::encode($value));
    }
}
