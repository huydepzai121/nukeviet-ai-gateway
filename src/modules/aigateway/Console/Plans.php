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
use NukeViet\Module\aigateway\Relay\Funds as Payer;
use NukeViet\Module\aigateway\Relay\Subs;

/**
 * Trang Gói đăng ký: gói mà quản trị bán, gói mà mỗi người đang có và việc mua gói
 */
final class Plans
{
    /** Đơn chờ ở cổng của module wallet được hỏi lại trong thời gian này */
    private const WAITS = 604800;

    private Subs $subs;
    private Orders $orders;

    public function __construct(private App $app)
    {
        $this->subs = $app->core->subs;
        $this->orders = new Orders($app);
    }

    private static function planJson(array $p): array
    {
        $out = ['id' => (int) $p['id'], 'title' => $p['title'], 'subtitle' => $p['subtitle'], 'price_amount' => (float) $p['price_amount'], 'currency' => 'USD'];
        foreach (['duration_unit' => 's', 'duration_value' => 'i', 'custom_seconds' => 'i', 'enabled' => 'b', 'sort_order' => 'i', 'allow_balance_pay' => 'b', 'allow_wallet_overflow' => 'b',
            'stripe_price_id' => 's', 'creem_product_id' => 's', 'waffo_pancake_product_id' => 's', 'max_purchase_per_user' => 'i', 'upgrade_group' => 's', 'downgrade_group' => 's',
            'total_amount' => 'i', 'quota_reset_period' => 's', 'quota_reset_custom_seconds' => 'i', 'created_at' => 'i', 'updated_at' => 'i'] as $name => $kind) {
            $out[$name] = match ($kind) {
                'i' => (int) $p[$name],
                'b' => (bool) $p[$name],
                default => $p[$name]
            };
        }

        return $out;
    }

    private static function subJson(array $s): array
    {
        $out = [];
        foreach (['id', 'userid', 'plan_id', 'amount_total', 'amount_used', 'start_time', 'end_time', 'status', 'source', 'last_reset_time', 'next_reset_time', 'upgrade_group', 'prev_user_group', 'downgrade_group', 'allow_wallet_overflow', 'created_at', 'updated_at'] as $name) {
            $out[$name === 'userid' ? 'user_id' : $name] = match ($name) {
                'status', 'source', 'upgrade_group', 'prev_user_group', 'downgrade_group' => $s[$name],
                'allow_wallet_overflow' => (bool) $s[$name],
                default => (int) $s[$name]
            };
        }

        return ['subscription' => $out];
    }

    /**
     * Mọi gói, hoặc chỉ các gói đang bán
     */
    public function list(bool $all): Reply
    {
        if (!$all and !(new Funds($this->app))->agreed()) {
            return Reply::data([]);
        }
        $rows = $this->app->sql->all('SELECT * FROM ' . $this->subs->plans . ($all ? '' : ' WHERE enabled=1') . ' ORDER BY sort_order DESC, id DESC');

        return Reply::data(array_map(fn ($p) => ['plan' => self::planJson($p)], $rows));
    }

    private function subsJson(int $userid, bool $active): array
    {
        $rows = $this->app->sql->all('SELECT * FROM ' . $this->subs->table . ' WHERE userid=?' . ($active ? " AND status='active' AND end_time>" . time() : '') . ' ORDER BY end_time DESC, id DESC', [$userid]);

        return array_map([self::class, 'subJson'], $rows);
    }

    /**
     * GET /api/subscription/self
     */
    public function own(Member $me): Reply
    {
        $this->collect($me->id);
        $this->subs->tend($me->id);

        return Reply::data([
            'billing_preference' => Payer::choice((string) ($me->setting['billing_preference'] ?? '')),
            'subscriptions' => $this->subsJson($me->id, true),
            'all_subscriptions' => $this->subsJson($me->id, false)
        ]);
    }

    /**
     * PUT /api/subscription/self/preference: yêu cầu được trả bằng gì trước
     */
    public function prefer(Member $me): Reply
    {
        $choice = Payer::choice($this->app->req->str('billing_preference'));
        $this->app->members->patchSetting($me->id, ['billing_preference' => $choice]);

        return Reply::data(['billing_preference' => $choice]);
    }

    // Phần của quản trị

