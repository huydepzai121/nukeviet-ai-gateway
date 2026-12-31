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
use NukeViet\Module\wallet\Shared\Ledger;
use NukeViet\Module\wallet\Shared\Offer;

/**
 * Trang Ví: giá nạp tiền, chuyển sang cổng thanh toán của module wallet và lịch sử nạp
 *
 * Khác bản gốc ở chỗ đơn nạp là giao dịch của module wallet, nên nạp từ console hay từ trang ví của site đều nằm chung
 * một lịch sử. Các cổng thanh toán được bật và cấu hình trong module wallet.
 */
final class Funds
{
    public const NOT_AGREED = 'Payment, redemption, subscription, and invitation reward features are disabled. The administrator must confirm compliance terms before enabling them.';

    /** Số quota lớn nhất một ví được giữ */
    public const MOST = 500000000000000;

    /** Người dùng chỉ xem được đơn trong 30 ngày */
    private const OWN_ORDERS = 2592000;

    private string $wallet;
    private ?Epay $epay = null;
    private string $code = "CONCAT('GD', LPAD(id, 10, '0'))";

    public function __construct(private App $app)
    {
        $this->wallet = $app->billing->walletTable();
    }

    public function agreed(): bool
    {
        return $this->app->options->on('payment_setting.compliance_confirmed');
    }

    /**
     * Phần thanh toán cần quản trị nhận trách nhiệm trước, và cần có ví để giữ tiền
     */
    public function needAgreed(): void
    {
        $this->agreed() || Stop::refuse(self::NOT_AGREED);
        $this->hasWallet() || Stop::refuse('The wallet module is not installed, so balances cannot be kept');
    }

    public function hasWallet(): bool
    {
        return $this->app->billing->mode() !== 'none' && $this->app->billing->walletReady();
    }

    /**
     * Đường dẫn trang của module wallet, null khi module đang tắt hoặc không tính tiền
     */
    private function door(string $op): ?string
    {
        global $sys_mods;

        if (!$this->hasWallet()) {
            return null;
        }
        foreach ($sys_mods as $title => $mod) {
            if ($mod['module_file'] === 'wallet' and str_ends_with($this->wallet, '_' . $mod['module_data'])) {
                return NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=' . $title . '&' . NV_OP_VARIABLE . '=' . $op;
            }
        }

        return null;
    }

    /**
     * Các cổng đang bật trong module wallet
     *
     * @return array<string, array{name: string, icon: string, unit: string}>
     */
    public function gateways(): array
    {
        // Ô "Price" là giá theo tiền của một cổng. Site dùng Epay thì đó là tiền của Epay, nên các cổng tiền Việt chỉ còn ở trang ví
        if ($this->epay()->ready() or $this->door('recharge') === null) {
            return [];
        }
        $out = [];
        foreach ($this->app->sql->all('SELECT payment, paymentname, images_button, currency_support FROM ' . $this->wallet . '_payment WHERE active=1 AND allowedoptionalmoney=1 ORDER BY weight ASC') as $row) {
            $units = array_map('trim', explode(',', $row['currency_support']));
            $unit = in_array('VND', $units, true) ? 'VND' : (in_array('USD', $units, true) ? 'USD' : '');
            if ($unit === '' or !is_file(NV_ROOTDIR . '/modules/wallet/payment/' . $row['payment'] . '.checkout_url.php')) {
                continue;
            }
            $icon = (string) $row['images_button'];
            if (str_starts_with($icon, '/')) {
                $icon = NV_MY_DOMAIN . $icon;
            }
            $out[$row['payment']] = ['name' => (string) $row['paymentname'], 'icon' => str_starts_with($icon, 'https://') ? $icon : '', 'unit' => $unit];
        }

        return $out;
    }

