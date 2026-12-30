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

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use NukeViet\Module\aigateway\Relay\Call;

/**
 * Đăng nhập bằng GitHub, Discord, Linux DO, OpenID Connect, Telegram, WeChat hoặc nhà cung cấp tự thêm, liên kết
 * tài khoản ở đó với tài khoản của site, và dùng nó để xác nhận một thao tác.
 *
 * Trình duyệt xin một state, sang trang của dịch vụ rồi quay lại /oauth/<tên> kèm code. Giao diện đưa code cho
 * GET /api/oauth/<tên>, máy chủ đổi code lấy mã truy cập và hỏi đó là ai.
 */
final class Oauth
{
    /** Dịch vụ có sẵn, theo thứ tự giao diện hiện */
    public const BUILT_IN = ['github', 'discord', 'oidc', 'linuxdo', 'telegram'];
    private const SWITCHES = [
        'github' => 'GitHubOAuthEnabled', 'discord' => 'discord.enabled', 'oidc' => 'oidc.enabled', 'linuxdo' => 'LinuxDOOAuthEnabled', 'telegram' => 'TelegramOAuthEnabled', 'wechat' => 'WeChatAuthEnabled'
    ];
    private const SECONDS = 600;
    private const MISMATCH = 'State parameter is empty or mismatched';
    private const LOST = 'Failed to get user information';
    private const WECHAT_OFF = 'WeChat login and registration has not been enabled by administrator';
    private const WECHAT_LOST = 'Unable to connect to WeChat server, please try again later';
    private const TELEGRAM_OFF = 'Telegram OAuth is not configured or enabled. Please contact your administrator.';

    private Bindings $bindings;

    public function __construct(private App $app)
    {
        $this->bindings = new Bindings($app);
    }

    /**
     * Địa chỉ của bản giả lập dùng khi thử, không có thì là địa chỉ thật
     */
    private function at(string $path, string $real): string
    {
        $base = $this->app->options->get('kept.oauth_stand_in');

        return $base === '' ? $real : $base . '/' . $path;
    }

    /**
     * Site cho đăng nhập ngay trong console: không giao việc đó cho diễn đàn hoặc máy chủ SSO, và không khóa đăng nhập
     */
    private static function allowed(): bool
    {
        global $global_config;

        return !empty($global_config['allowuserlogin']) && !Auth::mustUseSite();
    }

    /**
     * Một dịch vụ và khóa ghi trong bảng liên kết
     *
     * @return array|null slug, key, name, on, id, secret, token, user, realm
     */
    private function provider(string $slug): ?array
    {
        $o = $this->app->options;
        $get = fn (string $name) => trim($o->get($name));
        $made = match ($slug) {
            'github' => ['GitHub', $get('GitHubClientId'), $get('GitHubClientSecret'), $this->at('github/token', 'https://github.com/login/oauth/access_token'), $this->at('github/user', 'https://api.github.com/user')],
            'discord' => ['Discord', $get('discord.client_id'), $get('discord.client_secret'), $this->at('discord/token', 'https://discord.com/api/v10/oauth2/token'), $this->at('discord/user', 'https://discord.com/api/v10/users/@me')],
            'oidc' => [$this->oidcName(), $get('oidc.client_id'), $get('oidc.client_secret'), $get('oidc.token_endpoint'), $get('oidc.user_info_endpoint')],
            'linuxdo' => ['Linux DO', $get('LinuxDOClientId'), $get('LinuxDOClientSecret'), $this->at('linuxdo/token', 'https://connect.linux.do/oauth2/token'), $this->at('linuxdo/user', 'https://connect.linux.do/api/user')],
            'telegram' => ['Telegram', $get('telegram.client_id'), $get('telegram.client_secret'), '', ''],
            'wechat' => ['WeChat', 'wechat', $get('WeChatServerAddress'), '', ''],
            default => null
        };
        $realm = null;
        if ($made === null) {
            $realms = new Realms($this->app);
            $realm = $realms->named($slug);
            if ($realm === null) {
                return null;
            }
            $made = [$realm['name'], $realm['client_id'], $realms->secret($realm), trim($realm['token_endpoint']), trim($realm['user_info_endpoint'])];
        }
        $on = $realm === null ? $o->on(self::SWITCHES[$slug]) : $realm['enabled'];
        if ($slug === 'telegram') {
            $on = $on && $this->telegramProblem() === null;
        }

        return ['slug' => $slug, 'key' => $realm === null ? $slug : 'realm:' . $realm['id'], 'on' => $on && self::allowed(), 'realm' => $realm]
            + array_combine(['name', 'id', 'secret', 'token', 'user'], $made);
    }

