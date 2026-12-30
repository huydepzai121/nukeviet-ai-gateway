<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Relay;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\ProviderCatalog;

/**
 * Kênh khai báo theo danh mục nhà cung cấp hoặc theo loại của phần Gateway, và cách lưu nó vào bảng kênh
 */
final class Declared
{
    /** Mã loại kênh của New API ứng với nhà cung cấp trong danh mục, còn lại là loại tự khai báo (8) */
    private const TYPES = [
        'openrouter' => 20, 'deepseek' => 43, 'siliconflow' => 40, 'mistral' => 42, 'xai' => 48, 'perplexity' => 27, 'perplexity-agent' => 27, 'glm' => 26, 'glm-cn' => 26,
        'minimax' => 35, 'minimax-cn' => 35, 'volcengine-ark' => 45, 'byteplus' => 45, 'cohere' => 34, 'cloudflare-ai' => 39, 'jina-ai' => 38, 'jina-reader' => 38, 'azure' => 3,
        'vertex' => 41, 'vertex-partner' => 41, 'ollama' => 4, 'ollama-local' => 4, 'alicode' => 17, 'alicode-intl' => 17, 'alims-intl' => 17, 'alitp-intl' => 17, 'qwencloud' => 17,
        'baidu' => 46, 'tencent' => 23
    ];

    public static function type(string $catalog, string $provider, string $format): int
    {
        if ($catalog !== '') {
            return self::TYPES[$catalog] ?? 8;
        }

        return match (true) {
            $provider === 'bedrock' => 33,
            $format === 'anthropic' => 14,
            $provider === 'gemini' => 24,
            default => 1
        };
    }

    /**
     * Tách phần phiên bản API ở cuối địa chỉ, vì console lưu địa chỉ không có phần này
     *
     * @return string[] địa chỉ, phần cuối
     */
    public static function address(string $url, string $catalog, string $provider): array
    {
        $url = rtrim($url, '/');
        if ($catalog === '' and $provider !== 'bedrock') {
            $tail = $provider === 'gemini' ? '/v1beta/openai' : '/v1';
            if (str_ends_with($url, $tail)) {
                return [substr($url, 0, -strlen($tail)), $tail];
            }
        }

        return [$url, ''];
    }

    /**
     * Danh sách model viết mỗi dòng một tên hoặc tên-khách=tên-gửi-đi
     *
     * @return array{0: string[], 1: array<string, string>} các tên khách gọi, bảng đổi tên
     */
    public static function models(string $text): array
    {
        $names = $table = [];
        foreach (preg_split('/[\r\n,]+/', $text) as $line) {
            [$name, $to] = array_map('trim', explode('=', $line, 2)) + [1 => ''];
            if ($name === '') {
                continue;
            }
            $names[$name] = $name;
            $to !== '' && $table[$name] = $to;
        }

        return [array_values($names), $table];
    }

    /**
     * Viết lại danh sách model của kênh cho ô nhập
     */
    public static function text(Channel $c): string
    {
        $table = json_decode((string) $c->mapping, true) ?: [];

        return implode("\n", array_map(fn ($name) => isset($table[$name]) && is_string($table[$name]) ? $name . '=' . $table[$name] : $name, Channel::csv($c->models)));
    }

    /**
     * Thêm giá tham khảo cho các model chưa có giá, và ghi chúng vào danh mục model
     *
     * @return int[] số model có giá mới, số model vẫn chưa có giá
     */
    public static function price(Core $core, string $models, string $catalog, string $provider): array
    {
        $sql = $core->sql;
        $entry = ProviderCatalog::get($catalog);
        [$names, $table] = self::models($models);
        $added = $none = 0;
        foreach ($names as $name) {
            if (strlen($name) > 150 or !preg_match('/^[A-Za-z0-9._:\/@-]+$/', $name) or isset($core->prices->own()[$name])) {
                continue;
            }
            $to = $table[$name] ?? $name;
            $from = $catalog ?: $provider;
            [$kind, $title, $unit] = ProviderCatalog::mediaModel($catalog, $provider, $to) ?? ProviderCatalog::mediaModel($catalog, $provider, $name) ?? ['', $entry['models'][$name][0] ?? $name, 0];
            // Giá tham khảo tính theo token còn giọng nói bán theo ký tự, không dùng chung được
            $price = $kind === 'tts' ? null : (ProviderCatalog::price($from, $to) ?? ProviderCatalog::price($from, $name));
            [$in, $out, $write, $read] = $price ?? [0, 0, 0, 0];
            // Giá 0 đồng nghĩa với bán miễn phí, để quản trị viên tự quyết định
            if ($unit > 0 or $in + $out > 0) {
                $base = $in > 0 ? $in : 0.0001;
                $sql->exec('INSERT INTO ' . $core->table . '_model_prices (model_name, per_call, input, completion, cache, cache_write, kind, unit_price, by_prefix) VALUES (?, -1, ?, ?, ?, ?, ?, ?, ?)', [$name, $base / 2, $out / $base, $read / $base, $write / $base, $kind, $unit, $kind === 'web' ? 0 : 1]);
                ++$added;
            } elseif ($kind !== '' or $core->prices->find($name) === null) {
                ++$none;
            }
            if ($sql->val('SELECT id FROM ' . $core->table . '_catalogue WHERE model_name=?', [$name])) {
                continue;
            }
            $vendor = self::vendor($to);
            $vid = $vendor === '' ? 0 : (int) $sql->val('SELECT id FROM ' . $core->table . '_vendors WHERE name=?', [$vendor]);
            if ($vendor !== '' and !$vid) {
                $vid = $sql->insert($core->table . '_vendors', ['name' => $vendor, 'description' => '', 'created_time' => NV_CURRENTTIME, 'updated_time' => NV_CURRENTTIME]);
            }
            $sql->insert($core->table . '_catalogue', ['model_name' => $name, 'description' => mb_substr((string) $title, 0, 190), 'vendor_id' => $vid, 'endpoints' => '', 'created_time' => NV_CURRENTTIME, 'updated_time' => NV_CURRENTTIME]);
        }
        $core->prices->forget();

        return [$added, $none];
    }

    /**
     * Hãng làm ra model, suy từ tên. Khách nhìn thấy giá trị này nên không ghi nhà cung cấp trung gian
     */
    private static function vendor(string $model): string
    {
        $name = strtolower(substr((string) strrchr('/' . $model, '/'), 1));
        foreach (['claude' => 'anthropic', 'gpt' => 'openai', 'o1' => 'openai', 'o3' => 'openai', 'o4' => 'openai', 'gemini' => 'google', 'gemma' => 'google', 'deepseek' => 'deepseek', 'qwen' => 'qwen', 'glm' => 'zai', 'kimi' => 'moonshot', 'minimax' => 'minimax', 'llama' => 'meta', 'mistral' => 'mistral', 'grok' => 'xai', 'mimo' => 'xiaomi'] as $prefix => $vendor) {
            if (str_starts_with($name, $prefix)) {
                return $vendor;
            }
        }

        return '';
    }
}