    /**
     * Số quota của một đơn vị mà người mua nhập: một đô la, hoặc một token khi site tính bằng token
     */
    public function askedUnit(): int
    {
        return $this->app->options->get('general_setting.quota_display_type') === 'TOKENS' ? 1 : App::QUOTA_PER_UNIT;
    }

    public function least(string $name): int
    {
        return $this->app->options->int($name) * intdiv(App::QUOTA_PER_UNIT, $this->askedUnit());
    }

    /**
     * GET /api/user/topup/info
     */
    public function info(): Reply
    {
        $o = $this->app->options;
        $ways = $this->ways();
        $stripe = (new Stripe($this->app))->on();
        $gates = new Gates($this->app);
        $online = $this->epay()->ready() ? $this->agreed() && $this->hasWallet() && $this->epay()->ways() !== [] : $this->gateways() !== [];
        $discount = $o->json('payment_setting.amount_discount');

        return Reply::data([
            'amount_options' => $o->json('payment_setting.amount_options'),
            'creem_products' => $o->get('CreemProducts'),
            'discount' => $discount ?: new \stdClass(),
            'enable_creem_topup' => $gates->creemOn(),
            'enable_online_topup' => $online,
            'enable_redemption' => $this->agreed() && $this->hasWallet(),
            'enable_stripe_topup' => $stripe,
            'enable_waffo_pancake_topup' => $gates->pancakeOn(),
            'enable_waffo_topup' => $gates->waffoOn(),
            'min_topup' => $this->least('MinTopUp'),
            'pay_methods' => $ways,
            'payment_compliance_confirmed' => $this->agreed(),
            'payment_compliance_terms_version' => 'v1',
            'stripe_min_topup' => $this->least('StripeMinTopUp'),
            'topup_link' => $o->get('TopUpLink'),
            'waffo_min_topup' => $o->int('WaffoMinTopUp'),
            'waffo_pancake_min_topup' => $o->int('WaffoPancakeMinTopUp'),
            'waffo_pay_methods' => $gates->waffoOn() ? $o->json('WaffoPayMethods') : null
        ]);
    }

    private function epay(): Epay
    {
        return $this->epay ??= new Epay($this->app);
    }

    /**
     * Các cách trả tiền mà trang Ví hiện ra
     */
    private function ways(): array
    {
        $o = $this->app->options;
        $out = [];
        foreach ($this->gateways() as $type => $way) {
            $out[] = array_filter(['name' => $way['name'], 'type' => $type, 'icon' => $way['icon']]);
        }
        if (!$this->agreed() or !$this->hasWallet()) {
            return $out;
        }
        $gates = new Gates($this->app);
        // Các dịch vụ này chỉ hiện khi đã cấu hình, dù quản trị có ghi trong danh sách hay không
        $more = [
            Orders::STRIPE => [(new Stripe($this->app))->on(), ['color' => '#635BFF', 'min_topup' => (string) $this->least('StripeMinTopUp'), 'name' => 'Stripe', 'type' => Orders::STRIPE]],
            Orders::PANCAKE => [$gates->pancakeOn(), ['color' => '#F97316', 'min_topup' => (string) $o->int('WaffoPancakeMinTopUp'), 'name' => 'Waffo Pancake', 'type' => Orders::PANCAKE]],
            Orders::WAFFO => [$gates->waffoOn(), ['color' => '#3B82F6', 'min_topup' => (string) $o->int('WaffoMinTopUp'), 'name' => 'Waffo (Global Payment)', 'type' => Orders::WAFFO]]
        ];
        foreach ($o->json('PayMethods') as $way) {
            $type = is_array($way) ? (string) ($way['type'] ?? '') : '';
            if ($type === '' or !($more[$type][0] ?? $this->epay()->ready())) {
                continue;
            }
            if ($type === Orders::STRIPE and (int) ($way['min_topup'] ?? -1) < $this->least('StripeMinTopUp')) {
                $way['min_topup'] = (string) $this->least('StripeMinTopUp');
            }
            unset($more[$type]);
            $out[] = array_map('strval', array_filter($way, 'is_scalar'));
        }
        foreach ($more as [$on, $way]) {
            $on && $out[] = $way;
        }

        return $out;
    }

