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

use NukeViet\Module\aigateway\Relay\Core;

/**
 * Nhật ký thao tác: ai đăng nhập, ai đổi gì, từ đâu. Ghi khi yêu cầu đi qua nên đường dẫn quản trị mới tự có mặt trong nhật ký.
 * Giá trị người dùng gõ vào không bao giờ được ghi, chỉ có tên, số và tên các trường đã đổi.
 */
final class Audit
{
    /** Đăng nhập, câu trả lời cho biết là ai */
    private const ENTRY = 'entry';
    /** Khóa API, thất bại cũng ghi đúng tên việc */
    private const KEY = 'key';
    /** Tài khoản của chính mình, chỉ ghi khi thành công */
    private const OWN = 'own';
    /** Như trên nhưng thất bại cũng ghi */
    private const OWN_TRY = 'own_try';
    /** Việc của quản trị */
    private const OFFICE = 'office';
    /** Việc của quản trị, thất bại vẫn giữ tên việc */
    private const LISTED = 'listed';

    private const OWN_NAMES = [
        'POST /api/user/access-tokens' => ['access_token.generate', 'Created an access token'],
        'PATCH /api/user/access-tokens/:id' => ['access_token.update', 'Updated an access token'],
        'POST /api/user/access-tokens/:id/update' => ['access_token.update', 'Updated an access token'],
        'DELETE /api/user/access-tokens/:id' => ['access_token.revoke', 'Revoked an access token'],
        'POST /api/user/access-tokens/:id/delete' => ['access_token.revoke', 'Revoked an access token'],
        'DELETE /api/user/self' => ['user.account_delete', 'Deleted own account'],
        'POST /api/user/self/delete' => ['user.account_delete', 'Deleted own account'],
        'POST /api/user/2fa/setup' => ['user.2fa_setup', 'Started two-factor authentication setup'],
        'POST /api/user/2fa/enable' => ['user.2fa_enable', 'Enabled two-factor authentication'],
        'POST /api/user/2fa/disable' => ['user.2fa_disable_self', 'Disabled two-factor authentication'],
        'POST /api/user/2fa/backup_codes' => ['user.2fa_backup_codes', 'Regenerated two-factor backup codes'],
        'POST /api/user/passkey/register/finish' => ['user.passkey_register', 'Registered a passkey'],
        'DELETE /api/user/passkey' => ['user.passkey_delete', 'Deleted a passkey'],
        'POST /api/user/passkey/remove' => ['user.passkey_delete', 'Deleted a passkey'],
        'POST /api/user/passkey/verify/finish' => ['user.security_verify', 'Completed security verification'],
        'POST /api/verify' => ['user.security_verify', 'Completed security verification'],
        'PUT /api/user/self' => ['user.password_change', 'Account password change'],
        'POST /api/oauth/email/bind/start' => ['user.binding_start', 'Account binding request'],
        'POST /api/oauth/email/bind/resend' => ['user.email_binding_resend', 'Email confirmation code resend'],
        'POST /api/oauth/email/bind' => ['user.binding_bind', 'Account binding']
    ];

    private const LISTED_NAMES = [
        'PUT /api/redemption' => 'redemption.update',
        'DELETE /api/redemption/:id' => 'redemption.delete',
        'POST /api/redemption/:id/delete' => 'redemption.delete',
        'POST /api/redemption/batch' => 'redemption.delete_batch',
        'DELETE /api/redemption/invalid' => 'redemption.delete_invalid',
        'POST /api/redemption/invalid/clear' => 'redemption.delete_invalid',
        'POST /api/user/topup/complete' => 'user.topup_complete',
        'POST /api/option/payment_compliance' => 'option.payment_compliance',
        'POST /api/models' => 'model.create',
        'PUT /api/models' => 'model.update',
        'DELETE /api/models/:id' => 'model.delete',
        'POST /api/models/:id/delete' => 'model.delete',
        'POST /api/models/sync_upstream' => 'model.metadata.sync',
        'POST /api/option/model_pricing' => 'model.pricing.update',
        'POST /api/deployments' => 'deployment.create',
        'PUT /api/deployments/:id' => 'deployment.update',
        'DELETE /api/deployments/:id' => 'deployment.delete',
        'POST /api/deployments/:id/delete' => 'deployment.delete',
        'POST /api/vendors' => 'vendor.create',
        'PUT /api/vendors' => 'vendor.update',
        'DELETE /api/vendors/:id' => 'vendor.delete',
        'POST /api/vendors/:id/delete' => 'vendor.delete',
        'POST /api/subscription/admin/plans' => 'subscription.plan_create',
        'PUT /api/subscription/admin/plans/:id' => 'subscription.plan_update',
        'POST /api/subscription/admin/bind' => 'subscription.bind',
        'POST /api/custom-oauth-provider' => 'custom_oauth.create',
        'PUT /api/custom-oauth-provider/:id' => 'custom_oauth.update',
        'DELETE /api/custom-oauth-provider/:id' => 'custom_oauth.delete',
        'POST /api/custom-oauth-provider/:id/delete' => 'custom_oauth.delete',
        'DELETE /api/log' => 'log.cleanup_start',
        'POST /api/system-task/log-cleanup' => 'log.cleanup_start'
    ];

