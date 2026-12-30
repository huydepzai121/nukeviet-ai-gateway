<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

declare(strict_types=1);

namespace NukeViet\Module\wallet\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Lời mời nạp tiền do module khác tạo: số tiền phải trả và số tiền được cộng vào ví đã định sẵn,
 * dùng khi giá bán khác số tiền nhận (giảm giá, hệ số nhóm). Có chữ ký nên trình duyệt không sửa được
 */
final class Offer
{
    /** Thời gian có hiệu lực, tính bằng giây */
    private const LIFE = 3600;

    /**
     * @param string $payment Cổng thanh toán
     * @param string $unit    Loại tiền
     * @param float  $pay     Số tiền phải trả
     * @param float  $get     Số tiền được cộng vào ví
     */
    public static function make(int $userid, string $payment, string $unit, float $pay, float $get): string
    {
        $data = implode('|', [$userid, $payment, $unit, self::number($pay), self::number($get), time() + self::LIFE]);

        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=') . '.' . self::sign($data);
    }

    /**
     * @return array{pay: float, get: float, unit: string}|null null nếu sai chữ ký, hết hạn hoặc của người khác
     */
    public static function read(string $text, int $userid, string $payment): ?array
    {
        $parts = explode('.', $text);
        $data = count($parts) === 2 ? (string) base64_decode(strtr($parts[0], '-_', '+/'), true) : '';
        if ($data === '' or !hash_equals(self::sign($data), $parts[1])) {
            return null;
        }
        [$owner, $way, $unit, $pay, $get, $end] = explode('|', $data);
        if ((int) $owner !== $userid or $way !== $payment or (int) $end < time() or $pay <= 0 or $get <= 0) {
            return null;
        }

        return ['pay' => (float) $pay, 'get' => (float) $get, 'unit' => $unit];
    }

    private static function number(float $x): string
    {
        return number_format($x, 2, '.', '');
    }

    private static function sign(string $data): string
    {
        global $global_config;

        return hash_hmac('sha256', 'wallet.offer|' . $data, $global_config['sitekey']);
    }
}
