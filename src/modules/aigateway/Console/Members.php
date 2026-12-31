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
 * Đọc và ghi tài khoản: phần chung ở bảng users của NukeViet, phần riêng của cổng ở bảng _members
 */
final class Members
{
    private const COLUMNS = 'u.userid, u.username, u.password, u.email, u.first_name, u.last_name, u.gender, u.active, u.active2step, u.secretkey, u.sec_keys, u.in_groups, u.regdate, u.last_login, u.last_agent, u.last_ip, u.last_openid, u.language, u.pass_creation_time, u.delete_at,
        m.display_name, m.grp, m.setting, m.remark, m.aff_code, m.aff_count, m.aff_quota, m.aff_history, m.inviter_id';

    public function __construct(private App $app)
    {
    }

    public function find(int $id): ?Member
    {
        return $id > 0 ? $this->first('u.userid=?', [$id]) : null;
    }

    /**
     * @return Member|null Tài khoản đầu tiên khớp điều kiện
     */
    public function first(string $where, array $args): ?Member
    {
        $row = $this->app->sql->row('SELECT ' . self::COLUMNS . ' FROM ' . $this->app->users . ' u LEFT JOIN ' . $this->app->table . '_members m ON m.userid=u.userid WHERE ' . $where . ' LIMIT 1', $args);
        if ($row === null) {
            return null;
        }
        $member = new Member($row);
        $this->fillMoney($member);

        return $member;
    }

    /**
     * Số dư và mức đã dùng, tính bằng đơn vị quota của New API
     */
    private function fillMoney(Member $member): void
    {
        $info = $this->app->billing->info($member->id);
        $member->quota = $this->app->toQuota($info['balance']);
        $member->usedQuota = $this->app->toQuota($info['total_spent']);
        $member->requestCount = (int) $this->app->sql->val('SELECT COALESCE(SUM(total_requests), 0) FROM ' . $this->app->table . '_keys WHERE userid=?', [$member->id]);
    }

    /**
     * Quyền quản trị của tài khoản theo NukeViet: tối cao và điều hành chung là root, quản trị module này là admin
     */
    public function adminRole(int $userid): int
    {
        $lev = (int) $this->app->sql->val('SELECT lev FROM ' . NV_AUTHORS_GLOBALTABLE . ' WHERE admin_id=? AND lev!=0 AND is_suspend=0', [$userid]);
        if ($lev === 1 or $lev === 2) {
            return Member::ROLE_ROOT;
        }
        if ($lev === 3 and in_array($userid, array_map('intval', explode(',', $this->app->moduleAdmins)), true)) {
            return Member::ROLE_ADMIN;
        }

        return Member::ROLE_USER;
    }

    /**
     * Bảo đảm tài khoản có dòng riêng trong _members
     */
    public function ensure(int $userid): void
    {
        $this->app->sql->exec('INSERT IGNORE INTO ' . $this->app->table . "_members (userid, setting, add_time) VALUES (?, '', ?)", [$userid, time()]);
    }

    /**
     * @param array<string, int|string> $values
     */
    public function update(int $userid, array $values): void
    {
        $this->ensure($userid);
        $this->app->sql->exec('UPDATE ' . $this->app->table . '_members SET `' . implode('`=?, `', array_keys($values)) . '`=? WHERE userid=?', [...array_values($values), $userid]);
    }

    /**
     * Gộp thay đổi vào phần tùy chọn cá nhân, giá trị null là bỏ mục đó
     */
    public function patchSetting(int $userid, array $patch): void
    {
        $this->ensure($userid);
        $this->app->sql->atomic(function () use ($userid, $patch) {
            $now = json_decode((string) $this->app->sql->val('SELECT setting FROM ' . $this->app->table . '_members WHERE userid=? FOR UPDATE', [$userid]), true) ?: [];
            foreach ($patch as $name => $value) {
                if ($value === null) {
                    unset($now[$name]);
                } else {
                    $now[$name] = $value;
                }
            }
            $this->app->sql->exec('UPDATE ' . $this->app->table . '_members SET setting=? WHERE userid=?', [$now ? Reply::encode($now) : '', $userid]);
        });
    }

    /**
     * Mã giới thiệu của tài khoản, tạo khi chưa có
     */
    public function affCode(Member $member): string
    {
        if ($member->affCode !== '') {
            return $member->affCode;
        }
        // Dài hơn 4 ký tự của bản gốc để không trùng khi site đông thành viên
        $code = Text::random(8);
        $this->update($member->id, ['aff_code' => $code]);

        return $code;
    }

    /**
     * Người giữ mã giới thiệu, 0 khi không có
     */
    public function inviterOf(string $code): int
    {
        $code = trim($code);

        return $code === '' ? 0 : (int) $this->app->sql->val('SELECT userid FROM ' . $this->app->table . '_members WHERE aff_code=? ORDER BY userid LIMIT 1', [$code]);
    }
}
