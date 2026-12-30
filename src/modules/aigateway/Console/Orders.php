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

/**
 * Đơn mua qua cổng thanh toán của console: nạp số dư hoặc mua gói. Mỗi đơn chỉ hoàn tất một lần, dù cổng báo về bao nhiêu lần
 *
 * Tiền nạp xong vào ví của module wallet. Đơn nạp qua các cổng của chính module wallet nằm trong bảng giao dịch của ví, xem Funds
 */
final class Orders
{
    public const PAID = 'success';
    public const UNPAID = 'pending';
    public const EPAY = 'epay';
    public const STRIPE = 'stripe';
    public const CREEM = 'creem';
    public const WAFFO = 'waffo';
    public const PANCAKE = 'waffo_pancake';
    /** Đơn mua gói trả qua cổng của module wallet */
    public const WALLET = 'wallet';
    public const BALANCE = 'balance';

    public const UNKNOWN = 'Top-up order does not exist';
    public const FULL = 'Wallet quota limit exceeded';
    /** Đơn đã hoàn tất từ trước */
    public const ALREADY = 'already';

    public string $table;

    public function __construct(private App $app)
    {
        $this->table = $app->table . '_orders';
    }

    private function insert(array $row): void
    {
        $this->app->sql->insert($this->table, $row + ['kind' => 'topup', 'plan_id' => 0, 'credit_quota' => 0, 'status' => self::UNPAID, 'create_time' => time(), 'complete_time' => 0]);
    }

    /**
     * @param float $money Số tiền phải trả theo tiền của cổng
     */
    public function topup(Member $me, int $credit, float $money, string $tradeNo, string $method, string $provider): void
    {
        $this->insert(['userid' => $me->id, 'credit_quota' => $credit, 'money' => $money, 'trade_no' => $tradeNo, 'payment_method' => $method, 'payment_provider' => $provider]);
    }

    public function plan(Member $me, array $plan, string $tradeNo, string $method, string $provider, bool $paid = false): void
    {
        $this->insert([
            'kind' => 'plan', 'userid' => $me->id, 'plan_id' => (int) $plan['id'], 'money' => (float) $plan['price_amount'], 'trade_no' => $tradeNo,
            'payment_method' => $method, 'payment_provider' => $provider
        ] + ($paid ? ['status' => self::PAID, 'complete_time' => time()] : []));
    }

    public function find(string $tradeNo): ?array
    {
        return $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE trade_no=?', [$tradeNo]);
    }

    /**
     * Bỏ đơn chưa trả tiền
     */
    public function drop(string $tradeNo, string $provider, string $state = 'failed'): void
    {
        $this->app->sql->exec('UPDATE ' . $this->table . " SET complete_time=IF(kind='plan', ?, complete_time), status=? WHERE trade_no=? AND payment_provider=? AND status=?", [time(), $state, $tradeNo, $provider, self::UNPAID]);
    }

    /**
     * Khóa đơn rồi xem có hoàn tất được không
     *
     * @return array|string Đơn, hoặc lý do
     */
    private function lock(string $tradeNo, string $kind, string $provider): array|string
    {
        $o = $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE trade_no=? AND kind=? FOR UPDATE', [$tradeNo, $kind]);

        return match (true) {
            // Mỗi cổng chỉ hoàn tất được đơn của mình, quản trị ($provider rỗng) thì đơn nào cũng được
            $o === null || ($provider !== '' && $o['payment_provider'] !== $provider) => self::UNKNOWN,
            $o['status'] === self::PAID => self::ALREADY,
            $o['status'] !== self::UNPAID => 'Order is not pending payment and cannot be completed',
            default => $o
        };
    }

    /**
     * Ghi nhận đơn nạp đã trả tiền và cộng vào ví
     *
     * @return array|string Đơn vừa hoàn tất, hoặc lý do không hoàn tất được
     */
    public function settle(string $tradeNo, string $method, string $provider, int $adminId = 0): array|string
    {
        return $this->app->sql->atomic(function () use ($tradeNo, $method, $provider, $adminId) {
            $o = $this->lock($tradeNo, 'topup', $provider);
            if (is_string($o)) {
                return $o;
            }
            $credit = (int) $o['credit_quota'];
            $userid = (int) $o['userid'];
            $billing = $this->app->billing;
            if ($billing->account($userid)['quota'] > Funds::MOST - $credit or !$billing->moveQuota($userid, $credit, 'topup', 'order:' . $tradeNo, 'Nạp qua ' . $o['payment_provider'] . ', đơn ' . $tradeNo, $adminId)) {
                return self::FULL;
            }
            $this->close($o, $method);

            return $o;
        });
    }

    private function close(array $o, string $method): void
    {
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET status=?, complete_time=?, payment_method=? WHERE id=?', [self::PAID, time(), $method === '' ? $o['payment_method'] : $method, (int) $o['id']]);
    }

    /**
     * Ghi nhận đơn mua gói đã trả tiền và cho gói
     *
     * @return string Rỗng khi vừa cho gói, ALREADY, UNKNOWN hoặc lý do không cho được
     */
    public function settlePlan(string $tradeNo, string $method, string $provider): string
    {
        $done = $this->app->sql->atomic(function () use ($tradeNo, $method, $provider) {
            $o = $this->lock($tradeNo, 'plan', $provider);
            if (is_string($o)) {
                return $o === self::ALREADY ? $o : self::UNKNOWN;
            }
            $plan = $this->app->core->subs->plan((int) $o['plan_id']);
            $why = $plan === null ? 'Subscription plan does not exist' : $this->app->core->subs->give($plan, (int) $o['userid'], 'order');
            if ($why !== '') {
                return $why;
            }
            $this->close($o, $method);

            return ['title' => $plan['title'], 'method' => $method === '' ? $o['payment_method'] : $method] + $o;
        });
        if (is_string($done)) {
            return $done;
        }
        $this->note((int) $done['userid'], Books::TOPUP, 'Subscription purchased, plan: ' . $done['title'] . ', payment amount: ' . number_format((float) $done['money'], 2, '.', '') . ', payment method: ' . $done['method']);

        return '';
    }

    /**
     * Ghi vào nhật ký sử dụng của một người
     */
    public function note(int $userid, int $type, string $content, array $other = []): void
    {
        $this->app->core->books->write(['userid' => $userid, 'username' => (string) $this->app->members->find($userid)?->username, 'type' => $type, 'content' => $content, 'other' => $other]);
    }

    public function json(array $o): array
    {
        $credit = (int) $o['credit_quota'];

        return [
            'id' => (int) $o['id'],
            'user_id' => (int) $o['userid'],
            // Hàng của Creem tính bằng quota
            'amount' => $o['payment_provider'] === self::CREEM ? $credit : $credit / App::QUOTA_PER_UNIT,
            'credit_quota' => $credit,
            'money' => (float) $o['money'],
            'trade_no' => $o['trade_no'],
            'payment_method' => $o['payment_method'],
            'payment_provider' => $o['payment_provider'],
            'create_time' => (int) $o['create_time'],
            'complete_time' => (int) $o['complete_time'],
            'status' => $o['status']
        ];
    }
}