    /**
     * Tạo gói, hoặc sửa gói $id khi khác 0
     */
    public function save(int $id): Reply
    {
        (new Funds($this->app))->needAgreed();
        $f = $this->app->req->part($this->app->req->body()['plan'] ?? null);
        $price = $f->number('price_amount') ?? 0.0;
        [$up, $down] = [trim($f->str('upgrade_group')), trim($f->str('downgrade_group'))];
        $groups = array_map('strval', array_keys($this->app->core->groups->all()));
        $period = trim($f->str('quota_reset_period'));
        $period = in_array($period, ['daily', 'weekly', 'monthly', 'custom'], true) ? $period : 'never';
        $unit = $f->str('duration_unit') ?: 'month';
        $long = $f->int('duration_value');
        $text = fn (string $name) => mb_substr($f->str($name), 0, 190);
        $why = match (true) {
            trim($f->str('title')) === '' => 'Subscription plan title cannot be empty',
            $price < 0 => 'Price cannot be negative',
            $price > 9999 => 'Price cannot exceed 9999',
            $f->int('max_purchase_per_user') < 0 => 'Purchase limit cannot be negative',
            $f->int('total_amount') < 0 => 'Total quota cannot be negative',
            $up !== '' && !in_array($up, $groups, true) => 'Upgrade group does not exist',
            $down !== '' && !in_array($down, $groups, true) => 'Downgrade group does not exist',
            $period === 'custom' && $f->int('quota_reset_custom_seconds') <= 0 => 'Custom reset cycle must be greater than 0 seconds',
            default => ''
        };
        if ($why !== '') {
            return Reply::refuse($why);
        }
        $old = $this->subs->plan($id);
        if ($id > 0 and $old === null) {
            return Reply::ok();
        }
        $row = [
            'title' => $text('title'), 'subtitle' => $text('subtitle'), 'price_amount' => $price, 'duration_unit' => mb_substr($unit, 0, 10), 'duration_value' => $long <= 0 && $unit !== 'custom' ? 1 : $long,
            'custom_seconds' => $f->int('custom_seconds'), 'enabled' => (int) $f->bool('enabled'), 'sort_order' => $f->int('sort_order'),
            'allow_balance_pay' => (int) $f->bool('allow_balance_pay', (bool) ($old['allow_balance_pay'] ?? true)), 'allow_wallet_overflow' => (int) $f->bool('allow_wallet_overflow', (bool) ($old['allow_wallet_overflow'] ?? true)),
            'stripe_price_id' => $text('stripe_price_id'), 'creem_product_id' => $text('creem_product_id'), 'waffo_pancake_product_id' => $text('waffo_pancake_product_id'),
            'max_purchase_per_user' => $f->int('max_purchase_per_user'), 'upgrade_group' => $up, 'downgrade_group' => $down, 'total_amount' => $f->int('total_amount'),
            'quota_reset_period' => $period, 'quota_reset_custom_seconds' => $f->int('quota_reset_custom_seconds'), 'updated_at' => time()
        ];
        if ($id > 0) {
            $this->app->sql->exec('UPDATE ' . $this->subs->plans . ' SET ' . implode('=?, ', array_keys($row)) . '=? WHERE id=?', [...array_values($row), $id]);

            return Reply::ok();
        }

        return Reply::data(self::planJson($this->subs->plan($this->app->sql->insert($this->subs->plans, $row + ['created_at' => time()]))));
    }

    public function switch(int $id): Reply
    {
        (new Funds($this->app))->needAgreed();
        if (!$this->app->req->has('enabled')) {
            return Reply::refuse('Invalid parameters');
        }
        $this->app->sql->exec('UPDATE ' . $this->subs->plans . ' SET enabled=?, updated_at=? WHERE id=?', [(int) $this->app->req->bool('enabled'), time(), $id]);

        return Reply::ok();
    }

    /**
     * Câu trả lời cho thay đổi có thể đã đưa người dùng sang nhóm khác
     */
    private static function moved(string $sentence, string $group): Reply
    {
        return $group === '' ? Reply::ok() : Reply::data(['message' => $sentence . ' ' . $group, 'message_key' => $sentence . ' {{group}}', 'message_params' => ['group' => $group]]);
    }

    /**
     * Cho gói không cần trả tiền. $userid là 0 khi thân yêu cầu nói cho ai
     */
    public function grant(int $userid): Reply
    {
        (new Funds($this->app))->needAgreed();
        $userid = $userid ?: $this->app->req->int('user_id');
        $planId = $this->app->req->int('plan_id');
        if ($userid <= 0 or $planId <= 0) {
            return Reply::refuse('Invalid parameters');
        }
        $plan = $this->subs->plan($planId);
        if ($plan === null) {
            return Reply::refuse('Subscription plan does not exist');
        }
        $had = $this->app->members->find($userid)?->group ?? '';
        $why = $this->app->sql->atomic(fn () => $this->subs->give($plan, $userid, 'admin'));

        return $why === '' ? self::moved('User group will be upgraded to', $this->subs->moves($plan, $had) ? $plan['upgrade_group'] : '') : Reply::refuse($why);
    }

