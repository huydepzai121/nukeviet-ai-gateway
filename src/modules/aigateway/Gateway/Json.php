<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Tiện ích JSON. json_decode dạng mảng làm mất phân biệt {} và [], nên khi gửi lại cần trả các khóa
 * vốn là object (properties, input, parameters...) về {}
 */
class Json
{
    private const OBJECT_KEYS = ['properties', 'input', 'input_schema', 'parameters', 'metadata', 'schema', 'definitions', '$defs', 'patternProperties', 'extra_body'];

    public static function encode($data): string
    {
        return json_encode(self::objectify($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function objectify($data, ?string $key = null)
    {
        if (!is_array($data)) {
            return $data;
        }
        if (empty($data)) {
            return ($key !== null and in_array($key, self::OBJECT_KEYS, true)) ? new \stdClass() : $data;
        }
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = self::objectify($v, is_string($k) ? $k : null);
            }
        }

        return $data;
    }

    /**
     * Đổi một khóa cấp 1 trong JSON gốc mà không làm hỏng {} trong phần còn lại
     */
    public static function patchRaw(string $raw, array $set, array $unset = [])
    {
        $obj = json_decode($raw);
        if (!is_object($obj)) {
            return $raw;
        }
        foreach ($set as $k => $v) {
            $obj->{$k} = is_array($v) ? json_decode(json_encode(self::objectify($v))) : $v;
        }
        foreach ($unset as $k) {
            unset($obj->{$k});
        }

        return json_encode($obj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
