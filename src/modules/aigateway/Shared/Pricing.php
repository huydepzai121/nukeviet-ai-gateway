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
     */
    public static function find($db, string $table, string $model): ?array
    {
        $all = self::all($db, $table);
        if (isset($all[$model])) {
            return $all[$model];
        }
        $best = null;
        $bestLen = 0;
        foreach ($all as $name => $row) {
            $len = strlen((string) $name);
            if ($len > $bestLen and str_starts_with($model, (string) $name)) {
                $best = $row;
                $bestLen = $len;
            }
        }

        return $best;
    }

    /**
     * Chi phí USD của một request
     *
     * @param array $price Dòng trong bảng _models
     * @param array $usage input, output, cache_write, cache_read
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
        ) / 1000000;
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
