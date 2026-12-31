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
 * Email mang mã xác minh và liên kết đặt lại mật khẩu, nội dung như New API, thêm tiếng Việt
 */
final class Mail
{
    private const MINUTES = 10;

    /** Cách gửi khai trong console, Core đặt khi khởi động */
    public static ?Mailer $mailer = null;

    /**
     * Ngôn ngữ của người gọi
     */
    public static function lang(Req $req): string
    {
        $wants = strtolower($req->header('Accept-Language'));
        foreach (['zh-tw' => 'zh-TW', 'zh-hk' => 'zh-TW', 'zh-hant' => 'zh-TW', 'zh' => 'zh', 'vi' => 'vi'] as $start => $lang) {
            if (str_starts_with($wants, $start)) {
                return $lang;
            }
        }

        return 'en';
    }

    public static function code(string $lang, string $to, string $system, string $code): void
    {
        $name = nv_htmlspecialchars($system);
        $m = self::MINUTES;
        [$subject, $lines] = match ($lang) {
            'vi' => ["Xác minh email của $system", ["Xin chào, bạn đang xác minh địa chỉ email tại $name.", "Mã xác minh của bạn là: <strong>$code</strong>", "Mã có hiệu lực trong $m phút. Nếu bạn không yêu cầu, hãy bỏ qua email này."]],
            'zh' => ["{$system}邮箱验证邮件", ["您好，你正在进行{$name}邮箱验证。", "您的验证码为: <strong>$code</strong>", "验证码 $m 分钟内有效，如果不是本人操作，请忽略。"]],
            'zh-TW' => ["{$system}電子郵件驗證", ["您好，您正在進行{$name}電子郵件驗證。", "您的驗證碼為: <strong>$code</strong>", "驗證碼 $m 分鐘內有效，如果不是本人操作，請忽略。"]],
            default => ["$system email verification", ["Hello, you are verifying your email address for $name.", "Your verification code is: <strong>$code</strong>", "The verification code is valid for $m minutes. If you did not request it, please ignore this email."]]
        };
        self::send($to, $subject, $lines);
    }

    public static function reset(string $lang, string $to, string $system, string $url): void
    {
        $name = nv_htmlspecialchars($system);
        $link = htmlspecialchars($url, ENT_QUOTES);
        $m = self::MINUTES;
        [$subject, $lines] = match ($lang) {
            'vi' => ["Đặt lại mật khẩu $system", ["Xin chào, bạn đang đặt lại mật khẩu tại $name.", "Bấm <a href='$link'>vào đây</a> để đặt lại mật khẩu.", "Nếu không bấm được, hãy chép liên kết dưới đây vào trình duyệt:<br> $link", "Liên kết có hiệu lực trong $m phút. Nếu bạn không yêu cầu, hãy bỏ qua email này."]],
            'zh' => ["{$system}密码重置", ["您好，你正在进行{$name}密码重置。", "点击 <a href='$link'>此处</a> 进行密码重置。", "如果链接无法点击，请尝试点击下面的链接或将其复制到浏览器中打开：<br> $link", "重置链接 $m 分钟内有效，如果不是本人操作，请忽略。"]],
            'zh-TW' => ["{$system}密碼重設", ["您好，您正在進行{$name}密碼重設。", "點擊 <a href='$link'>此處</a> 進行密碼重設。", "如果連結無法點擊，請嘗試點擊下面的連結或將其複製到瀏覽器中開啟：<br> $link", "重設連結 $m 分鐘內有效，如果不是本人操作，請忽略。"]],
            default => ["$system password reset", ["Hello, you are resetting your password for $name.", "Click <a href='$link'>here</a> to reset your password.", "If the link does not open, copy the link below into your browser:<br> $link", "The reset link is valid for $m minutes. If you did not request it, please ignore this email."]]
        };
        self::send($to, $subject, $lines);
    }

