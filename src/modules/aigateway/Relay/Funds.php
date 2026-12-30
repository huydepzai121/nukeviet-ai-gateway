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

use NukeViet\Module\aigateway\Console\Member;

/**
 * Tiền trả cho một yêu cầu. Giá ước tính của phần đầu vào được giữ trước khi hỏi kênh, để nhiều yêu cầu cùng lúc
 * không tiêu cùng một số dư
 */
final class Funds
{
    /** Yêu cầu bị cắt ngang thì phần giữ được trả lại sau chừng này giây */
    private const STALE_SECONDS = 7200;

    public function __construct(private Core $core)
    {
    }

    /**
     * Giữ $cost quota cho một yêu cầu
     *
     * @param bool $free Model miễn phí và site không giữ trước cho model miễn phí
     * @throws Refused
     */
    public function setAside(Member $user, Token $token, int $cost, bool $free, string $rid): Hold
    {
        $hold = new Hold();
        $hold->choice = (string) ($user->setting['billing_preference'] ?? '');
        $this->checkSpans($token);
        if ($free) {
            return $hold;
        }
        $first = self::choice($hold->choice);
        $only = str_ends_with($first, '_only');
        $steps = [fn () => $this->fromBalance($hold, $user, $token, $cost, $rid), fn () => $this->fromSubs($hold, $user, $token, $cost, $rid)];
        if ($this->core->billing->mode() === 'none') {
            // Site không tính tiền thì không ai cần gói
            $only = true;
        } elseif (!str_starts_with($first, 'wallet')) {
            [$running, $strict] = $this->core->subs->running($user->id);
            $steps = $only || $running > 0 ? array_reverse($steps) : $steps;
            $only = $only || $running === 0 || $strict > 0;
        }
        try {
            $steps[0]();
        } catch (Refused $e) {
            if ($only or $e->final) {
                throw $e;
            }
            $steps[1]();
        }

        return $hold;
    }

    /**
     * Thứ tự trả tiền mà người dùng chọn, chọn lạ thì theo mặc định
     */
    public static function choice(string $text): string
    {
        $text = trim($text);

        return in_array($text, ['subscription_first', 'wallet_first', 'subscription_only', 'wallet_only'], true) ? $text : 'subscription_first';
    }

    /**
     * Hạn mức theo ngày và theo tháng mà quản trị đặt cho khóa
     *
     * @throws Refused
     */
    private function checkSpans(Token $token): void
    {
        [$day, $month] = $token->recent();
        if ($token->dayLimit > 0 and $day >= $token->dayLimit) {
            throw new Refused(429, 'rate_limit_exceeded', 'Daily spending limit of this key has been reached');
        }
        if ($token->monthLimit > 0 and $month >= $token->monthLimit) {
            throw new Refused(429, 'rate_limit_exceeded', 'Monthly spending limit of this key has been reached');
        }
    }

    /**
     * Giữ tiền từ số dư, không dùng gói, dành cho Midjourney như bản gốc
     *
     * @throws Refused
     */
    public function setAsideBalance(Member $user, Token $token, int $cost, string $rid): Hold
    {
        $hold = new Hold();
        $this->checkSpans($token);
        $cost > 0 && $this->fromBalance($hold, $user, $token, $cost, $rid);

        return $hold;
    }

    /**
     * @throws Refused
     */
    private function fromBalance(Hold $hold, Member $user, Token $token, int $cost, string $rid): void
    {
        $billing = $this->core->billing;
        $counted = $billing->mode() === 'wallet';
        $short = fn (string $why) => new Refused(403, 'insufficient_user_quota', $why);
        if ($counted and !$billing->walletReady()) {
            throw $short('The wallet module is not installed, so requests cannot be paid');
        }
        $billing->ensureRow($user->id);
        $have = $billing->account($user->id)['quota'] - $billing->reserve();
        if ($counted and $have <= 0) {
            throw $short('Insufficient user quota, remaining quota: ' . $this->core->shownQuota($have));
        }
        $trust = $this->core->options->float('quota_setting.trust_quota_usd') * Price::QUOTA_PER_UNIT;
        $trusted = $trust > 0 && $have > $trust && ($token->unlimited || $token->remain > $trust);
        if ($cost === 0 or ($trusted and $have >= $cost)) {
            return;
        }
        $this->core->sql->atomic(function () use ($hold, $user, $token, $cost, $rid, $billing, $counted, $short) {
            $have = $billing->account($user->id, true)['quota'] - $billing->reserve();
            if ($counted and $have < $cost) {
                throw $short('Not enough quota to pre-consume for this request: ' . $this->core->shownQuota($have) . ' remaining, ' . $this->core->shownQuota($cost) . ' required');
            }
            $this->fromKey($token, $cost);
            $billing->hold($user->id, $cost);
            $hold->taken = $cost;
            $this->write($hold, $user, $token, $rid);
        });
    }