    public function oidcName(): string
    {
        return trim($this->app->options->get('oidc.display_name')) ?: 'OIDC';
    }

    /**
     * Dịch vụ có công tắc đang bật, cho trang đăng nhập
     */
    public function on(string $slug): bool
    {
        return $this->app->options->on(self::SWITCHES[$slug]) && self::allowed();
    }

    public function telegramReady(): bool
    {
        return $this->telegramProblem() === null;
    }

    /**
     * Khóa trong bảng liên kết còn dùng để đăng nhập được không
     */
    public function works(string $key): bool
    {
        if (str_starts_with($key, 'realm:')) {
            $realm = (new Realms($this->app))->find((int) substr($key, 6));

            return $realm !== null && $realm['enabled'] && self::allowed();
        }

        return $this->provider($key)['on'] ?? false;
    }

    /**
     * Ngoài mật khẩu và dịch vụ có công tắc $but thì còn cách nào để đăng nhập không
     */
    public function otherWaysIn(string $but): bool
    {
        foreach (self::SWITCHES as $slug => $switch) {
            if ($switch !== $but) {
                $p = $this->provider($slug);
                if ($p['on'] and $p['id'] !== '' and $p['secret'] !== '') {
                    return true;
                }
            }
        }

        return self::allowed() && (new Realms($this->app))->all(true);
    }

    /**
     * Các dịch vụ mà người này có thể dùng để xác nhận thao tác
     *
     * @return array<array{slug: string, name: string}>
     */
    public function proving(Member $me): array
    {
        $slugs = [...self::BUILT_IN, ...array_column((new Realms($this->app))->all(true), 'slug')];
        sort($slugs);
        $out = [];
        foreach ($slugs as $slug) {
            $p = $this->provider($slug);
            if ($p !== null and $p['on'] and $this->bindings->accountOf($me->id, $p['key']) !== '') {
                $out[] = ['slug' => $slug, 'name' => $p['name']];
            }
        }

        return $out;
    }

