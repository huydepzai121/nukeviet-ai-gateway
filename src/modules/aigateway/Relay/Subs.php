<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Relay;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Gói đăng ký đang chạy: một phần quota riêng, có thể đầy lại mỗi ngày, tuần, tháng, và có thể đưa chủ gói sang nhóm khác
 */
final class Subs
{
    public const LIMIT_REACHED = 'Purchase limit for this plan has been reached';

    public string $plans;
    public string $table;

    public function __construct(private Core $core)
    {
        $this->plans = $core->table . '_plans';
        $this->table = $core->table . '_subscriptions';
    }

    // Thời gian, tính theo múi giờ của site

    /**
     * Lúc gói mua vào $from hết hạn, 0 khi độ dài của gói không dùng được
     */
    public static function end(array $plan, int $from): int
    {
        $n = (int) $plan['duration_value'];
        // Mười thế kỷ là đủ, và phép tính ngày không bị tràn
        [$most, $add] = match ($plan['duration_unit']) {
            'year' => [1000, fn () => strtotime('+' . $n . ' years', $from)],
            'month' => [12000, fn () => strtotime('+' . $n . ' months', $from)],
            'day' => [365000, fn () => strtotime('+' . $n . ' days', $from)],
            'hour' => [8760000, fn () => $from + $n * 3600],
            'custom' => [PHP_INT_MAX, fn () => (int) $plan['custom_seconds'] > 31536000000 ? 0 : $from + (int) $plan['custom_seconds']],
            default => [0, fn () => 0]
        };
        if ($n > $most or ($n <= 0 and $plan['duration_unit'] !== 'custom')) {
            return 0;
        }
        $end = (int) $add();

        return $end > $from ? $end : 0;
    }

    /**
     * Lần đầy lại kế tiếp sau $from, 0 khi không còn lần nào trước $end
     */
    public static function nextReset(array $plan, int $from, int $end): int
    {
        $every = (int) $plan['quota_reset_custom_seconds'];
        $next = match ($plan['quota_reset_period']) {
            'daily' => strtotime('tomorrow', $from),
            'weekly' => strtotime('next monday', $from),
            'monthly' => strtotime('first day of next month midnight', $from),
            'custom' => $every > 0 && $every < 31536000000 ? $from + $every : 0,
            default => 0
        };

        return $end > 0 && $next > $end ? 0 : (int) $next;
    }

    // Cho, thu hồi và làm đầy

    public function plan(int $id): ?array
    {
        return $id > 0 ? $this->core->sql->row('SELECT * FROM ' . $this->plans . ' WHERE id=?', [$id]) : null;
    }

    /**
     * Khóa dòng của thành viên và cho biết nhóm hiện tại, null khi không có tài khoản này
     */
    private function lockGroup(int $userid): ?string
    {
        if (!$this->core->sql->val('SELECT userid FROM ' . $this->core->users . ' WHERE userid=?', [$userid])) {
            return null;
        }
        $this->core->members->ensure($userid);

        return (string) $this->core->sql->val('SELECT grp FROM ' . $this->core->table . '_members WHERE userid=? FOR UPDATE', [$userid]);
    }

    private function moveTo(int $userid, string $group): void
    {
        $this->core->sql->exec('UPDATE ' . $this->core->table . '_members SET grp=? WHERE userid=?', [$group, $userid]);
    }

    /**
     * Cho một người gói $plan, chạy trong giao dịch của bên gọi
     *
     * @return string Lý do không cho được, rỗng khi xong
     */
    public function give(array $plan, int $userid, string $source): string
    {
        $sql = $this->core->sql;
        $now = time();
        $was = $this->lockGroup($userid);
        if ($was === null) {
            return 'User does not exist';
        }
        if ($plan['max_purchase_per_user'] > 0 and $this->countOf($userid, (int) $plan['id']) >= $plan['max_purchase_per_user']) {
            return self::LIMIT_REACHED;
        }
        $end = self::end($plan, $now);
        if ($end === 0) {
            return 'The duration of this plan is not valid';
        }
        $next = self::nextReset($plan, $now, $end);
        $moves = $this->moves($plan, $was);
        $moves && $this->moveTo($userid, $plan['upgrade_group']);
        $sql->insert($this->table, [
            'userid' => $userid, 'plan_id' => (int) $plan['id'], 'amount_total' => (int) $plan['total_amount'], 'amount_used' => 0, 'start_time' => $now, 'end_time' => $end,
            'status' => 'active', 'source' => $source, 'last_reset_time' => $next > 0 ? $now : 0, 'next_reset_time' => $next, 'upgrade_group' => $plan['upgrade_group'],
            'prev_user_group' => $moves ? $was : '', 'downgrade_group' => $plan['downgrade_group'], 'allow_wallet_overflow' => (int) $plan['allow_wallet_overflow'], 'created_at' => $now, 'updated_at' => $now
        ]);

        return '';
    }