    /**
     * Các API thanh toán báo lỗi bằng message=error, nội dung nằm trong data
     */
    public static function payError(string $text): Reply
    {
        return Reply::json(200, ['message' => 'error', 'data' => $text]);
    }

    /**
     * Giá theo tiền của cổng: số đô la × giá bán × hệ số nhóm × giảm giá của mức đó
     */
    private function cost(Member $me, int $amount): float
    {
        return $this->dollars($amount) * $this->app->options->float('Price') * $this->groupRatio($me) * $this->discount($amount);
    }

    public function dollars(int $amount): float
    {
        return $amount * $this->askedUnit() / App::QUOTA_PER_UNIT;
    }

    public function groupRatio(Member $me): float
    {
        $ratio = (float) ($this->app->options->json('TopupGroupRatio')[$me->group] ?? 1);

        return $ratio == 0.0 ? 1.0 : $ratio;
    }

    public function discount(int $amount): float
    {
        $discount = (float) ($this->app->options->json('payment_setting.amount_discount')[(string) $amount] ?? 1);

        return $discount <= 0 ? 1.0 : $discount;
    }

    private function problem(Member $me, int $amount): string
    {
        $least = $this->least('MinTopUp');
        $unit = $this->askedUnit();
        $most = intdiv(self::MOST, $unit);
        if ($amount < $least) {
            return 'Top-up amount cannot be less than ' . $least;
        }
        if ($amount <= 0) {
            return 'Invalid top-up amount';
        }
        if ($amount > $most) {
            return 'Top-up amount cannot exceed ' . $most;
        }
        if ($me->quota > self::MOST - $amount * $unit) {
            return 'Wallet quota limit exceeded';
        }

        // Epay nhận tới phần trăm, còn tiền Việt không có phần lẻ
        return $this->cost($me, $amount) < ($this->epay()->ready() ? 0.01 : 1) ? 'Payment amount is too low' : '';
    }

    /**
     * POST /api/user/amount: số tiền phải trả
     */
    public function quote(Member $me): Reply
    {
        $amount = $this->app->req->int('amount');
        $why = $this->problem($me, $amount);

        return $why !== '' ? self::payError($why) : Reply::json(200, ['message' => 'success', 'data' => number_format($this->cost($me, $amount), $this->epay()->ready() ? 2 : 0, '.', '')]);
    }

    /**
     * POST /api/user/pay: chuyển người mua sang trang nạp của module wallet với số tiền đã ký
     */
    public function pay(Member $me): Reply
    {
        $amount = $this->app->req->int('amount');
        $why = $this->problem($me, $amount);
        if ($why !== '') {
            return self::payError($why);
        }
        $type = $this->app->req->str('payment_method');
        if ($this->epay()->ready()) {
            return $this->payEpay($me, $amount, $type);
        }
        $way = $this->gateways()[$type] ?? null;
        if ($way === null) {
            return self::payError('Payment method does not exist');
        }
        require_once NV_ROOTDIR . '/modules/wallet/Shared/Offer.php';
        $pay = round($this->cost($me, $amount));
        $dollars = $amount * $this->askedUnit() / App::QUOTA_PER_UNIT;
        if ($way['unit'] === 'USD') {
            $pay = round($pay / $this->app->usdRate, 2);
            $get = round($dollars, 2);
        } else {
            $get = round($dollars * $this->app->usdRate);
        }
        if ($pay <= 0 or $get <= 0) {
            return self::payError('Payment amount is too low');
        }

        return Reply::json(200, [
            'message' => 'success',
            'data' => new \stdClass(),
            'url' => urlRewriteWithDomain($this->door('recharge/' . $type) . '&offer=' . Offer::make($me->id, $type, $way['unit'], $pay, $get), NV_MY_DOMAIN)
        ]);
    }