    /**
     * POST /api/oauth/state: mã dùng một lần cho đúng dịch vụ, mục đích và trình duyệt này
     */
    public function start(?Member $me): Reply
    {
        $req = $this->app->req;
        $intent = $req->str('intent');
        [$aff, $scope] = [$req->str('aff'), $req->str('scope')];
        $p = $this->provider($req->str('provider'));
        if (!in_array($intent, ['login', 'bind', 'verify'], true) or strlen($aff) > 32 or ($intent !== 'login' and $aff !== '') or ($intent !== 'verify' and $scope !== '') or $p === null or $p['slug'] === 'wechat') {
            return Reply::refuse('Invalid parameters');
        }
        // Địa chỉ mà trình duyệt đang dùng, giống hệt địa chỉ mà giao diện gửi cho dịch vụ
        $site = $req->header('Origin') ?: NV_MY_DOMAIN;
        $notes = ['slug' => $p['slug'], 'intent' => $intent, 'clid' => $this->app->clid, 'aff' => $aff, 'site' => rtrim($site, '/') . $this->app->base];
        if ($p['slug'] === 'telegram') {
            $no = $this->telegramProblem();
            if ($no !== null) {
                return $no;
            }
            $notes += ['verifier' => Text::random(64), 'client' => $p['id']];
        }
        if ($intent !== 'login') {
            if ($me === null) {
                return Reply::unauthorized('Sign in to bind an account');
            }
            $proofs = new Proofs($this->app);
            if ($intent === 'bind') {
                $proofs->need('account.binding.bind', ['provider' => $p['slug']]);
            } else {
                if (!Proofs::isScope($scope)) {
                    return Proofs::wrongScope();
                }
                if (!$proofs->byService($me)) {
                    return Proofs::wrongMethod();
                }
                if (!$p['on'] or $this->bindings->accountOf($me->id, $p['key']) === '') {
                    return Reply::problem('SECURITY_METHOD_UNAVAILABLE', 'This verification method is currently unavailable.');
                }
                $context = $req->body()['context'] ?? [];
                $notes += ['scope' => $scope, 'context' => Proofs::context(is_array($context) ? $context : [])];
            }
        }
        $state = $this->app->flows->open('oauth', $me !== null && $intent !== 'login' ? $me->id : 0, $notes, self::SECONDS, $intent === 'login' ? '' : $this->app->sessions->sid());
        $out = ['flow_token' => $state, 'expires_at' => time() + self::SECONDS];
        if ($p['slug'] === 'telegram') {
            $out['authorization_url'] = $this->telegramHome() . '/auth?' . http_build_query([
                'client_id' => $p['id'], 'code_challenge' => JWT::urlsafeB64Encode(hash('sha256', $notes['verifier'], true)), 'code_challenge_method' => 'S256',
                'redirect_uri' => $notes['site'] . '/oauth/telegram', 'response_type' => 'code', 'scope' => 'openid profile', 'state' => $state
            ], '', '&', PHP_QUERY_RFC3986);
        }

        return Reply::data($out);
    }

    /**
     * GET /api/oauth/<tên>
     */
    public function finish(string $slug): Reply
    {
        if ($slug === 'wechat') {
            return $this->wechatEnter();
        }
        $p = $this->provider($slug);
        if ($p === null) {
            return Reply::refuse('Unknown OAuth provider');
        }
        $req = $this->app->req;
        $state = $req->query('state');
        $flow = $this->app->flows->find('oauth', $state);
        if ($flow === null or $flow['data']['slug'] !== $slug or !hash_equals($flow['data']['clid'], $this->app->clid)) {
            return Reply::refuse(self::MISMATCH, 403);
        }
        $notes = $flow['data'];
        $me = null;
        if ($notes['intent'] !== 'login') {
            $me = $this->app->sessions->member();
            if ($me === null or $me->id !== $flow['userid'] or $this->app->sessions->sid() !== $flow['sid']) {
                return Reply::refuse(self::MISMATCH, 403);
            }
        }
        // Dùng xong ngay ở đây để một code không thử được hai lần
        if (!$this->app->flows->close('oauth', $state)) {
            return Reply::refuse(self::MISMATCH, 403);
        }
        if ($slug === 'telegram' and ($no = $this->telegramProblem()) !== null) {
            return $no;
        }
        if (!$p['on']) {
            return Reply::refuse($p['name'] . ' login and registration has not been enabled by administrator');
        }
        $told = $req->query('error');
        if ($told !== '') {
            return Reply::refuse(mb_strcut(mb_scrub($req->query('error_description') ?: $told), 0, 1000));
        }
        $code = $req->query('code');
        if ($code === '' or strlen($code) > 4096) {
            return Reply::refuse('Invalid authorization code');
        }
        $who = $slug === 'telegram' ? $this->telegramPerson($p, $code, $notes) : $this->person($p, $code, $notes);
        $reply = is_array($who) ? $this->settle($p, $who, $notes, $me) : $who;
        if ($notes['intent'] === 'bind') {
            (new Audit($this->app))->linked($me, $slug, self::worked($reply));
        }

        return $reply;
    }

