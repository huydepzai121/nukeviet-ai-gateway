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
 * Các biến của một khối
 */
class Scope
{
    /** @var array<string, mixed> */
    public array $vars = [];
    /** @var array<string, true> Các biến const */
    public array $fixed = [];

    public function __construct(public ?Scope $up = null)
    {
    }
}
