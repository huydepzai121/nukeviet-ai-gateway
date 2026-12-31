<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Sieves;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Một đoạn chữ của câu trả lời: một lựa chọn, hoặc một phần của tin nhắn. Độ dài tính theo đơn vị của JavaScript
 */
final class Outlet
{
    public int $received = 0;
    public int $fed = 0;
    public string $pending = '';
    public bool $ended = false;
    public bool $closed = false;
    /** @var string[] Phần mỗi plugin đang giữ lại */
    public array $held;
    /** @var int[] Mỗi plugin đã cho đi bao nhiêu */
    public array $offset;
    /** Chữ được đi mà chưa có sự kiện nào chở */
    public string $out = '';
    /** Mọi chữ đã đi */
    public string $released = '';
    public bool $deltas = false;
    public string $item = '';

    public function __construct(public int $index, public int $first, public int $second, int $listeners)
    {
        $this->held = array_fill(0, $listeners, '');
        $this->offset = array_fill(0, $listeners, 0);
    }

    public function isHolding(): bool
    {
        return implode('', $this->held) !== '';
    }
}