    public function moves(array $plan, string $group): bool
    {
        return $plan['upgrade_group'] !== '' && $plan['upgrade_group'] !== $group;
    }

    public function countOf(int $userid, int $planId): int
    {
        return (int) $this->core->sql->val('SELECT COUNT(*) FROM ' . $this->table . ' WHERE userid=? AND plan_id=?', [$userid, $planId]);
    }

    /**
     * Đưa chủ của gói vừa hết về nhóm cũ
     *
     * @return string Nhóm mới, rỗng khi không đổi
     */
    private function fallBack(array $sub): string
    {
        if ($sub['downgrade_group'] === '' and $sub['upgrade_group'] === '') {
            return '';
        }
        $others = $this->core->sql->val('SELECT COUNT(*) FROM ' . $this->table . " WHERE userid=? AND status='active' AND end_time>? AND id<>? AND upgrade_group<>''", [(int) $sub['userid'], time(), (int) $sub['id']]);
        $now = $others > 0 ? null : $this->lockGroup((int) $sub['userid']);
        if ($now === null) {
            return '';
        }
        $to = $sub['downgrade_group'] !== '' ? $sub['downgrade_group'] : ($now === $sub['upgrade_group'] ? $sub['prev_user_group'] : '');
        if ($to === '' or $to === $now) {
            return '';
        }
        $this->moveTo((int) $sub['userid'], $to);

        return $to;
    }

    /**
     * Kết thúc ngay một gói đã cho, hoặc xóa hẳn
     *
     * @return string|null Nhóm mà chủ gói quay về (rỗng khi không đổi), null khi không có gói này
     */
    public function finish(int $id, bool $gone): ?string
    {
        return $this->core->sql->atomic(function () use ($id, $gone) {
            $sub = $this->core->sql->row('SELECT * FROM ' . $this->table . ' WHERE id=? FOR UPDATE', [$id]);
            if ($sub === null) {
                return null;
            }
            if ($gone) {
                $this->core->sql->exec('DELETE FROM ' . $this->table . ' WHERE id=?', [$id]);
            } else {
                $this->core->sql->exec('UPDATE ' . $this->table . " SET status='cancelled', end_time=?, updated_at=? WHERE id=?", [time(), time(), $id]);
            }

            return $this->fallBack($sub);
        });
    }

    /**
     * Làm đầy lại các gói đang chạy theo yêu cầu của quản trị
     *
     * @param int  $userid 0 là mọi người
     * @param bool $ahead  Tính lại lần đầy kế tiếp từ bây giờ
     * @return int[] Chủ của từng gói đã làm đầy
     */
    public function refill(array $plan, int $userid, bool $ahead): array
    {
        return $this->core->sql->atomic(function () use ($plan, $userid, $ahead) {
            $now = time();
            $rows = $this->core->sql->all('SELECT * FROM ' . $this->table . ' WHERE plan_id=?' . ($userid > 0 ? ' AND userid=' . $userid : '') . " AND status='active' AND end_time>? ORDER BY userid, end_time, id FOR UPDATE", [(int) $plan['id'], $now]);
            foreach ($rows as $s) {
                $next = $ahead ? self::nextReset($plan, $now, (int) $s['end_time']) : (int) $s['next_reset_time'];
                $last = $ahead ? ($next > 0 ? $now : 0) : (int) $s['last_reset_time'];
                $this->core->sql->exec('UPDATE ' . $this->table . ' SET amount_used=0, next_reset_time=?, last_reset_time=?, updated_at=? WHERE id=?', [$next, $last, $now, (int) $s['id']]);
            }

            return array_map('intval', array_column($rows, 'userid'));
        });
    }

    /**
     * Làm đầy gói đã tới lịch. Dòng $sub phải đang được khóa
     *
     * @return array Gói như lúc này
     */
    private function refillDue(array $sub): array
    {
        $now = time();
        if ($sub['next_reset_time'] > $now) {
            return $sub;
        }
        $plan = $this->plan((int) $sub['plan_id']);
        if ($plan === null or $plan['quota_reset_period'] === 'never') {
            return $sub;
        }
        $end = (int) $sub['end_time'];
        $from = (int) ($sub['last_reset_time'] > 0 ? $sub['last_reset_time'] : $sub['start_time']);
        $next = self::nextReset($plan, $from, $end);
        $steps = 0;
        // Chu kỳ ngắn mà nghỉ lâu thì nhảy một bước
        if ($plan['quota_reset_period'] === 'custom' and $next > 0 and $next <= $now) {
            $steps = 1;
            $from += intdiv($now - $from, (int) $plan['quota_reset_custom_seconds']) * (int) $plan['quota_reset_custom_seconds'];
            $next = self::nextReset($plan, $from, $end);
        }
        while ($next > 0 and $next <= $now) {
            ++$steps;
            $from = $next;
            $next = self::nextReset($plan, $from, $end);
        }
        if ($steps === 0 and ($sub['next_reset_time'] > 0 or $next === 0)) {
            return $sub;
        }
        if ($steps > 0) {
            $sub['amount_used'] = 0;
        }
        $sub['last_reset_time'] = $from;
        $sub['next_reset_time'] = $next;
        $this->core->sql->exec('UPDATE ' . $this->table . ' SET amount_used=?, last_reset_time=?, next_reset_time=?, updated_at=? WHERE id=?', [(int) $sub['amount_used'], $from, $next, $now, (int) $sub['id']]);

        return $sub;
    }

