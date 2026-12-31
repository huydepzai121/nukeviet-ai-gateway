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

use NukeViet\Module\aigateway\Relay\Books;
use NukeViet\Module\users\Shared\Emails;

/**
 * Trang Users: quản lý tài khoản của module users cùng nhóm, ghi chú và số dư ở cổng
 */
final class People
{
    /** Mức trần số dư của New API */
    private const MOST = 500000000000000;
    private const NOBODY = 'User does not exist';
    private const TOO_HIGH = 'No permission to update users of same or higher permission level';
    private const SORTS = ['username' => 'u.username', 'created_at' => 'u.regdate', 'last_login_at' => 'u.last_login'];
    private const GROUP = "COALESCE(NULLIF(m.grp, ''), 'default')";

    public function __construct(private App $app, private Member $me)
    {
    }

    private function find(int $id): Member
    {
        global $global_config;

        $u = $this->app->members->find($id);
        // Site con chỉ thấy tài khoản của mình
        if ($u === null or ($global_config['idsite'] > 0 and (int) $u->row['idsite'] !== (int) $global_config['idsite'])) {
            Stop::refuse(self::NOBODY);
        }
        $u->role = $this->app->members->adminRole($id);

        return $u;
    }

    /**
     * Quản trị tối cao quản lý mọi người, quản trị của module chỉ quản lý thành viên thường. Quản trị của module khác và
     * quản trị đang bị đình chỉ cũng là quản trị của site
     */
    private function manages(Member $u): bool
    {
        $theirs = $this->app->members->siteLevel($u->id);
        if (!$this->me->isRoot()) {
            return $theirs === 0;
        }
        $mine = $this->app->members->siteLevel($this->me->id);

        return $theirs === 0 or $mine === 1 or $theirs > $mine or $u->id === $this->me->id;
    }

    private function managed(int $id, string $why = self::TOO_HIGH): Member
    {
        $u = $this->find($id);
        if (!$this->manages($u)) {
            Stop::refuse($why);
        }

        return $u;
    }

    /**
     * Tài khoản mà người đang xem được quản lý, cho phần liên kết
     */
    public function reach(int $id, string $why): Member
    {
        return $this->managed($id, $why);
    }

    /**
     * Bỏ email của tài khoản. NukeViet bắt buộc mỗi tài khoản một email nên thay bằng địa chỉ tạm
     */
    public function clearEmail(Member $u): void
    {
        $this->needAccount('access_editus');
        $this->app->sql->exec('UPDATE ' . $this->app->users . ' SET email=?, email_verification_time=0, last_update=? WHERE userid=?', [strtolower(Text::random(24)) . Member::NO_EMAIL, NV_CURRENTTIME, $u->id]);
        $this->log('log_edit_user', $u->id);
    }

    /**
     * Tên, mật khẩu, khóa và xóa tài khoản có tác dụng trên cả site, nên theo quyền mà module users cho mỗi cấp quản trị
     *
     * @param string $what access_addus, access_editus, access_passus, access_waiting hoặc access_delus
     */
    private function needAccount(string $what): void
    {
        global $global_users_config, $sys_mods;

        $level = $this->app->members->siteLevel($this->me->id);
        $rights = $global_users_config['access_admin'] ?? '';
        $rights = is_array($rights) ? $rights : (unserialize((string) $rights, NV_UNSERIALIZE_SAFE) ?: []);
        if (empty($rights[$what][$level]) or ($level === 3 and !in_array($this->me->id, array_map('intval', explode(',', (string) $sys_mods['users']['admins'])), true))) {
            Stop::refuse('no permission');
        }
    }

    public function list(): Reply
    {
        global $global_config;

        $req = $this->app->req;
        $page = new Page($req);
        $where = $args = [];
        if ($global_config['idsite'] > 0) {
            $where[] = 'u.idsite=' . (int) $global_config['idsite'];
        }
        $word = $req->query('keyword');
        if ($word !== '') {
            $like = Sql::like($word);
            $where[] = "(u.userid=? OR u.username LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR m.display_name LIKE ? ESCAPE '!')";
            array_push($args, ctype_digit($word) ? (int) $word : -1, $like, $like, $like);
        }
        $group = $req->query('group');
        if ($group !== '') {
            $where[] = self::GROUP . '=?';
            $args[] = $group;
        }
        $role = $req->queryInt('role', -1);
        if ($role >= 0) {
            $where[] = $this->app->members->roleSql() . '=' . $role;
        }
        $status = $req->queryInt('status');
        if ($status !== 0) {
            // Tài khoản đã xóa thì không còn dòng nào để liệt kê
            $where[] = match ($status) {
                1 => 'u.active=1',
                2 => 'u.active=0',
                default => '0'
            };
        }
        $filter = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $sort = $req->query('sort_by');
        $column = match (true) {
            $sort === 'quota' => $this->app->billing->balanceSql('u.userid'),
            $sort === 'group' => self::GROUP,
            default => self::SORTS[$sort] ?? 'u.userid'
        };
        $way = $req->query('sort_order') === 'asc' ? 'ASC' : 'DESC';
        $rows = $this->app->members->many($filter . ' ORDER BY ' . $column . ' ' . $way . ', u.userid DESC' . $page->limit(), $args);

        return $page->reply($this->app->members->count($filter, $args), array_map(fn ($u) => $u->adminJson(), $rows));
    }

