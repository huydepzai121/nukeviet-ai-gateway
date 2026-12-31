<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Console;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Trang đang xem của một danh sách: p và page_size
 */
final class Page
{
    public int $number;
    public int $size;

    public function __construct(Req $req)
    {
        $size = $req->queryInt('page_size', $req->queryInt('size', 20));
        $this->number = min(max($req->queryInt('p', 1), 1), 10000000);
        $this->size = $size < 1 ? 20 : min($size, 100);
    }

    public function limit(): string
    {
        return ' LIMIT ' . $this->size . ' OFFSET ' . (($this->number - 1) * $this->size);
    }

    public function reply(int $total, array $items, array $more = []): Reply
    {
        return Reply::data(['page' => $this->number, 'page_size' => $this->size, 'total' => $total, 'items' => $items] + $more);
    }
}
