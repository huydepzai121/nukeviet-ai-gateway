<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Console;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Chuỗi ngẫu nhiên và băm
 */
final class Text
{
    private const ALNUM = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    public static function random(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; ++$i) {
            $out .= self::ALNUM[random_int(0, 61)];
        }

        return $out;
    }

    public static function digits(int $length = 6): string
    {
        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    public static function digest(string $secret): string
    {
        return hash('sha256', $secret);
    }
}
