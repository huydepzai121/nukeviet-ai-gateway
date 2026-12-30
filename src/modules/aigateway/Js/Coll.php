<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Js;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Map và Set
 */
class Coll extends Obj
{
    /** @var array<string, array{0: mixed, 1: mixed}> */
    public array $items = [];

    public static function key(mixed $v): string
    {
        return match (true) {
            is_string($v) => 's' . $v,
            is_float($v) => 'n' . ($v == 0.0 ? '0' : ($v === floor($v) && abs($v) < 1e15 ? (string) (int) $v : bin2hex(pack('E', is_nan($v) ? NAN : $v)))),
            is_bool($v) => $v ? 'true' : 'false',
            $v instanceof Obj => 'o' . spl_object_id($v),
            $v === Nil::Null => 'null',
            default => 'undefined'
        };
    }
}
