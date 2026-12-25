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
 * Client chuẩn Gemini (/v1beta/models/{model}:generateContent).
 * Chuyển từ 9Router v0.6.5 (src/app/api/v1beta/models, open-sse/translator/request/gemini-to-openai.js,
 * open-sse/translator/response/openai-to-antigravity.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class Gemini extends Dialect
{
    private const FINISH = ['stop' => 'STOP', 'length' => 'MAX_TOKENS', 'tool_calls' => 'STOP', 'content_filter' => 'SAFETY'];

    /**
     * Tách "model:generateContent" trong đường dẫn
     *
     * @return array [model, có stream không]
     */
    public static function target(string $path): array
    {
        $stream = str_contains($path, ':streamGenerateContent');

        return [str_replace([':streamGenerateContent', ':generateContent'], '', $path), $stream];
    }

    /**
     * Request có yêu cầu trả âm thanh
     */
    public static function wantsAudio(array $body): bool
    {
        $list = self::pick((array) self::pick($body, 'generationConfig'), 'responseModalities');

        return is_array($list) and in_array('AUDIO', array_map(fn ($m) => is_string($m) ? strtoupper($m) : '', $list), true);
    }

    /**
     * Đổi request Gemini thành Chat Completions
     */
    public static function toChat(array $body, string $model, bool $stream): array
    {
        $messages = [];
        $system = self::pick($body, 'systemInstruction');
        $text = is_string($system) ? $system : self::joinText((array) ($system['parts'] ?? []));
        if ($text !== '') {
            $messages[] = ['role' => 'system', 'content' => $text];
        }
        $contents = (array) ($body['contents'] ?? []);
        $made = $answered = [];
        foreach (isset($contents['parts']) ? [$contents] : $contents as $content) {
            if (is_array($content)) {
                array_push($messages, ...self::content($content, $made, $answered));
            }
        }
        $config = (array) self::pick($body, 'generationConfig');
        $out = ['model' => $model, 'messages' => $messages, 'stream' => $stream];
        foreach (['max_tokens' => 'maxOutputTokens', 'temperature' => 'temperature', 'top_p' => 'topP'] as $to => $from) {
            $v = self::pick($config, $from);
            $v !== null && $out[$to] = $v;
        }
        foreach ((array) ($body['tools'] ?? []) as $tool) {
            foreach (is_array($tool) ? (array) self::pick($tool, 'functionDeclarations') : [] as $f) {
                $out['tools'][] = ['type' => 'function', 'function' => [
                    'name' => (string) ($f['name'] ?? ''),
                    'description' => (string) ($f['description'] ?? ''),
                    'parameters' => self::schema(self::pick($f, 'parametersJsonSchema') ?: (($f['parameters'] ?? null) ?: ['type' => 'object', 'properties' => []]))
                ]];
            }
        }
        if ($stream) {
            $out['stream_options'] = ['include_usage' => true];
        }

        return $out;
    }

    /**
     * Danh sách model theo định dạng Gemini
     */
    public static function models(array $rows): array
    {
        return ['models' => array_map(fn ($row) => [
            'name' => 'models/' . $row['model'],
            'displayName' => $row['title'] ?: $row['model'],
            'description' => ($row['vendor'] ?: 'system') . ' model: ' . ($row['title'] ?: $row['model']),
            'supportedGenerationMethods' => ['generateContent', 'streamGenerateContent'],
            'inputTokenLimit' => (int) ($row['context_window'] ?? 0) ?: 128000,
            'outputTokenLimit' => 8192
        ], $rows)];
    }

    protected function delta(array $delta): string
    {
        $parts = [];
        $thought = Responses::reasoningText($delta);
        if ($thought !== '') {
            $parts[] = ['text' => $thought, 'thought' => true];
        }
        $text = self::text($delta['content'] ?? '');
        if ($text !== '') {
            $parts[] = ['text' => $text];
        }

        return empty($parts) ? '' : self::sse(['candidates' => [['content' => ['role' => 'model', 'parts' => $parts], 'index' => 0]]]);
    }

    protected function last(): string
    {
        if ($this->finish === null and empty($this->calls)) {
            return '';
        }
        ksort($this->calls);

        return self::sse($this->wrap(self::callParts($this->calls) ?: [['text' => '']], (string) $this->finish, $this->usage, $this->model));
    }

    protected function failure(string $message): string
    {
        return self::sse(['error' => ['code' => 502, 'message' => $message, 'status' => 'UNAVAILABLE']]);
    }

    protected function reply(array $data): array
    {
        $choice = $data['choices'][0] ?? null;
        if (!is_array($choice)) {
            return $data;
        }
        $message = (array) ($choice['message'] ?? []);
        $parts = [];
        $thought = Responses::reasoningText($message);
        if ($thought !== '') {
            $parts[] = ['text' => $thought, 'thought' => true];
        }
        $calls = self::callParts(array_map(fn ($tc) => (array) ($tc['function'] ?? []), (array) ($message['tool_calls'] ?? [])));
        $text = self::text($message['content'] ?? '');
        if ($text !== '' or empty($calls)) {
            $parts[] = ['text' => $text];
        }

        return $this->wrap(array_merge($parts, $calls), (string) ($choice['finish_reason'] ?? ''), (array) ($data['usage'] ?? []), (string) ($data['model'] ?? '') ?: $this->model);
    }

    private function wrap(array $parts, string $finish, array $usage, string $model): array
    {
        $out = [
            'candidates' => [['content' => ['role' => 'model', 'parts' => $parts], 'finishReason' => self::FINISH[$finish] ?? 'STOP', 'index' => 0]],
            'modelVersion' => $model
        ];
        if (!empty($usage)) {
            $in = (int) ($usage['prompt_tokens'] ?? 0);
            $gen = (int) ($usage['completion_tokens'] ?? 0);
            $out['usageMetadata'] = ['promptTokenCount' => $in, 'candidatesTokenCount' => $gen, 'totalTokenCount' => (int) ($usage['total_tokens'] ?? $in + $gen)];
            if (!empty($usage['completion_tokens_details']['reasoning_tokens'])) {
                $out['usageMetadata']['thoughtsTokenCount'] = (int) $usage['completion_tokens_details']['reasoning_tokens'];
            }
            if (!empty($usage['prompt_tokens_details']['cached_tokens'])) {
                $out['usageMetadata']['cachedContentTokenCount'] = (int) $usage['prompt_tokens_details']['cached_tokens'];
            }
        }

        return $out;
    }

    private static function callParts(array $calls): array
    {
        return array_values(array_map(fn ($c) => ['functionCall' => ['name' => (string) ($c['name'] ?? ''), 'args' => self::arguments($c['arguments'] ?? '')]], $calls));
    }

    private static function sse(array $data): string
    {
        return 'data: ' . self::line($data) . "\r\n\r\n";
    }

    /**
     * Gemini nhận cả hai cách viết tên trường: inlineData và inline_data
     */
    private static function pick(array $data, string $name)
    {
        return $data[$name] ?? ($data[strtolower((string) preg_replace('/[A-Z]/', '_$0', $name))] ?? null);
    }

    private static function joinText(array $parts): string
    {
        return implode("\n", array_map(fn ($p) => is_string($p['text'] ?? null) ? $p['text'] : '', $parts));
    }

    /**
     * Đổi một lượt hội thoại. Gemini có thể không gửi mã lần gọi công cụ nên mã được tạo từ tên hàm,
     * lần gọi và kết quả cùng thứ tự thì cùng mã
     *
     * @param array $made Số lần đã gọi của từng hàm
     * @param array $answered Số kết quả đã nhận của từng hàm
     */
    private static function content(array $content, array &$made, array &$answered): array
    {
        $list = array_values(array_filter((array) ($content['parts'] ?? []), 'is_array'));
        $parts = $calls = $results = [];
        $plain = true;
        $id = function (array $f, array &$count): string {
            $name = (string) ($f['name'] ?? '');
            $n = $count[$name] = ($count[$name] ?? 0) + 1;

            return (string) ($f['id'] ?? '') ?: 'call_' . $name . ($n > 1 ? '_' . $n : '');
        };
        foreach ($list as $part) {
            if (is_string($part['text'] ?? null)) {
                $parts[] = ['type' => 'text', 'text' => $part['text']];
            }
            $file = self::pick($part, 'inlineData');
            if (is_array($file)) {
                $plain = false;
                $parts[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:' . (self::pick($file, 'mimeType') ?? '') . ';base64,' . ($file['data'] ?? '')]];
            }
            $call = self::pick($part, 'functionCall');
            if (is_array($call)) {
                $calls[] = ['id' => $id($call, $made), 'type' => 'function', 'function' => ['name' => (string) ($call['name'] ?? ''), 'arguments' => empty($call['args']) ? '{}' : self::line((array) $call['args'])]];
            }
            $res = self::pick($part, 'functionResponse');
            if (is_array($res)) {
                $value = ($res['response']['result'] ?? null) ?: (($res['response'] ?? null) ?: new \stdClass());
                $results[] = ['role' => 'tool', 'tool_call_id' => $id($res, $answered), 'content' => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
            }
        }
        $text = $plain ? self::joinText(array_values(array_filter($list, fn ($p) => is_string($p['text'] ?? null)))) : $parts;
        if (!empty($calls)) {
            return array_merge($results, [['role' => 'assistant', 'content' => $text === '' ? null : $text, 'tool_calls' => $calls]]);
        }
        if (!empty($results) and empty($parts)) {
            return $results;
        }

        return array_merge($results, [['role' => ($content['role'] ?? '') === 'model' ? 'assistant' : 'user', 'content' => $text]]);
    }

    /**
     * Gemini ghi kiểu dữ liệu bằng chữ hoa (OBJECT, STRING), JSON Schema chỉ nhận chữ thường
     */
    private static function schema(array $schema, bool $named = false): array
    {
        foreach ($schema as $k => $v) {
            if (!$named and $k === 'type') {
                $schema[$k] = is_string($v) ? strtolower($v) : $v;
            } elseif (is_array($v) and ($named or !in_array($k, ['enum', 'required', 'default', 'example'], true))) {
                $schema[$k] = self::schema($v, !$named && $k === 'properties');
            }
        }

        return $schema;
    }
}