    private const SHOWN = 'id, event_id, user_id, username, actor_role, created_at, category, action, token_ref, auth_method, ip, user_agent, method, route, status, success, request_id, content, op, admin_info, audit_info, login_method';

    private string $kind = '';
    private string $action = '';
    private string $content = '';
    private array $params = [];
    private string $method;
    private string $route = '';
    private string $table;
    private ?Member $user = null;

    public function __construct(private App $app)
    {
        $this->method = $app->req->method;
        $this->table = $app->table . '_audit_logs';
    }

    /**
     * Đường dẫn với :id thay cho số, như bản gốc viết
     */
    public static function routeName(string $path): string
    {
        $out = [];
        $before = '';
        $plugged = str_starts_with($path, '/api/plugin/task/') && !str_starts_with($path, '/api/plugin/task/marketplace/');
        foreach (explode('/', $path) as $part) {
            $out[] = match (true) {
                $part === '' => '',
                $before === 'bindings' => str_contains($path, '/oauth/bindings/') ? ':provider_id' : ':binding_type',
                $plugged && $before === 'task' => ':key',
                $plugged && $before === 'versions' => ':version',
                $before === 'deployments' && !in_array($part, ['settings', 'test-connection', 'price-estimation'], true), ctype_digit($part) => ':id',
                $before === 'access-tokens' && ctype_digit($part) => ':id',
                $before === 'sessions' && $part !== 'revoke-others' => ':session_id',
                default => $part
            };
            $before = $part;
        }

        return implode('/', $out);
    }

    /**
     * Xem yêu cầu trước khi làm, vì làm xong thì thứ bị xóa không còn để biết tên
     *
     * @return bool Yêu cầu này có cần ghi không
     */
    public function look(): bool
    {
        $path = rtrim($this->app->req->path, '/');
        if ($this->method === 'GET' or $this->method === 'HEAD') {
            return false;
        }
        $this->route = self::routeName($path);
        $asked = $this->method . ' ' . $this->route;
        $byKey = $asked === 'POST /api/user/login/passkey/finish' || $asked === 'POST /api/user/passkey/login/finish';
        if ($byKey or $asked === 'POST /api/user/login' or $asked === 'POST /api/user/login/2fa') {
            $this->kind = self::ENTRY;
            $this->action = $byKey ? 'passkey' : (str_ends_with($asked, '2fa') ? '2fa' : 'password');

            return true;
        }
        $this->user = $this->app->sessions->member();
        if ($this->user === null) {
            return false;
        }
        try {
            $b = $this->app->req->body();
        } catch (Stop) {
            $b = [];
        }
        $id = (int) (is_int($b['id'] ?? null) ? $b['id'] : 0);
        foreach (explode('/', $path) as $part) {
            $id = ctype_digit($part) && strlen($part) < 10 ? (int) $part : $id;
        }
        $text = fn (string $name) => is_string($b[$name] ?? null) ? $b[$name] : '';

        return $this->lookKey($asked, $id, $b, $text) || $this->lookOwn($asked, $path, $text) || $this->lookOffice($asked, $path, $id, $b, $text);
    }

    private function name(string $kind, string $action, string $content, array $params = []): bool
    {
        [$this->kind, $this->action, $this->content, $this->params] = [$kind, $action, $content, $params];

        return true;
    }

