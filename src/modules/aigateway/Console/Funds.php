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
    private const MOST = 500000000000000;

    /** Người dùng chỉ xem được đơn trong 30 ngày */
    private const OWN_ORDERS = 2592000;

    private string $wallet;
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
     * Đường dẫn trang của module wallet, null khi module đang tắt hoặc không tính tiền
     */
    private function door(string $op): ?string
    {
        global $sys_mods;

        if ($this->app->billing->mode() === 'none' or !$this->app->billing->walletReady()) {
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
    private function gateways(): array
    {
        if ($this->door('recharge') === null) {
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
    private function askedUnit(): int
    {
        return $this->app->options->get('general_setting.quota_display_type') === 'TOKENS' ? 1 : App::QUOTA_PER_UNIT;
    }

    private function least(string $name): int
    {
        return $this->app->options->int($name) * intdiv(App::QUOTA_PER_UNIT, $this->askedUnit());
    }

    /**
     * GET /api/user/topup/info
     */
    public function info(): Reply
    {
        $o = $this->app->options;
        $ways = [];
        foreach ($this->gateways() as $type => $way) {
            $ways[] = array_filter(['name' => $way['name'], 'type' => $type, 'icon' => $way['icon']]);
        }
        $discount = $o->json('payment_setting.amount_discount');

        return Reply::data([
            'amount_options' => $o->json('payment_setting.amount_options'),
            'creem_products' => $o->get('CreemProducts'),
            'discount' => $discount ?: new \stdClass(),
            'enable_creem_topup' => false,
            'enable_online_topup' => $ways !== [],
            // Mã đổi thưởng chưa có máy chủ
            'enable_redemption' => false,
            'enable_stripe_topup' => false,
            'enable_waffo_pancake_topup' => false,
            'enable_waffo_topup' => false,
            'min_topup' => $this->least('MinTopUp'),
            'pay_methods' => $ways,
            'payment_compliance_confirmed' => $this->agreed(),
            'payment_compliance_terms_version' => 'v1',
            'stripe_min_topup' => $this->least('StripeMinTopUp'),
            'topup_link' => $o->get('TopUpLink'),
            'waffo_min_topup' => $o->int('WaffoMinTopUp'),
            'waffo_pancake_min_topup' => $o->int('WaffoPancakeMinTopUp'),
            'waffo_pay_methods' => null
        ]);
    }

    /**
     * Các API thanh toán báo lỗi bằng message=error, nội dung nằm trong data
     */
    private static function payError(string $text): Reply
    {
        return Reply::json(200, ['message' => 'error', 'data' => $text]);
    }

    /**
     * Giá VND: số đô la × giá bán × hệ số nhóm × giảm giá của mức đó
     */
    private function cost(Member $me, int $amount): float
    {
        $o = $this->app->options;
        $group = (float) ($o->json('TopupGroupRatio')[$me->group] ?? 1);
        $discount = (float) ($o->json('payment_setting.amount_discount')[(string) $amount] ?? 1);

        return $amount * $this->askedUnit() / App::QUOTA_PER_UNIT * $o->float('Price') * ($group == 0.0 ? 1.0 : $group) * ($discount <= 0 ? 1.0 : $discount);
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

        // Ví giữ tiền VND, không có phần lẻ
        return $this->cost($me, $amount) < 1 ? 'Payment amount is too low' : '';
    }

    /**
     * POST /api/user/amount: số tiền phải trả
     */
    public function quote(Member $me): Reply
    {
        $amount = $this->app->req->int('amount');
        $why = $this->problem($me, $amount);

        return $why !== '' ? self::payError($why) : Reply::json(200, ['message' => 'success', 'data' => (string) round($this->cost($me, $amount))]);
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
     * Lịch sử nạp, mới nhất trước: của một người trong 30 ngày, hoặc của mọi người
     */
    public function orders(?Member $owner): Reply
    {
        $page = new Page($this->app->req);
        if (!$this->app->billing->walletReady()) {
            return $page->reply(0, []);
        }
        $where = " WHERE status=1 AND payment!='' AND order_id=0";
        $args = [];
        if ($owner !== null) {
            $where .= ' AND userid=? AND created_time>=?';
            $args = [$owner->id, time() - self::OWN_ORDERS];
        }
        $word = trim($this->app->req->query('keyword'));
        if ($word !== '') {
            $where .= ' AND ' . $this->code . " LIKE ? ESCAPE '!'";
            $args[] = Sql::like($word);
        }
        $total = (int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->wallet . '_transaction' . $where, $args);
        $names = array_column($this->app->sql->all('SELECT payment, paymentname FROM ' . $this->wallet . '_payment'), 'paymentname', 'payment');
        $items = [];
        foreach ($this->app->sql->all('SELECT * FROM ' . $this->wallet . '_transaction' . $where . ' ORDER BY id DESC' . $page->limit(), $args) as $row) {
            $dollars = (float) $row['money_total'] / ($row['money_unit'] === 'USD' ? 1 : $this->app->usdRate);
            $status = (int) $row['transaction_status'];
            $items[] = [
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

        return $page->reply($total, $items);
    }

    /**
     * POST /api/user/topup/complete: quản trị xác nhận đã nhận được tiền
     */
    public function complete(Member $me): Reply
    {
        $code = $this->app->req->str('trade_no');
        if (!preg_match('/^GD(\d{10})$/', $code, $m) or !$this->app->billing->walletReady()) {
            return Reply::refuse('Invalid parameters');
        }
        $id = (int) $m[1];
        $row = $this->app->sql->row('SELECT transaction_status, is_expired FROM ' . $this->wallet . "_transaction WHERE id=? AND status=1 AND payment!='' AND order_id=0", [$id]);
        if ($row === null) {
            return Reply::refuse('Top-up order does not exist');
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
        if (!$this->agreed()) {
            return Reply::refuse(self::NOT_AGREED);
        }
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
        $this->give($userid, $o->int('QuotaForNewUser'), 'welcome:' . $userid, 'Quà cho tài khoản mới');
        if (!$inviter or !$this->agreed()) {
            return;
        }
        $this->give($userid, $o->int('QuotaForInvitee'), 'invitee:' . $userid, 'Quà nhập mã giới thiệu');
        $ours = $o->int('QuotaForInviter');
        if ($ours > 0) {
            $this->app->sql->exec('UPDATE ' . $this->app->table . '_members SET aff_quota=aff_quota+?, aff_history=aff_history+? WHERE userid=?', [$ours, $ours, $inviter]);
        }
    }

    /**
     * Cộng quota vào ví dưới dạng VND
     */
    public function give(int $userid, int $quota, ?string $ref, string $note): bool
    {
        return $quota > 0 and $this->app->billing->mode() !== 'none' and $this->app->billing->creditVnd($userid, $quota / App::QUOTA_PER_UNIT * $this->app->usdRate, 'gift', $ref, $note);
    }
}