    public function finish(int $id, bool $gone): Reply
    {
        $group = $this->subs->finish($id, $gone);

        return $group === null ? Reply::refuse('Subscription does not exist') : self::moved('User group will be reverted to', $group);
    }

    /**
     * Làm đầy các gói đang chạy của một người, hoặc của mọi người khi $userid là 0
     */
    public function refill(Member $me, int $userid, int $planId): Reply
    {
        $planId = $planId ?: $this->app->req->int('plan_id');
        $plan = $this->subs->plan($planId);
        if ($plan === null) {
            return Reply::refuse($planId <= 0 ? 'Invalid parameters' : 'Subscription plan does not exist');
        }
        $ahead = $this->app->req->bool('advance_reset_time', true);
        $owners = $this->subs->refill($plan, $userid, $ahead);
        if ($userid > 0 and !$owners) {
            return Reply::refuse('This user has no active subscription to this plan');
        }
        $people = array_unique($owners);
        foreach ($people as $id) {
            $this->orders->note($id, Books::MANAGE, 'Administrator reset the quota of subscription plan ' . $plan['title'] . ' (ID: ' . $planId . ')', [
                'op' => ['action' => 'subscription.user_quota_reset', 'params' => ['plan_id' => $planId, 'plan_title' => $plan['title']]],
                'admin_info' => ['admin_id' => $me->id, 'admin_username' => $me->username]
            ]);
        }

        return Reply::data(['plan_id' => $planId, 'matched_count' => count($owners), 'reset_count' => count($owners), 'user_count' => count($people), 'advance_reset_time' => $ahead]);
    }

    public function of(int $userid): Reply
    {
        $this->subs->tend($userid);

        return Reply::data($this->subsJson($userid, false));
    }

    // Mua

    /**
     * Gói mà người này muốn mua, không mua được thì từ chối
     */
    public function onSale(Member $me): array
    {
        (new Funds($this->app))->needAgreed();
        $id = $this->app->req->int('plan_id');
        $id > 0 || Stop::refuse('Invalid parameters');
        $plan = $this->subs->plan($id) ?? Stop::refuse('Subscription plan does not exist');
        $plan['enabled'] || Stop::refuse('Subscription plan is not enabled');
        if ($plan['max_purchase_per_user'] > 0 and $this->subs->countOf($me->id, $id) >= $plan['max_purchase_per_user']) {
            Stop::refuse(Subs::LIMIT_REACHED);
        }

        return $plan;
    }

    /**
     * POST /api/subscription/balance/pay: mua bằng số dư trong ví
     */
    public function buy(Member $me): Reply
    {
        $plan = $this->onSale($me);
        if (!$plan['allow_balance_pay']) {
            return Reply::refuse('This plan does not allow balance redemption');
        }
        // Làm tròn lên, phần dư do số thực nhị phân thì bỏ qua
        $cost = (int) ceil(round((float) $plan['price_amount'] * App::QUOTA_PER_UNIT, 4));
        $tradeNo = 'SUBBALUSR' . $me->id . 'NO' . Text::random(6) . hrtime(true);
        try {
            $this->app->sql->atomic(function () use ($plan, $me, $cost, $tradeNo) {
                if ($cost > 0 and !$this->app->billing->moveQuota($me->id, -$cost, 'plan', 'order:' . $tradeNo, 'Mua gói ' . $plan['title'])) {
                    Stop::refuse('Insufficient balance');
                }
                $why = $this->subs->give($plan, $me->id, 'balance');
                $why === '' || Stop::refuse($why);
                $this->orders->plan($me, $plan, $tradeNo, Orders::BALANCE, Orders::BALANCE, true);
            });
        } catch (Stop $e) {
            return $e->reply;
        }
        $this->orders->note($me->id, Books::TOPUP, 'Subscription purchased with balance, plan: ' . $plan['title'] . ', payment amount: ' . number_format((float) $plan['price_amount'], 2, '.', '') . ', quota deducted: ' . $cost);

        return Reply::ok();
    }