    private function lookKey(string $asked, int $id, array $b, callable $text): bool
    {
        $short = $this->app->req->query('status_only') !== '';
        $named = match ($asked) {
            'POST /api/token' => ['token.create', 'API token creation'],
            'PUT /api/token' => $short ? ['token.status_update', 'API token status update'] : ['token.update', 'API token configuration update'],
            'DELETE /api/token/:id' => ['token.delete', 'API token deletion'],
            'POST /api/token/:id/key' => ['token.key_view', 'API token key access'],
            default => null
        };
        if ($named === null) {
            return false;
        }
        $this->name(self::KEY, ...$named);
        $token = $id > 0 ? $this->app->core->tokens->owned($id, $this->user->id) : null;
        if ($id <= 0 and $text('name') !== '') {
            $this->params['name'] = $text('name');
        }
        if ($id > 0) {
            $this->params['id'] = $id;
        }
        if ($token === null) {
            return true;
        }
        $this->params['name'] = $text('name') ?: $token->name;
        if ($short) {
            $this->params += ['from' => $token->status, 'to' => (int) ($b['status'] ?? 0)];
        }
        if ($this->action === 'token.update') {
            $changed = [];
            foreach (['name' => ['name', ''], 'expired_time' => ['expiredTime', -1], 'remain_quota' => ['remain', 0], 'unlimited_quota' => ['unlimited', false], 'model_limits_enabled' => ['limitsModels', false], 'model_limits' => ['models', ''], 'allow_ips' => ['allowIps', null], 'group' => ['group', '']] as $field => [$own, $usual]) {
                if (($b[$field] ?? $usual ?? $token->$own) !== $token->$own) {
                    $changed[] = $field;
                }
            }
            $this->params['changed_fields'] = $changed;
        }

        return true;
    }

    private function lookOwn(string $asked, string $path, callable $text): bool
    {
        if (in_array($this->route, ['/api/user/oauth/bindings/:provider_id', '/api/user/oauth/bindings/:provider_id/unbind'], true)) {
            return $this->name(self::OWN_TRY, 'user.binding_unbind', 'Account unlinking', ['provider_id' => (int) (explode('/', $path)[5] ?? 0)]);
        }
        if (!isset(self::OWN_NAMES[$asked]) or ($asked === 'PUT /api/user/self' and $text('password') === '')) {
            return false;
        }
        $params = match ($asked) {
            'POST /api/user/passkey/verify/finish' => ['method' => 'passkey', 'scope' => (string) ($this->app->flows->find('passkey', $text('flow_token'))['data']['scope'] ?? '')],
            'POST /api/verify' => ['method' => $text('method'), 'scope' => $text('scope')],
            'POST /api/oauth/email/bind/start', 'POST /api/oauth/email/bind' => ['provider' => 'email'],
            default => []
        };
        $tries = $asked === 'PUT /api/user/self' || str_starts_with($asked, 'POST /api/oauth/');

        return $this->name($tries ? self::OWN_TRY : self::OWN, ...[...self::OWN_NAMES[$asked], $params]);
    }

