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

use NukeViet\Module\users\Shared\Emails;

/**
 * Trang hồ sơ của người đang đăng nhập
 */
final class Account
{
    private const LANGUAGES = ['zh', 'en', 'fr', 'ru', 'ja', 'vi', 'zh-TW'];

    public function __construct(private App $app, private Member $me)
    {
    }

    /**
     * Đổi ngôn ngữ giao diện, thanh bên, tên hiển thị hoặc mật khẩu, tùy yêu cầu gửi gì
     */
    public function update(): Reply
    {
        $req = $this->app->req;
        $language = $req->str('language');
        if ($language !== '') {
            if (!in_array($language, self::LANGUAGES, true)) {
                return Reply::refuse('Invalid parameters');
            }
            $this->app->members->patchSetting($this->me->id, ['language' => $language]);

            return Reply::ok();
        }
        if (isset($req->body()['sidebar_modules'])) {
            $modules = $req->str('sidebar_modules');
            if (strlen($modules) > 4096 or !self::areSwitches(json_decode($modules, true))) {
                return Reply::refuse('Invalid parameters');
            }
            $this->app->members->patchSetting($this->me->id, ['sidebar_modules' => $modules]);

            return Reply::ok();
        }
        if ($req->str('password') !== '') {
            return $this->changePassword();
        }
        $shown = trim($req->str('display_name'));
        if ($shown === '') {
            return Reply::refuse('Invalid input');
        }
        if (strlen($shown) > 60) {
            return Reply::refuse('Display name is too long');
        }
        $this->app->members->update($this->me->id, ['display_name' => $shown]);

        return Reply::ok();
    }

    /**
     * {"nhóm":{"mục":true}}
     */
    private static function areSwitches($value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        foreach ($value as $group) {
            if (!is_array($group) or array_filter($group, fn ($on) => !is_bool($on))) {
                return false;
            }
        }

        return true;
    }

    private function changePassword(): Reply
    {
        if (Auth::mustUseSite()) {
            return Reply::redirect((new Auth($this->app))->siteUrl('editinfo'), 'Redirecting');
        }
        $current = $this->app->req->title('original_password');
        $new = $this->app->req->title('password');
        if ($this->me->row['password'] === '') {
            // Người chỉ đăng nhập qua dịch vụ khác thì vừa đăng nhập xong mới được đặt mật khẩu
            if ((int) $this->app->sessions->current['created_at'] < time() - 600) {
                return Reply::refuse('Sign in again, then set a password within ten minutes');
            }
        } else {
            (new Proofs($this->app))->password($this->me, $current, Reply::refuse('Current password is incorrect'));
        }
        if ($new === $current) {
            return Reply::refuse('The new password must differ from the current one');
        }
        self::setPassword($this->app, $this->me, $new);
        $this->app->sessions->endOthers($this->me->id, $this->app->sessions->sid());

        return Reply::ok();
    }

    /**
     * Đổi mật khẩu theo quy định của module users: độ khó, không dùng lại mật khẩu cũ, ghi lịch sử, báo email
     */
    public static function setPassword(App $app, Member $member, string $new, bool $tell = true): void
    {
        global $crypt, $global_config, $nv_Lang;

        $why = nv_check_valid_pass($new, $global_config['nv_upassmax'], $global_config['nv_upassmin']);
        if ($why !== '') {
            Stop::refuse(Guard::plain($why));
        }
        $row = $member->row;
        if (!passCmp($new, $row['password'], $member->id)) {
            Stop::refuse(Guard::plain($nv_Lang->getModule('password_was_used', $global_config['oldpass_num'])));
        }
        nv_insert_logs(NV_LANG_DATA, 'users', 'Change password', NV_CLIENT_IP . ' | ' . $member->id, $member->id);
        $app->sql->exec('UPDATE ' . $app->users . ' SET password=?, pass_creation_time=?, pass_reset_request=0, last_update=? WHERE userid=?', [$crypt->hash_password($new, $global_config['hashprefix']), NV_CURRENTTIME, NV_CURRENTTIME, $member->id]);
        if ($row['password'] !== '') {
            oldPassSave($member->id, $row['password'], $row['pass_creation_time']);
        }
        $app->flows->clear('login', $member->id);
        nv_apply_hook('users', 'user_change_password', [$row, $new]);
        if ($tell and $member->email !== '') {
            nv_sendmail_template_async(['users', Emails::SELF_EDIT], [[
                'to' => $member->email,
                'data' => [
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'username' => $row['username'],
                    'email' => $row['email'],
                    'gender' => $row['gender'],
                    'lang' => NV_LANG_INTERFACE,
                    'label' => $nv_Lang->getGlobal('password'),
                    'newvalue' => $new,
                    'send_newvalue' => $global_config['send_pass']
                ]
            ]], NV_LANG_INTERFACE);
        }
    }

