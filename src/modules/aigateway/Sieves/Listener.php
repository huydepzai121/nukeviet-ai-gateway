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
 * Một plugin đang nghe câu trả lời
 */
final class Listener
{
    /** Không cần đọc nữa, chữ đi thẳng */
    public bool $skipped = false;
    public string $action = '';
    public int $masked = 0;
    /** @var array<int, array{0: string, 1: string, 2: int}> */
    public array $finds = [];
    public ?\stdClass $notice = null;
    public string $rejected = '';
    public ?Mishap $trouble = null;

    public function __construct(public Worker $worker)
    {
    }

    public function note(string $rule, string $category, int $count): void
    {
        foreach ($this->finds as $i => $f) {
            if ($f[0] === $rule and $f[1] === $category) {
                $this->finds[$i][2] += $count;

                return;
            }
        }
        count($this->finds) < 64 && $this->finds[] = [$rule, $category, $count];
    }
}