    /**
     * Gói hết hạn sớm nhất còn đủ sẽ trả
     *
     * @throws Refused
     */
    private function fromSubs(Hold $hold, Member $user, Token $token, int $cost, string $rid): void
    {
        $cost = max($cost, 1);
        $this->core->sql->atomic(function () use ($hold, $user, $token, $cost, $rid) {
            $why = $this->core->subs->hold($hold, $user->id, $cost);
            if ($why !== '') {
                throw new Refused(403, 'insufficient_user_quota', $why);
            }
            $this->fromKey($token, $cost);
            $this->write($hold, $user, $token, $rid);
        });
    }

    /**
     * Trừ hạn mức của khóa. Sân chơi không có khóa
     *
     * @throws Refused
     */
    private function fromKey(Token $token, int $cost): void
    {
        if ($token->id === 0) {
            return;
        }
        if (!$this->core->sql->exec('UPDATE ' . $this->core->table . '_tokens SET used_quota=used_quota+?, remain_quota=remain_quota-IF(unlimited_quota, 0, ?) WHERE id=? AND (unlimited_quota OR remain_quota>=?)', [$cost, $cost, $token->id, $cost])) {
            throw new Refused(403, 'insufficient_user_quota', 'token quota is not enough, token remain quota: ' . $this->core->shownQuota($token->remain) . ', need quota: ' . $this->core->shownQuota($cost), true);
        }
    }

    private function write(Hold $hold, Member $user, Token $token, string $rid): void
    {
        $this->core->sql->insert($this->core->table . '_holds', ['request_id' => $rid, 'userid' => $user->id, 'token_id' => $token->id, 'sub_id' => $hold->subId, 'amount' => $hold->taken, 'created_at' => time()]);
    }

    /**
     * Thay phần đã giữ bằng giá thật, chạy trong giao dịch của bên gọi
     *
     * @param int $calls Số lượt gọi thành công, 0 với yêu cầu hỏng
     * @return int Mức đã dùng của gói đăng ký thay đổi bao nhiêu so với lúc giữ
     */
    public function settle(Hold $hold, int $userid, int $tokenId, int $price, string $rid, int $calls): int
    {
        $sql = $this->core->sql;
        $billing = $this->core->billing;
        // Khóa dòng số dư trước, cùng thứ tự với lúc giữ tiền, để hai việc không chờ nhau
        if (!$sql->val('SELECT userid FROM ' . $this->core->table . '_balance WHERE userid=? FOR UPDATE', [$userid])) {
            $billing->ensureRow($userid);
        }
        // Phần giữ quá lâu có thể đã được trả lại
        $taken = $hold->taken > 0 && $sql->exec('DELETE FROM ' . $this->core->table . '_holds WHERE request_id=?', [$rid]) ? $hold->taken : 0;
        $moved = 0;
        if ($hold->subId > 0) {
            $moved = $this->core->subs->change($hold->subId, $price - $taken);
        } elseif ($taken > 0) {
            $billing->hold($userid, -$taken);
        }
        ($price > 0 or $calls > 0) && $billing->spend($userid, $price, $calls, $hold->subId === 0);
        if ($tokenId > 0) {
            $more = $price - $taken;
            [$day, $month] = [(int) date('Ymd'), (int) date('Ym')];
            // MySQL gán lần lượt từ trái sang, nên bộ đếm phải viết trước mốc ngày và tháng
            $sql->exec('UPDATE ' . $this->core->table . '_tokens SET used_quota=used_quota+?, remain_quota=remain_quota-IF(unlimited_quota, 0, ?), accessed_time=?,
                day_quota=IF(day_key=?, day_quota, 0)+?, day_key=?, month_quota=IF(month_key=?, month_quota, 0)+?, month_key=? WHERE id=?', [$more, $more, time(), $day, $price, $day, $month, $price, $month, $tokenId]);
        }

        return $moved;
    }

    /**
     * Thêm hoặc bớt tiền của một việc đã tính xong, ví dụ tác vụ hỏng được trả lại tiền. Chạy trong giao dịch của bên gọi
     */
    public function amend(int $userid, int $tokenId, int $subId, int $more): void
    {
        $sql = $this->core->sql;
        $sql->val('SELECT userid FROM ' . $this->core->table . '_balance WHERE userid=? FOR UPDATE', [$userid]);
        $subId > 0 && $this->core->subs->change($subId, $more);
        $this->core->billing->spend($userid, $more, 0, $subId === 0);
        if ($tokenId > 0) {
            $sql->exec('UPDATE ' . $this->core->table . '_tokens SET used_quota=GREATEST(CAST(used_quota AS SIGNED)+(?), 0), remain_quota=remain_quota-IF(unlimited_quota, 0, ?) WHERE id=?', [$more, $more, $tokenId]);
        }
    }

    /**
     * Trả lại phần giữ của các yêu cầu bị cắt ngang
     */
    public function returnStale(): void
    {
        foreach ($this->core->sql->all('SELECT * FROM ' . $this->core->table . '_holds WHERE created_at < ? LIMIT 500', [time() - self::STALE_SECONDS]) as $r) {
            $hold = new Hold();
            [$hold->taken, $hold->subId] = [(int) $r['amount'], (int) $r['sub_id']];
            $this->core->sql->atomic(fn () => $this->settle($hold, (int) $r['userid'], (int) $r['token_id'], 0, $r['request_id'], 0));
        }
    }
}