    /**
     * Muốn nhận thông báo bằng cách nào và về việc gì. Chỉ giữ thông tin của cách đang chọn
     */
    public function saveWishes(): Reply
    {
        $req = $this->app->req;
        // Khung Privacy chỉ gửi một tùy chọn, không đụng tới cách nhận thông báo
        if (array_keys($req->body()) === ['record_ip_log']) {
            $this->app->members->patchSetting($this->me->id, ['record_ip_log' => $req->bool('record_ip_log')]);

            return Reply::data(null, 'Settings updated');
        }
        $way = $req->str('notify_type');
        $threshold = $req->body()['quota_warning_threshold'] ?? 0;
        $priority = $req->int('gotify_priority');
        $given = [];
        foreach (['webhook_url', 'webhook_secret', 'notification_email', 'bark_url', 'gotify_url', 'gotify_token'] as $name) {
            $given[$name] = $req->str($name);
        }
        $given['notification_email'] = trim($given['notification_email']);
        if (!is_int($threshold) and !is_float($threshold)) {
            return Reply::refuse('Invalid parameters');
        }
        if ($threshold < 0) {
            return Reply::refuse('Reminder threshold cannot be negative');
        }
        $why = match ($way) {
            'email' => $given['notification_email'] !== '' && nv_check_valid_email($given['notification_email']) !== '' ? 'Invalid email address' : '',
            'webhook' => match (true) {
                $given['webhook_url'] === '' => 'Webhook URL cannot be empty',
                !self::isUrl($given['webhook_url']) || strlen($given['webhook_secret']) > 1000 => 'Invalid Webhook URL',
                default => ''
            },
            'bark' => match (true) {
                $given['bark_url'] === '' => 'Bark push URL cannot be empty',
                !self::isWeb($given['bark_url']) => 'URL must start with http:// or https://',
                !self::isUrl(strtr($given['bark_url'], ['{{title}}' => 't', '{{content}}' => 'c'])) => 'Invalid Bark push URL',
                default => ''
            },
            'gotify' => match (true) {
                $given['gotify_url'] === '' => 'Gotify server URL cannot be empty',
                $given['gotify_token'] === '' => 'Gotify token cannot be empty',
                !self::isWeb($given['gotify_url']) => 'URL must start with http:// or https://',
                !self::isUrl($given['gotify_url']) || strlen($given['gotify_token']) > 1000 => 'Invalid Gotify server URL',
                default => ''
            },
            default => 'Invalid warning type'
        };
        if ($why !== '') {
            return Reply::refuse($why);
        }
        $keep = fn (string $for, string $name) => $way === $for && $given[$name] !== '' ? $given[$name] : null;
        $patch = [
            'notify_type' => $way,
            'quota_warning_threshold' => $threshold,
            'accept_unset_model_ratio_model' => $req->bool('accept_unset_model_ratio_model'),
            'webhook_url' => $keep('webhook', 'webhook_url'),
            'webhook_secret' => $keep('webhook', 'webhook_secret'),
            'notification_email' => $keep('email', 'notification_email'),
            'bark_url' => $keep('bark', 'bark_url'),
            'gotify_url' => $keep('gotify', 'gotify_url'),
            'gotify_token' => $keep('gotify', 'gotify_token'),
            'gotify_priority' => $way !== 'gotify' ? 0 : ($priority < 0 || $priority > 10 ? 5 : $priority)
        ];
        $switches = $this->me->isAdmin() ? ['quota_warning_enabled', 'record_ip_log', 'upstream_model_update_notify_enabled', 'channel_notify_enabled'] : ['quota_warning_enabled', 'record_ip_log'];
        foreach ($switches as $name) {
            if (isset($req->body()[$name])) {
                $patch[$name] = $req->bool($name);
            }
        }
        $this->app->members->patchSetting($this->me->id, $patch);

        return Reply::data(null, 'Settings updated');
    }

    private static function isWeb(string $url): bool
    {
        return str_starts_with($url, 'https://') or str_starts_with($url, 'http://');
    }

    private static function isUrl(string $url): bool
    {
        return strlen($url) <= 2000 and self::isWeb($url) and !empty(parse_url($url, PHP_URL_HOST));
    }
}
