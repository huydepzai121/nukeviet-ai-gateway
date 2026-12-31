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
 * Token truy cập: khóa riêng để script gọi API của console, mỗi token chỉ làm được những việc đã chọn khi tạo
 */
final class AccessTokens
{
    private const PREFIX = 'nap_';
    private const MOST = 20;
    private const DAYS = 30;
    /** Ngắn nhất một giờ */
    private const SHORTEST = 3600;
    /** Token hết hạn vẫn hiện trong danh sách từng này ngày rồi mới bị xóa */
    private const KEPT_DAYS = 30;
    /** Việc chỉ làm được trong phiên đăng nhập, và việc token nào cũng làm được */
    private const SESSION = 'session';
    private const ANY = 'any';

    /**
     * Nhóm, vai trò thấp nhất, tên, và mô tả của từng quyền
     */
    private const RESOURCES = [
        'profile' => ['personal', 1, 'Profile', ['read' => 'View your profile, groups, and available models.', 'write' => 'Change your display name and personal settings.']],
        'api_key' => ['personal', 1, 'API keys', ['read' => 'View API keys and their settings without the full key.', 'write' => 'Create, edit, and delete API keys.', 'reveal' => 'View complete API keys.']],
        'usage' => ['personal', 1, 'Usage', ['read' => 'View your usage logs, statistics, tasks, and audit logs.']],
        'wallet' => ['personal', 1, 'Wallet', ['read' => 'View balance, top-up records, subscriptions, and referral information.', 'write' => 'Top up, pay for subscriptions, check in, and transfer referral rewards.']],
        'account_security' => ['personal', 1, 'Account security', ['read' => 'View Passkey, two-factor, and sign-in binding status.', 'write' => 'Includes changes that require security verification, such as password, two-factor settings, and account deletion.']],
        'user' => ['admin', 10, 'Users', ['read' => 'View users, their sign-in bindings, and permission settings.', 'write' => 'Create, edit, disable, and delete users, and reset their security settings.']],
        'billing' => ['admin', 10, 'Billing management', ['read' => 'View all top-up records, subscription plans, and user subscriptions.', 'write' => 'Complete top-up orders and manage subscription plans and user subscriptions.']],
        'model' => ['admin', 10, 'Models', ['read' => 'View models and vendors, and preview upstream sync.', 'write' => 'Edit models and vendors, and sync them from upstream.']],
        'deployment' => ['admin', 10, 'Deployments', ['read' => 'View deployments and price estimates.', 'write' => 'Create, edit, and delete deployments, and test connections.']],
        'log' => ['admin', 10, 'Logs', ['read' => "View all users' usage logs, statistics, and tasks."]],
        'redemption' => ['admin', 10, 'Redemption codes', ['read' => 'View redemption codes.', 'write' => 'Create, edit, and delete redemption codes.']],
        'group' => ['admin', 10, 'Groups', ['read' => 'View groups and prefill groups.']],
        'channel' => ['admin', 10, 'Channels', ['read' => 'View channel list and channel details without exposing keys.', 'write' => 'Create, edit, test, and delete channels.']],
        'option' => ['system', 100, 'System settings', ['read' => 'View system settings, custom OAuth providers, and price sync sources.', 'write' => 'Change system settings and custom OAuth providers, and sync prices.']],
        'plugin' => ['system', 100, 'Task plugins', ['read' => 'View installed task plugins and their settings.', 'write' => 'Install, configure, test, and remove task plugins.']],
        'ops' => ['system', 100, 'Operations', ['read' => 'View performance, system tasks, and system information.', 'write' => 'Run and manage maintenance tasks and performance settings.']]
    ];
    private const LABELS = ['read' => 'View', 'write' => 'Edit', 'reveal' => 'Reveal full keys'];

    private string $table;

    public function __construct(private App $app)
    {
        $this->table = $app->table . '_access_tokens';
    }

    /**
     * @return array|null Dòng của token, kể cả khi đã hết hạn
     */
    public function find(string $token): ?array
    {
        return $token === '' ? null : $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE token_hash=?', [hash('sha256', $token)]);
    }

    public static function expired(array $row): bool
    {
        return (int) $row['expires_at'] > 0 && (int) $row['expires_at'] <= time();
    }

    public function touch(array $row): void
    {
        $now = time();
        if ((int) $row['last_used_at'] < $now - 60) {
            $this->app->sql->exec('UPDATE ' . $this->table . ' SET last_used_at=?, last_used_ip=? WHERE id=?', [$now, mb_substr($this->app->core->ip, 0, 64), $row['id']]);
        }
    }

