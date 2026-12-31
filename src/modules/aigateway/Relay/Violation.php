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
 * xAI tính tiền cả yêu cầu bị từ chối vì vi phạm chính sách, nên cổng thu lại khoản đó theo cài đặt của trang Grok
 */
final class Violation
{
    private const MARKS = ['Failed check: SAFETY_CHECK_TYPE', 'Content violates usage guidelines'];
    private const CODE = 'violation_fee.grok.csam';

    /**
     * Câu báo lỗi nói yêu cầu bị từ chối vì vi phạm. Hỏi kênh khác cũng vậy và lại bị thu tiền, nên không thử lại
     */
    public static function in(string $reply): bool
    {
        foreach (self::MARKS as $mark) {
            if (str_contains($reply, $mark)) {
                return true;
            }
        }

        return false;
    }

    public static function fee(Core $core, float $factor): int
    {
        $o = $core->options;

        return $o->on('grok.violation_deduction_enabled') ? (int) round($o->float('grok.violation_deduction_amount') * Price::QUOTA_PER_UNIT * $factor) : 0;
    }

    /**
     * Ghi khoản đã thu, $row là dòng nhật ký của chính yêu cầu đó
     */
    public static function note(Core $core, array $row, int $fee, float $factor): void
    {
        $core->books->write(['type' => Books::CONSUME, 'content' => 'Violation fee charged', 'quota' => $fee, 'prompt_tokens' => 0, 'completion_tokens' => 0, 'other' => [
            'violation_fee' => true, 'violation_fee_code' => self::CODE, 'fee_quota' => $fee, 'base_amount' => $core->options->float('grok.violation_deduction_amount'), 'group_ratio' => $factor
        ] + $row['other']] + $row);
    }
}