    private function lookOffice(string $asked, string $path, int $id, array $b, callable $text): bool
    {
        $parts = explode('/', $path);
        $office = match ($parts[2] ?? '') {
            'channel', 'log', 'redemption', 'option', 'models', 'vendors', 'system-info', 'system-task', 'deployments', 'plugin' => true,
            'user' => in_array($asked, ['POST /api/user', 'PUT /api/user', 'POST /api/user/manage', 'POST /api/user/topup/complete'], true) || str_starts_with($this->route, '/api/user/:id'),
            'subscription' => str_starts_with($this->route, '/api/subscription/admin'),
            'custom-oauth-provider' => $path !== '/api/custom-oauth-provider/discovery',
            default => false
        };
        if (!$office or ($asked === 'PUT /api/option/passkey/domains' and !empty($b['preview']))) {
            return false;
        }
        $this->kind = self::OFFICE;
        if (isset(self::LISTED_NAMES[$asked])) {
            return $this->listed(self::LISTED_NAMES[$asked]);
        }
        $done = fn (string $action, string $content, array $params = []) => $this->name(self::OFFICE, $action, $content, $params);
        $setting = fn (string $key) => $done('option.update', 'Updated system setting ' . $key, ['key' => $key]);
        $sql = $this->app->sql;
        $channels = $this->app->table . '_channels';
        $channel = str_starts_with($this->route, '/api/channel') && $id > 0 ? $this->app->core->channels->find($id) : null;
        $ids = array_values(array_filter(is_array($b['ids'] ?? null) ? $b['ids'] : [], 'is_int'));
        $status = (int) (is_int($b['status'] ?? null) ? $b['status'] : 0);
        match ($asked) {
            'POST /api/user' => $done('user.create', 'Created user ' . $text('username') . ' (role ' . (int) ($b['role'] ?? 1) . ')', ['username' => $text('username'), 'role' => (int) ($b['role'] ?? 1)]),
            'PUT /api/user' => $this->person('user.update', 'Updated', $id),
            'DELETE /api/user/:id', 'POST /api/user/:id/delete' => $this->person('user.delete', 'Deleted', $id),
            'DELETE /api/user/:id/reset_passkey', 'POST /api/user/:id/reset_passkey' => $done('user.reset_passkey', 'Reset the user passkey', ['target_user_id' => $id]),
            'DELETE /api/user/:id/2fa', 'POST /api/user/:id/2fa/disable' => $done('user.2fa_disable', 'Force-disabled two-factor authentication for the user', ['target_user_id' => $id]),
            'POST /api/user/manage' => $text('action') === 'add_quota' ? $this->wallet($id, $text('mode'), (int) ($b['value'] ?? 0)) : $this->person('user.manage', 'Performed ' . $text('action') . ' on', $id, ['action' => $text('action')]),
            'PUT /api/option/passkey/domains' => $setting('passkey.rp_id'),
            'PUT /api/option' => $setting($text('key')),
            'PUT /api/option/batch' => $setting(implode(', ', array_map(fn ($o) => is_array($o) && is_string($o['key'] ?? null) ? $o['key'] : '', array_values($b)))),
            'POST /api/channel' => $this->newChannel(is_array($b['channel'] ?? null) ? $b['channel'] : $b),
            'PUT /api/channel' => $done('channel.update', 'Updated channel ' . $channel?->name . ' (ID: ' . $id . ')', ['id' => $id, 'name' => (string) $channel?->name]),
            'DELETE /api/channel/:id' => $done('channel.delete', 'Deleted channel ' . $channel?->name . ' (ID: ' . $id . ')', ['id' => $id, 'name' => (string) $channel?->name]),
            'POST /api/channel/:id/status' => $done('channel.status_update', 'channel.status_update', ['id' => $id, 'status' => $status, 'changed' => ($channel?->status ?? 0) !== $status]),
            'DELETE /api/channel/disabled', 'POST /api/channel/disabled/clear' => $this->counted('channel.delete_disabled', 'Deleted all disabled channels (%d)', (int) $sql->val('SELECT COUNT(*) FROM ' . $channels . ' WHERE status IN (2, 3)')),
            'POST /api/channel/copy/:id' => $done('channel.copy', 'Copied channel (source ID: ' . $id . ') to ' . ($copy = $channel === null ? '' : $channel->name . $this->app->req->query('suffix', '_copy')), ['sourceId' => $id, 'name' => $copy]),
            'POST /api/channel/tag/enabled' => $done('channel.tag_enable', 'Enabled channels with tag ' . $text('tag'), ['tag' => $text('tag')]),
            'POST /api/channel/tag/disabled' => $done('channel.tag_disable', 'Disabled channels with tag ' . $text('tag'), ['tag' => $text('tag')]),
            'PUT /api/channel/tag' => $done('channel.tag_edit', 'Edited channels with tag ' . $text('tag'), ['tag' => $text('tag')]),
            'POST /api/channel/upstream_updates/apply' => $done('channel.upstream_apply', 'Applied upstream model changes to channel (ID: ' . $id . ')', ['id' => $id]),
            'POST /api/channel/upstream_updates/apply_all' => $this->counted('channel.upstream_apply_all', 'Applied upstream model changes to %d channels', $this->waiting()),
            'POST /api/channel/upstream_updates/detect_all' => $done('channel.upstream_detect_all', 'channel.upstream_detect_all'),
            'POST /api/channel/batch' => $this->counted('channel.delete_batch', 'Batch deleted %d channels', $this->channels($ids)),
            'POST /api/channel/batch/tag' => $this->counted('channel.tag_batch_set', 'Batch set tag for %d channels', count($ids)),
            'POST /api/channel/status/batch' => $done('channel.status_update_batch', 'Batch updated channel status (' . ($n = $this->channels($ids, $status)) . '/' . count($ids) . ' changed)', ['count' => $n, 'total' => count($ids), 'status' => $status]),
            'POST /api/redemption' => $done('redemption.create', 'Created ' . (int) ($b['count'] ?? 0) . ' redemption codes named ' . $text('name') . ' (' . ($each = $this->app->core->shownQuota((int) ($b['quota'] ?? 0))) . ' each)', ['name' => $text('name'), 'count' => (int) ($b['count'] ?? 0), 'quota' => $each]),
            'DELETE /api/user/:id/oauth/bindings/:provider_id', 'POST /api/user/:id/oauth/bindings/:provider_id/unbind', 'DELETE /api/user/:id/bindings/:binding_type', 'POST /api/user/:id/bindings/:binding_type/clear' => $this->unlinked($parts),
            default => null
        };

        return true;
    }