    /**
     * Quyền cần có để gọi một đường dẫn, hoặc SESSION, ANY. Đường dẫn không có trong bảng thì null, token không gọi được
     */
    private function need(string $method, string $path): ?string
    {
        $does = $method === 'GET' ? 'read' : 'write';
        $route = $method . ' ' . $path;
        $parts = explode('/', $path);
        $proof = fn (string $scope) => match (true) {
            str_starts_with($scope, 'access_token.') => self::SESSION,
            str_starts_with($scope, 'admin.user.') => 'user:write',
            default => 'account_security:write'
        };
        switch ($parts[2] ?? '') {
            case 'status': case 'notice': case 'about': case 'user-agreement': case 'privacy-policy': case 'home_page_content': case 'pricing': case 'rankings': case 'perf-metrics': case 'uptime':
                return $method === 'GET' ? self::ANY : null;
            case 'setup': case 'verification': case 'reset_password': case 'oauth':
                return self::SESSION;
            case 'verify':
                return $proof($method === 'GET' ? $this->app->req->query('scope') : $this->app->req->str('scope'));
            case 'token':
                return str_ends_with($path, '/key') ? 'api_key:reveal' : 'api_key:' . $does;
            case 'log': case 'data': case 'mj': case 'task': case 'audit':
                return match (true) {
                    ($parts[3] ?? '') === 'self', str_ends_with($path, '/artifacts') => 'usage:read',
                    $method === 'DELETE' => 'ops:write',
                    default => 'log:read'
                };
            case 'subscription':
                return (($parts[3] ?? '') === 'admin' ? 'billing:' : 'wallet:') . $does;
            case 'redemption':
                return 'redemption:' . $does;
            case 'models': case 'vendors':
                return 'model:' . $does;
            case 'deployments':
                return 'deployment:' . $does;
            case 'group':
                return 'group:read';
            case 'channel':
                // Các đường dẫn GET này gọi nhà cung cấp và ghi kết quả vào kênh
                return preg_match('#^/api/channel/(test|fetch_models|update_balance)(/|$)#', $path) ? 'channel:write' : 'channel:' . $does;
            case 'task_plugin_options': case 'request_plugin':
                return 'channel:' . $does;
            case 'option':
                return $route === 'POST /api/option/payment_compliance' ? self::SESSION : 'option:' . $does;
            case 'custom-oauth-provider': case 'ratio_sync':
                return 'option:' . $does;
            case 'plugin':
                return 'plugin:' . $does;
            case 'system-task': case 'system-info':
                return 'ops:' . $does;
            case 'user':
                break;
            default:
                return null;
        }

        return match (true) {
            $route === 'PUT /api/user/self' => is_string($this->app->req->body()['password'] ?? null) && $this->app->req->body()['password'] !== '' ? 'account_security:write' : 'profile:write',
            $route === 'DELETE /api/user/self', $route === 'POST /api/user/self/delete' => 'account_security:write',
            in_array($path, ['/api/user/self', '/api/user/setting', '/api/user/self/groups', '/api/user/groups', '/api/user/models'], true) => 'profile:' . $does,
            (bool) preg_match('#^/api/user/(sessions|access-tokens|auth|login|register|reset|passkey/login)(/|$)#', $path) => self::SESSION,
            (bool) preg_match('#^/api/user/(passkey|2fa|oauth)(/|$)#', $path) => 'account_security:' . $does,
            $route === 'GET /api/user/topup', $path === '/api/user/topup/complete' => 'billing:' . $does,
            (bool) preg_match('#^/api/user/(aff|aff_transfer|topup|checkin|stripe|creem|waffo|waffo-pancake|amount|pay)(/|$)#', $path) => 'wallet:' . $does,
            default => 'user:' . $does
        };
    }

    /**
     * Token của yêu cầu có được gọi đường dẫn này không
     *
     * @return Reply|null null là được
     */
    public function gate(array $row, string $method, string $path): ?Reply
    {
        $need = $this->need($method, $path);
        if ($need === self::ANY or ($need !== null and in_array($need, self::scopes($row), true))) {
            return null;
        }

        return match ($need) {
            null => Reply::problem('ACCESS_TOKEN_ROUTE_UNDECLARED', 'Unauthorized, insufficient privileges', 403),
            self::SESSION => Reply::problem('AUTH_SESSION_REQUIRED', 'a dashboard login session is required', 403),
            default => Reply::problem('ACCESS_TOKEN_SCOPE_DENIED', 'The access token lacks the required permission: ' . $need, 403)
        };
    }

    /**
     * @return string[]
     */
    private static function scopes(array $row): array
    {
        return array_values(array_filter(json_decode($row['scopes'], true) ?: [], 'is_string'));
    }

    private static function shown(array $row): array
    {
        return [
            'id' => (int) $row['id'], 'name' => $row['name'], 'token_ref' => $row['token_hash'], 'token_hint' => $row['token_hint'], 'scopes' => self::scopes($row),
            'expires_at' => (int) $row['expires_at'], 'last_used_at' => (int) $row['last_used_at'], 'last_used_ip' => $row['last_used_ip'], 'created_at' => (int) $row['created_at']
        ];
    }

    private static function resource(string $key): array
    {
        $actions = [];
        foreach (self::RESOURCES[$key][3] as $action => $about) {
            $actions[] = ['action' => $action, 'label_key' => self::LABELS[$action], 'description_key' => $about];
        }

        return ['resource' => $key, 'label_key' => self::RESOURCES[$key][2], 'actions' => $actions];
    }

