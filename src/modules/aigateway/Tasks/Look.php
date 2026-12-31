<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Tasks;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Đọc giá trị do plugin hoặc nhà cung cấp viết ra: thiếu hoặc sai kiểu thì coi như không có
 */
final class Look
{
    public static function at(mixed $from, string $name): mixed
    {
        return $from instanceof \stdClass ? ($from->{$name} ?? null) : null;
    }

    public static function text(mixed $from, string $name): string
    {
        $v = self::at($from, $name);

        return is_string($v) ? $v : '';
    }

    public static function number(mixed $from, string $name): float
    {
        $v = self::at($from, $name);

        return is_int($v) || is_float($v) ? (float) $v : 0.0;
    }

    /**
     * Chữ của một giá trị có thể là số
     */
    public static function loose(mixed $from, string $name): string
    {
        $v = self::at($from, $name);

        return is_string($v) || is_int($v) || is_float($v) ? (string) $v : '';
    }

    public static function items(mixed $from, string $name): array
    {
        $v = self::at($from, $name);

        return is_array($v) ? $v : [];
    }

    /**
     * @return string[]
     */
    public static function texts(mixed $from, string $name): array
    {
        return array_values(array_filter(self::items($from, $name), 'is_string'));
    }

    public static function object(mixed $from, string $name): ?\stdClass
    {
        $v = self::at($from, $name);

        return $v instanceof \stdClass ? $v : null;
    }

    /**
     * JSON đã lưu trong cơ sở dữ liệu, chuỗi rỗng là null
     */
    public static function kept(string $json): mixed
    {
        return $json === '' ? null : json_decode($json);
    }
}
