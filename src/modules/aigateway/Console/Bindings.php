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
 * Tài khoản ở dịch vụ khác mà thành viên đã liên kết để đăng nhập. Mỗi người một tài khoản ở mỗi dịch vụ.
 * Dịch vụ có sẵn ghi bằng tên, nhà cung cấp tự thêm ghi là realm:<mã số>
 */
final class Bindings
{
    private const NOBODY = 'User does not exist';

    private string $table;

    public function __construct(private App $app)
    {
        $this->table = $app->table . '_bindings';
    }

    /**
     * Còn ai liên kết với nhà cung cấp tự thêm này không
     */
    public function uses(int $realm): bool
    {
        return $this->app->sql->val('SELECT 1 FROM ' . $this->table . ' b JOIN ' . $this->app->users . ' u ON u.userid=b.userid WHERE b.provider=? LIMIT 1', ['realm:' . $realm]) !== null;
    }

    /**
     * Thành viên giữ tài khoản này, 0 khi chưa có ai
     */
    public function holder(string $provider, string $account): int
    {
        return (int) $this->app->sql->val('SELECT b.userid FROM ' . $this->table . ' b JOIN ' . $this->app->users . ' u ON u.userid=b.userid WHERE b.provider=? AND b.account_id=?', [$provider, $account]);
    }

    public function accountOf(int $userid, string $provider): string
    {
        return (string) $this->app->sql->val('SELECT account_id FROM ' . $this->table . ' WHERE userid=? AND provider=?', [$userid, $provider]);
    }

    /**
     * Liên kết, thay cho tài khoản cũ của người này ở cùng dịch vụ
     *
     * @return bool false khi tài khoản đó đã có người giữ
     */
    public function bind(int $userid, string $provider, string $account): bool
    {
        try {
            return $this->app->sql->atomic(function () use ($userid, $provider, $account) {
                if ($this->holder($provider, $account) > 0) {
                    return false;
                }
                // Dòng của người đã bị xóa khỏi site thì không giữ chỗ nữa
                $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE provider=? AND (account_id=? OR userid=?)', [$provider, $account, $userid]);
                $this->app->sql->insert($this->table, ['userid' => $userid, 'provider' => $provider, 'account_id' => $account, 'created_at' => time()]);

                return true;
            });
        } catch (\PDOException $e) {
            // Hai người cùng liên kết một tài khoản trong một lúc
            if ($e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
    }

    private function drop(int $userid, string $provider): void
    {
        $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE userid=? AND provider=?', [$userid, $provider]);
    }

    /**
     * Các liên kết với nhà cung cấp tự thêm
     */
    private function listed(int $userid): array
    {
        $rows = $this->app->sql->all('SELECT r.id, r.name, r.slug, r.icon, b.account_id FROM ' . $this->table . ' b JOIN ' . $this->app->table . "_realms r ON b.provider=CONCAT('realm:', r.id) WHERE b.userid=? ORDER BY b.created_at, r.id", [$userid]);

        return array_map(fn ($r) => [
            'provider_id' => (int) $r['id'], 'provider_name' => $r['name'], 'provider_slug' => $r['slug'], 'provider_icon' => $r['icon'], 'provider_user_id' => $r['account_id']
        ], $rows);
    }

    public function own(Member $me): Reply
    {
        return Reply::data($this->listed($me->id));
    }

    public function of(People $people, int $id): Reply
    {
        return Reply::data($this->listed($people->reach($id, 'no permission')->id));
    }

    /**
     * Bỏ nhà cung cấp $without thì người này còn cách nào để đăng nhập không
     */
    private function hasWayIn(Member $me, string $without): bool
    {
        if ($this->app->options->on('PasswordLoginEnabled') and $me->row['password'] !== '') {
            return true;
        }
        $oauth = new Oauth($this->app);
        foreach ($this->app->sql->all('SELECT provider FROM ' . $this->table . ' WHERE userid=? AND provider<>?', [$me->id, $without]) as $row) {
            if ($oauth->works($row['provider'])) {
                return true;
            }
        }

        return (new Passkeys($this->app))->helps($me->id);
    }

    /**
     * Người dùng tự bỏ liên kết với nhà cung cấp tự thêm
     */
    public function drops(Member $me, int $realm): Reply
    {
        if ($realm <= 0) {
            return Reply::refuse('Invalid provider ID');
        }
        (new Proofs($this->app))->need('account.binding.unbind', ['provider_id' => $realm]);
        $provider = 'realm:' . $realm;
        if ($this->accountOf($me->id, $provider) === '') {
            return Reply::problem('ACCOUNT_SECURITY_STATE_CHANGED', 'Account bindings have changed. Start this operation again.', 409);
        }
        if (!$this->hasWayIn($me, $provider)) {
            return Reply::problem('LAST_LOGIN_METHOD', 'Add another login method before unlinking this account.');
        }
        $this->drop($me->id, $provider);
        Mail::news(Mail::lang($this->app->req), $me->email, $this->app->options->get('SystemName'), 'unlinked');

        return Reply::json(200, ['data' => ['notification_warning' => false], 'message' => 'Unbound successfully', 'message_key' => 'Unbound successfully', 'success' => true]);
    }

    /**
     * Quản trị viên bỏ liên kết của người khác với nhà cung cấp tự thêm
     */
    public function dropsFor(People $people, int $id, int $realm): Reply
    {
        $u = $people->reach($id, 'no permission');
        if ($realm <= 0) {
            return Reply::refuse('Invalid provider ID');
        }
        (new Proofs($this->app))->need('admin.user.binding.clear', ['user_id' => $id, 'provider_id' => $realm]);
        $this->drop($u->id, 'realm:' . $realm);

        return Reply::ok('success');
    }

    /**
     * Quản trị viên bỏ email hoặc liên kết với dịch vụ có sẵn của người khác
     */
    public function clear(People $people, int $id, string $kind): Reply
    {
        $u = $people->reach($id, 'No permission to access users of same or higher level');
        $what = strtolower(trim(rawurldecode($kind)));
        (new Proofs($this->app))->need('admin.user.binding.clear', ['user_id' => $id, 'binding_type' => $what]);
        if ($what === 'email') {
            $people->clearEmail($u);
        } elseif (in_array($what, [...Oauth::BUILT_IN, 'wechat'], true)) {
            $this->drop($u->id, $what);
        } else {
            return Reply::refuse('invalid binding type');
        }

        return Reply::ok('success');
    }
}