    private static function worked(Reply $reply): bool
    {
        return (json_decode($reply->body, true)['success'] ?? false) === true;
    }

    /**
     * Đổi code lấy mã truy cập rồi hỏi đó là ai
     *
     * @return array|Reply id, login, name, email, trust, hoặc lời từ chối
     */
    private function person(array $p, string $code, array $notes): array|Reply
    {
        $away = Reply::refuse('Unable to connect to ' . $p['name'] . ' server, please try again later');
        $failed = Reply::refuse('Failed to get token from ' . $p['name'] . ', please check settings');
        $gone = fn (int $status) => in_array($status, [0, 502, 504], true);
        if (!Realms::isWeb($p['token'])) {
            return $failed;
        }
        [$status, $body] = $this->tokenCall($p, $code, $notes['site'])->with('Accept', 'application/json')->send(20, 1048576);
        if ($gone($status)) {
            return $away;
        }
        $got = self::readToken($body);
        if ($got['access_token'] === '' or $got['error'] !== '') {
            return $failed;
        }
        if (!Realms::isWeb($p['user'])) {
            return Reply::refuse(self::LOST);
        }
        // Vài dịch vụ đặt tên riêng cho loại mã của mình
        $kind = trim($got['token_type']);
        $kept = $p['realm'] === null || $kind === '' || strtolower($kind) === 'bearer' ? 'Bearer' : $kind;
        $mark = $kept . ' ' . $got['access_token'];
        if (!Call::clean($mark)) {
            return Reply::refuse(self::LOST);
        }
        [$status, $body] = Call::get($p['user'])->with('Authorization', $mark)->with('User-Agent', 'new-api')->with('Accept', 'application/json')->send(20, 1048576);
        if ($gone($status)) {
            return $away;
        }
        if ($status !== 200) {
            return Reply::refuse(self::LOST);
        }
        $who = $p['realm'] === null ? self::readPerson($p['slug'], $body) : Realms::person($p['realm'], $body);
        if (!is_array($who)) {
            return Reply::refuse($who ?? self::LOST);
        }
        if ($who['id'] === '' or mb_strlen($who['id']) > 256) {
            return Reply::refuse($p['name'] . ' returned empty user info, please check settings');
        }
        if ($p['slug'] === 'linuxdo' and $who['trust'] < $this->app->options->int('LinuxDOMinimumTrustLevel')) {
            return Reply::refuse('Linux DO trust level does not meet the minimum required by administrator');
        }

        return $who;
    }

    private static function form(string $url, array $pairs): Call
    {
        return (new Call($url, http_build_query($pairs, '', '&', PHP_QUERY_RFC3986)))->with('Content-Type', 'application/x-www-form-urlencoded');
    }

    private function tokenCall(array $p, string $code, string $site): Call
    {
        $basic = 'Basic ' . base64_encode($p['id'] . ':' . $p['secret']);
        $asks = ['code' => $code, 'grant_type' => 'authorization_code'];
        $back = ['redirect_uri' => $site . '/oauth/' . $p['slug']];
        if ($p['slug'] === 'github') {
            return new Call($p['token'], Reply::encode(['client_id' => $p['id'], 'client_secret' => $p['secret'], 'code' => $code]));
        }
        if ($p['slug'] === 'linuxdo') {
            return self::form($p['token'], $asks + ['redirect_uri' => $site . '/api/oauth/linuxdo'])->with('Authorization', $basic);
        }
        if (($p['realm']['auth_style'] ?? 0) === 2) {
            return self::form($p['token'], $asks + $back)->with('Authorization', $basic);
        }

        return self::form($p['token'], ['client_id' => $p['id'], 'client_secret' => $p['secret']] + $asks + $back);
    }

