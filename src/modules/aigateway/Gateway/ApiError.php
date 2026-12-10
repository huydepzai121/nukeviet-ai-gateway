<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Lỗi trả về cho client, định dạng theo chuẩn của endpoint client gọi
 */
class ApiError extends \RuntimeException
{
    public int $status;
    public string $type;

    public function __construct(int $status, string $type, string $message)
    {
        parent::__construct($message);
        $this->status = $status;
        $this->type = $type;
    }
}
