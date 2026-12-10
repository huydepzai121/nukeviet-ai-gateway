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
 * Định dạng tiền, token
 */
class Money
{
    public static function format(float $amount, string $currency = 'VND'): string
    {
        if ($currency === 'VND') {
            return number_format($amount, abs($amount) < 100 && $amount != 0.0 ? 2 : 0, ',', '.') . ' ₫';
        }
        if ($currency === 'USD') {
            return '$' . number_format($amount, abs($amount) < 1 && $amount != 0.0 ? 4 : 2, '.', ',');
        }

        return number_format($amount, 2, ',', '.') . ' ' . $currency;
    }

    /**
     * Số tiền rút gọn cho nhãn biểu đồ (250K, 1,2M)
     */
    public static function short(float $amount, string $currency = 'VND'): string
    {
        if ($currency === 'USD') {
            return '$' . ($amount >= 1000 ? round($amount / 1000, 1) . 'K' : rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.'));
        }
        if ($amount >= 1000000) {
            return str_replace('.', ',', (string) round($amount / 1000000, 1)) . 'M';
        }
        if ($amount >= 1000) {
            return str_replace('.', ',', (string) round($amount / 1000, 1)) . 'K';
        }

        return (string) round($amount, 2);
    }

    public static function tokens(int|float $n): string
    {
        $n = (float) $n;
        if ($n >= 1000000000) {
            return round($n / 1000000000, 2) . 'B';
        }
        if ($n >= 1000000) {
            return round($n / 1000000, 2) . 'M';
        }
        if ($n >= 1000) {
            return round($n / 1000, 1) . 'K';
        }

        return (string) (int) $n;
    }
}
