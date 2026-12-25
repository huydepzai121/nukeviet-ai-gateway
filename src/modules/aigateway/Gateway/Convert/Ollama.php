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
 * Client chuẩn Ollama (/v1/api/chat).
 * Chuyển từ 9Router v0.6.5 (src/app/api/v1/api/chat, open-sse/utils/ollamaTransform.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class Ollama extends Dialect
{
    public string $type = 'application/x-ndjson';

    /**
     * Đổi request Ollama thành Chat Completions. Ollama mặc định trả luồng khi không ghi stream
     */
    public static function toChat(array $body): array
    {
        $options = (array) ($body['options'] ?? []);
        unset($body['options'], $body['keep_alive'], $body['format'], $body['think']);
        $body['stream'] = ($body['stream'] ?? true) !== false;
        foreach (['temperature' => 'temperature', 'top_p' => 'top_p', 'num_predict' => 'max_tokens', 'stop' => 'stop', 'seed' => 'seed'] as $from => $to) {
            if (isset($options[$from]) and !isset($body[$to]) and !($from === 'num_predict' and (int) $options[$from] <= 0)) {
                $body[$to] = $options[$from];
            }
        }
        $waiting = [];
        foreach ((array) ($body['messages'] ?? []) as $i => $m) {
            if (!is_array($m)) {
                continue;
            }
            if (!empty($m['images']) and is_array($m['images'])) {
                $parts = [['type' => 'text', 'text' => self::text($m['content'] ?? '')]];
                foreach (array_filter($m['images'], 'is_string') as $image) {
                    $parts[] = ['type' => 'image_url', 'image_url' => ['url' => str_starts_with($image, 'data:') ? $image : 'data:' . self::mime($image) . ';base64,' . $image]];
                }
                $m['content'] = $parts;
            }
            unset($m['images'], $m['thinking']);
            if (!empty($m['tool_calls']) and is_array($m['tool_calls'])) {
                $waiting = [];
                foreach (array_values($m['tool_calls']) as $j => $tc) {
                    $args = $tc['function']['arguments'] ?? '';
                    $name = (string) ($tc['function']['name'] ?? '');
                    $id = (string) ($tc['id'] ?? '') ?: 'call_msg' . $i . '_tc' . $j . '_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $name);
                    $waiting[] = [$name, $id];
                    $m['tool_calls'][$j] = ['id' => $id, 'type' => 'function', 'function' => ['name' => $name, 'arguments' => is_string($args) ? $args : (empty($args) ? '{}' : self::line((array) $args))]];
                }
            }
            if (($m['role'] ?? '') === 'tool') {
                // Kết quả công cụ của Ollama chỉ có tên hàm, ghép theo tên rồi theo thứ tự
                $name = (string) ($m['tool_name'] ?? ($m['name'] ?? ''));
                $at = array_search($name, array_column($waiting, 0), true);
                $given = array_search($m['tool_call_id'] ?? null, array_column($waiting, 1), true);
                $at = $given !== false ? $given : ($at === false ? 0 : $at);
                if (empty($m['tool_call_id']) and isset($waiting[$at])) {
                    $m['tool_call_id'] = $waiting[$at][1];
                }
                array_splice($waiting, (int) $at, 1);
                unset($m['tool_name'], $m['name']);
            }
            $body['messages'][$i] = $m;
        }
        if ($body['stream']) {
            $body['stream_options'] = ['include_usage' => true];
        }

        return $body;
    }

    /**
     * Danh sách model theo định dạng của GET /api/tags
     */
    public static function tags(array $rows): array
    {
        return ['models' => array_map(fn ($row) => [
            'name' => $row['model'],
            'model' => $row['model'],
            'modified_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $row['add_time']),
            'size' => 0,
            'digest' => hash('sha256', $row['model']),
            'details' => ['format' => 'gguf', 'family' => (string) $row['vendor'], 'parameter_size' => '', 'quantization_level' => '']
        ], $rows)];
    }

    public function json(int $status, array $data): array
    {
        return $status >= 400 ? ['error' => (string) ($data['error']['message'] ?? 'Unknown error')] : parent::json($status, $data);
    }

    protected function delta(array $delta): string
    {
        $text = self::text($delta['content'] ?? '');

        return $text === '' ? '' : self::line($this->head(['role' => 'assistant', 'content' => $text]) + ['done' => false]) . "\n";
    }

    protected function last(): string
    {
        ksort($this->calls);

        return self::line($this->done('', array_values($this->calls), (string) $this->finish, $this->usage)) . "\n";
    }

    protected function failure(string $message): string
    {
        return self::line(['error' => $message]) . "\n";
    }

    protected function reply(array $data): array
    {
        $choice = (array) ($data['choices'][0] ?? []);
        $message = (array) ($choice['message'] ?? []);
        $calls = array_map(fn ($tc) => (array) ($tc['function'] ?? []), (array) ($message['tool_calls'] ?? []));

        return $this->done(self::text($message['content'] ?? ''), $calls, (string) ($choice['finish_reason'] ?? ''), (array) ($data['usage'] ?? []));
    }

    private function head(array $message): array
    {
        return ['model' => $this->model, 'created_at' => gmdate('Y-m-d\TH:i:s\Z'), 'message' => $message];
    }

    private function done(string $text, array $calls, string $finish, array $usage): array
    {
        $message = ['role' => 'assistant', 'content' => $text];
        foreach ($calls as $c) {
            $message['tool_calls'][] = ['function' => ['name' => (string) ($c['name'] ?? ''), 'arguments' => self::arguments($c['arguments'] ?? '')]];
        }

        return $this->head($message) + [
            'done' => true,
            'done_reason' => $finish === 'length' ? 'length' : 'stop',
            'prompt_eval_count' => (int) ($usage['prompt_tokens'] ?? 0),
            'eval_count' => (int) ($usage['completion_tokens'] ?? 0)
        ];
    }

    private static function mime(string $base64): string
    {
        return match (true) {
            str_starts_with($base64, '/9j/') => 'image/jpeg',
            str_starts_with($base64, 'R0lGOD') => 'image/gif',
            str_starts_with($base64, 'UklGR') => 'image/webp',
            default => 'image/png'
        };
    }
}
