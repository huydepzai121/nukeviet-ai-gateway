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
 * Một plugin chạy hỏng hoặc trả về thứ sai quy định
 */
final class Mishap extends \RuntimeException
{
    /**
     * @param string $class Loại lỗi: throw, timeout, memory, failed, invalid_result, invalid_effect, guard
     */
    public function __construct(public string $class, string $why)
    {
        parent::__construct($why);
    }

    /**
     * Kết quả của plugin sai quy định
     */
    public static function odd(string $why): self
    {
        return new self('invalid_result', 'the plugin returned an invalid result: ' . $why);
    }

    public static function effect(string $why): self
    {
        return new self('invalid_effect', $why);
    }
}
