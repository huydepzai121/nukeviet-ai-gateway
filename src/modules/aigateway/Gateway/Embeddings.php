<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Gateway\Convert\Usage;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Request và câu trả lời của /v1/embeddings.
 * Chuyển từ 9Router v0.6.5 (open-sse/handlers/embeddingsCore.js, embeddingProviders)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class Embeddings
{
    /**
     * @return array url, headers, body
     */
    public static function request(array $up, string $base, array $headers, array $req): array
    {
        $dimensions = is_numeric($req['dimensions'] ?? null) && $req['dimensions'] > 0 ? $req['dimensions'] + 0 : null;
        $model = (string) $up['upstream_model'];
        if ($up['provider'] === 'gemini') {
            return self::gemini($base, $headers, $model, $req['input'], $dimensions);
        }
        $body = ['model' => $model, 'input' => $req['input'], 'encoding_format' => ($req['encoding_format'] ?? '') ?: 'float'];
        $dimensions !== null && $body['dimensions'] = $dimensions;
        if (!empty($up['needs_input_type'])) {
            // NVIDIA từ chối model bất đối xứng khi thiếu input_type
            $type = is_string($req['input_type'] ?? null) ? strtolower(trim($req['input_type'])) : '';
            $body['input_type'] = in_array($type, ['query', 'passage'], true) ? $type : 'query';
        }

        return [
            'url' => $up['media_url'] !== '' ? $up['media_url'] : preg_replace('#/embeddings$#', '', $base) . '/embeddings',
            'headers' => $headers + $up['media_headers'],
            // Không qua Json::encode: khóa input rỗng ở đó bị đổi thành object
            'body' => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
        ];
    }

    /**
     * API gốc của Gemini: embedContent cho một chuỗi, batchEmbedContents cho mảng
     */
    private static function gemini(string $base, array $headers, string $model, $input, $dimensions): array
    {
        $path = str_starts_with($model, 'models/') ? $model : 'models/' . $model;
        $item = fn ($text) => ['model' => $path, 'content' => ['parts' => [['text' => is_string($text) ? $text : Json::encode($text)]]]]
            + ($dimensions === null ? [] : ['outputDimensionality' => $dimensions]);
        if (isset($headers['Authorization'])) {
            $headers['x-goog-api-key'] = substr($headers['Authorization'], 7);
            unset($headers['Authorization']);
        }

        return [
            'url' => preg_replace('#/openai$#', '', $base) . '/' . $path . (is_array($input) ? ':batchEmbedContents' : ':embedContent'),
            'headers' => $headers,
            'body' => Json::encode(is_array($input) ? ['requests' => array_map($item, array_values($input))] : $item($input))
        ];
    }

    /**
     * @return array|null outcome, null khi không đọc được câu trả lời
     */
    public static function reply(string $raw, array $up, $input): ?array
    {
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return null;
        }
        if ($up['provider'] === 'gemini' and !isset($json['data'])) {
            $list = $json['embeddings'] ?? (isset($json['embedding']['values']) ? [$json['embedding']] : []);
            $json = [
                'object' => 'list',
                'data' => array_map(fn ($e, $i) => ['object' => 'embedding', 'index' => $i, 'embedding' => $e['values'] ?? []], $list, array_keys($list)),
                'model' => $up['upstream_model'],
                'usage' => ['prompt_tokens' => 0, 'total_tokens' => 0]
            ];
            $raw = json_encode($json, JSON_UNESCAPED_SLASHES);
        }
        $usage = new Usage();
        $tokens = $json['usage']['prompt_tokens'] ?? ($json['usage']['input_tokens'] ?? ($json['usage']['total_tokens'] ?? 0));
        $usage->input = (int) $tokens > 0 ? (int) $tokens : self::estimate($input);

        return ['ok' => true, 'status' => 200, 'body' => $raw, 'usage' => $usage->toArray()];
    }

    /**
     * Nhà cung cấp không báo số token thì ước lượng để tính tiền
     */
    private static function estimate($input): int
    {
        if (is_string($input)) {
            return max(1, (int) ceil(mb_strlen($input) / 3.5));
        }

        return is_array($input) ? array_sum(array_map([self::class, 'estimate'], $input)) : 1;
    }
}
