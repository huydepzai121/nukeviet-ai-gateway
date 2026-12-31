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
 * Xác nhận lại trước thao tác nhạy cảm: nhập mật khẩu hoặc mã 2 bước, nhận một mã dùng một lần cho đúng thao tác đó
 */
final class Proofs
{
    private const SECONDS = 300;
    private const SCOPES = [
        'account.binding.bind', 'account.binding.unbind', 'admin.user.binding.clear',
        'admin.user.create', 'admin.user.update', 'admin.user.delete', 'admin.user.manage', 'admin.user.2fa.disable',
        'admin.user.passkey.reset', 'passkey.register', 'passkey.delete',
        'account.delete', 'access_token.generate', 'access_token.update', 'access_token.revoke',
        '2fa.setup', '2fa.disable', '2fa.backup_codes.regenerate'
    ];
    private const CONTEXT = ['user_id' => 0, 'action' => '', 'role' => 0, 'provider' => '', 'email' => '', 'provider_id' => 0, 'binding_type' => '', 'code' => '', 'scopes' => [], 'expires_at' => 0, 'token_id' => 0];

    public function __construct(private App $app)
    {
    }

    public static function isScope(string $scope): bool
    {
        return in_array($scope, self::SCOPES, true);
    }

    public static function wrongScope(): Reply
    {
        return Reply::problem('SECURITY_PROOF_SCOPE_MISMATCH', 'Verification does not match this action.');
    }

    public static function wrongMethod(): Reply
    {
        return Reply::problem('SECURITY_PROOF_METHOD_MISMATCH', 'This verification method is not allowed for this action.');
    }

    /**
     * Một cách viết duy nhất cho mỗi thao tác
     */
    public static function context(array $given): string
    {
        $out = [];
        foreach (self::CONTEXT as $name => $empty) {
            $value = $given[$name] ?? $empty;
            if (gettype($value) !== gettype($empty)) {
                Stop::refuse('Invalid parameters');
            }
            if (is_array($value)) {
                sort($value, SORT_STRING);
            }
            $out[$name] = $value;
        }

        return Reply::encode($out);
    }

    public function methods(Member $me): Reply
    {
        $scope = $this->app->req->query('scope');
        if (!in_array($scope, self::SCOPES, true)) {
            return self::wrongScope();
        }
        $coded = !empty($me->row['active2step']);
        if ($scope === '2fa.setup' and $coded) {
            return Reply::problem('TWOFA_ALREADY_ENABLED', 'Two-factor authentication is already enabled.');
        }
        if (($scope === '2fa.disable' or $scope === '2fa.backup_codes.regenerate') and !$coded) {
            return Reply::problem('TWOFA_NOT_ENABLED', 'Two-factor authentication is not enabled.');
        }
        $keys = new Passkeys($this->app);
        $ways = $this->steps($me->id, $coded);
        $services = [];
        if (!$ways and ($scope !== 'passkey.delete' or $keys->has($me->id))) {
            if ($me->row['password'] !== '') {
                $ways[] = ['method' => 'password', 'available' => true];
            } else {
                $services = (new Oauth($this->app))->proving($me);
                $ways[] = $services ? ['method' => 'oauth', 'available' => true] : ['method' => 'oauth', 'available' => false, 'reason' => 'No linked OAuth provider is available.'];
            }
        }
        if ($scope === 'passkey.register' and !$keys->on()) {
            $ways = array_map(fn ($way) => ['method' => $way['method'], 'available' => false, 'reason' => $way['reason'] ?? Passkeys::OFF], $ways);
        }

        return Reply::data(['scope' => $scope, 'methods' => $ways, 'oauth_providers' => $services, 'password_encryption_enabled' => false]);
    }

    /**
     * Những cách xác nhận ngoài mật khẩu mà người này đã đặt. Site tắt đăng nhập bằng passkey thì passkey không tính, để
     * người đã tạo khóa ở trang của module users không bị chặn
     *
     * @param bool $coded Đã bật xác thực 2 bước
     * @return array[]
     */
    public function steps(int $userid, bool $coded): array
    {
        $ways = $coded ? [(new TwoStep($this->app))->way($userid)] : [];
        if ((new Passkeys($this->app))->helps($userid)) {
            $ways[] = ['method' => 'passkey', 'available' => true];
        }

        return $ways;
    }

    /**
     * Người này không có gì ở đây để xác nhận, nên phải dùng tài khoản đã liên kết ở dịch vụ khác
     */
    public function byService(Member $me): bool
    {
        return $me->row['password'] === '' && !$this->steps($me->id, !empty($me->row['active2step']));
    }

    public function verify(Member $me): Reply
    {
        $scope = $this->app->req->str('scope');
        $method = $this->app->req->str('method');
        if (!in_array($scope, self::SCOPES, true)) {
            return self::wrongScope();
        }
        if ($method === 'passkey' or $method === 'oauth') {
            return Reply::problem('SECURITY_VERIFICATION_FLOW_REQUIRED', 'This verification method requires its dedicated verification flow.');
        }
        $coded = !empty($me->row['active2step']);
        if ($method !== ($this->steps($me->id, $coded)[0]['method'] ?? 'password')) {
            return self::wrongMethod();
        }
        $given = $this->app->req->body()['context'] ?? [];
        $context = self::context(is_array($given) ? $given : []);
        if ($coded) {
            (new TwoStep($this->app))->check($me->row, $this->app->req->str('code'), $scope === '2fa.backup_codes.regenerate');
        } else {
            $this->password($me, $this->app->req->title('password'));
        }

        return $this->give($me, $method, $scope, $context);
    }

    /**
     * Mã xác nhận cho đúng một thao tác của phiên này
     *
     * @param string $context Kết quả của context()
     */
    public function give(Member $me, string $method, string $scope, string $context): Reply
    {
        $token = $this->app->flows->open('proof', $me->id, ['scope' => $scope, 'context' => $context], self::SECONDS, $this->app->sessions->sid());

        return Reply::data(['proof_token' => $token, 'expires_at' => time() + self::SECONDS, 'method' => $method, 'scope' => $scope]);
    }

    /**
     * Kiểm tra mật khẩu của người đang đăng nhập, sai 5 lần thì khóa bước này 5 phút
     */
    public function password(Member $me, string $password, ?Reply $refusal = null): void
    {
        global $crypt;

        $tracker = Guard::strict();
        $key = LoginTracker::getScopeKey('pwd', $me->id);
        if ($tracker->isRequired($key)) {
            Stop::problem('SECURITY_VERIFICATION_LOCKED', 'Too many attempts. Please try again later.');
        }
        if ($me->row['password'] === '' or !$crypt->validate_password($password, $me->row['password'])) {
            $tracker->fail($key);
            throw new Stop($refusal ?? Reply::problem('SECURITY_VERIFICATION_FAILED', 'Verification failed. Please try again.'));
        }
        $tracker->reset($key);
    }

    /**
     * Dùng mã xác nhận của yêu cầu, không có mã đúng thao tác này thì dừng
     */
    public function need(string $scope, array $context = []): void
    {
        $token = $this->app->req->header('X-Security-Proof');
        $proof = $token === '' ? null : $this->app->flows->find('proof', $token);
        if ($proof === null or $proof['sid'] !== $this->app->sessions->sid() or $proof['data'] !== ['scope' => $scope, 'context' => self::context($context)] or !$this->app->flows->close('proof', $token)) {
            throw new Stop(Reply::json(403, ['code' => 'SECURITY_PROOF_REQUIRED', 'message' => 'Additional verification required', 'success' => false]));
        }
    }
}
