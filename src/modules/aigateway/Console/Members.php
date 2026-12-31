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
 * Đọc và ghi tài khoản: phần chung ở bảng users của NukeViet, phần riêng của cổng ở bảng _members
 */
final class Members
{
    private const COLUMNS = 'u.userid, u.username, u.password, u.email, u.first_name, u.last_name, u.gender, u.active, u.active2step, u.secretkey, u.sec_keys, u.in_groups, u.regdate, u.last_login, u.last_agent, u.last_ip, u.last_openid, u.language, u.pass_creation_time, u.delete_at, u.photo, u.group_id, u.idsite,
        m.display_name, m.grp, m.setting, m.remark, m.aff_code, m.aff_count, m.aff_quota, m.aff_history, m.inviter_id, m.stripe_customer';

    /**
     * @param string $moduleAdmins Mã các quản trị của module, cách nhau bằng dấu phẩy
     */
    public function __construct(private Core $core, private string $moduleAdmins)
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
        $sql = 'SELECT ' . self::COLUMNS . ', (SELECT MIN(s.end_time) FROM ' . $this->core->subs->table . " s WHERE s.userid=u.userid AND s.status='active') AS sub_end FROM " . $this->core->users . ' u LEFT JOIN ' . $this->core->table . '_members m ON m.userid=u.userid WHERE ' . $where . ' LIMIT 1';
        $row = $this->core->sql->row($sql, $args);
        if ($row !== null and $row['sub_end'] !== null and $row['sub_end'] <= time()) {
            // Gói vừa hết hạn có thể đưa người này về nhóm cũ
            $this->core->subs->tend((int) $row['userid']);
            $row = $this->core->sql->row($sql, $args);
        }
        if ($row === null) {
            return null;
        }
        $member = new Member($row);
        $member->linked = fn () => $this->links([$member->id])[$member->id] ?? [];
        $this->fillMoney($member);

        return $member;
    }

    /**
     * Tài khoản ở dịch vụ khác của nhiều người
     *
     * @param int[] $ids
     * @return array<int, array<string, string>>
     */
    private function links(array $ids): array
    {
        $out = [];
        foreach ($ids ? $this->core->sql->all('SELECT userid, provider, account_id FROM ' . $this->core->table . '_bindings WHERE userid IN (' . implode(',', array_map('intval', $ids)) . ')') : [] as $row) {
            $out[(int) $row['userid']][$row['provider']] = $row['account_id'];
        }

        return $out;
    }

    private function from(): string
    {
        return ' FROM ' . $this->core->users . ' u LEFT JOIN ' . $this->core->table . '_members m ON m.userid=u.userid LEFT JOIN ' . NV_AUTHORS_GLOBALTABLE . ' a ON a.admin_id=u.userid AND a.lev!=0 AND a.is_suspend=0 ';
    }

    /**
     * Biểu thức SQL cho quyền của tài khoản, cùng cách tính với adminRole()
     */
    public function roleSql(): string
    {
        $admins = implode(',', array_filter(array_map('intval', explode(',', $this->moduleAdmins)))) ?: '0';

        return '(CASE WHEN a.lev IN (1, 2) THEN ' . Member::ROLE_ROOT . ' WHEN a.lev=3 AND u.userid IN (' . $admins . ') THEN ' . Member::ROLE_ADMIN . ' ELSE ' . Member::ROLE_USER . ' END)';
    }

    public function count(string $where, array $args): int
    {
        return (int) $this->core->sql->val('SELECT COUNT(*)' . $this->from() . $where, $args);
    }

    /**
     * Một trang tài khoản, đã có quyền và số dư
     *
     * @param string $rest WHERE, ORDER BY và LIMIT trên các bảng u (users), m (_members), a (quản trị)
     * @return Member[]
     */
    public function many(string $rest, array $args): array
    {
        $rows = $this->core->sql->all('SELECT ' . self::COLUMNS . ', ' . $this->roleSql() . ' AS site_role' . $this->from() . $rest, $args);
        $links = $this->links(array_column($rows, 'userid'));

        return array_map(function ($row) use ($links) {
            $member = new Member($row);
            $member->linked = $links[$member->id] ?? [];
            $member->role = (int) $row['site_role'];
            $this->fillMoney($member);

            return $member;
        }, $rows);
    }

    /**
     * Cấp quản trị trên cả site kể cả khi đang bị đình chỉ, 0 là thành viên thường
     */
    public function siteLevel(int $userid): int
    {
        return (int) $this->core->sql->val('SELECT lev FROM ' . NV_AUTHORS_GLOBALTABLE . ' WHERE admin_id=?', [$userid]);
    }

    /**
     * Số dư và mức đã dùng, tính bằng đơn vị quota của New API
     */
    private function fillMoney(Member $member): void
    {
        $account = $this->core->billing->account($member->id);
        $member->quota = $account['quota'];
        $member->usedQuota = $account['used'];
        $member->requestCount = $account['count'];
    }

    /**
     * Quyền quản trị của tài khoản theo NukeViet: tối cao và điều hành chung là root, quản trị module này là admin
     */
    public function adminRole(int $userid): int
    {
        $lev = (int) $this->core->sql->val('SELECT lev FROM ' . NV_AUTHORS_GLOBALTABLE . ' WHERE admin_id=? AND lev!=0 AND is_suspend=0', [$userid]);
        if ($lev === 1 or $lev === 2) {
            return Member::ROLE_ROOT;
        }
        if ($lev === 3 and in_array($userid, array_map('intval', explode(',', $this->moduleAdmins)), true)) {
            return Member::ROLE_ADMIN;
        }

        return Member::ROLE_USER;
    }

    /**
     * Bảo đảm tài khoản có dòng riêng trong _members
     */
    public function ensure(int $userid): void
    {
        $this->core->sql->exec('INSERT IGNORE INTO ' . $this->core->table . "_members (userid, setting, add_time) VALUES (?, '', ?)", [$userid, time()]);
    }

    /**
     * @param array<string, int|string> $values
     */
    public function update(int $userid, array $values): void
    {
        $this->ensure($userid);
        $this->core->sql->exec('UPDATE ' . $this->core->table . '_members SET `' . implode('`=?, `', array_keys($values)) . '`=? WHERE userid=?', [...array_values($values), $userid]);
    }

    /**
     * Gộp thay đổi vào phần tùy chọn cá nhân, giá trị null là bỏ mục đó
     */
    public function patchSetting(int $userid, array $patch): void
    {
        $this->ensure($userid);
        $this->core->sql->atomic(function () use ($userid, $patch) {
            $now = json_decode((string) $this->core->sql->val('SELECT setting FROM ' . $this->core->table . '_members WHERE userid=? FOR UPDATE', [$userid]), true) ?: [];
            foreach ($patch as $name => $value) {
                if ($value === null) {
                    unset($now[$name]);
                } else {
                    $now[$name] = $value;
                }
            }
            $this->core->sql->exec('UPDATE ' . $this->core->table . '_members SET setting=? WHERE userid=?', [$now ? Reply::encode($now) : '', $userid]);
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

        return $code === '' ? 0 : (int) $this->core->sql->val('SELECT userid FROM ' . $this->core->table . '_members WHERE aff_code=? ORDER BY userid LIMIT 1', [$code]);
    }
}