    private function listed(string $action): bool
    {
        return $this->name(self::LISTED, $action, $this->method . ' ' . $this->route);
    }

    private function counted(string $action, string $content, int $count): bool
    {
        return $this->name(self::OFFICE, $action, sprintf($content, $count), ['count' => $count]);
    }

    private function newChannel(array $c): bool
    {
        $name = is_string($c['name'] ?? null) ? $c['name'] : '';
        $type = (int) (is_int($c['type'] ?? null) ? $c['type'] : 0);

        return $this->name(self::OFFICE, 'channel.create', 'Created channel ' . $name . ' (type ' . $type . ', count 1)', ['name' => $name, 'type' => $type, 'count' => 1]);
    }

    /**
     * Số kênh có thật trong danh sách, hoặc số kênh sẽ đổi sang trạng thái này
     *
     * @param int[] $ids
     */
    private function channels(array $ids, ?int $status = null): int
    {
        $sql = 'SELECT COUNT(*) FROM ' . $this->app->table . '_channels WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' . ($status === null ? '' : ' AND status<>?');

        return $ids ? (int) $this->app->sql->val($sql, $status === null ? $ids : [...$ids, $status]) : 0;
    }

    private function waiting(): int
    {
        return count(array_filter($this->app->core->channels->select('WHERE status=1 ORDER BY id'), function ($c) {
            $w = Watch::read($c->settings);

            return $w->on && ($w->found || $w->gone);
        }));
    }

    private function person(string $action, string $what, int $id, array $more = []): bool
    {
        $name = (string) $this->app->members->find($id)?->username;

        return $this->name(self::OFFICE, $action, $what . ' user ' . $name . ' (ID: ' . $id . ')', $more + ['username' => $name, 'id' => $id, 'target_user_id' => $id]);
    }

    private function wallet(int $id, string $mode, int $value): bool
    {
        $u = $this->app->members->find($id);
        $had = $u?->quota ?? 0;
        $to = match ($mode) {
            'subtract' => $had - $value,
            'override' => $value,
            default => $had + $value
        };
        $this->listed(match ($mode) {
            'subtract' => 'user.quota_subtract',
            'override' => 'user.quota_override',
            default => 'user.quota_add'
        });
        $this->content = match ($mode) {
            'subtract' => 'Decreased user quota by ' . $value,
            'override' => 'Overrode user quota from ' . $had . ' to ' . $to,
            default => 'Increased user quota by ' . $value
        };
        $this->params = ['mode' => $mode, 'requested_quota' => $value, 'target_user_id' => $id, 'target_username' => (string) $u?->username, 'from' => $had, 'to' => $to];

        return true;
    }

    private function unlinked(array $parts): bool
    {
        $name = (string) $this->app->members->find((int) $parts[3])?->username;
        $custom = str_contains($this->route, '/oauth/');
        $kind = $custom ? 'custom_oauth' : strtolower($parts[5] ?? '');

        return $this->name(self::OFFICE, 'user.binding_clear', 'Cleared ' . $kind . ' binding for user ' . $name, ['bindingType' => $kind, 'username' => $name] + ($custom ? ['provider_id' => (int) ($parts[6] ?? 0)] : []));
    }

