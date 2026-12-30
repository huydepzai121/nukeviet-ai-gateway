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
 * Tạo mã VietQR ngay trên máy chủ, không phụ thuộc dịch vụ bên ngoài
 */
final class VietQr
{
    /**
     * Mã BIN => [tên ngắn, tên đầy đủ] của các ngân hàng nhận chuyển khoản bằng VietQR
     */
    private const BANKS = [
        '546034' => ['CAKE by VPBank', 'Ngân hàng số CAKE by VPBank - Ngân hàng TMCP Việt Nam Thịnh Vượng'],
        '546035' => ['Ubank by VPBank', 'Ngân hàng số Ubank by VPBank - Ngân hàng TMCP Việt Nam Thịnh Vượng'],
        '668888' => ['Kasikornbank', 'Ngân hàng Đại chúng TNHH KASIKORNBANK - CN TP. Hồ Chí Minh'],
        '963369' => ['Liobank', 'Ngân hàng số Liobank - Ngân hàng TMCP Phương Đông'],
        '963388' => ['Timo', 'Ngân hàng số Timo by Bản Việt Bank'],
        '970400' => ['SaigonBank', 'Ngân hàng TMCP Sài Gòn Công Thương'],
        '970403' => ['Sacombank', 'Ngân hàng TMCP Sài Gòn Thương Tín'],
        '970405' => ['Agribank', 'Ngân hàng Nông nghiệp và Phát triển Nông thôn Việt Nam'],
        '970406' => ['Vikki Bank', 'Ngân hàng TNHH MTV Số Vikki'],
        '970407' => ['Techcombank', 'Ngân hàng TMCP Kỹ thương Việt Nam'],
        '970409' => ['BacA Bank', 'Ngân hàng TMCP Bắc Á'],
        '970412' => ['PVcomBank', 'Ngân hàng TMCP Đại Chúng Việt Nam'],
        '970414' => ['MBV', 'Ngân hàng TNHH MTV Việt Nam Hiện Đại'],
        '970414' => ['Ocean Bank', 'Ngân hàng Thương mại TNHH MTV Đại Dương'],
        '970415' => ['VietinBank', 'Ngân hàng TMCP Công thương Việt Nam'],
        '970416' => ['ACB', 'Ngân hàng TMCP Á Châu'],
        '970418' => ['BIDV', 'Ngân hàng TMCP Đầu tư và Phát triển Việt Nam'],
        '970419' => ['NCB Bank', 'Ngân hàng TMCP Quốc Dân'],
        '970422' => ['MB Bank', 'Ngân hàng TMCP Quân đội'],
        '970423' => ['TPBank', 'Ngân hàng TMCP Tiên Phong'],
        '970424' => ['Shinhan Bank', 'Ngân hàng TNHH MTV Shinhan Việt Nam'],
        '970425' => ['AB Bank', 'Ngân hàng TMCP An Bình'],
        '970426' => ['MSB', 'Ngân hàng TMCP Hàng Hải'],
        '970427' => ['VietABank', 'Ngân hàng TMCP Việt Á'],
        '970428' => ['Nam A Bank', 'Ngân hàng TMCP Nam Á'],
        '970429' => ['SCB', 'Ngân hàng TMCP Sài Gòn'],
        '970430' => ['PG Bank', 'Ngân hàng TMCP Xăng dầu Petrolimex'],
        '970431' => ['Eximbank', 'Ngân hàng TMCP Xuất Nhập khẩu Việt Nam'],
        '970432' => ['VPBank', 'Ngân hàng TMCP Việt Nam Thịnh Vượng'],
        '970433' => ['VietBank', 'Ngân hàng TMCP Việt Nam Thương Tín'],
        '970436' => ['Vietcombank', 'Ngân hàng TMCP Ngoại Thương Việt Nam'],
        '970437' => ['HDBank', 'Ngân hàng TMCP Phát triển TP. Hồ Chí Minh'],
        '970438' => ['BaoViet Bank', 'Ngân hàng TMCP Bảo Việt'],
        '970440' => ['SeABank', 'Ngân hàng TMCP Đông Nam Á'],
        '970441' => ['VIB', 'Ngân hàng TMCP Quốc tế Việt Nam'],
        '970443' => ['SHB', 'Ngân hàng TMCP Sài Gòn - Hà Nội'],
        '970446' => ['Co-op Bank', 'Ngân hàng Hợp tác xã Việt Nam'],
        '970448' => ['OCB Bank', 'Ngân hàng TMCP Phương Đông'],
        '970449' => ['LienVietPostBank', 'Ngân hàng TMCP Bưu Điện Liên Việt'],
        '970449' => ['LPBank', 'Ngân hàng TMCP Lộc Phát Việt Nam'],
        '970452' => ['KienlongBank', 'Ngân hàng TMCP Kiên Long'],
        '970454' => ['BVBank', 'Ngân hàng TMCP Bản Việt'],
        '971025' => ['MoMo', 'CTCP Dịch Vụ Di Động Trực Tuyến']
    ];

    /**
     * @return array Mã BIN => short_name, shortName, name
     */
    public static function banks(): array
    {
        return array_map(fn ($bank) => ['short_name' => $bank[0], 'shortName' => $bank[0], 'name' => $bank[1]], self::BANKS);
    }

    /**
     * Nội dung mã theo chuẩn EMVCo của NAPAS
     *
     * @param string $bin     Mã BIN 6 số của ngân hàng
     * @param string $account Số tài khoản nhận
     * @param int    $amount  Số tiền VND
     * @param string $info    Nội dung chuyển khoản, chỉ giữ chữ không dấu, số và dấu cách
     */
    public static function payload(string $bin, string $account, int $amount, string $info): string
    {
        $info = trim(substr((string) preg_replace('/[^a-zA-Z0-9 ]+/', ' ', $info), 0, 50));
        $text = self::field('00', '01') . self::field('01', '12')
            . self::field('38', self::field('00', 'A000000727') . self::field('01', self::field('00', $bin) . self::field('01', $account)) . self::field('02', 'QRIBFTTA'))
            . self::field('53', '704') . self::field('54', (string) $amount) . self::field('58', 'VN')
            . ($info === '' ? '' : self::field('62', self::field('08', $info))) . '6304';

        return $text . sprintf('%04X', self::crc($text));
    }

    /**
     * Ảnh SVG dạng data URI để đặt thẳng vào thẻ img
     */
    public static function image(string $payload): string
    {
        $code = (new \Com\Tecnick\Barcode\Barcode())->getBarcodeObj('QRCODE,M', $payload, -6, -6, 'black', [-4, -4, -4, -4])->setBackgroundColor('white');

        return 'data:image/svg+xml;base64,' . base64_encode($code->getSvgCode());
    }

    private static function field(string $id, string $value): string
    {
        return $id . sprintf('%02d', strlen($value)) . $value;
    }

    /**
     * CRC-16/CCITT-FALSE
     */
    private static function crc(string $text): int
    {
        $crc = 0xFFFF;
        foreach (str_split($text) as $char) {
            $crc ^= ord($char) << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000 ? $crc << 1 ^ 0x1021 : $crc << 1) & 0xFFFF;
            }
        }

        return $crc;
    }
}
