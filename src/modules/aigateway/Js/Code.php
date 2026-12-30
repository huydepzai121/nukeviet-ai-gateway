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
 * Phần mã của một hàm, dịch sang closure ở lần gọi đầu
 */
class Code
{
    /** @var \Closure[]|null Các bước gán tham số */
    public ?array $takes = null;
    public ?\Closure $body = null;

    /**
     * @param array<int, mixed> $node
     */
    public function __construct(public array $node)
    {
    }
}
