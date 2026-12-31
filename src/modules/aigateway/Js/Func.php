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
 * Hàm: viết trong plugin, có sẵn của máy, hoặc tạo bằng `bind`
 */
class Func extends Obj
{
    /**
     * @param Code|null $code Phần mã của hàm viết trong plugin
     * @param Scope|null $scope Nơi hàm được tạo
     * @param string $kind Nhóm của hàm có sẵn
     * @param string $name Tên của hàm có sẵn
     * @param array{0: Obj, 1: mixed, 2: array<int, mixed>}|null $bound
     */
    public function __construct(public ?Code $code = null, public ?Scope $scope = null, string $kind = '', public string $name = '', public ?array $bound = null)
    {
        parent::__construct('Function', $kind);
    }
}
