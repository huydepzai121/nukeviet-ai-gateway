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

use NukeViet\Core\GoogleAuthenticator;
use NukeViet\Core\LoginTracker;
use NukeViet\Template\Email\Tpl2Step;

/**
 * Xác thực 2 bước của NukeViet, dùng chung khóa và mã dự phòng với module two-step-verification
 */
final class TwoStep
{
    private const SETUP_SECONDS = 600;
    private const BACKUP_CODES = 10;

    public function __construct(private App $app)
    {
    }

    private static function failed(): Reply
    {
        return Reply::problem('SECURITY_VERIFICATION_FAILED', 'Verification failed. Please try again.');
    }

    private function locked(int $userid): bool
    {
        return Guard::strict()->isRequired(LoginTracker::getScopeKey('tfa', $userid));
    }

    /**
     * Cách xác thực này có dùng được lúc này không
     */
    public function way(int $userid): array
    {
        return $this->locked($userid)
            ? ['method' => '2fa', 'available' => false, 'reason' => 'Two-factor authentication is temporarily locked.']
            : ['method' => '2fa', 'available' => true];
    }

    public function status(Member $me): array
    {
        if (empty($me->row['active2step'])) {
            return ['enabled' => false, 'locked' => false];
        }

        return [
            'enabled' => true,
            'locked' => $this->locked($me->id),
            'backup_codes_remaining' => (int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->app->users . '_backupcodes WHERE userid=? AND is_used=0', [$me->id])
        ];
    }

    /**
     * Kiểm tra mã của ứng dụng hoặc mã dự phòng rồi hủy mã đó, sai thì dừng yêu cầu
     *
     * @param array $row     Dòng của bảng users
     * @param bool  $appOnly Không nhận mã dự phòng
     */
    public function check(array $row, string $typed, bool $appOnly): void
    {
        global $crypt;

        $userid = (int) $row['userid'];
        if (empty($row['active2step'])) {
            Stop::problem('TWOFA_NOT_ENABLED', 'Two-factor authentication is not enabled.');
        }
        if ($this->locked($userid)) {
            Stop::problem('SECURITY_VERIFICATION_LOCKED', 'Two-factor authentication is temporarily locked.');
        }
        $code = str_replace([' ', '-'], '', $typed);
        if (preg_match('/^\d{6}$/', $code)) {
            // Mỗi mã dùng một lần: người nhìn trộm không dùng lại được. Mã sống tối đa 60 giây
            $good = (new GoogleAuthenticator())->verifyOpt($row['secretkey'], $code);
            if ($good and !$this->app->flows->keep('totp', $userid . ':' . $code, $userid, [], 90)) {
                throw new Stop(self::failed());
            }
        } elseif ($appOnly) {
            throw new Stop(self::failed());
        } else {
            $good = $this->app->sql->exec('UPDATE ' . $this->app->users . '_backupcodes SET is_used=1, time_used=? WHERE userid=? AND code=? AND is_used=0', [NV_CURRENTTIME, $userid, $crypt->encryptDeterministic(nv_strtolower($code))]) === 1;
        }
        $key = LoginTracker::getScopeKey('tfa', $userid);
        if (!$good) {
            Guard::strict()->fail($key);
            throw new Stop(self::failed());
        }
        Guard::strict()->reset($key);
    }

    /**
     * Khóa mới và mã dự phòng, chỉ có hiệu lực khi nhập đúng mã đầu tiên
     */
    public function setup(Member $me): Reply
    {
        global $crypt;

        (new Proofs($this->app))->need('2fa.setup');
        if (!empty($me->row['active2step'])) {
            return Reply::problem('TWOFA_ALREADY_ENABLED', 'Two-factor authentication is already enabled.');
        }
        $secret = (new GoogleAuthenticator())->creatSecretkey();
        $codes = self::newCodes();
        $this->app->flows->clear('2fa.setup', $me->id);
        $flow = $this->app->flows->open('2fa.setup', $me->id, ['kept' => $crypt->encrypt($secret . ' ' . implode(' ', $codes))], self::SETUP_SECONDS, $this->app->sessions->sid());
        $site = rawurlencode($this->app->options->get('SystemName'));

        return Reply::data([
            'secret' => $secret,
            'qr_code_data' => 'otpauth://totp/' . $site . ':' . rawurlencode($me->username) . '?secret=' . $secret . '&issuer=' . $site . '&digits=6&period=30',
            'backup_codes' => $codes,
            'flow_token' => $flow,
            'expires_at' => time() + self::SETUP_SECONDS
        ]);
    }

