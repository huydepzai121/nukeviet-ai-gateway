<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Shared\ThinkingCaps;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Model dự phòng cho request có ảnh, PDF, âm thanh, video mà model khách chọn không đọc được.
 * Chuyển từ 9Router v0.6.5 (open-sse/services/capacityAdapter.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class CapacityAdapter
{
    public const CAPS = ['vision', 'pdf', 'audioInput', 'videoInput'];

    /** Số tin nhắn đầu hội thoại được giữ khi phải bỏ bớt phần giữa */
    private const HEAD_KEEP = 6;
    private const CHARS_PER_TOKEN = 4;

    /**
     * Cấu hình của từng loại dữ liệu
     *
     * @return array [vision => [enabled, round_robin, models], ...]
     */
    public static function pools(string $json): array
    {
        $saved = json_decode($json, true);
        $out = [];
        foreach (self::CAPS as $cap) {
            $row = is_array($saved[$cap] ?? null) ? $saved[$cap] : [];
            $out[$cap] = [
                'enabled' => !empty($row['enabled']),
                'round_robin' => !empty($row['round_robin']),
                'models' => array_values(array_filter((array) ($row['models'] ?? []), fn ($m) => is_string($m) && $m !== ''))
            ];
        }

        return $out;
    }

    /**
     * Model của mọi loại đang bật, theo thứ tự, không lặp
     *
     * @return string[]
     */
    public static function models(array $pools): array
    {
        $on = array_filter($pools, fn ($p) => $p['enabled']);

        return array_values(array_unique(array_merge([], ...array_values(array_column($on, 'models')))));
    }

    /**
     * Có xoay vòng giữa các model dự phòng không, theo loại dữ liệu đầu tiên đang bật mà request cần
     *
     * @param string[] $required
     */
    public static function rotates(array $pools, array $required): bool
    {
        foreach ($required as $cap) {
            if (!empty($pools[$cap]['enabled']) and !empty($pools[$cap]['models'])) {
                return $pools[$cap]['round_robin'];
            }
        }

        return false;
    }

    /**
     * Bỏ phần giữa hội thoại khi dài quá ngữ cảnh của model dự phòng
     *
     * @return array [request, JSON gốc]
     */
    public static function trim(array $req, string $raw, string $model): array
    {
        $key = is_array($req['messages'] ?? null) ? 'messages' : (is_array($req['input'] ?? null) ? 'input' : '');
        if ($key === '' or !array_is_list($req[$key])) {
            return [$req, $raw];
        }
        $keep = self::keep($req, $req[$key], (int) ThinkingCaps::of('', $model)['ctx']);
        $obj = json_decode($raw);
        if ($keep === null or !is_object($obj) or !is_array($obj->{$key} ?? null)) {
            return [$req, $raw];
        }
        $req[$key] = array_map(fn ($i) => $req[$key][$i], $keep);
        $all = $obj->{$key};
        $obj->{$key} = array_map(fn ($i) => $all[$i], $keep);

        return [$req, (string) json_encode($obj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)];
    }

    /**
     * Vị trí các tin nhắn được giữ, null khi không cần bỏ gì
     *
     * @return int[]|null
     */
    private static function keep(array $req, array $items, int $context): ?array
    {
        $size = array_map([self::class, 'size'], $items);
        $system = array_keys(array_filter($items, fn ($m) => in_array($m['role'] ?? '', ['system', 'developer'], true)));
        $rest = array_values(array_diff(array_keys($items), $system));
        $budget = ($context ?: 200000) * 0.8 * self::CHARS_PER_TOKEN;
        $base = self::length($req['instructions'] ?? null) + self::length($req['system'] ?? null) + self::sum($size, $system);
        if (empty($rest) or $base + self::sum($size, $rest) <= $budget) {
            return null;
        }

        // Lượt hỏi cuối luôn được giữ, kèm lần gọi công cụ của các kết quả nằm trong đó
        $start = count($rest);
        while ($start > 0 and !self::isAssistant($items[$rest[$start - 1]])) {
            $start--;
        }
        $needed = [];
        $noId = false;
        for ($i = $start; $i < count($rest); $i++) {
            $m = $items[$rest[$i]];
            if (self::isResult($m)) {
                $ids = self::resultIds($m);
                $noId = $noId || empty($ids);
                $needed += array_flip($ids);
            }
        }
        if ($noId or !empty($needed)) {
            $satisfied = [];
            $called = false;
            $absorb = function (array $m) use (&$needed, &$satisfied, &$called) {
                $called = $called || self::isCall($m);
                foreach (self::callIds($m) as $id) {
                    $satisfied[$id] = true;
                    unset($needed[$id]);
                }
                foreach (self::resultIds($m) as $id) {
                    isset($satisfied[$id]) || $needed[$id] = true;
                }
            };
            while ($start > 0 and self::isAssistant($items[$rest[$start - 1]])) {
                $absorb($items[$rest[--$start]]);
            }
            while ($start > 0 and (!empty($needed) or ($noId and !$called))) {
                $absorb($items[$rest[--$start]]);
            }
            while ($start > 0 and ($items[$rest[$start - 1]]['type'] ?? '') === 'reasoning') {
                $start--;
            }
        }
        $tail = array_slice($rest, $start);
        $older = array_slice($rest, 0, $start);
        if (empty($older)) {
            return null;
        }

        // Gom lần gọi công cụ và kết quả thành một khối để không bị tách rời
        $units = [];
        for ($i = 0; $i < count($older);) {
            if (!self::isAssistant($items[$older[$i]])) {
                $units[] = [$older[$i++]];
                continue;
            }
            $unit = [];
            $called = false;
            while ($i < count($older) and self::isAssistant($items[$older[$i]])) {
                $called = $called || self::isCall($items[$older[$i]]);
                $unit[] = $older[$i++];
            }
            while ($called and $i < count($older) and self::isResult($items[$older[$i]])) {
                $unit[] = $older[$i++];
            }
            $units[] = $unit;
        }
        $head = [];
        $count = 0;
        foreach ($units as $unit) {
            if ($count >= self::HEAD_KEEP) {
                break;
            }
            $head[] = $unit;
            $count += count($unit);
        }
        $total = $base + self::sum($size, $tail) + array_sum(array_map(fn ($u) => self::sum($size, $u), $head));
        while ($total > $budget and !empty($head)) {
            $total -= self::sum($size, array_pop($head));
        }
        $head = array_merge([], ...$head);

        return count($head) === count($older) ? null : array_merge($system, $head, $tail);
    }

    private static function sum(array $size, array $keys): int
    {
        return (int) array_sum(array_intersect_key($size, array_flip($keys)));
    }

    private static function length($v): int
    {
        if (is_string($v)) {
            return mb_strlen($v);
        }
        if (!is_array($v)) {
            return 0;
        }

        return array_is_list($v) && $v !== [] ? self::blocks($v) : mb_strlen((string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function blocks($content): int
    {
        if (is_string($content)) {
            return mb_strlen($content);
        }
        $sum = 0;
        foreach (is_array($content) ? $content : [] as $b) {
            if (!is_array($b)) {
                continue;
            }
            $sum += match (true) {
                is_string($b['text'] ?? null) => mb_strlen($b['text']),
                ($b['type'] ?? '') === 'tool_use' => mb_strlen((string) ($b['name'] ?? '')) + self::length($b['input'] ?? null),
                ($b['type'] ?? '') === 'tool_result' => self::length($b['content'] ?? null),
                default => 50
            };
        }

        return $sum;
    }

    private static function size($m): int
    {
        if (!is_array($m)) {
            return 0;
        }
        $len = self::blocks($m['content'] ?? null);
        foreach ((array) ($m['tool_calls'] ?? []) as $tc) {
            $len += mb_strlen((string) ($tc['function']['name'] ?? '')) + self::length($tc['function']['arguments'] ?? null);
        }

        return $len + match ($m['type'] ?? '') {
            'function_call', 'custom_tool_call' => mb_strlen((string) ($m['name'] ?? '')) + self::length($m['arguments'] ?? ($m['input'] ?? null)),
            'function_call_output', 'custom_tool_call_output' => self::length($m['output'] ?? null),
            'reasoning' => self::blocks($m['summary'] ?? null),
            default => 0
        };
    }

    private static function isAssistant($m): bool
    {
        return in_array($m['role'] ?? '', ['assistant', 'model'], true) || in_array($m['type'] ?? '', ['function_call', 'custom_tool_call', 'reasoning'], true);
    }

    private static function isCall($m): bool
    {
        return in_array($m['type'] ?? '', ['function_call', 'custom_tool_call'], true) || (($m['role'] ?? '') === 'assistant' && (!empty($m['tool_calls']) || !empty(self::ofType($m, 'tool_use'))));
    }

    private static function isResult($m): bool
    {
        return in_array($m['role'] ?? '', ['tool', 'function'], true) || in_array($m['type'] ?? '', ['function_call_output', 'custom_tool_call_output'], true) || (($m['role'] ?? '') === 'user' && !empty(self::ofType($m, 'tool_result')));
    }

    private static function ofType($m, string $type): array
    {
        return is_array($m['content'] ?? null) ? array_values(array_filter($m['content'], fn ($b) => is_array($b) && ($b['type'] ?? '') === $type)) : [];
    }

    private static function callIds($m): array
    {
        $ids = ($m['role'] ?? '') === 'assistant' ? array_merge(array_column((array) ($m['tool_calls'] ?? []), 'id'), array_column(self::ofType($m, 'tool_use'), 'id')) : [];
        in_array($m['type'] ?? '', ['function_call', 'custom_tool_call'], true) && $ids[] = $m['call_id'] ?? '';

        return array_values(array_filter($ids, fn ($id) => is_string($id) && $id !== ''));
    }

    private static function resultIds($m): array
    {
        $ids = ($m['role'] ?? '') === 'user' ? array_column(self::ofType($m, 'tool_result'), 'tool_use_id') : [];
        ($m['role'] ?? '') === 'tool' && $ids[] = $m['tool_call_id'] ?? '';
        in_array($m['type'] ?? '', ['function_call_output', 'custom_tool_call_output'], true) && $ids[] = $m['call_id'] ?? '';

        return array_values(array_filter($ids, fn ($id) => is_string($id) && $id !== ''));
    }
}