    /**
     * POST /api/subscription/epay/pay: qua cổng Epay, hoặc qua các cổng của module wallet khi site không dùng Epay
     */
    public function buyOnline(Member $me): Reply
    {
        $plan = $this->onSale($me);
        $price = (float) $plan['price_amount'];
        if ($price < 0.01) {
            return Reply::refuse('Plan amount is too low');
        }
        $way = $this->app->req->str('payment_method');
        $epay = new Epay($this->app);
        if (!$epay->ready()) {
            return $this->buyThroughWallet($me, $plan, $way);
        }
        if (!in_array($way, $epay->ways(), true)) {
            return Reply::refuse('Payment method does not exist');
        }
        $tradeNo = 'SUBUSR' . $me->id . 'NO' . Text::random(6) . time();
        $form = $epay->form('SUB:' . $plan['title'], number_format($price, 2, '.', ''), $tradeNo, $way, $this->app->callbackUrl('/api/subscription/epay/notify'), $this->app->callbackUrl('/api/subscription/epay/return'));
        if ($form === null) {
            return Reply::refuse('Failed to start payment');
        }
        $this->orders->plan($me, $plan, $tradeNo, $way, Orders::EPAY);

        return $form;
    }

    private function buyThroughWallet(Member $me, array $plan, string $way): Reply
    {
        global $site_mods, $sys_mods;

        $gate = (new Funds($this->app))->gateways()[$way] ?? null;
        if ($gate === null) {
            return Reply::refuse('Payment method does not exist');
        }
        $tradeNo = 'SUBWAL' . $me->id . 'NO' . Text::random(6) . time();
        // Module wallet tra tên module trong danh sách mà index.php dựng, console không đi qua index.php
        $site_mods ??= $sys_mods;
        require_once NV_ROOTDIR . '/modules/wallet/wallet.class.php';
        $made = (new \nukeviet_wallet())->getInfoPayment([
            'modname' => $this->app->core->module, 'id' => $tradeNo, 'order_object' => 'Gói đăng ký', 'order_name' => $plan['title'],
            'money_amount' => $gate['unit'] === 'USD' ? round((float) $plan['price_amount'], 2) : round((float) $plan['price_amount'] * $this->app->usdRate), 'money_unit' => $gate['unit'],
            'url_back' => ['op' => 'main', 'querystr' => 'page=wallet']
        ]);
        if (($made['status'] ?? '') !== 'SUCCESS') {
            return Reply::refuse('Failed to start payment');
        }
        $this->orders->plan($me, $plan, $tradeNo, $way, Orders::WALLET);

        return Reply::json(200, ['message' => 'success', 'data' => new \stdClass(), 'url' => urlRewriteWithDomain($made['url'] . '&payment=' . rawurlencode($way), NV_MY_DOMAIN)]);
    }

    /**
     * Cho gói với các đơn mà module wallet đã nhận tiền, của một người hoặc của mọi người
     */
    public function collect(int $userid = 0): void
    {
        $rows = $this->app->sql->all('SELECT trade_no FROM ' . $this->orders->table . ' WHERE status=? AND payment_provider=? AND create_time>?' . ($userid > 0 ? ' AND userid=' . $userid : '') . ' LIMIT 200', [Orders::UNPAID, Orders::WALLET, time() - self::WAITS]);
        if (!$rows or !$this->app->billing->walletReady()) {
            return;
        }
        $wallet = $this->app->billing->walletTable();
        foreach ($rows as $r) {
            $state = (string) $this->app->sql->val('SELECT paid_status FROM ' . $wallet . '_orders WHERE order_mod=? AND order_id=?', [$this->app->core->module, $r['trade_no']]);
            if ($state === '4') {
                $this->orders->settlePlan($r['trade_no'], '', Orders::WALLET);
            } elseif (in_array($state, ['3', '5', '6'], true)) {
                $this->orders->drop($r['trade_no'], Orders::WALLET);
            }
        }
    }

    // Cổng Epay gọi về

    private function outcome(string $query): string
    {
        $call = (new Funds($this->app))->agreed() ? (new Epay($this->app))->heard($query) : null;
        if ($call === null) {
            return 'fail';
        }
        if (($call['trade_status'] ?? '') !== 'TRADE_SUCCESS') {
            return 'pending';
        }

        return in_array($this->orders->settlePlan($call['out_trade_no'] ?? '', $call['type'] ?? '', Orders::EPAY), ['', Orders::ALREADY], true) ? 'success' : 'fail';
    }

    public function epayNews(string $query): Reply
    {
        return new Reply(200, $this->outcome($query) === 'success' ? 'success' : 'fail', 'text/plain; charset=utf-8');
    }

    /**
     * Nơi người mua quay lại. Đơn cũng được hoàn tất ở đây, phòng khi lời gọi của cổng tới chậm
     */
    public function epayReturn(string $query): Reply
    {
        return (new Reply(302, '', 'text/plain'))->with('Location', $this->app->pageUrl('/wallet?pay=' . $this->outcome($query)));
    }
}
