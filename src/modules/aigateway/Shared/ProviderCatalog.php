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
    /** Loại endpoint ngoài chat và embeddings */
    public const MEDIA = ['image', 'tts', 'stt', 'video', 'search', 'fetch'];

    /** Loại model trong bảng giá, tìm kiếm và đọc trang web dùng chung loại web */
    public const KINDS = ['image', 'tts', 'stt', 'video', 'web'];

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
            // Ollama Local dùng * nên không cần liệt kê
            foreach ($id === 'ollama-local' ? [] : $p['media'] ?? [] as $kind) {
                array_push($lines, ...array_map('strval', array_keys($kind['models'])));
            }
            $lines = array_values(array_unique($lines));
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
     * @param string $clientFormat openai|anthropic|responses|embedding|image|tts|stt|video|search|fetch
     */
    public static function adapt(array $up, string $clientFormat): ?array
    {
        $p = self::get((string) ($up['catalog'] ?? ''));
        if ($clientFormat === 'embedding') {
            return self::adaptEmbedding($up, $p);
        }
        if (in_array($clientFormat, self::MEDIA, true)) {
            return self::adaptMedia($up, $p, $clientFormat);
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
     * Địa chỉ và cách gọi endpoint ảnh, giọng nói, video, tìm kiếm của upstream, null khi không có
     */
    private static function adaptMedia(array $up, ?array $p, string $kind): ?array
    {
        $id = $p === null ? (string) $up['provider'] : (string) $up['catalog'];
        $media = ($p === null ? ProviderData::NATIVE[$id] ?? [] : $p['media'] ?? [])[$kind] ?? null;
        $base = rtrim((string) $up['base_url'], '/');
        $path = ['image' => '/images/generations', 'tts' => '/audio/speech', 'stt' => '/audio/transcriptions', 'video' => '/videos'][$kind] ?? null;
        if ($p === null and $id === 'openai_compat') {
            if ($path === null) {
                return null;
            }
            $id = '';
            $media = ['url' => $base . $path, 'models' => []];
        } elseif ($media === null) {
            return null;
        } elseif ($p === null) {
            $default = $id === 'openai' ? 'https://api.openai.com/v1' : 'https://generativelanguage.googleapis.com/v1beta';
            $base = $id === 'gemini' ? preg_replace('#/openai$#', '', $base) : $base;
        } else {
            $default = (string) preg_replace('/\?.*$/', '', $p['bases'][$p['default']]);
        }
        // Tìm kiếm và đọc trang: tên model là tên nhà cung cấp, dòng * không được nhận thay nhà cung cấp khác
        if ($path === null and !isset($media['models'][$up['client_model']]) and !isset($media['models'][$up['upstream_model']])) {
            return null;
        }
        $base = (string) preg_replace('/\?.*$/', '', $base);
        if ($id !== '' and $base !== '' and $base !== $default and str_starts_with($media['url'], $default)) {
            // Quản trị viên dùng địa chỉ riêng: giữ phần đường dẫn phía sau
            $media['url'] = $base . substr($media['url'], strlen($default));
        }
        $up['media_id'] = $media['id'] ?? $id;
        $up['media_url'] = $media['url'];
        $up['media'] = $media;

        return $up;
    }

    /**
     * Loại, tên hiển thị và giá mỗi lần gọi của một model ngoài chat trong danh mục, null khi là model chat hoặc embeddings
     *
     * @return array|null [loại, tên, giá USD mỗi đơn vị]
     */
    public static function mediaModel(string $catalog, string $provider, string $model): ?array
    {
        $p = self::get($catalog);
        if (isset($p['models'][$model])) {
            return null;
        }
        $found = null;
        foreach (($p === null ? ProviderData::NATIVE[$provider] ?? [] : $p['media'] ?? []) as $kind => $media) {
            // Gemini nhận âm thanh ngay trong model chat, bán theo token như thường
            if ($kind !== 'embedding' and !($p === null and $kind === 'stt' and $provider === 'gemini') and isset($media['models'][$model])) {
                $found ??= [in_array($kind, ['search', 'fetch'], true) ? 'web' : $kind, $media['models'][$model][0], 0];
                $found[2] = max($found[2], (float) ($media['cost'] ?? 0));
            }
        }

        return $found;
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