    /**
     * Ghi đơn rồi trả về biểu mẫu đã ký để trình duyệt gửi tới cổng Epay
     */
    private function payEpay(Member $me, int $amount, string $type): Reply
    {
        if (!$this->agreed() or !$this->hasWallet()) {
            return self::payError(self::NOT_AGREED);
        }
        if (!in_array($type, $this->epay()->ways(), true)) {
            return self::payError('Payment method does not exist');
        }
        $tradeNo = 'USR' . $me->id . 'NO' . Text::random(6) . time();
        $money = number_format($this->cost($me, $amount), 2, '.', '');
        $form = $this->epay()->form('TUC' . $amount, $money, $tradeNo, $type, $this->app->callbackUrl('/api/user/epay/notify'), $this->app->pageUrl('/usage-logs'));
        if ($form === null) {
            return self::payError('Failed to start payment');
        }
        (new Orders($this->app))->topup($me, $amount * $this->askedUnit(), (float) $money, $tradeNo, $type, Orders::EPAY);

        return $form;
    }

    /**
     * Cổng Epay báo kết quả. Cổng gọi lại cho tới khi đọc được success, nên gọi lặp không cộng tiền hai lần
     */
    public function epayNews(string $query): Reply
    {
        $call = $this->agreed() ? $this->epay()->heard($query) : null;
        $good = $call !== null;
        if ($good and ($call['trade_status'] ?? '') === 'TRADE_SUCCESS') {
            $orders = new Orders($this->app);
            $done = $orders->settle($call['out_trade_no'] ?? '', $call['type'] ?? '', Orders::EPAY);
            $good = is_array($done) || $done === Orders::ALREADY;
            is_array($done) && $orders->note((int) $done['userid'], Books::TOPUP, 'Online top-up succeeded, amount added: ' . $this->app->core->shownQuota((int) $done['credit_quota']) . ', payment amount: ' . number_format((float) $done['money'], 6, '.', ''));
        }

        return new Reply(200, $good ? 'success' : 'fail', 'text/plain; charset=utf-8');
    }

    /**
     * Lịch sử nạp, mới nhất trước: của một người trong 30 ngày, hoặc của mọi người. Gồm giao dịch nạp của module wallet, đơn qua
     * các cổng của console và gói đã mua
     */
    public function orders(?Member $owner): Reply
    {
        $page = new Page($this->app->req);
        $orders = new Orders($this->app);
        $wallet = $this->app->billing->walletReady() ? $this->wallet . '_transaction' : null;
        $word = trim($this->app->req->query('keyword'));
        $from = $args = [];
        $add = function (int $src, string $table, string $where, string $time, string $code) use (&$from, &$args, $owner, $word) {
            if ($owner !== null) {
                $where .= ' AND userid=? AND ' . $time . '>=?';
                array_push($args, $owner->id, time() - self::OWN_ORDERS);
            }
            if ($word !== '') {
                $where .= ' AND ' . $code . " LIKE ? ESCAPE '!'";
                $args[] = Sql::like($word);
            }
            $from[] = 'SELECT ' . $src . ' AS src, id, ' . $time . ' AS t FROM ' . $table . ' WHERE ' . $where;
        };
        $wallet !== null && $add(1, $wallet, "status=1 AND payment!='' AND order_id=0", 'created_time', $this->code);
        $add(2, $orders->table, "(kind='topup' OR (status='success' AND payment_provider<>'balance'))", 'create_time', 'trade_no');
        $all = ' FROM (' . implode(' UNION ALL ', $from) . ') AS x';
        $rows = $this->app->sql->all('SELECT src, id' . $all . ' ORDER BY t DESC, id DESC' . $page->limit(), $args);
        $pick = function (int $src, ?string $table) use ($rows) {
            $ids = implode(',', array_map(fn ($r) => (int) $r['id'], array_filter($rows, fn ($r) => (int) $r['src'] === $src)));

            return $ids === '' ? [] : array_column($this->app->sql->all('SELECT * FROM ' . $table . ' WHERE id IN (' . $ids . ')'), null, 'id');
        };
        $kept = [1 => $pick(1, $wallet), 2 => $pick(2, $orders->table)];
        $names = $kept[1] ? array_column($this->app->sql->all('SELECT payment, paymentname FROM ' . $this->wallet . '_payment'), 'paymentname', 'payment') : [];
        $items = [];
        foreach ($rows as $r) {
            $row = $kept[(int) $r['src']][$r['id']] ?? null;
            if ($row !== null) {
                $items[] = (int) $r['src'] === 1 ? $this->walletOrder($row, $names) : $orders->json($row);
            }
        }

        return $page->reply((int) $this->app->sql->val('SELECT COUNT(*)' . $all, $args), $items);
    }