    /**
     * Ghi yêu cầu đã được trả lời
     */
    public function end(Reply $reply): void
    {
        $told = $reply->type === 'text/event-stream' ? [] : (json_decode($reply->body, true) ?? []);
        if ($this->kind === self::ENTRY) {
            $who = $told['data']['user'] ?? null;
            if ($who !== null and !empty($told['data']['access_token'])) {
                $this->entry($who['id'], $who['username'], $who['role'], $this->action, $this->route, $this->method);
            }

            return;
        }
        $success = $reply->status < 400 && ($told['success'] ?? true) === true;
        if (!$success and $this->kind === self::OWN) {
            return;
        }
        $office = $this->kind === self::OFFICE || $this->kind === self::LISTED;
        if ($this->kind === self::OFFICE and (!$success or $this->action === '')) {
            $this->name(self::LISTED, 'generic', $this->method . ' ' . $this->route, ['method' => $this->method, 'route' => $this->route]);
        }
        $newest = fn (string $from) => (int) $this->app->sql->val('SELECT MAX(' . $from);
        match ($this->kind === self::OWN_TRY ? 'try' : ($success ? $this->action : '')) {
            'try' => $this->params['success'] = $success,
            'token.create' => $this->params['id'] = $newest('id) FROM ' . $this->app->table . '_tokens WHERE userid=' . $this->user->id),
            'user.create' => $this->params['target_user_id'] = $newest('userid) FROM ' . $this->app->users),
            'channel.copy' => [$this->params['id'] = $newest('id) FROM ' . $this->app->table . '_channels'), $this->content .= ' (new ID: ' . $this->params['id'] . ')'],
            default => null
        };
        if (!$success) {
            // Số dư sẽ thành bao nhiêu không còn ý nghĩa khi việc đã bị từ chối
            unset($this->params['from'], $this->params['to']);
        }
        ksort($this->params, SORT_STRING);
        $me = $this->user;
        $about = ['method' => $this->method, 'route' => $this->route, 'path' => $this->route, 'status' => $reply->status, 'success' => $success];
        $this->write([
            'user_id' => $me->id,
            'username' => $me->username,
            'actor_role' => $me->role,
            'category' => $office ? 'operation' : 'security',
            'action' => $this->action,
            'content' => $this->content,
            'op' => Reply::encode(['action' => $this->action] + ($this->params ? ['params' => $this->params] : [])),
            'admin_info' => $office ? Reply::encode(['admin_id' => $me->id, 'admin_username' => $me->username, 'admin_role' => $me->role, 'auth_method' => $this->app->sessions->token() === null ? 'session' : 'access_token']) : '',
            'audit_info' => in_array($this->kind, [self::LISTED, self::OWN_TRY], true) ? Reply::encode($about) : '',
            'method' => $this->method,
            'route' => $this->route,
            'status' => $reply->status,
            'success' => (int) $success
        ]);
    }

    /**
     * Có người đăng nhập
     */
    public function entry(int $id, string $name, int $role, string $way, string $route, string $method): void
    {
        $this->write([
            'user_id' => $id, 'username' => $name, 'actor_role' => $role, 'category' => 'login', 'action' => 'login', 'content' => 'Logged in successfully via ' . $way,
            'op' => Reply::encode(['action' => 'login', 'params' => ['method' => $way]]), 'login_method' => $way, 'method' => $method, 'route' => $route, 'status' => 200, 'success' => 1
        ]);
    }

    /**
     * Có người liên kết tài khoản ở dịch vụ khác
     */
    public function linked(Member $me, string $provider, bool $success): void
    {
        $this->byService($me, 'user.binding_bind', 'Account binding', ['provider' => $provider, 'success' => $success], $success);
    }

    /**
     * Có người xác nhận thao tác bằng tài khoản đã liên kết
     */
    public function proved(Member $me, string $provider, string $scope): void
    {
        $this->byService($me, 'user.security_verify', 'Completed security verification', ['method' => 'oauth', 'provider' => $provider, 'scope' => $scope], true);
    }

    /**
     * Mọi lượt gọi bằng token truy cập đều có một dòng riêng, kể cả lượt chỉ đọc và lượt bị từ chối
     */
    public function byToken(Reply $reply): void
    {
        $token = $this->app->sessions->token();
        $who = $this->app->members->find((int) $token['userid']);
        if ($who === null) {
            return;
        }
        $told = $reply->type === 'application/json' ? json_decode($reply->body, true) : null;
        $why = [
            'ACCESS_TOKEN_SCOPE_DENIED' => 'scope_denied', 'AUTH_SESSION_REQUIRED' => 'session_required', 'ACCESS_TOKEN_ROUTE_UNDECLARED' => 'route_undeclared'
        ][$told['code'] ?? ''] ?? (AccessTokens::expired($token) ? 'expired' : '');
        $this->write([
            'user_id' => $who->id, 'username' => $who->username, 'actor_role' => $this->app->members->adminRole($who->id), 'category' => 'access_token', 'action' => '', 'content' => '',
            'op' => $why === '' ? '' : Reply::encode(['action' => '', 'params' => ['failure_reason' => $why]]), 'method' => $this->method, 'route' => self::routeName(rtrim($this->app->req->path, '/')),
            'status' => $reply->status, 'success' => (int) ($reply->status < 400 && ($told['success'] ?? true) === true)
        ]);
    }

