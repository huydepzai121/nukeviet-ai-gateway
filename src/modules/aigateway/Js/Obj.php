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
 * Một đối tượng của JavaScript
 */
class Obj
{
    /** @var array<int|string, mixed> */
    public array $p = [];
    public ?Obj $proto = null;
    public bool $frozen = false;

    /**
     * @param string $class Object, Error, Map, Set, RegExp, TextEncoder, Space
     * @param string $kind Tên loại lỗi, hoặc nhóm hàm của Space
     */
    public function __construct(public string $class = 'Object', public string $kind = '')
    {
    }

    /**
     * Tên các thành viên: số trước theo thứ tự, rồi tới chữ theo thứ tự thêm vào
     *
     * @return string[]
     */
    public function names(): array
    {
        $numbers = $words = [];
        foreach ($this->p as $k => $v) {
            if (is_int($k) and $k >= 0) {
                $numbers[] = $k;
            } elseif ($this->class !== 'Error' or ($k !== 'message' and $k !== 'cause')) {
                $words[] = (string) $k;
            }
        }
        if ($numbers === []) {
            return $words;
        }
        sort($numbers);

        return [...array_map('strval', $numbers), ...$words];
    }
}
