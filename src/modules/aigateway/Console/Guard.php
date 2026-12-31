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

use NukeViet\Core\LoginTracker;

/**
 * Chống dò mật khẩu và mã, dùng chung bộ đếm với trang đăng nhập của module users
 */
final class Guard
{
    /**
     * Kiểm tra captcha của NukeViet cho một vùng: l đăng nhập, r đăng ký, p quên mật khẩu.
     * Turnstile được giao diện gửi sẵn, còn lại dùng mã hình: trả lời kèm tiêu đề để shim.js hiện hộp nhập mã.
     *
     * @param bool $force Bắt buộc dù vùng đó không bật captcha
     */
    public static function captcha(App $app, string $area, bool $force = false): void
    {
        global $global_config, $nv_Lang;

        $areas = explode(',', (string) ($global_config['captcha_area'] ?? ''));
        $type = nv_module_captcha('users');
        if ($app->site->turnstileKey() !== '') {
            $token = $app->req->query('turnstile');
            if ($token === '') {
                Stop::refuse('Turnstile token is empty');
            }
            if (!($type === 'turnstile' ? nv_capcha_txt($token, 'turnstile') : self::turnstile($app, $token))) {
                Stop::refuse('Turnstile verification failed, please refresh and try again!');
            }

            return;
        }
        if (!$force and ($type === '' or !in_array($area, $areas, true))) {
            return;
        }
        $code = $app->req->header('X-Captcha');
        if ($code !== '' and nv_capcha_txt(substr($code, 0, 20))) {
            return;
        }
        $message = $code !== '' ? $nv_Lang->getGlobal('securitycodeincorrect') : $nv_Lang->getGlobal($force ? 'login_captcha_continue' : 'securitycode1');
        throw new Stop(Reply::problem('CAPTCHA_REQUIRED', self::plain($message))->with('X-Aigw-Action', 'captcha'));
    }

    private static function turnstile(App $app, string $token): bool
    {
        global $global_config;

        // Địa chỉ thay thế chỉ đặt được trong CSDL, dùng khi chạy thử
        $reply = (new \NukeViet\Http\Http($global_config, NV_TEMP_DIR))->post($app->options->get('kept.turnstile_url') ?: 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'body' => ['secret' => $app->options->get('TurnstileSecretKey'), 'response' => $token, 'remoteip' => NV_CLIENT_IP]
        ]);
        $said = is_array($reply) && (int) ($reply['response']['code'] ?? 0) === 200 ? json_decode((string) ($reply['body'] ?? ''), true) : null;

        return ($said['success'] ?? false) === true;
    }

    /**
     * Bộ đếm theo tài khoản của trang đăng nhập
     */
    public static function tracker(): LoginTracker
    {
        global $db, $global_config;

        return new LoginTracker($db, NV_USERS_GLOBALTABLE . '_login_attempts', (int) $global_config['login_number_tracking'], (int) $global_config['login_time_tracking'], (int) $global_config['login_time_ban']);
    }

    /**
     * Bộ đếm cho mã 2 bước và xác nhận mật khẩu: luôn bật, sai 5 lần thì khóa 5 phút như New API
     */
    public static function strict(): LoginTracker
    {
        global $db;

        return new LoginTracker($db, NV_USERS_GLOBALTABLE . '_login_attempts', 5, 5, 5);
    }

    /**
     * Thông báo của NukeViet có thể kèm thẻ HTML, giao diện chỉ nhận chữ
     */
    public static function plain(string $message): string
    {
        return html_entity_decode(strip_tags($message), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
