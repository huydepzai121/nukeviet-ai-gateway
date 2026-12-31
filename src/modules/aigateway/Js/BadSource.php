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
 * Mã nguồn plugin không đọc được
 */
class BadSource extends \RuntimeException
{
    public function __construct(string $message, public int $atLine, public int $atColumn)
    {
        parent::__construct($message);
    }
}
