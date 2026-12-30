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
 * Dừng xử lý và trả ngay một câu trả lời
 */
final class Stop extends \RuntimeException
{
    public function __construct(public Reply $reply)
    {
        parent::__construct('stop');
    }

    /**
     * @return never
     */
    public static function refuse(string $message, int $status = 200): void
    {
        throw new self(Reply::refuse($message, $status));
    }

    /**
     * @return never
     */
    public static function problem(string $code, string $message, int $status = 200): void
    {
        throw new self(Reply::problem($code, $message, $status));
    }
}
