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

/**
 * Đọc trường của một đối tượng JSON đã giải mã thành stdClass, sai kiểu thì báo lỗi thân yêu cầu
 *
 * Dùng stdClass thay cho mảng để {} và [] không lẫn vào nhau khi viết lại
 */
final class Field
{
    /**
     * @throws BadBody
     */
    public static function decode(string $json): mixed
    {
        $value = json_decode($json, false, 512);
        if ($value === null and strtolower(trim($json)) !== 'null') {
            throw new BadBody('JSON');
        }

        return $value;
    }

    public static function object(string $json): \stdClass
    {
        $value = self::decode($json);
        if (!($value instanceof \stdClass)) {
            throw new BadBody('JSON');
        }

        return $value;
    }

    public static function encode($value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function has(mixed $from, string $name): bool
    {
        return $from instanceof \stdClass and property_exists($from, $name);
    }

    public static function get(mixed $from, string $name): mixed
    {
        return $from instanceof \stdClass ? ($from->{$name} ?? null) : null;
    }

    public static function str(mixed $from, string $name, string $default = ''): string
    {
        $value = self::get($from, $name);
        if ($value === null) {
            return $default;
        }

        return is_string($value) ? $value : throw new BadBody($name);
    }

    public static function int(mixed $from, string $name, int $default = 0): int
    {
        $value = self::get($from, $name);
        if ($value === null) {
            return $default;
        }

        return is_int($value) || is_float($value) ? (int) $value : throw new BadBody($name);
    }

    /**
     * Số không âm, dùng cho số token
     */
    public static function count(mixed $from, string $name, int $default = 0): int
    {
        return max(self::int($from, $name, $default), 0);
    }

    public static function num(mixed $from, string $name): ?float
    {
        $value = self::get($from, $name);
        if ($value === null) {
            return null;
        }

        return is_int($value) || is_float($value) ? (float) $value : throw new BadBody($name);
    }

    public static function bool(mixed $from, string $name, bool $default = false): bool
    {
        $value = self::get($from, $name);
        if ($value === null) {
            return $default;
        }

        return is_bool($value) ? $value : throw new BadBody($name);
    }

    /**
     * Danh sách, rỗng khi không có trường này
     */
    public static function items(mixed $from, string $name): array
    {
        $value = self::get($from, $name);
        if ($value === null) {
            return [];
        }

        return is_array($value) ? $value : throw new BadBody($name);
    }

    /**
     * Trường mà Gemini nhận cả hai kiểu viết camelCase và snake_case
     */
    public static function either(mixed $from, string $a, string $b): mixed
    {
        return self::get($from, $a) ?? self::get($from, $b);
    }
}