    public function list(Member $me): Reply
    {
        $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE userid=? AND expires_at>0 AND expires_at<?', [$me->id, time() - self::KEPT_DAYS * 86400]);

        return Reply::data(['items' => array_map(self::shown(...), $this->app->sql->all('SELECT * FROM ' . $this->table . ' WHERE userid=? ORDER BY id DESC', [$me->id])), 'legacy' => null]);
    }

    /**
     * Những quyền người này được trao cho token
     */
    public function catalog(Member $me): Reply
    {
        $groups = [];
        foreach (self::RESOURCES as $key => [$group, $role]) {
            $me->role >= $role && $groups[$group][] = self::resource($key);
        }

        return Reply::data(['groups' => array_map(fn ($g) => ['group' => $g, 'resources' => $groups[$g]], array_keys($groups)), 'max_tokens' => self::MOST, 'default_expiry_days' => self::DAYS]);
    }

    public function dictionary(): Reply
    {
        return Reply::data(['resources' => array_map(self::resource(...), array_keys(self::RESOURCES))]);
    }

    private function name(): string
    {
        $name = trim($this->app->req->str('name'));
        if ($name === '' or mb_strlen($name) > 64 or preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw new Stop(Reply::problem('ACCESS_TOKEN_NAME_INVALID', 'Access token name must be 1 to 64 characters.', 400));
        }

        return $name;
    }

    /**
     * @return string[] Các quyền xin trao, đã xếp thứ tự
     */
    private function asked(Member $me): array
    {
        $given = $this->app->req->body()['scopes'] ?? null;
        $out = [];
        foreach (is_array($given) ? $given : [] as $scope) {
            [$key, $action] = explode(':', is_string($scope) ? trim($scope) : '', 2) + ['', ''];
            if (!isset(self::RESOURCES[$key][3][$action])) {
                $out = [];
                break;
            }
            if ($me->role < self::RESOURCES[$key][1]) {
                throw new Stop(Reply::problem('ACCESS_TOKEN_SCOPE_FORBIDDEN', 'You cannot grant one or more of these permissions.', 400));
            }
            $out[$key . ':' . $action] = 1;
        }
        if (!$out) {
            throw new Stop(Reply::problem('ACCESS_TOKEN_SCOPE_INVALID', 'Select at least one valid permission.', 400));
        }
        ksort($out, SORT_STRING);

        return array_keys($out);
    }

    public function add(Member $me): Reply
    {
        $name = $this->name();
        $until = $this->app->req->int('expires_at');
        if ($until !== 0 and $until < time() + self::SHORTEST) {
            return Reply::problem('ACCESS_TOKEN_EXPIRY_INVALID', 'Access token expiry must be at least one hour from now.', 400);
        }
        $scopes = $this->asked($me);
        (new Proofs($this->app))->need('access_token.generate', ['scopes' => $scopes, 'expires_at' => $until]);
        $token = self::PREFIX . Text::random(43);
        $id = $this->app->sql->atomic(function () use ($me, $name, $token, $scopes, $until) {
            // Khóa dòng của người này để hai yêu cầu cùng lúc không vượt giới hạn
            $this->app->sql->val('SELECT userid FROM ' . $this->app->table . '_members WHERE userid=? FOR UPDATE', [$me->id]);
            if ((int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->table . ' WHERE userid=?', [$me->id]) >= self::MOST) {
                return 0;
            }

            return $this->app->sql->insert($this->table, [
                'userid' => $me->id, 'name' => $name, 'token_hash' => hash('sha256', $token), 'token_hint' => substr($token, -4), 'scopes' => Reply::encode($scopes),
                'expires_at' => $until, 'last_used_ip' => '', 'created_at' => time()
            ]);
        });
        if ($id === 0) {
            return Reply::problem('ACCESS_TOKEN_LIMIT', 'You can create at most ' . self::MOST . ' access tokens', 400);
        }

        return Reply::data(['token' => $token, 'item' => self::shown($this->own($me, $id))]);
    }

    private function own(Member $me, int $id): array
    {
        return $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE id=? AND userid=?', [$id, $me->id]) ?? throw new Stop(Reply::problem('ACCESS_TOKEN_NOT_FOUND', 'access token not found', 404));
    }

    public function update(Member $me, int $id): Reply
    {
        $name = $this->name();
        $row = $this->own($me, $id);
        $scopes = $row['scopes'];
        if (isset($this->app->req->body()['scopes'])) {
            $asked = $this->asked($me);
            (new Proofs($this->app))->need('access_token.update', ['token_id' => $id, 'scopes' => $asked]);
            $scopes = Reply::encode($asked);
        }
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET name=?, scopes=? WHERE id=? AND userid=?', [$name, $scopes, $id, $me->id]);

        return Reply::data(self::shown($this->own($me, $id)));
    }

    public function delete(Member $me, int $id): Reply
    {
        $this->own($me, $id);
        (new Proofs($this->app))->need('access_token.revoke', ['token_id' => $id]);
        $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE id=? AND userid=?', [$id, $me->id]);

        return Reply::ok();
    }
}
