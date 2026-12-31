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
 * Mở tài khoản và đặt lại mật khẩu qua email
 */
final class Register
{
    private const CODE_SECONDS = 600;
    private const CODE_TRIES = 5;

    public function __construct(private App $app)
    {
    }

    /**
     * Phải xác minh email trước khi mở tài khoản: theo cài đặt của console, hoặc module users bắt kích hoạt qua email
     */
    public function mustVerify(): bool
    {
        global $global_config;

        return $this->app->options->on('EmailVerificationEnabled') or (int) $global_config['allowuserreg'] === 2;
    }

    /**
     * Vì sao lúc này không mở tài khoản mới được, trống là được
     */
    private function closed(): string
    {
        global $global_config;

        if (empty($global_config['allowuserreg']) or !$this->app->options->on('RegisterEnabled')) {
            return 'New user registration is turned off';
        }

        return $this->app->options->on('PasswordRegisterEnabled') ? '' : 'Registration with a password is turned off';
    }

    private static function address(string $text): string
    {
        return mb_strtolower(trim($text), 'UTF-8');
    }

    /**
     * Vì sao địa chỉ này không dùng được, trống là dùng được. Không nói địa chỉ đã có tài khoản
     */
    public function addressProblem(string $address): string
    {
        if (nv_check_valid_email($address) !== '' or strlen($address) > 100) {
            return 'Invalid email address';
        }
        [$left, $domain] = explode('@', $address);
        $options = $this->app->options;
        if ($options->on('EmailDomainRestrictionEnabled')) {
            $known = array_map(fn ($d) => strtolower(trim($d)), preg_split('/[,\n]/', $options->get('EmailDomainWhitelist')));
            if (!in_array($domain, $known, true)) {
                return 'This email domain or address format is not allowed';
            }
        }
        if ($options->on('EmailAliasRestrictionEnabled') and preg_match('/[+.]/', $left)) {
            return 'This email domain or address format is not allowed';
        }

        return '';
    }

    /**
     * Mỗi địa chỉ 2 email trong 30 giây, cả site 20 email
     */
    public function slowDown(string $address): void
    {
        $sid = substr(Text::digest($address), 0, 32);
        if ($this->app->flows->count('mail.ask', $sid) >= 2 or $this->app->flows->count('mail.ask') >= 20) {
            Stop::refuse('Please wait before requesting another verification code.', 429);
        }
        $this->app->flows->open('mail.ask', 0, [], 30, $sid);
    }

    private function keepCode(string $kind, string $address, string $code): void
    {
        $this->app->flows->close($kind, $address);
        $this->app->flows->keep($kind, $address, 0, ['hash' => Text::digest($code)], self::CODE_SECONDS);
    }

    private function codeFits(string $kind, string $address, string $code): bool
    {
        $kept = $this->app->flows->find($kind, $address);
        if ($kept === null or $kept['tries'] >= self::CODE_TRIES) {
            return false;
        }
        if (hash_equals($kept['data']['hash'], Text::digest($code))) {
            return true;
        }
        $this->app->flows->miss($kind, $address);

        return false;
    }

    /**
     * GET /api/verification?email=
     */
    public function sendCode(): Reply
    {
        Guard::captcha($this->app, 'r');
        $why = $this->closed();
        if ($why !== '') {
            return Reply::refuse($why);
        }
        if (!$this->mustVerify()) {
            return Reply::refuse('Email verification for registration is disabled');
        }
        $address = self::address($this->app->req->query('email'));
        $why = $this->addressProblem($address);
        if ($why !== '') {
            return Reply::refuse($why);
        }
        $this->slowDown($address);
        // Địa chỉ đã có tài khoản vẫn nhận cùng câu trả lời
        $kept = $address;
        if (nv_check_email_reg($kept) === '') {
            $code = Text::digits();
            $this->keepCode('mail.register', $address, $code);
            Mail::code(Mail::lang($this->app->req), $address, $this->app->options->get('SystemName'), $code);
        }

        return Reply::ok();
    }

    /**
     * Site đã đủ số thành viên cho phép thì trả câu báo, còn chỗ thì trống
     */
    public function full(): string
    {
        global $global_config, $nv_Lang;

        $most = (int) $global_config['max_user_number'];
        if ($most <= 0) {
            return '';
        }
        $site = (int) $global_config['idsite'];
        $has = (int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->app->users . ($site > 0 ? ' WHERE idsite=' . $site : ''));

        return $has < $most ? '' : Guard::plain($nv_Lang->getGlobal('limit_user_number', $most));
    }

    public function register(): Reply
    {
        global $global_config, $crypt;

        $why = $this->closed();
        if ($why !== '') {
            return Reply::refuse($why);
        }
        $auth = new Auth($this->app);
        // Module users có trường riêng bắt buộc thì form của console không hỏi đủ, dùng form của site
        $custom = $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->app->users . '_field WHERE required=1 AND show_register=1 AND is_system=0');
        if (Auth::mustUseSite() or $custom) {
            return Reply::redirect($auth->siteUrl('register'), 'Redirecting');
        }
        $why = $this->full();
        if ($why !== '') {
            return Reply::refuse($why);
        }

