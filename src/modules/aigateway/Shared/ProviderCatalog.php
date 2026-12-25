<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Tra cứu danh mục nhà cung cấp và giá tham khảo
 */
class ProviderCatalog
{
    public static function get(string $id): ?array
    {
        return ProviderData::ALL[$id] ?? null;
    }

    /**
     * Danh sách rút gọn cho biểu mẫu quản trị, xếp theo tên
     */
    public static function forForm(): array
    {
        $out = [];
        foreach (ProviderData::ALL as $id => $p) {
            $lines = [];
            foreach ($p['models'] as $name => $m) {
                $lines[] = $name . (empty($m[1]) ? '' : '=' . $m[1]);
            }
            foreach (empty($p['no_key']) ? $p['media'] ?? [] : [] as $kind) {
                array_push($lines, ...array_map('strval', array_keys($kind['models'])));
            }
            $out[$id] = [
                'name' => $p['name'],
                'color' => $p['color'] ?? '#6c757d',
                'text' => $p['text'] ?? '',
                'note' => $p['note'] ?? '',
                'website' => $p['website'] ?? '',
                'key_url' => $p['key_url'] ?? '',
                'free' => !empty($p['free']),
                'format' => $p['default'],
                'base' => $p['bases'][$p['default']],
                'models' => implode("\n", $lines ?: ['*'])
            ];
        }
        uasort($out, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * Chọn địa chỉ của nhà cung cấp trùng định dạng với client để khỏi phải chuyển đổi.
     * Trả null khi nhà cung cấp không phục vụ được model này cho client.
     *
     * @param string $clientFormat openai|anthropic|responses|embedding
     */
    public static function adapt(array $up, string $clientFormat): ?array
    {
        $p = self::get((string) ($up['catalog'] ?? ''));
        if ($clientFormat === 'embedding') {
            return self::adaptEmbedding($up, $p);
        }
        if ($p === null) {
            if ($clientFormat === 'responses' and $up['provider'] === 'openai') {
                $up['api_format'] = 'responses';
            }

            return $up;
        }
        if (!empty($p['media_only'])) {
            return null;
        }
        $base = rtrim((string) $up['base_url'], '/');
        if ($base !== '' and !in_array($base, $p['bases'], true)) {
            // Quản trị viên đã đổi địa chỉ: chỉ biết định dạng đã lưu
            if ($clientFormat === 'responses' and $up['api_format'] === 'openai' and isset($p['bases']['responses'])) {
                $up['api_format'] = 'responses';
            }

            return $up;
        }
        $formats = array_keys($p['bases']);
        foreach ($p['models'] as $name => $m) {
            if (!empty($m[2]) and ((string) $name === $up['upstream_model'] or ($m[1] ?? '') === $up['upstream_model'])) {
                $formats = array_values(array_intersect($formats, $m[2]));
                break;
            }
        }
        if (in_array($clientFormat, $formats, true)) {
            $format = $clientFormat;
        } else {
            $format = in_array($p['default'], $formats, true) ? $p['default'] : reset($formats);
        }
        $up['base_url'] = $p['bases'][$format];
        $up['api_format'] = $format;

        return $up;
    }

    /**
     * Địa chỉ tạo embeddings của upstream, null khi không có
     */
    private static function adaptEmbedding(array $up, ?array $p): ?array
    {
        $up['media_headers'] = [];
        if ($p === null) {
            $up['media_url'] = '';

            return $up['api_format'] === 'openai' ? $up : null;
        }
        $media = $p['media']['embedding'] ?? null;
        $base = rtrim((string) $up['base_url'], '/');
        if ($media === null) {
            return null;
        }
        $up['media_url'] = ($base === '' or in_array($base, $p['bases'], true)) ? $media['url'] : '';
        $up['media_headers'] = $media['headers'] ?? [];
        $up['needs_input_type'] = !empty($media['models'][$up['upstream_model']][1]);

        return $up;
    }

    /**
     * Giá tham khảo [đầu vào, đầu ra, ghi cache, đọc cache], USD cho 1 triệu token
     */
    public static function price(string $provider, string $model): ?array
    {
        $price = PriceData::PROVIDER[$provider][$model] ?? null;
        if ($price !== null) {
            return $price;
        }
        if (str_starts_with(strtolower($model), 'cline-free/')) {
            return [0, 0, 0, 0];
        }
        $slash = strrpos($model, '/');
        $base = $slash === false ? $model : substr($model, $slash + 1);
        $price = PriceData::MODEL[$base] ?? (PriceData::MODEL[$model] ?? null);
        if ($price !== null) {
            return $price;
        }
        foreach (PriceData::PATTERN as $pattern => $row) {
            if (ThinkingCaps::match((string) $pattern, $base) or ThinkingCaps::match((string) $pattern, $model)) {
                return $row;
            }
        }

        return null;
    }
}
