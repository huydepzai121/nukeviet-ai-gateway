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
 * Mảng, hoặc Uint8Array khi `$class` là Uint8Array
 */
class Arr extends Obj
{
    /**
     * @param array<int, mixed> $v
     */
    public function __construct(public array $v = [], string $class = 'Array')
    {
        parent::__construct($class);
    }

    public function names(): array
    {
        $out = [];
        foreach ($this->v as $i => $v) {
            if ($v !== Nil::Unset) {
                $out[] = (string) $i;
            }
        }

        return $this->p === [] ? $out : [...$out, ...parent::names()];
    }
}