        $req = $this->app->req;
        $name = $req->title('username', 100);
        $password = $req->title('password');
        $why = nv_check_username_reg($name) ?: nv_check_valid_pass($password, $global_config['nv_upassmax'], $global_config['nv_upassmin']);
        if ($why !== '') {
            return Reply::refuse(Guard::plain($why));
        }

        $verified = $this->mustVerify();
        if ($verified) {
            $typed = self::address($req->str('email'));
            $code = trim($req->str('verification_code'));
            if ($typed === '' or $code === '') {
                return Reply::refuse('Email verification is enabled, please enter email address and verification code');
            }
            $why = $this->addressProblem($typed);
            if ($why !== '') {
                return Reply::refuse($why);
            }
            if (!$this->codeFits('mail.register', $typed, $code)) {
                return Reply::refuse('Verification code is incorrect or has expired');
            }
            $email = $typed;
            $why = nv_check_email_reg($email);
            if ($why !== '') {
                return Reply::refuse(Guard::plain($why));
            }
            if (!$this->app->flows->close('mail.register', $typed)) {
                return Reply::refuse('Verification code is incorrect or has expired');
            }
        } else {
            Guard::captcha($this->app, 'r');
            $email = strtolower(Text::random(24)) . Member::NO_EMAIL;
        }

        $hash = $crypt->hash_password($password, $global_config['hashprefix']);
        $inviter = $this->app->members->inviterOf($req->str('aff_code'));
        if ((int) $global_config['allowuserreg'] === 3) {
            return $this->askAdmin($name, $hash, $email);
        }
        $this->create($name, $hash, $email, $verified, $inviter);