    public function show(int $id): Reply
    {
        return Reply::data($this->managed($id, 'No permission to access users of same or higher level')->adminJson());
    }

    private function checkShown(string $shown): void
    {
        if (strlen($shown) > 60) {
            Stop::refuse('Display name is too long');
        }
    }

    private static function checkPassword(string $password): void
    {
        global $global_config;

        $why = nv_check_valid_pass($password, $global_config['nv_upassmax'], $global_config['nv_upassmin']);
        if ($why !== '') {
            Stop::refuse(Guard::plain($why));
        }
    }

    private static function checkName(string $name): void
    {
        $why = nv_check_username_reg($name);
        if ($why !== '') {
            Stop::refuse(Guard::plain($why));
        }
    }

    public function add(): Reply
    {
        global $crypt, $global_config;

        $req = $this->app->req;
        $name = $req->title('username', 100);
        $password = $req->title('password');
        $shown = $req->str('display_name');
        $role = $req->int('role');
        if ($name === '' or $password === '' or !in_array($role, [Member::ROLE_USER, Member::ROLE_ADMIN, Member::ROLE_ROOT], true)) {
            return Reply::refuse('Invalid parameters');
        }
        $this->checkShown($shown);
        if ($role >= $this->me->role) {
            return Reply::refuse('Cannot create users with permission level equal to or higher than yourself');
        }
        $this->needAccount('access_addus');
        self::checkPassword($password);
        self::checkName($name);
        $register = new Register($this->app);
        $why = $register->full();
        if ($why !== '') {
            return Reply::refuse($why);
        }
        if ($role >= Member::ROLE_ADMIN) {
            (new Proofs($this->app))->need('admin.user.create', ['role' => $role]);
        }
        $id = $register->create($name, $crypt->hash_password($password, $global_config['hashprefix']), strtolower(Text::random(24)) . Member::NO_EMAIL, false, 0, false);
        $shown !== '' && $this->app->members->update($id, ['display_name' => $shown]);
        if ($role >= Member::ROLE_ADMIN) {
            $why = $this->staff()->add($this->find($id), $this->me);
            if ($why !== '') {
                return Reply::refuse($why);
            }
        }
        $this->log('log_add_user', $id);

        return Reply::ok();
    }

    private function staff(): Staff
    {
        return new Staff($this->app, $this->app->core->module);
    }

    private function log(string $what, int $id): void
    {
        global $nv_Cache;

        nv_insert_logs(NV_LANG_DATA, 'users', $what, 'userid ' . $id, $this->me->id);
        $nv_Cache->delMod('users');
    }

    public function update(): Reply
    {
        $req = $this->app->req;
        $old = $this->find($req->int('id'));
        $name = $req->title('username', 100);
        $password = $req->title('password');
        $shown = $req->str('display_name');
        $role = $req->int('role');
        $group = $req->str('group');
        if ($name === '' or ($role !== 0 and $role !== $old->role) or strlen($group) > 64) {
            return Reply::refuse('Invalid parameters');
        }
        $this->checkShown($shown);
        if (!$this->manages($old)) {
            return Reply::refuse(self::TOO_HIGH);
        }
        $renamed = $name !== $old->username;
        if ($renamed) {
            $this->needAccount('access_editus');
            self::checkName($name);
        }
        if ($password !== '') {
            $this->needAccount('access_passus');
            self::checkPassword($password);
            (new Proofs($this->app))->need('admin.user.update', ['user_id' => $old->id]);
            Account::setPassword($this->app, $old, $password, false);
            $this->app->sessions->endOthers($old->id, $old->id === $this->me->id ? $this->app->sessions->sid() : '');
        }
        if ($renamed) {
            $this->app->sql->exec('UPDATE ' . $this->app->users . ' SET username=?, md5username=?, last_update=? WHERE userid=?', [$name, nv_md5safe($name), NV_CURRENTTIME, $old->id]);
        }
        $this->app->members->update($old->id, ['display_name' => $shown, 'grp' => $group === '' ? $old->group : $group, 'remark' => mb_substr($req->str('remark'), 0, 255)]);
        if ($renamed or $password !== '') {
            $this->log('log_edit_user', $old->id);
        }

        return Reply::ok();
    }

