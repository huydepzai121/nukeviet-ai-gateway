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
 * Dừng hẳn plugin: chạy quá lâu, dùng quá nhiều bộ nhớ hoặc lồng quá sâu. Plugin không bắt được
 */
class Halt extends \RuntimeException
{
    public const LONG = 'plugin call timed out';
    public const BIG = 'plugin memory limit exceeded';
    public const DEEP = 'plugin values are nested too deeply';
}
