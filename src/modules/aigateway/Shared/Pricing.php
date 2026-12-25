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
 * Bảng giá model và tính chi phí
 */
class Pricing
{
    private static ?array $models = null;

    /**
     * Danh sách model đang bật
     */
    public static function all($db, string $table, bool $reload = false): array
    {
        if (self::$models === null or $reload) {
            self::$models = [];
            $result = $db->query('SELECT * FROM ' . $table . '_models WHERE status=1 ORDER BY weight ASC, model ASC');
            while ($row = $result->fetch()) {
                self::$models[$row['model']] = $row;
            }
        }

        return self::$models;
    }

    /**
     * Tìm model theo tên đúng hoặc theo tiền tố dài nhất
     * (claude-sonnet-4-5 khớp claude-sonnet-4-5-20250929)
     *
     * @param string|null $kind Rỗng là chat và embeddings, image|tts|stt|video|web là endpoint ngoài chat, null là loại nào cũng được
     */
    public static function find($db, string $table, string $model, ?string $kind = ''): ?array
    {
        $all = self::all($db, $table);
        if (isset($all[$model])) {
            return self::usable($all[$model], $kind) ? $all[$model] : null;
        }
        $best = null;
        $bestLen = 0;
        foreach ($all as $name => $row) {
            // Tên nhà cung cấp tìm kiếm (gemini, openai) không được khớp thay cho model chat
            if ($row['kind'] === 'web' or !self::usable($row, $kind)) {
                continue;
            }
            $len = strlen((string) $name);
            if ($len > $bestLen and str_starts_with($model, (string) $name)) {
                $best = $row;
                $bestLen = $len;
            }
        }

        return $best;
    }

    /**
     * Model có bán được qua loại endpoint này không. Mỗi loại tính tiền một kiểu nên gọi nhầm endpoint
     * có thể thành miễn phí. Model chat dùng cho ảnh, giọng nói phải có giá token hoặc giá mỗi đơn vị.
     */
    private static function usable(array $row, ?string $kind): bool
    {
        if ($kind === null or $row['kind'] === $kind) {
            return true;
        }
        if ($kind === '' or $row['kind'] !== '') {
            return false;
        }

        return $row['price_unit'] > 0 or (in_array($kind, ['image', 'tts', 'stt'], true) and $row['price_input'] + $row['price_output'] > 0);
    }

    /**
     * Chi phí USD của một request
     *
     * @param array $price Dòng trong bảng _models
     * @param array $usage input, output, cache_write, cache_read, units (số ảnh, phút, giây hoặc lượt gọi)
     */
    public static function costUsd(?array $price, array $usage): float
    {
        if (empty($price)) {
            return 0.0;
        }

        return (
            ($usage['input'] ?? 0) * (float) $price['price_input'] +
            ($usage['output'] ?? 0) * (float) $price['price_output'] +
            ($usage['cache_write'] ?? 0) * (float) $price['price_cache_write'] +
            ($usage['cache_read'] ?? 0) * (float) $price['price_cache_read']
        ) / 1000000 + ($usage['units'] ?? 0) * (float) $price['price_unit'];
    }

    /**
     * Quy đổi USD sang tiền tính phí của site (có hệ số giá bán)
     */
    public static function toCharge(float $usd, array $config): float
    {
        $rate = $config['currency'] === 'USD' ? 1.0 : (float) $config['usd_rate'];
        $markup = (float) $config['price_markup'];
        if ($markup <= 0) {
            $markup = 1.0;
        }

        return round($usd * $rate * $markup, 4);
    }

    /**
     * Giá bán cho 1 triệu token theo tiền của site
     */
    public static function displayPrice(float $usdPerM, array $config): float
    {
        return self::toCharge($usdPerM, $config);
    }
}
