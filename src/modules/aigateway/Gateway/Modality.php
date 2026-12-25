<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Shared\ModelCaps;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Thay ảnh, âm thanh, tệp mà model không đọc được bằng một dòng chữ, để nhà cung cấp không từ chối cả request.
 * Chuyển từ 9Router v0.6.5 (open-sse/translator/concerns/modality.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class Modality
{
    private const CURRENT = [
        'vision' => '[image omitted: model has no vision support]',
        'audioInput' => '[audio omitted: model has no audio support]',
        'pdf' => '[file omitted: model has no document support]'
    ];

    private const EARLIER = [
        'vision' => '[Previous image omitted from context.]',
        'audioInput' => '[Previous audio omitted from context.]',
        'pdf' => '[Previous file omitted from context.]'
    ];

    private const BLOCKS = [
        'openai' => ['image_url' => 'vision', 'image' => 'vision', 'input_audio' => 'audioInput', 'audio_url' => 'audioInput', 'file' => 'pdf'],
        'anthropic' => ['image' => 'vision', 'document' => 'pdf'],
        'responses' => ['input_image' => 'vision', 'input_file' => 'pdf']
    ];

    /**
     * @param string $format openai|anthropic|responses, định dạng của client
     * @return array|null [request, JSON gốc] đã sửa, null khi không phải sửa gì
     */
    public static function strip(string $raw, string $format, string $model): ?array
    {
        // Model lạ có thể đọc được ảnh, để nhà cung cấp tự trả lời
        if (!ModelCaps::known($model)) {
            return null;
        }
        $lacks = array_diff(array_unique(array_values(self::BLOCKS[$format])), ModelCaps::of($model));
        $body = empty($lacks) ? null : json_decode($raw);
        $items = is_object($body) ? ($body->{$format === 'responses' ? 'input' : 'messages'} ?? null) : null;
        if (!is_array($items)) {
            return null;
        }
        $changed = false;
        foreach ($items as $i => $m) {
            if (!is_object($m) or !is_array($m->content ?? null)) {
                continue;
            }
            $removed = [];
            $blocks = [];
            foreach ($m->content as $b) {
                $cap = self::BLOCKS[$format][is_object($b) && is_string($b->type ?? null) ? $b->type : ''] ?? null;
                if ($cap !== null and in_array($cap, $lacks, true)) {
                    $removed[$cap] = true;
                } else {
                    $blocks[] = $b;
                }
            }
            foreach (array_keys($removed) as $cap) {
                $text = $i === count($items) - 1 ? self::CURRENT[$cap] : self::EARLIER[$cap];
                $blocks[] = (object) ['type' => $format === 'responses' ? 'input_text' : 'text', 'text' => $text];
            }
            if (!empty($removed)) {
                $m->content = $blocks;
                $changed = true;
            }
        }
        if (!$changed) {
            return null;
        }
        $raw = (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return [json_decode($raw, true), $raw];
    }
}
