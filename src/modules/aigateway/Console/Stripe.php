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
use NukeViet\Module\aigateway\Relay\Call;

/**
 * Trả bằng thẻ qua Stripe Checkout. Cổng xin Stripe một trang thanh toán, người mua trả ở đó, và lời gọi đã ký của Stripe
 * tới /api/stripe/webhook mới cộng tiền. Giá không bao giờ lấy từ trình duyệt
 */
final class Stripe
{
    /** Nhiều nhất 10.000 đô la một lần mua, như bản gốc */
    private const MOST = 10000;
    /** Lời gọi đã ký chỉ có giá trị trong chừng này giây */
    private const AGE = 300;
    private const FAILED = 'Failed to start payment';

    private Funds $funds;
    private Orders $orders;

    public function __construct(private App $app)
    {
        $this->funds = new Funds($app);
        $this->orders = new Orders($app);
    }

    private function set(string $name): string
    {
        return trim($this->app->options->get($name));
    }

    public function on(): bool
    {
        return $this->funds->agreed() && $this->funds->hasWallet() && $this->set('StripeApiSecret') !== '' && $this->set('StripeWebhookSecret') !== '' && $this->set('StripePriceId') !== '';
    }

    /**
     * Gọi API của Stripe
     *
     * @param array|null $form null là đọc
     * @return array|null null khi không được như ý
     */
    private function call(string $path, ?array $form): ?array
    {
        $key = $this->set('StripeApiSecret');
        if (!preg_match('/^(sk|rk)_[\w-]+$/', $key)) {
            return null;
        }
        // Địa chỉ thay thế chỉ đặt được trong CSDL, dùng khi chạy thử
        $url = ($this->set('kept.stripe_url') ?: 'https://api.stripe.com') . '/v1/' . $path;
        $call = $form === null ? Call::get($url, $key) : (new Call($url, http_build_query($form)))->with('Authorization', 'Bearer ' . $key)->with('Content-Type', 'application/x-www-form-urlencoded');
        [$status, $reply] = $call->send(30);
        $r = $status === 200 ? json_decode($reply, true) : null;

        return is_array($r) ? $r : null;
    }

    /**
     * Giá của một lần mua, tính bằng phần trăm của loại tiền, và số quota nhận được
     *
     * @return array{amount: int, dollars: float, cents: int, credit: int, unit: float}
     */
    private function sale(Member $me, int $amount): array
    {
        $amount = min(max($amount, 0), Funds::MOST);
        $unit = $this->app->options->float('StripeUnitPrice');
        $ratio = $this->funds->groupRatio($me);
        $dollars = $this->funds->dollars($amount);

        return [
            'amount' => $amount,
            'dollars' => $dollars,
            'cents' => (int) ($dollars * $unit * $ratio * $this->funds->discount($amount) * 100 + 0.500001),
            // Hệ số nhóm nâng cả giá lẫn số quota nhận được, giảm giá chỉ hạ giá
            'credit' => (int) ($amount * $this->funds->askedUnit() * $ratio + 0.000001),
            'unit' => $unit
        ];
    }

    private function problem(Member $me, array $sale): string
    {
        $least = $this->funds->least('StripeMinTopUp');
        $most = self::MOST * intdiv(App::QUOTA_PER_UNIT, $this->funds->askedUnit());

        return match (true) {
            !$this->on() => 'Unsupported payment channel',
            $sale['amount'] < $least => 'Top-up amount cannot be less than ' . $least,
            $sale['amount'] <= 0 => 'Invalid top-up amount',
            $sale['amount'] > $most => 'Top-up amount cannot exceed ' . $most,
            $sale['cents'] <= 1 || $sale['credit'] <= 0 => 'Payment amount is too low',
            $sale['credit'] > Funds::MOST || $me->quota > Funds::MOST - $sale['credit'] => Orders::FULL,
            default => ''
        };
    }

    /**
     * Tổng tiền theo đơn vị nhỏ nhất của loại tiền, như Stripe cần. null khi loại tiền không thu được số lẻ đó
     */
    private static function minor(int $cents, string $currency): ?int
    {
        if ($currency === '' or $cents <= 0) {
            return null;
        }

        return match ($currency) {
            'bhd', 'jod', 'kwd', 'omr', 'tnd' => $cents * 10,
            'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' => $cents % 100 === 0 ? intdiv($cents, 100) : null,
            'isk', 'ugx' => $cents % 100 === 0 ? $cents : null,
            default => $cents
        };
    }

    /**
     * POST /api/user/stripe/amount
     */
    public function quote(Member $me): Reply
    {
        $sale = $this->sale($me, $this->app->req->int('amount'));
        $why = $this->problem($me, $sale);

        return $why !== '' ? Funds::payError($why) : Reply::json(200, ['message' => 'success', 'data' => number_format($sale['cents'] / 100, 2, '.', '')]);
    }