    /**
     * Mã trong câu trả lời viết bằng JSON, hoặc dạng form như vài dịch vụ cũ
     *
     * @return array{access_token: string, token_type: string, error: string}
     */
    private static function readToken(string $reply): array
    {
        $got = json_decode($reply, true);
        if (!is_array($got)) {
            $got = [];
            if (!preg_match('/^\s*[{<]/', $reply)) {
                parse_str(trim($reply), $got);
            }
        }
        $out = [];
        foreach (['access_token', 'token_type', 'error'] as $name) {
            $out[$name] = is_string($got[$name] ?? null) ? $got[$name] : '';
        }

        return $out;
    }

    /**
     * @return array|null null khi câu trả lời không phải JSON, id trống khi thiếu thứ cần có
     */
    private static function readPerson(string $slug, string $reply): ?array
    {
        $v = json_decode($reply);
        if (!$v instanceof \stdClass) {
            return null;
        }
        $get = fn (string $name) => is_string($v->{$name} ?? null) || is_int($v->{$name} ?? null) ? (string) $v->{$name} : '';
        $who = match ($slug) {
            'github' => ['id' => $get('id'), 'login' => $get('login'), 'name' => $get('name'), 'email' => $get('email')],
            'discord' => ['id' => $get('id'), 'login' => $get('username'), 'name' => $get('global_name'), 'email' => ''],
            'oidc' => ['id' => $get('sub'), 'login' => $get('preferred_username'), 'name' => $get('name'), 'email' => $get('email')],
            default => ['id' => $get('id'), 'login' => $get('username'), 'name' => $get('name'), 'email' => '']
        };
        if ($who['id'] === '0' or ($slug === 'oidc' and $who['email'] === '') or (in_array($slug, ['github', 'discord'], true) and $who['login'] === '')) {
            $who['id'] = '';
        }

        return $who + ['trust' => (int) $get('trust_level')];
    }

    /**
     * Liên kết, xác nhận hoặc đăng nhập, tùy mục đích của lần sang dịch vụ
     */
    private function settle(array $p, array $who, array $notes, ?Member $me): Reply
    {
        if ($notes['intent'] === 'login') {
            return $this->enter($p, $who, $notes['aff']);
        }
        // Người này có thể đã đăng xuất trong lúc chờ dịch vụ trả lời
        if ($this->app->sessions->member()?->id !== $me->id) {
            return Reply::unauthorized('Sign in to bind an account');
        }
        if ($notes['intent'] === 'bind') {
            return $this->link($p, $who, $me);
        }
        $proofs = new Proofs($this->app);
        if ($this->bindings->accountOf($me->id, $p['key']) !== $who['id'] or !$proofs->byService($me)) {
            return Reply::problem('OAUTH_ACCOUNT_MISMATCH', 'The OAuth account does not match the account linked to your profile.');
        }
        (new Audit($this->app))->proved($me, $p['slug'], $notes['scope']);

        return $proofs->give($me, 'oauth', $notes['scope'], $notes['context']);
    }

    private function link(array $p, array $who, Member $me): Reply
    {
        if (!$this->bindings->bind($me->id, $p['key'], $who['id'])) {
            return Reply::refuse('This ' . $p['name'] . ' account has already been bound');
        }
        Mail::news(Mail::lang($this->app->req), $me->email, $this->app->options->get('SystemName'), $p['slug'] === 'wechat' ? 'wechat' : 'linked', $p['name']);

        return Reply::json(200, ['data' => ['action' => 'bind', 'notification_warning' => false], 'message' => 'Binding successful', 'message_key' => 'Binding successful', 'success' => true]);
    }

