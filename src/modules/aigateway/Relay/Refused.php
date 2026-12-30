<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Relay;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Yêu cầu bị từ chối trước khi hỏi kênh nào
 */
final class Refused extends \RuntimeException
{
    /**
     * @param bool $final Đổi nguồn tiền cũng không cho qua được, ví dụ khóa đã hết hạn mức
     */
    public function __construct(public int $status, public string $reason, string $message, public bool $final = false)
    {
        parent::__construct($message);
    }
}