    /**
     * Kết thúc các gói hết hạn và làm đầy các gói tới lịch, của một người hoặc của mọi người
     */
    public function tend(int $userid = 0): void
    {
        $sql = $this->core->sql;
        $now = time();
        $whose = $userid > 0 ? ' AND userid=' . $userid : '';
        foreach ($sql->all('SELECT DISTINCT userid FROM ' . $this->table . " WHERE status='active' AND end_time<=?" . $whose . ' LIMIT 200', [$now]) as $r) {
            $sql->atomic(function () use ($sql, $r, $now) {
                if ($sql->exec('UPDATE ' . $this->table . " SET status='expired', updated_at=? WHERE userid=? AND status='active' AND end_time<=?", [$now, (int) $r['userid'], $now]) === 0) {
                    return;
                }
                // Gói hết sau cùng quyết định nhóm
                $last = $sql->row('SELECT * FROM ' . $this->table . " WHERE userid=? AND status='expired' AND (downgrade_group<>'' OR upgrade_group<>'') ORDER BY end_time DESC, id DESC LIMIT 1", [(int) $r['userid']]);
                $last === null || $this->fallBack($last);
            });
        }
        foreach ($sql->all('SELECT id FROM ' . $this->table . " WHERE status='active' AND next_reset_time>0 AND next_reset_time<=?" . $whose . ' LIMIT 200', [$now]) as $r) {
            $sql->atomic(function () use ($sql, $r) {
                $this->refillDue($sql->row('SELECT * FROM ' . $this->table . ' WHERE id=? FOR UPDATE', [(int) $r['id']]));
            });
        }
    }

    // Trả tiền cho yêu cầu

    /**
     * Số gói đang chạy và số gói không cho dùng tiếp bằng ví
     *
     * @return int[]
     */
    public function running(int $userid): array
    {
        $r = $this->core->sql->row('SELECT COUNT(*) AS n, COALESCE(SUM(allow_wallet_overflow=0), 0) AS strict FROM ' . $this->table . " WHERE userid=? AND status='active' AND end_time>?", [$userid, time()]);

        return [(int) $r['n'], (int) $r['strict']];
    }

    /**
     * Giữ $cost trong gói hết hạn sớm nhất còn đủ, chạy trong giao dịch của bên gọi
     *
     * @return string Lý do không giữ được, rỗng khi đã giữ
     */
    public function hold(Hold $hold, int $userid, int $cost): string
    {
        $say = 'Subscription quota is insufficient or no subscription is configured: ';
        $rows = $this->core->sql->all('SELECT * FROM ' . $this->table . " WHERE userid=? AND status='active' AND end_time>? ORDER BY end_time, id FOR UPDATE", [$userid, time()]);
        foreach ($rows as $s) {
            $s = $this->refillDue($s);
            if ($s['amount_total'] > 0 and $s['amount_total'] - $s['amount_used'] < $cost) {
                continue;
            }
            $this->core->sql->exec('UPDATE ' . $this->table . ' SET amount_used=amount_used+?, updated_at=? WHERE id=?', [$cost, time(), (int) $s['id']]);
            $hold->taken = $cost;
            $hold->subId = (int) $s['id'];
            $hold->total = (int) $s['amount_total'];
            $hold->used = (int) $s['amount_used'] + $cost;
            $hold->planId = (int) $s['plan_id'];
            $hold->planTitle = (string) ($this->plan($hold->planId)['title'] ?? '');

            return '';
        }

        return $say . ($rows ? 'subscription quota insufficient, need=' . $cost : 'no active subscription');
    }

    /**
     * Đổi mức đã dùng của gói thêm $more. Phần vượt quá gói không tính tiền, gói coi như đã hết
     *
     * @return int Mức thay đổi thật
     */
    public function change(int $id, int $more): int
    {
        $s = $more === 0 ? null : $this->core->sql->row('SELECT amount_total, amount_used FROM ' . $this->table . ' WHERE id=? FOR UPDATE', [$id]);
        if ($s === null) {
            return 0;
        }
        $most = $s['amount_total'] > 0 ? max((int) $s['amount_total'], (int) $s['amount_used']) : PHP_INT_MAX;
        $now = min(max((int) $s['amount_used'] + $more, 0), $most);
        $this->core->sql->exec('UPDATE ' . $this->table . ' SET amount_used=?, updated_at=? WHERE id=?', [$now, time(), $id]);

        return $now - (int) $s['amount_used'];
    }
}