    private function byService(Member $me, string $action, string $content, array $params, bool $success): void
    {
        $route = '/api/oauth/:provider';
        $this->write([
            'user_id' => $me->id, 'username' => $me->username, 'actor_role' => $me->role, 'category' => 'security', 'action' => $action, 'content' => $content,
            'op' => Reply::encode(['action' => $action, 'params' => $params]), 'method' => 'GET', 'route' => $route, 'status' => 200, 'success' => (int) $success,
            'audit_info' => Reply::encode(['method' => 'GET', 'route' => $route, 'path' => $route, 'status' => 200, 'success' => $success])
        ]);
    }

    private function write(array $line): void
    {
        $token = $this->app->sessions->token();
        $token === null || $line += ['token_ref' => $token['token_hash'], 'auth_method' => 'access_token'];
        $this->app->sql->insert($this->table, $line + [
            'event_id' => Core::requestId(), 'created_at' => time(), 'token_ref' => '', 'auth_method' => 'session', 'ip' => $this->app->core->ip,
            'user_agent' => mb_strcut(mb_scrub($this->app->req->header('User-Agent')), 0, 512), 'request_id' => Core::requestId(), 'admin_info' => '', 'audit_info' => '', 'login_method' => ''
        ]);
    }

    /**
     * Danh sách cho trang Audit Logs. Việc của quản trị tối cao chỉ quản trị tối cao thấy
     *
     * @param bool $own Chỉ các dòng của chính người xem
     */
    public function list(Member $me, bool $own): Reply
    {
        $q = $this->app->req;
        [$category, $success] = [$q->query('category'), $q->query('success')];
        if (!in_array($category, ['', 'login', 'security', 'operation', 'access_token'], true) or !in_array($success, ['', 'true', 'false'], true)) {
            return Reply::refuse('Invalid parameters');
        }
        $where = $me->isRoot() ? [] : ['actor_role IN (1, 10)'];
        $args = [];
        foreach ([
            'user_id=?' => $own ? $me->id : '',
            'username=?' => $own ? '' : trim($q->query('username')),
            'category=?' => $category,
            'token_ref=?' => $q->query('token_ref'),
            'request_id=?' => trim($q->query('request_id')),
            'created_at>=?' => $q->queryInt('start_timestamp') ?: '',
            'created_at<=?' => $q->queryInt('end_timestamp') ?: '',
            'success=?' => $success === '' ? '' : (int) ($success === 'true')
        ] as $sql => $value) {
            if ($value !== '') {
                $where[] = $sql;
                $args[] = $value;
            }
        }
        $from = ' FROM ' . $this->table . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $page = new Page($q);
        $total = (int) $this->app->sql->val('SELECT COUNT(*)' . $from, $args);
        $rows = $this->app->sql->all('SELECT ' . self::SHOWN . $from . ' ORDER BY created_at DESC, event_id DESC' . $page->limit(), $args);

        return $page->reply($total, array_map(fn ($r) => self::shown($r, !$own), $rows));
    }

    private static function shown(array $r, bool $whole): array
    {
        $other = [];
        foreach (['op' => true, 'admin_info' => $whole, 'audit_info' => $whole] as $field => $may) {
            if ($may and $r[$field] !== '') {
                $other[$field] = json_decode($r[$field]);
            }
        }
        if ($r['login_method'] !== '') {
            $other += ['login_method' => $r['login_method'], 'user_agent' => $r['user_agent']];
        }
        unset($r['op'], $r['admin_info'], $r['audit_info'], $r['login_method']);
        foreach (['id', 'user_id', 'actor_role', 'created_at', 'status'] as $field) {
            $r[$field] = (int) $r[$field];
        }
        $r['success'] = (bool) $r['success'];

        return $r + ['other' => (object) $other];
    }
}
