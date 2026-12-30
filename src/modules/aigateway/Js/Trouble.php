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
 * Lý do plugin không nạp được hoặc một lần gọi không xong
 */
class Trouble extends \RuntimeException
{
    /**
     * @param bool $thrown Plugin tự ném lỗi, không phải bị dừng
     */
    public function __construct(string $message, public int $atLine = 0, public bool $thrown = false)
    {
        parent::__construct($message);
    }
}