    /**
     * POST /api/user/manage: khóa, mở, đổi quyền, đổi số dư hoặc xóa
     */
    public function manage(): Reply
    {
        $req = $this->app->req;
        $u = $this->managed($req->int('id'));
        $action = $req->str('action');
        if ($action === 'add_quota') {
            return $this->adjust($u, $req->str('mode'), $req->int('value'));
        }
        if ($action === 'delete') {
            return $this->delete($u->id);
        }
        $why = match ($action) {
            'disable' => $u->isRoot() ? 'Cannot disable super administrator user' : '',
            'enable' => '',
            'promote' => match (true) {
                !$this->me->isRoot() => 'Regular administrators cannot promote other users to administrator',
                $u->isAdmin() => 'This user is already an administrator',
                default => ''
            },
            'demote' => match (true) {
                $u->isRoot() => 'Cannot demote super administrator user',
                !$u->isAdmin() => 'This user is already a common user',
                default => ''
            },
            default => 'Invalid parameters'
        };
        if ($why !== '') {
            return Reply::refuse($why);
        }
        $switches = $action === 'disable' || $action === 'enable';
        $switches && $this->needAccount('access_waiting');
        (new Proofs($this->app))->need('admin.user.manage', ['user_id' => $u->id, 'action' => $action]);
        if ($switches) {
            $on = $action === 'enable';
            $this->app->sql->exec('UPDATE ' . $this->app->users . ' SET active=?, last_update=? WHERE userid=?', [(int) $on, NV_CURRENTTIME, $u->id]);
            $this->log($on ? 'active_users' : 'unactive_users', $u->id);
        } elseif ($action === 'promote') {
            $why = $this->staff()->add($u, $this->me);
            if ($why !== '') {
                return Reply::refuse($why);
            }
        } else {
            $this->staff()->remove($u, $this->me);
        }
        if ($action === 'disable' or $action === 'demote') {
            $this->app->sessions->endOthers($u->id);
        }

        return Reply::data([
            'role' => match ($action) {
                'promote' => Member::ROLE_ADMIN,
                'demote' => Member::ROLE_USER,
                default => $u->role
            },
            'status' => match ($action) {
                'disable' => 2,
                'enable' => 1,
                default => $u->status
            }
        ]);
    }

    private function adjust(Member $u, string $mode, int $value): Reply
    {
        if (!in_array($mode, ['add', 'subtract', 'override'], true)) {
            return Reply::refuse('Invalid parameters');
        }
        if ($mode !== 'override' and $value <= 0) {
            return Reply::refuse('Quota change amount cannot be zero');
        }
        if (abs($value) > self::MOST) {
            return Reply::refuse('Quota value exceeds valid range');
        }
        $done = $this->app->billing->adjustQuota($u->id, $mode, $value, self::MOST, 'Quản trị ' . $this->me->username . ' điều chỉnh số dư', $this->me->id);
        if ($done === null) {
            return Reply::refuse('Quota value exceeds valid range');
        }
        [$from, $to] = $done;
        $this->app->core->books->write([
            'userid' => $u->id,
            'username' => $u->username,
            'type' => Books::TOPUP,
            'content' => match ($mode) {
                'add' => 'Increased user quota by ' . $value,
                'subtract' => 'Decreased user quota by ' . $value,
                default => 'Overrode user quota from ' . $from . ' to ' . $to
            },
            'other' => [
                'op' => [
                    'action' => 'user.quota_' . $mode,
                    'params' => ['from' => $from, 'mode' => $mode, 'requested_quota' => $value, 'target_user_id' => $u->id, 'target_username' => $u->username, 'to' => $to]
                ],
                'admin_info' => ['admin_id' => $this->me->id, 'admin_username' => $this->me->username]
            ]
        ]);

        return Reply::ok();
    }

    /**
     * Xóa tài khoản khỏi site cùng khóa và phiên. Nhật ký gọi và sổ ví vẫn giữ
     */
    public function delete(int $id): Reply
    {
        $u = $this->find($id);
        if ($this->me->role <= $u->role or !$this->manages($u)) {
            return Reply::refuse(self::TOO_HIGH);
        }
        $this->needAccount('access_delus');
        (new Proofs($this->app))->need('admin.user.delete', ['user_id' => $id]);
        if ($u->isAdmin()) {
            $this->staff()->remove($u, $this->me);
        }
        // Người còn là quản trị ở nơi khác thì phải bỏ quyền trong phần quản trị của NukeViet trước
        if ($this->app->members->siteLevel($id) !== 0) {
            return Reply::refuse(self::TOO_HIGH);
        }
        $this->app->billing->settleWallet($id);
        $this->erase($u);

        return Reply::ok();
    }