    /**
     * Mã xác nhận đổi email
     *
     * @param bool $isNew Gửi tới địa chỉ mới, không thì tới địa chỉ đang dùng
     */
    public static function binding(string $lang, string $to, string $system, string $code, bool $isNew): void
    {
        $m = self::MINUTES;
        [$subject, $lines] = match ($lang) {
            'vi' => ["$system: xác nhận địa chỉ email", [
                $isNew ? 'Hãy xác nhận gắn địa chỉ email này với tài khoản của bạn.' : 'Có yêu cầu đổi địa chỉ email của tài khoản. Hãy xác nhận thay địa chỉ đang dùng.',
                "Mã xác nhận: <strong>$code</strong>",
                "Mã có hiệu lực trong $m phút. Nếu bạn không yêu cầu, đừng đưa mã này cho ai" . ($isNew ? '.' : ' và hãy báo cho quản trị viên.')
            ]],
            'zh' => ["{$system}邮箱绑定确认", [
                $isNew ? '请确认将此邮箱地址绑定到您的账户。' : '您的账户正在申请更换邮箱地址，请确认替换当前邮箱。',
                "验证码：<strong>$code</strong>",
                "验证码 $m 分钟内有效。如果不是您本人操作，请勿把验证码告诉任何人" . ($isNew ? '。' : '，并联系管理员。')
            ]],
            'zh-TW' => ["{$system}電子郵件綁定確認", [
                $isNew ? '請確認將此電子郵件地址綁定到您的帳戶。' : '您的帳戶正在申請更換電子郵件地址，請確認替換目前的電子郵件。',
                "驗證碼：<strong>$code</strong>",
                "驗證碼 $m 分鐘內有效。如果不是您本人操作，請勿將驗證碼告訴任何人" . ($isNew ? '。' : '，並聯絡管理員。')
            ]],
            default => ["$system - Confirm your email address", [
                $isNew ? 'Confirm linking this email address to your account.' : 'A change to your account email address was requested. Confirm replacing your current address.',
                "Verification code: <strong>$code</strong>",
                "This code expires in $m minutes. If you did not request this change, do not share this code" . ($isNew ? '.' : ' and contact your administrator.')
            ]]
        };
        self::send($to, $subject, $lines);
    }

    /**
     * Báo cho chủ tài khoản biết cách đăng nhập vừa đổi, người không có email thì thôi
     *
     * @param string $what email_changed, email_confirmed, linked, unlinked hoặc wechat
     * @param string $name Tên dịch vụ khi $what là linked
     */
    public static function news(string $lang, string $to, string $system, string $what, string $name = ''): void
    {
        if ($to === '') {
            return;
        }
        $at = array_search($lang, ['en', 'vi', 'zh', 'zh-TW'], true) ?: 0;
        $event = nv_htmlspecialchars([
            'email_changed' => ['Email address changed', 'đã đổi địa chỉ email', '邮箱地址已更换', '電子郵件地址已更換'],
            'email_confirmed' => ['Email address confirmed', 'đã xác nhận địa chỉ email', '邮箱地址已确认', '電子郵件地址已確認'],
            'linked' => ["Login account linked: $name", "đã liên kết tài khoản đăng nhập $name", "已绑定登录账号 $name", "已綁定登入帳號 $name"],
            'unlinked' => ['Login account unlinked', 'đã bỏ liên kết tài khoản đăng nhập', '已解绑登录账号', '已解綁登入帳號'],
            'wechat' => ['WeChat account linked', 'đã liên kết tài khoản WeChat', '已绑定微信账号', '已綁定微信帳號']
        ][$what][$at]);
        [$subject, $lines] = [
            ["$system - Account security notification", ["Your account security settings have changed: $event.", 'If you did not make this change, open your account security settings, revoke other login sessions, and contact your administrator.']],
            ["$system: thông báo bảo mật tài khoản", ["Cài đặt bảo mật của tài khoản vừa thay đổi: $event.", 'Nếu không phải bạn làm, hãy mở phần bảo mật tài khoản, kết thúc các phiên đăng nhập khác và báo cho quản trị viên.']],
            ["{$system}账户安全提醒", ["您的账户安全设置有变动：{$event}。", '如果不是您本人操作，请打开账户安全设置，退出其他会话，并联系管理员。']],
            ["{$system}帳戶安全提醒", ["您的帳戶安全設定有變動：{$event}。", '如果不是您本人操作，請開啟帳戶安全設定，登出其他工作階段，並聯絡管理員。']]
        ][$at];
        self::send($to, $subject, $lines);
    }

    /**
     * Gửi theo trang Email của console, chưa khai thì theo cấu hình email của NukeViet. Cả hai đều chạy nền nên thời gian trả lời không lộ địa chỉ nào có tài khoản
     */
    public static function send(string $to, string $subject, array $lines): void
    {
        global $global_config;

        $html = '<p>' . implode("</p>\n<p>", $lines) . '</p>';
        if (!self::$mailer?->later($to, $subject, $html)) {
            nv_sendmail_async([$global_config['site_name'], $global_config['site_email']], $to, nv_htmlspecialchars($subject), $html);
        }
    }
}