        return Reply::ok();
    }

    /**
     * Mở tài khoản cho người lần đầu đăng nhập bằng dịch vụ khác, chưa có mật khẩu
     *
     * @param array $who login, name, email mà dịch vụ cho biết
     */
    public function byService(string $service, string $slug, array $who, string $aff): int
    {
        global $global_config;

        // Chế độ quản trị duyệt thì phải đăng ký bằng form để quản trị xem trước
        if (!in_array((int) $global_config['allowuserreg'], [1, 2], true) or !$this->app->options->on('RegisterEnabled')) {
            Stop::refuse('New user registration has been disabled by administrator');
        }
        $why = $this->full();
        if ($why !== '') {
            Stop::refuse($why);
        }
        $email = self::address($who['email']);
        if ($email !== '' and nv_check_valid_email($email) === '' and strlen($email) <= 100) {
            // Không coi địa chỉ là bằng chứng: chủ tài khoản phải tự liên kết
            if ($this->app->members->first('u.email=?', [$email]) !== null) {
                Stop::refuse('Email address is already in use');
            }
            $why = nv_check_email_reg($email);
            if ($why !== '') {
                Stop::refuse(Guard::plain($why));
            }
        } else {
            $email = strtolower(Text::random(24)) . Member::NO_EMAIL;
        }
        $name = trim($who['login']);
        if ($name === '' or strlen($name) > 20 or nv_check_username_reg($name) !== '') {
            $name = $slug . '_' . ((int) $this->app->sql->val('SELECT MAX(userid) FROM ' . $this->app->users) + 1);
        }
        $shown = trim(preg_replace('/[\x00-\x1f\x7f]/', '', mb_scrub($who['name']))) ?: ($who['login'] ?: $service . ' User');
        $id = $this->create($name, '', $email, false, $this->app->members->inviterOf($aff));
        $this->app->members->update($id, ['display_name' => mb_strcut($shown, 0, 60)]);

        return $id;
    }

    /**
     * Thêm tài khoản đã kích hoạt, cùng các việc mà trang đăng ký của module users làm
     */
    public function create(string $name, string $hash, string $email, bool $verified, int $inviter, bool $gift = true): int
    {
        global $global_config, $global_users_config, $nv_Cache;

        $group = !empty($global_users_config['active_group_newusers']) ? 7 : 4;
        try {
            $userid = $this->app->sql->insert($this->app->users, [
                'group_id' => $group,
                'username' => $name,
                'md5username' => nv_md5safe($name),
                'password' => $hash,
                'email' => $email,
                'first_name' => $name,
                'last_name' => '',
                'gender' => 'N',
                'photo' => '',
                'birthday' => 0,
                'sig' => '',
                'regdate' => NV_CURRENTTIME,
                'question' => '',
                'answer' => '',
                'passlostkey' => '',
                'view_mail' => 0,
                'remember' => 1,
                'in_groups' => (string) $group,
                'active' => 1,
                'checknum' => '',
                'last_login' => 0,
                'last_ip' => '',
                'last_agent' => '',
                'last_openid' => '',
                'idsite' => (int) $global_config['idsite'],
                'pass_creation_time' => NV_CURRENTTIME,
                'pass_reset_request' => 0,
                'email_creation_time' => NV_CURRENTTIME,
                'email_verification_time' => $verified ? NV_CURRENTTIME : -1,
                'active_obj' => $verified ? 'EMAIL' : 'SYSTEM'
            ]);
        } catch (\PDOException $e) {
            // Hai người cùng đăng ký một tên trong một lúc
            if ($e->getCode() === '23000') {
                Stop::refuse('Username already exists or has been deleted');
            }
            throw $e;
        }
        userInfoTabDb(['userid' => $userid]);
        $this->app->sql->exec('UPDATE ' . $this->app->users . '_groups SET numbers=numbers+1 WHERE group_id=?', [$group]);

        $this->app->members->update($userid, ['display_name' => $name, 'inviter_id' => $inviter]);
        if ($inviter) {
            $this->app->sql->exec('UPDATE ' . $this->app->table . '_members SET aff_count=aff_count+1 WHERE userid=?', [$inviter]);
        }
        $gift && (new Funds($this->app))->welcome($userid, $inviter);
        if (!str_ends_with($email, Member::NO_EMAIL)) {
            nv_sendmail_template_async(['users', Emails::NEW_INFO], [[
                'to' => $email,
                'data' => [
                    'first_name' => $name,
                    'last_name' => '',
                    'username' => $name,
                    'email' => $email,
                    'gender' => 'N',
                    'link' => NV_MY_DOMAIN . $this->app->base,
                    'lang' => NV_LANG_INTERFACE
                ]
            ]], NV_LANG_INTERFACE);
        }
        $nv_Cache->delMod('users');
        if (nv_function_exists('nv_user_register_callback')) {
            /** @disregard P1010 */
            nv_user_register_callback($userid); // phpcs:ignore
        }

        return $userid;
    }

    /**
     * Module users đặt chế độ quản trị duyệt: đưa vào danh sách chờ
     */
    private function askAdmin(string $name, string $hash, string $email): Reply
    {
        global $global_config, $nv_Lang;

        $userid = $this->app->sql->insert($this->app->users . '_reg', [
            'username' => $name,
            'md5username' => nv_md5safe($name),
            'password' => $hash,
            'email' => $email,
            'first_name' => $name,
            'last_name' => '',
            'gender' => 'N',
            'birthday' => 0,
            'sig' => '',
            'regdate' => NV_CURRENTTIME,
            'question' => '',
            'answer' => '',
            'checknum' => '',
            'users_info' => '',
            'openid_info' => '',
            'idsite' => (int) $global_config['idsite']
        ]);
        nv_insert_notification('users', 'contact_new', ['title' => $name], $userid, 0, 0, 1);

        return Reply::refuse(Guard::plain($nv_Lang->getModule('account_register_to_admin')));
    }

    /**
     * GET /api/reset_password?email=
     */
    public function sendReset(): Reply
    {
        Guard::captcha($this->app, 'p');
        if (!$this->app->options->on('PasswordLoginEnabled')) {
            return Reply::refuse('Password login has been disabled by administrator');
        }
        $address = self::address($this->app->req->query('email'));
        if (nv_check_valid_email($address) !== '' or str_ends_with($address, Member::NO_EMAIL)) {
            return Reply::refuse('Invalid parameters');
        }
        if (Auth::mustUseSite()) {
            return Reply::redirect((new Auth($this->app))->siteUrl('lostpass'), 'Redirecting');
        }
        $this->slowDown($address);
        if ($this->app->members->first('u.email=? AND u.active=1', [$address]) !== null) {
            $code = Text::random(32);
            $this->keepCode('mail.reset', $address, $code);
            $link = NV_MY_DOMAIN . $this->app->base . '/user/reset?email=' . rawurlencode($address) . '&token=' . $code;
            Mail::reset(Mail::lang($this->app->req), $address, $this->app->options->get('SystemName'), $link);
        }

        return Reply::ok();
    }

    /**
     * Đổi mã trong liên kết lấy mật khẩu mới và kết thúc mọi phiên
     */
    public function reset(): Reply
    {
        global $global_config;

        if (!$this->app->options->on('PasswordLoginEnabled') or Auth::mustUseSite()) {
            return Reply::refuse('Password login has been disabled by administrator');
        }
        $address = self::address($this->app->req->str('email'));
        $token = $this->app->req->str('token');
        if ($address === '' or $token === '') {
            return Reply::refuse('Invalid parameters');
        }
        $member = $this->app->members->first('u.email=? AND u.active=1', [$address]);
        if ($member === null or !$this->codeFits('mail.reset', $address, $token) or !$this->app->flows->close('mail.reset', $address)) {
            return Reply::refuse('Password reset link is invalid or has expired');
        }
        // Đủ chữ hoa, chữ thường, số và ký tự đặc biệt để qua mọi mức quy định mật khẩu của NukeViet
        $length = min(max(12, (int) $global_config['nv_upassmin']), max((int) $global_config['nv_upassmax'], 5));
        $password = Text::random($length - 4) . 'Aa' . random_int(0, 9) . '-';
        Account::setPassword($this->app, $member, $password, false);
        $this->app->sessions->endOthers($member->id);

        return Reply::data($password);
    }
}
