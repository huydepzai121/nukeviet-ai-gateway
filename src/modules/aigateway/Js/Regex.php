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
 * Biểu thức chính quy
 */
class Regex extends Obj
{
    public mixed $lastIndex = 0.0;

    public function __construct(public Pattern $pattern)
    {
        parent::__construct('RegExp');
    }
}