    /**
     * POST /api/user/stripe/pay: xin một trang thanh toán
     */
    public function pay(Member $me): Reply
    {
        $req = $this->app->req;
        if ($req->str('payment_method') !== Orders::STRIPE) {
            return Funds::payError('Unsupported payment channel');
        }
        foreach (['success_url' => 'success', 'cancel_url' => 'cancel'] as $name => $word) {
            if ($req->str($name) !== '') {
                return Reply::json(400, ['data' => '', 'message' => 'Payment ' . $word . ' redirect URL is not in the trusted domain list', 'success' => false]);
            }
        }
        $sale = $this->sale($me, $req->int('amount'));
        $why = $this->problem($me, $sale);
        if ($why !== '') {
            return Funds::payError($why);
        }
        $item = $this->item($sale);
        $made = $item === null ? null : $this->call('checkout/sessions', [
            'mode' => 'payment', 'success_url' => $this->app->pageUrl('/usage-logs'), 'cancel_url' => $this->app->pageUrl('/wallet'),
            'allow_promotion_codes' => $this->app->options->on('StripePromotionCodesEnabled') ? 'true' : 'false'
        ] + $item + $this->customer($me, true));
        $link = $this->link($made);
        if ($link === '') {
            return Funds::payError(self::FAILED);
        }
        $expected = self::minor($sale['cents'], (string) ($made['currency'] ?? ''));
        if ($expected === null or ($made['amount_subtotal'] ?? null) !== $expected) {
            // Không ai phải trả một số tiền khác số đã báo
            if (($made['status'] ?? '') === 'open') {
                $this->call('checkout/sessions/' . rawurlencode($made['id']) . '/expire', []);
            }

            return Funds::payError(self::FAILED);
        }
        $this->orders->topup($me, $sale['credit'], $sale['cents'] / 100, self::tradeNo($made['id']), Orders::STRIPE, Orders::STRIPE);

        return Reply::json(200, ['data' => ['pay_link' => $link], 'message' => 'success']);
    }

    /**
     * Món hàng trong trang thanh toán. Tổng tiền đúng bằng giá có sẵn nhân số đô la thì dùng luôn giá đó
     */
    private function item(array $sale): ?array
    {
        $price = $this->set('StripePriceId');
        if ($sale['dollars'] == round($sale['dollars']) and abs($sale['unit'] * $sale['dollars'] * 100 - $sale['cents']) < 0.0001) {
            return ['line_items[0][price]' => $price, 'line_items[0][quantity]' => (string) (int) $sale['dollars']];
        }
        // Tổng tiền đã đổi thì cần biết sản phẩm và loại tiền của giá
        $p = $this->call('prices/' . rawurlencode($price), null);
        if ($p === null or empty($p['active']) or ($p['type'] ?? '') !== 'one_time' or ($p['billing_scheme'] ?? '') !== 'per_unit' or !empty($p['custom_unit_amount']) or !empty($p['transform_quantity']) or empty($p['product'])) {
            return null;
        }
        $currency = (string) ($p['currency'] ?? '');
        // Giá ở Stripe phải đúng bằng giá đặt ở đây, nếu không người mua đã được báo một số khác
        $here = (self::minor(1000000, $currency) ?? 0) / 10000 * $sale['unit'];
        $total = self::minor($sale['cents'], $currency);
        if (abs((float) ($p['unit_amount_decimal'] ?? $p['unit_amount'] ?? 0) - $here) > 0.0001 or $total === null) {
            return null;
        }
        $tax = (string) ($p['tax_behavior'] ?? '');

        return [
            'line_items[0][price_data][currency]' => $currency, 'line_items[0][price_data][product]' => (string) $p['product'],
            'line_items[0][price_data][unit_amount]' => (string) $total, 'line_items[0][quantity]' => '1'
        ] + (in_array($tax, ['exclusive', 'inclusive'], true) ? ['line_items[0][price_data][tax_behavior]' => $tax] : []);
    }

    private function customer(Member $me, bool $payment): array
    {
        $known = (string) ($me->row['stripe_customer'] ?? '');
        if ($known !== '') {
            return ['customer' => $known];
        }

        // Stripe tự tạo khách hàng cho gói đăng ký, và từ chối khi được nhờ tạo
        return ($me->email === '' ? [] : ['customer_email' => $me->email]) + ($payment ? ['customer_creation' => 'always'] : []);
    }

    private function link(?array $made): string
    {
        $link = (string) ($made['url'] ?? '');

        return is_string($made['id'] ?? null) && $made['id'] !== '' && preg_match('#^https?://#', $link) ? $link : '';
    }