    /**
     * Đăng nhập tài khoản của người này, chưa có thì mở tài khoản mới
     */
    private function enter(array $p, array $who, string $aff): Reply
    {
        $id = $this->bindings->holder($p['key'], $who['id']);
        if ($id === 0) {
            if ($p['slug'] === 'telegram') {
                return Reply::problem('TELEGRAM_ACCOUNT_NOT_BOUND', 'This Telegram account is not linked. Sign in using another method and link it first.');
            }
            $id = (new Register($this->app))->byService($p['name'], $p['slug'], $who, $aff);
            if (!$this->bindings->bind($id, $p['key'], $who['id'])) {
                return Reply::refuse('This ' . $p['name'] . ' account has already been bound');
            }
        }
        $row = $this->app->sql->row('SELECT * FROM ' . $this->app->users . ' WHERE userid=?', [$id]);
        if ($row === null) {
            return Reply::refuse('User has been deleted');
        }
        if (empty($row['active'])) {
            return Reply::refuse('User has been banned');
        }
        // Với module users thì đây là một lần đăng nhập thường: kiểu OAuth của module đó đòi có dòng trong bảng openid của nó
        $reply = (new Auth($this->app))->letIn($row, 'oauth');
        $user = json_decode($reply->body, true)['data']['user'] ?? null;
        if ($user !== null) {
            (new Audit($this->app))->entry($user['id'], $user['username'], $user['role'], 'oauth:' . $p['slug'], '/api/oauth/:provider', 'GET');
        }

        return $reply;
    }

    // Telegram là OpenID Connect có thêm khóa chứng minh (PKCE)

    private function telegramHome(): string
    {
        return $this->at('telegram', 'https://oauth.telegram.org');
    }

    /**
     * Vì sao Telegram chưa dùng được, null là dùng được
     */
    private function telegramProblem(): ?Reply
    {
        if ((new Realms($this->app))->named('telegram') !== null) {
            return Reply::problem('TELEGRAM_OAUTH_CONFLICT', 'The telegram OAuth provider name is reserved. Ask your administrator to rename the conflicting custom provider.');
        }
        $o = $this->app->options;
        if (!$o->on('TelegramOAuthEnabled') or trim($o->get('telegram.client_id')) === '' or trim($o->get('telegram.client_secret')) === '' or !self::allowed()) {
            return Reply::problem('TELEGRAM_OAUTH_NOT_CONFIGURED', self::TELEGRAM_OFF);
        }

        return null;
    }

    private function telegramPerson(array $p, string $code, array $notes): array|Reply
    {
        $failed = Reply::problem('TELEGRAM_OAUTH_FAILED', 'Telegram authorization failed. Please try again.');
        if (($notes['verifier'] ?? '') === '' or $notes['client'] !== $p['id']) {
            return $failed;
        }
        $home = $this->telegramHome();
        [$status, $body] = self::form($home . '/token', [
            'grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $p['id'], 'redirect_uri' => $notes['site'] . '/oauth/telegram', 'code_verifier' => $notes['verifier']
        ])->with('Authorization', 'Basic ' . base64_encode($p['id'] . ':' . $p['secret']))->with('Accept', 'application/json')->send(20, 1048576);
        $token = json_decode($body, true)['id_token'] ?? '';
        if ($status !== 200 or !is_string($token) or $token === '') {
            return $failed;
        }
        [$status, $ring] = Call::get($home . '/.well-known/jwks.json')->with('Accept', 'application/json')->send(20, 1048576);
        $claims = $status === 200 ? self::openToken($token, $ring, $home, $p['id']) : null;
        $id = $claims === null ? '' : Policy::text($claims, 'id');
        if (!preg_match('/^[1-9]\d{0,19}$/', $id) or Policy::text($claims, 'sub') === '') {
            return $failed;
        }

        return ['id' => $id, 'login' => Policy::text($claims, 'preferred_username'), 'name' => Policy::text($claims, 'name'), 'email' => ''];
    }