    /**
     * Tự xóa tài khoản của mình. Quản trị của site phải được bỏ quyền trong phần quản trị của NukeViet trước
     */
    public function leave(): Reply
    {
        global $global_config;

        $me = $this->app->members->find($this->me->id);
        if ($this->me->isAdmin() or $this->app->members->siteLevel($me->id) !== 0) {
            return Reply::refuse('Super administrator account cannot be deleted');
        }
        (new Proofs($this->app))->need('account.delete');
        $this->app->billing->settleWallet($me->id);
        $this->erase($me);

        return Reply::ok();
    }

    /**
     * Các bước mà module users làm khi xóa một thành viên, cùng phần riêng của cổng
     */
    private function erase(Member $u): void
    {
        $sql = $this->app->sql;
        $users = $this->app->users;
        $row = $sql->row('SELECT group_id, username, first_name, last_name, gender, email, photo, in_groups, idsite, language FROM ' . $users . ' WHERE userid=?', [$u->id]);
        $info = $sql->row('SELECT * FROM ' . $users . '_info WHERE userid=?', [$u->id]) ?? [];
        $sql->atomic(function () use ($u, $sql, $users, $row) {
            $sql->exec('UPDATE ' . $users . '_groups SET numbers=numbers-1 WHERE numbers>0 AND group_id IN (SELECT group_id FROM ' . $users . '_groups_users WHERE userid=? AND approved=1)', [$u->id]);
            $new = (int) $row['group_id'] === 7 || in_array('7', explode(',', (string) $row['in_groups']), true);
            $sql->exec('UPDATE ' . $users . '_groups SET numbers=numbers-1 WHERE numbers>0 AND group_id=?', [$new ? 7 : 4]);
            foreach (['_groups_users', '_openid', '_info', '_oldpass', '_login', '_passkey', '_backupcodes', '_deleted', ''] as $name) {
                $sql->exec('DELETE FROM ' . $users . $name . ' WHERE userid=?', [$u->id]);
            }
            foreach (['_tokens', '_members', '_sessions', '_flows', '_checkins', '_subscriptions', '_bindings', '_passkeys', '_access_tokens'] as $name) {
                $sql->exec('DELETE FROM ' . $this->app->table . $name . ' WHERE userid=?', [$u->id]);
            }
        });
        $this->eraseFiles($row, $info);
        $this->log('log_del_user', $u->id);
        if ($u->email !== '') {
            nv_sendmail_template_async(['users', Emails::USER_DELETE], [[
                'to' => $u->email,
                'data' => ['first_name' => $row['first_name'], 'last_name' => $row['last_name'], 'username' => $row['username'], 'email' => $row['email'], 'gender' => $row['gender'], 'lang' => NV_LANG_INTERFACE]
            ]], NV_LANG_INTERFACE);
        }
        nv_apply_hook('users', 'user_delete', [$u->id, $row]);
    }

    private function eraseFiles(array $row, array $info): void
    {
        global $sys_mods;

        foreach (nv_get_users_field_config() as $name => $field) {
            if ($field['field_type'] !== 'file' or empty($info[$name])) {
                continue;
            }
            foreach (array_map('trim', explode(',', $info[$name])) as $file) {
                $saved = get_file_save_info($file);
                if (is_file(NV_UPLOADS_REAL_DIR . '/' . $sys_mods['users']['module_upload'] . '/userfiles/' . $saved['dir'] . '/' . $saved['basename'])) {
                    delete_userfile($saved);
                }
            }
        }
        if (!empty($row['photo']) and is_file(NV_ROOTDIR . '/' . $row['photo'])) {
            nv_deletefile(NV_ROOTDIR . '/' . $row['photo']);
        }
    }

    public function dropTwoStep(int $id): Reply
    {
        $u = $this->managed($id, 'No permission to change the 2FA settings of users at the same or higher level');
        $this->needAccount('access_editus');
        (new Proofs($this->app))->need('admin.user.2fa.disable', ['user_id' => $id]);
        if (empty($u->row['active2step'])) {
            return Reply::refuse('Two-factor authentication is not enabled.');
        }
        (new TwoStep($this->app))->drop($u, '');

        return Reply::data(null, 'Two-factor authentication reset');
    }

    public function dropPasskeys(int $id): Reply
    {
        $u = $this->managed($id, 'no permission');
        $this->needAccount('access_editus');
        (new Proofs($this->app))->need('admin.user.passkey.reset', ['user_id' => $id]);
        if (!(new Passkeys($this->app))->forget($u, '')) {
            return Passkeys::none();
        }
        $this->log('log_edit_user', $u->id);

        return Reply::data(null, 'Passkey reset successfully');
    }
}