    private static function tradeNo(string $session): string
    {
        return 'stripe_' . substr(Text::digest($session), 0, 32);
    }

    /**
     * POST /api/subscription/stripe/pay
     */
    public function payPlan(Member $me): Reply
    {
        $plan = (new Plans($this->app))->onSale($me);
        if ($plan['stripe_price_id'] === '') {
            return Reply::refuse('StripePriceId is not configured for this plan');
        }
        if (!preg_match('/^(sk|rk)_/', $this->set('StripeApiSecret'))) {
            return Reply::refuse('Stripe is not configured or key is invalid');
        }
        if ($this->set('StripeWebhookSecret') === '') {
            return Reply::refuse('Stripe webhook is not configured');
        }
        $made = $this->call('checkout/sessions', [
            'mode' => 'subscription', 'success_url' => $this->app->pageUrl('/wallet'), 'cancel_url' => $this->app->pageUrl('/wallet'),
            'line_items[0][price]' => $plan['stripe_price_id'], 'line_items[0][quantity]' => '1'
        ] + $this->customer($me, false));
        $link = $this->link($made);
        if ($link === '') {
            return Funds::payError(self::FAILED);
        }
        $this->orders->plan($me, $plan, self::tradeNo($made['id']), Orders::STRIPE, Orders::STRIPE);

        return Reply::json(200, ['data' => ['pay_link' => $link], 'message' => 'success']);
    }

    // Stripe gọi về

    /**
     * Phần đầu Stripe-Signature (t=…,v1=…) có ký cho $body bằng khóa webhook, chưa lâu
     */
    private static function signed(string $header, string $body, string $secret): bool
    {
        $at = '';
        $marks = [];
        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_map('trim', explode('=', $part, 2) + ['', '']);
            if ($name === 't') {
                $at = $value;
            } elseif ($name === 'v1') {
                $marks[] = $value;
            }
        }
        if (!ctype_digit($at) or abs((int) $at - time()) > self::AGE) {
            return false;
        }
        $want = hash_hmac('sha256', $at . '.' . $body, $secret);

        return array_filter($marks, fn ($mark) => hash_equals($want, $mark)) !== [];
    }

    /**
     * POST /api/stripe/webhook. Stripe gọi lại cho tới khi nhận được mã 200
     */
    public function news(): Reply
    {
        if (!$this->on()) {
            return new Reply(403, '', 'text/plain');
        }
        $body = $this->app->req->raw();
        if (!self::signed($this->app->req->header('Stripe-Signature'), $body, $this->set('StripeWebhookSecret'))) {
            return new Reply(400, '', 'text/plain');
        }
        $event = json_decode($body, true);
        $o = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
        $id = $o['id'] ?? '';
        $status = 200;
        if (is_string($id) and $id !== '') {
            $customer = is_string($o['customer'] ?? null) ? $o['customer'] : '';
            $status = match ($event['type'] ?? '') {
                // Cách trả tiền chậm sẽ báo sau là tiền đã tới hay chưa
                'checkout.session.completed' => ($o['status'] ?? '') === 'complete' && ($o['payment_status'] ?? '') === 'paid' ? $this->paid($id, $customer) : 200,
                'checkout.session.async_payment_succeeded' => $this->paid($id, $customer),
                'checkout.session.async_payment_failed' => $this->over($id, 'failed'),
                'checkout.session.expired' => $this->over($id, 'expired'),
                default => 200
            };
        }

        return new Reply($status, '', 'text/plain');
    }

    private function over(string $id, string $state): int
    {
        $this->orders->drop(self::tradeNo($id), Orders::STRIPE, $state);

        return 200;
    }

    private function paid(string $id, string $customer): int
    {
        $tradeNo = self::tradeNo($id);
        $plan = $this->orders->settlePlan($tradeNo, '', Orders::STRIPE);
        if ($plan !== Orders::UNKNOWN) {
            // Tiền đã tới mà chưa cho được gói: Stripe sẽ gọi lại, và đơn vẫn mở để quản trị xem
            return in_array($plan, ['', Orders::ALREADY], true) ? 200 : 503;
        }
        $done = $this->orders->settle($tradeNo, Orders::STRIPE, Orders::STRIPE);
        if (is_string($done)) {
            // Ví đầy thì lát nữa có thể còn chỗ
            return $done === Orders::FULL ? 503 : 200;
        }
        $customer === '' || $this->app->members->update((int) $done['userid'], ['stripe_customer' => mb_substr($customer, 0, 100)]);
        $this->orders->note((int) $done['userid'], Books::TOPUP, 'Online top-up succeeded, amount added: ' . $this->app->core->shownQuota((int) $done['credit_quota']) . ', payment amount: ' . (float) $done['money']);

        return 200;
    }
}