    public function enable(Member $me): Reply
    {
        global $crypt;

        $token = $this->app->req->str('flow_token');
        $flow = $this->app->flows->find('2fa.setup', $token);
        if ($flow === null or $flow['userid'] !== $me->id or $flow['sid'] !== $this->app->sessions->sid()) {
            return Reply::problem('TWOFA_SETUP_INVALID', 'The two-factor setup has expired or changed. Start setup again.');
        }
        if (!empty($me->row['active2step'])) {
            return Reply::problem('TWOFA_ALREADY_ENABLED', 'Two-factor authentication is already enabled.');
        }
        $codes = explode(' ', (string) $crypt->decrypt($flow['data']['kept']));
        $secret = array_shift($codes);
        $code = str_replace(' ', '', $this->app->req->str('code'));
        if (!(new GoogleAuthenticator())->verifyOpt($secret, $code)) {
            return Reply::problem('TWOFA_CODE_INVALID', 'The authenticator code is incorrect.');
        }
        $this->app->flows->keep('totp', $me->id . ':' . $code, $me->id, [], 90);
        $this->app->sql->atomic(function () use ($me, $secret, $codes) {
            $this->app->sql->exec('UPDATE ' . $this->app->users . ' SET active2step=1, secretkey=?, last_update=? WHERE userid=?', [$secret, NV_CURRENTTIME, $me->id]);
            $this->saveCodes($me->id, $codes);
            $this->app->flows->clear('2fa.setup', $me->id);
            $this->endOtherWaysIn($me->id, $this->app->sessions->sid());
        });
        self::tell($me, Tpl2Step::ACTIVE_2STEP);

        return Reply::ok();
    }

    public function renewCodes(Member $me): Reply
    {
        (new Proofs($this->app))->need('2fa.backup_codes.regenerate');
        if (empty($me->row['active2step'])) {
            return Reply::refuse('Failed to save backup codes');
        }
        $codes = self::newCodes();
        $this->app->sql->atomic(function () use ($me, $codes) {
            $this->saveCodes($me->id, $codes);
            $this->endOtherWaysIn($me->id, $this->app->sessions->sid());
        });
        self::tell($me, Tpl2Step::RENEW_BACKUPCODE);
        nv_insert_logs(NV_LANG_DATA, NV_2STEP_VERIFICATION_MODULE, 'log_renew_backupcode', '', $me->id);

        return Reply::data(['backup_codes' => $codes], 'Backup codes regenerated successfully');
    }

    public function disable(Member $me): Reply
    {
        (new Proofs($this->app))->need('2fa.disable');
        $this->drop($me, $this->app->sessions->sid());

        return Reply::data(null, 'Two-factor authentication disabled');
    }

    /**
     * Tắt xác thực 2 bước của tài khoản, giữ lại phiên $sid
     */
    public function drop(Member $member, string $sid): void
    {
        $this->app->sql->atomic(function () use ($member, $sid) {
            $this->app->sql->exec('UPDATE ' . $this->app->users . " SET active2step=0, secretkey='', last_update=? WHERE userid=?", [NV_CURRENTTIME, $member->id]);
            $this->app->sql->exec('DELETE FROM ' . $this->app->users . '_passkey WHERE userid=? AND enable_login=0', [$member->id]);
            $this->app->sql->exec('DELETE FROM ' . $this->app->users . '_backupcodes WHERE userid=?', [$member->id]);
            $this->endOtherWaysIn($member->id, $sid);
        });
        // Lần khóa vì nhập sai nhiều là của khóa cũ
        Guard::strict()->reset(LoginTracker::getScopeKey('tfa', $member->id));
        self::tell($member, Tpl2Step::DEACTIVATE_2STEP);
        nv_insert_logs(NV_LANG_DATA, NV_2STEP_VERIFICATION_MODULE, 'log_deactive_2step', '', $member->id);
    }

    private function endOtherWaysIn(int $userid, string $sid): void
    {
        $this->app->sessions->endOthers($userid, $sid);
        $this->app->flows->clear('login', $userid);
    }

    /**
     * @return string[]
     */
    private static function newCodes(): array
    {
        $codes = [];
        while (count($codes) < self::BACKUP_CODES) {
            $code = nv_strtolower(nv_genpass(8, 0));
            // Mã toàn số bị nhầm với mã của ứng dụng
            if (!ctype_digit($code)) {
                $codes[$code] = $code;
            }
        }

        return array_values($codes);
    }

    private function saveCodes(int $userid, array $codes): void
    {
        global $crypt;

        $this->app->sql->exec('DELETE FROM ' . $this->app->users . '_backupcodes WHERE userid=?', [$userid]);
        foreach ($codes as $code) {
            $this->app->sql->exec('INSERT INTO ' . $this->app->users . '_backupcodes (userid, code, is_used, time_used, time_creat) VALUES (?, ?, 0, 0, ?)', [$userid, $crypt->encryptDeterministic($code), NV_CURRENTTIME]);
        }
    }

    /**
     * Email báo thay đổi bảo mật, cùng mẫu với module two-step-verification
     */
    private static function tell(Member $member, $template): void
    {
        if ($member->email === '') {
            return;
        }
        $row = $member->row;
        nv_sendmail_template_async([NV_2STEP_VERIFICATION_MODULE, $template], [[
            'to' => $member->email,
            'data' => [
                'greeting_user' => greeting_for_user_create($member->username, $row['first_name'], $row['last_name'], $row['gender']),
                'Home' => urlRewriteWithDomain(NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA, NV_MY_DOMAIN),
                'time' => nv_datetime_format(NV_CURRENTTIME, 1, 0),
                'ip' => NV_CLIENT_IP,
                'browser' => nv_htmlspecialchars(NV_USER_AGENT),
                'link' => urlRewriteWithDomain(NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=' . NV_2STEP_VERIFICATION_MODULE, NV_MY_DOMAIN)
            ]
        ]]);
    }
}
