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
     * Gửi bằng cấu hình email của NukeViet, chạy nền nên thời gian trả lời không lộ địa chỉ nào có tài khoản
     */
    public static function send(string $to, string $subject, array $lines): void
    {
        global $global_config;

        nv_sendmail_async([$global_config['site_name'], $global_config['site_email']], $to, nv_htmlspecialchars($subject), '<p>' . implode("</p>\n<p>", $lines) . '</p>');
    }
}