    /**
     * Nội dung của ID token mà $issuer ký cho $client và còn hạn, null khi không tin được
     */
    private static function openToken(string $token, string $ring, string $issuer, string $client): ?\stdClass
    {
        $keys = json_decode($ring, true)['keys'] ?? null;
        $leeway = JWT::$leeway;
        // Đồng hồ hai bên có thể lệch vài phút, riêng giờ hết hạn được xét lại bên dưới
        JWT::$leeway = 300;
        try {
            foreach (is_array($keys) ? $keys : [] as $one) {
                try {
                    $alg = ['RSA' => 'RS256', 'EC' => 'ES256'][$one['kty'] ?? ''] ?? null;
                    if ($alg === null or ($one['alg'] ?? $alg) !== $alg) {
                        continue;
                    }
                    $claims = JWT::decode($token, JWK::parseKey($one, $alg));
                } catch (\Throwable) {
                    continue;
                }
                $for = $claims->aud ?? null;
                if (($claims->iss ?? '') === $issuer and ($for === $client or (is_array($for) and in_array($client, $for, true))) and is_numeric($claims->exp ?? null) and $claims->exp > time()) {
                    return $claims;
                }
            }
        } finally {
            JWT::$leeway = $leeway;
        }

        return null;
    }

    // WeChat: máy chủ phụ của quản trị viên đổi mã mà tài khoản công chúng gửi ra lấy người dùng

    /**
     * @return array|Reply Người đứng sau mã, hoặc lời từ chối
     */
    private function wechatPerson(string $code): array|Reply
    {
        $o = $this->app->options;
        $home = rtrim(trim($o->get('WeChatServerAddress')), '/');
        if (!Realms::isWeb($home)) {
            return Reply::refuse(self::WECHAT_LOST);
        }
        $call = Call::get($home . '/api/wechat/user?code=' . rawurlencode($code));
        $mark = $o->get('WeChatServerToken');
        Call::clean($mark) && $call->with('Authorization', $mark);
        [$status, $body] = $call->send(5, 1048576);
        $got = json_decode($body, true);
        if (in_array($status, [0, 502, 504], true) or !is_array($got)) {
            return Reply::refuse(self::WECHAT_LOST);
        }
        $id = is_string($got['data'] ?? null) ? $got['data'] : '';
        if (empty($got['success']) or $id === '' or mb_strlen($id) > 256) {
            $why = is_string($got['message'] ?? null) && empty($got['success']) ? $got['message'] : '';

            return Reply::refuse($why ?: 'Verification code is incorrect or has expired');
        }

        return ['id' => $id, 'login' => '', 'name' => '', 'email' => ''];
    }

    private function wechatEnter(): Reply
    {
        $p = $this->provider('wechat');
        if (!$p['on']) {
            return Reply::refuse(self::WECHAT_OFF);
        }
        $code = $this->app->req->query('code');
        if ($code === '' or strlen($code) > 512) {
            return Reply::refuse('Invalid parameters');
        }
        $who = $this->wechatPerson($code);

        return is_array($who) ? $this->enter($p, $who, '') : $who;
    }

    /**
     * POST /api/oauth/wechat/bind
     */
    public function bindWechat(Member $me): Reply
    {
        try {
            $reply = $this->wechatLink($me);
        } catch (Stop $e) {
            $reply = $e->reply;
        }
        (new Audit($this->app))->linked($me, 'wechat', self::worked($reply));

        return $reply;
    }

    private function wechatLink(Member $me): Reply
    {
        $p = $this->provider('wechat');
        if (!$p['on']) {
            return Reply::refuse(self::WECHAT_OFF);
        }
        $code = trim($this->app->req->str('code'));
        (new Proofs($this->app))->need('account.binding.bind', ['provider' => 'wechat', 'code' => $code]);
        if ($code === '' or strlen($code) > 512) {
            return Reply::refuse('Invalid parameters');
        }
        $who = $this->wechatPerson($code);

        return is_array($who) ? $this->link($p, $who, $me) : $who;
    }

    /**
     * Đường dẫn của nút Telegram kiểu cũ
     */
    public static function retired(): Reply
    {
        return Reply::json(410, ['code' => 'TELEGRAM_LEGACY_AUTH_REMOVED', 'message' => 'Telegram login has changed. Reload the page and start Telegram OAuth again.', 'success' => false]);
    }
}
