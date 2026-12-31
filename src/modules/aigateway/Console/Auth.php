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

use NukeViet\Core\Blocker;
use NukeViet\Core\LoginTracker;

/**
 * Đăng nhập bằng tài khoản của module users, theo đúng các bước của modules/users/funcs/login.php
 */
final class Auth
{
    private const FLOW_SECONDS = 300;
    private const WRONG = 'Username or password is incorrect, or user has been banned';

    public function __construct(private App $app)
    {
    }

    /**
     * Site giao việc đăng nhập cho diễn đàn hoặc máy chủ SSO thì chuyển sang trang của NukeViet
     */
    public static function mustUseSite(): bool
    {
        return defined('NV_IS_USER_FORUM') or defined('SSO_SERVER') or defined('SSO_CLIENT_DOMAIN');
    }

    /**
     * Trang của module users, xong việc thì quay về console
     */
    public function siteUrl(string $op, string $module = 'users', string $more = ''): string
    {
        return nv_url_rewrite(NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=' . $module . '&' . NV_OP_VARIABLE . '=' . $op . $more . '&nv_redirect=' . nv_redirect_encrypt(NV_MY_DOMAIN . $this->app->base . '/dashboard'), true);
    }

    private function blocker(): Blocker
    {
        global $global_config;

        $blocker = new Blocker(NV_ROOTDIR . '/' . NV_LOGS_DIR . '/ip_logs', NV_CLIENT_IP);
        $blocker->trackLogin([$global_config['login_number_tracking'], $global_config['login_time_tracking'], $global_config['login_time_ban']], $global_config['is_login_blocker']);

        return $blocker;
    }

    public function login(): Reply
    {
        global $global_config, $nv_Lang, $nv_Request, $crypt, $module_data;

        if (!$global_config['allowuserlogin'] or !$this->app->options->on('PasswordLoginEnabled')) {
            return Reply::refuse('Password login has been disabled by administrator');
        }
        if (self::mustUseSite()) {
            return Reply::redirect($this->siteUrl('login'), 'Redirecting');
        }
        $name = $this->app->req->title('username', 100);
        $password = $this->app->req->title('password');
        if ($name === '' or $password === '') {
            return Reply::refuse('Invalid parameters');
        }
        Guard::captcha($this->app, 'l');

        $blocker = $this->blocker();
        $tracking = !empty($global_config['login_number_tracking']);
        if ($tracking and $blocker->is_blocklogin($name)) {
            return Reply::refuse(Guard::plain($nv_Lang->getGlobal('userlogin_blocked', $global_config['login_number_tracking'], nv_datetime_format($blocker->login_block_end, 1))));
        }

        $method = (preg_match('/^([^0-9]+[a-z0-9\_]+)$/', $global_config['login_name_type']) and module_file_exists('users/methods/' . $global_config['login_name_type'] . '.php')) ? $global_config['login_name_type'] : 'username';
        // Ô đăng nhập của console ghi "Username or Email" nên site chỉ dùng tên đăng nhập thì ở đây nhận thêm email
        if ($method === 'username' and module_file_exists('users/methods/email_username.php')) {
            $method = 'email_username';
        }
        require_once NV_ROOTDIR . '/modules/users/methods/' . $method . '.php';
        $row = check_user_login($name);
        $waiting = empty($row) ? check_user_login($name, true) : false;

        $tracker = Guard::tracker();
        $key = LoginTracker::getKey(empty($row) ? null : (int) $row['userid'], $name);
        $asked = in_array('l', explode(',', (string) $global_config['captcha_area']), true) && nv_module_captcha('users') !== '';
        if (!$asked and $this->app->site->turnstileKey() === '' and $tracker->isRequired($key)) {
            Guard::captcha($this->app, 'l', true);
        }

        if (!empty($waiting) and $crypt->validate_password($password, $waiting['password'])) {
            $tracker->reset($key);
            $nv_Request->set_Session($module_data . '_preactivation_verified', json_encode(['username' => $waiting['username'], 'email' => $waiting['email'], 'time' => NV_CURRENTTIME], NV_JSON_ENCODE));

            return Reply::redirect($this->siteUrl('lostactivelink', 'users', '&autosubmit=1'), Guard::plain($nv_Lang->getModule('account_waiting_activation')));
        }
        if (empty($row) or !$crypt->validate_password($password, $row['password'])) {
            $tracking && $blocker->set_loginFailed($name, NV_CURRENTTIME);
            $tracker->fail($key);

            return Reply::refuse(self::WRONG);
        }
        $tracker->reset($key);
        if (empty($row['active'])) {
            return Reply::refuse(self::WRONG);
        }
        $blocker->reset_trackLogin($name);

        return $this->letIn($row, 'password');
    }

    /**
     * Đã đúng mật khẩu hoặc đúng tài khoản ở dịch vụ khác: hỏi mã 2 bước hay passkey nếu tài khoản có, không thì mở phiên
     */
    public function letIn(array $row, string $method): Reply
    {
        $ways = (new Proofs($this->app))->steps((int) $row['userid'], !empty($row['active2step']));
        if (!$ways) {
            return $this->open($row, $method);
        }
        if (!array_filter($ways, fn ($way) => $way['available'])) {
            return Reply::problem('SECURITY_METHOD_UNAVAILABLE', 'This verification method is currently unavailable.');
        }
        $flow = $this->app->flows->open('login', (int) $row['userid'], ['method' => $method], self::FLOW_SECONDS);

        return Reply::data([
            'require_verification' => true,
            'flow_token' => $flow,
            'expires_at' => time() + self::FLOW_SECONDS,
            'methods' => $ways
        ]);
    }

    /**
     * Bước 2 của đăng nhập
     */
    public function loginCode(): Reply
    {
        $token = $this->app->req->str('flow_token');
        $code = $this->app->req->str('code');
        $method = $this->app->req->str('method');
        if ($token === '' or $code === '') {
            return Reply::refuse('Invalid parameters');
        }
        if ($method !== '' and $method !== '2fa') {
            return Proofs::wrongMethod();
        }
        $flow = $this->app->flows->find('login', $token);
        $row = $flow === null ? null : $this->app->sql->row('SELECT * FROM ' . $this->app->users . ' WHERE userid=?', [$flow['userid']]);
        if ($row === null) {
            return Reply::problem('AUTH_FLOW_INVALID', 'Verification flow expired');
        }
        if (empty($row['active'])) {
            return Reply::refuse('User has been banned');
        }
        (new TwoStep($this->app))->check($row, $code, false);

        return $this->finish($row, $flow, $token);
    }

    /**
     * Xong bước 2: dùng mã đang chờ rồi mở phiên
     */
    public function finish(array $row, array $flow, string $token): Reply
    {
        if (!$this->app->flows->close('login', $token)) {
            return Reply::problem('AUTH_FLOW_INVALID', 'Verification flow expired');
        }

        return $this->open($row, $flow['data']['method']);
    }

    /**
     * Ghi nhận đăng nhập ở NukeViet rồi mở phiên console
     *
     * @param string $passkey Tên của passkey vừa dùng để đăng nhập
     */
    public function open(array $row, string $method, string $passkey = ''): Reply
    {
        global $global_config;

        $userid = (int) $row['userid'];
        // Trình duyệt đang đăng nhập quản trị bằng tài khoản khác thì kết thúc phiên đó, để cookie chỉ còn một người
        if ($this->app->visitor !== null and $this->app->visitor['userid'] !== $userid) {
            $this->endVisitor();
        }
        $passkey === '' ? validUserLog($row, 1) : validUserLog($row, 1, ['nickname' => $passkey], 6);

        $global2step = (int) $global_config['two_step_verification'];
        if (empty($row['active2step'])) {
            $required = in_array($global2step, [2, 3], true) || nv_user_groups($row['in_groups'], true)[1];
            if ($required) {
                return Reply::redirect($this->siteUrl('setup', NV_2STEP_VERIFICATION_MODULE), 'Two-factor authentication is required');
            }
        }

        $change = $this->changePassword((int) $row['pass_reset_request'], (int) $row['pass_creation_time']);
        if ($change !== null) {
            return $change;
        }
        $member = $this->app->members->find($userid);

        return $this->app->sessions->open($member, NV_CURRENTTIME, $this->mayManage($row), $method);
    }

    /**
     * Tài khoản quản trị đăng nhập ở đây có quyền quản trị console khi qua được các lớp bảo vệ trang quản trị của NukeViet:
     * danh sách IP, tường lửa và xác thực 2 bước
     */
    private function mayManage(array $row): bool
    {
        global $global_config;

        if ($this->app->members->adminRole((int) $row['userid']) === Member::ROLE_USER) {
            return false;
        }
        if (empty($row['active2step']) and in_array((int) $global_config['two_step_verification'], [1, 3], true)) {
            return false;
        }
        if (!function_exists('nv_admin_checkip')) {
            require_once NV_ROOTDIR . '/includes/core/admin_access.php';
        }

        return nv_admin_checkip() && nv_admin_checkfirewall();
    }

    /**
     * Đến hạn đổi mật khẩu, hoặc quản trị viên yêu cầu đổi, thì chuyển sang trang đổi mật khẩu như index.php làm
     */
    private function changePassword(int $asked, int $since): ?Reply
    {
        global $global_config;

        if ($asked !== 1 and (empty($global_config['pass_timeout']) or $since + (int) $global_config['pass_timeout'] >= NV_CURRENTTIME)) {
            return null;
        }

        return Reply::redirect($this->siteUrl('editinfo/password'), 'Password change required');
    }

    public function refresh(): Reply
    {
        $visitor = $this->app->visitor;
        if ($visitor === null) {
            return Reply::unauthorized('Unauthorized');
        }

        return $this->changePassword($visitor['asked'], $visitor['since']) ?? $this->app->sessions->refresh($visitor['userid'], $visitor['logtime'], $visitor['admin']);
    }

    public function logout(): Reply
    {
        $this->app->sessions->endToken();
        if ($this->app->visitor !== null) {
            $this->endVisitor();
        }

        return Reply::ok();
    }

    private function endVisitor(): void
    {
        if ($this->app->visitor['admin']) {
            nv_admin_logout();
        }
        $this->app->sessions->endHere($this->app->visitor['userid']);
        \NukeViet\Core\User::unset_userlogin_hash();
    }
}