    private function walletOrder(array $row, array $names): array
    {
        $dollars = (float) $row['money_total'] / ($row['money_unit'] === 'USD' ? 1 : $this->app->usdRate);
        $status = (int) $row['transaction_status'];

        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['userid'],
            'amount' => round($dollars, 6),
            'credit_quota' => (int) round($dollars * App::QUOTA_PER_UNIT),
            'money' => (float) $row['money_net'],
            'trade_no' => sprintf('GD%010d', $row['id']),
            'payment_method' => $names[$row['payment']] ?? $row['payment'],
            'payment_provider' => $row['payment'],
            'create_time' => (int) $row['created_time'],
            'complete_time' => $status === Ledger::PAID ? (int) $row['transaction_time'] : 0,
            'status' => $status === Ledger::PAID ? 'success' : (($status > 2 or !empty($row['is_expired'])) ? 'expired' : 'pending')
        ];
    }

    /**
     * POST /api/user/topup/complete: quản trị xác nhận đã nhận được tiền
     */
    public function complete(Member $me): Reply
    {
        $code = $this->app->req->str('trade_no');
        if ($code === '' or !$this->app->billing->walletReady()) {
            return Reply::refuse('Invalid parameters');
        }
        if (!preg_match('/^GD(\d{10})$/', $code, $m)) {
            return $this->completeOrder($me, $code);
        }
        $id = (int) $m[1];
        $row = $this->app->sql->row('SELECT transaction_status, is_expired FROM ' . $this->wallet . "_transaction WHERE id=? AND status=1 AND payment!='' AND order_id=0", [$id]);
        if ($row === null) {
            return Reply::refuse(Orders::UNKNOWN);
        }
        if ((int) $row['transaction_status'] === Ledger::PAID) {
            return Reply::ok();
        }
        if ((int) $row['transaction_status'] > 2 or !empty($row['is_expired'])) {
            return Reply::refuse('Order is not pending payment and cannot be completed');
        }
        $this->app->sql->atomic(function () use ($id, $me) {
            if ($this->app->billing->ledger()->mark($id, Ledger::PAID) !== null) {
                $this->app->sql->exec('UPDATE ' . $this->wallet . '_transaction SET adminid=? WHERE id=?', [$me->id, $id]);
            }
        });
        nv_insert_logs(NV_LANG_DATA, 'aigateway', 'Complete topup', $code, $me->id);

        return Reply::ok();
    }

    private function completeOrder(Member $me, string $code): Reply
    {
        $orders = new Orders($this->app);
        $done = $orders->settle($code, '', '', $me->id);
        if (is_string($done)) {
            return $done === Orders::ALREADY ? Reply::ok() : Reply::refuse($done);
        }
        $orders->note((int) $done['userid'], Books::TOPUP, 'Administrator completed the order, amount added: ' . $this->app->core->shownQuota((int) $done['credit_quota']) . ', payment amount: ' . number_format((float) $done['money'], 6, '.', ''), [
            'admin_info' => ['admin_id' => $me->id, 'admin_username' => $me->username]
        ]);
        nv_insert_logs(NV_LANG_DATA, 'aigateway', 'Complete topup', $code, $me->id);

        return Reply::ok();
    }

    /**
     * POST /api/option/payment_compliance: quản trị tối cao nhận trách nhiệm cho phần thanh toán, một lần cho cả hệ thống
     */
    public function agree(Member $me): Reply
    {
        if (!$me->isRoot()) {
            return Reply::forbidden();
        }
        if (!$this->app->req->bool('confirmed')) {
            return Reply::refuse('Please confirm the compliance statement');
        }
        $now = time();
        $this->app->options->save([
            'payment_setting.compliance_confirmed' => 'true',
            'payment_setting.compliance_terms_version' => 'v1',
            'payment_setting.compliance_confirmed_at' => (string) $now,
            'payment_setting.compliance_confirmed_by' => (string) $me->id
        ]);

        return Reply::data(['confirmed' => true, 'terms_version' => 'v1', 'confirmed_at' => $now, 'confirmed_by' => $me->id]);
    }

    /**
     * POST /api/user/aff_transfer: chuyển thưởng giới thiệu vào ví
     */
    public function takeRewards(Member $me): Reply
    {
        $this->needAgreed();
        $quota = $this->app->req->int('quota');
        if ($quota < App::QUOTA_PER_UNIT) {
            return Reply::refuse('Minimum transfer quota is ' . $this->app->core->shownQuota(App::QUOTA_PER_UNIT) . '!');
        }
        if ($quota > self::MOST) {
            return Reply::refuse('Invalid parameters');
        }

        return $this->app->sql->atomic(function () use ($me, $quota) {
            if ($this->app->sql->exec('UPDATE ' . $this->app->table . '_members SET aff_quota=aff_quota-? WHERE userid=? AND aff_quota>=?', [$quota, $me->id, $quota]) === 0) {
                return Reply::refuse('Invitation quota is insufficient!');
            }
            if (!$this->give($me->id, $quota, null, 'Thưởng giới thiệu')) {
                throw new \RuntimeException('Can not write to the wallet');
            }

            return Reply::ok('Transfer successful');
        });
    }

    /**
     * Quà cho tài khoản mới và người giới thiệu. Cộng tiền vào ví chỉ một lần cho mỗi tài khoản
     */
    public function welcome(int $userid, int $inviter): void
    {
        $o = $this->app->options;
        $orders = new Orders($this->app);
        $gift = function (int $quota, string $ref, string $note, string $said) use ($userid, $orders) {
            $this->give($userid, $quota, $ref . $userid, $note) && $orders->note($userid, Books::SYSTEM, $said . ' ' . $this->app->core->shownQuota($quota));
        };
        $gift($o->int('QuotaForNewUser'), 'welcome:', 'Quà cho tài khoản mới', 'New user sign-up bonus');
        if (!$inviter or !$this->agreed()) {
            return;
        }
        $gift($o->int('QuotaForInvitee'), 'invitee:', 'Quà nhập mã giới thiệu', 'Invitation code bonus');
        $ours = $o->int('QuotaForInviter');
        if ($ours > 0) {
            $this->app->sql->exec('UPDATE ' . $this->app->table . '_members SET aff_count=aff_count+1, aff_quota=aff_quota+?, aff_history=aff_history+? WHERE userid=?', [$ours, $ours, $inviter]);
            $orders->note($inviter, Books::SYSTEM, 'Bonus for inviting a user ' . $this->app->core->shownQuota($ours));
        }
    }

    /**
     * Cộng quota vào ví dưới dạng VND
     */
    public function give(int $userid, int $quota, ?string $ref, string $note): bool
    {
        return $quota > 0 and $this->app->billing->moveQuota($userid, $quota, 'gift', $ref, $note);
    }
}
