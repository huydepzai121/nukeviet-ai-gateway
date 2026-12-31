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
 * Ba dịch vụ thanh toán nữa: Creem (gói giá cố định), Waffo (số tiền tùy ý, nhiều cách trả) và Waffo Pancake (số tiền và gói
 * đăng ký). Mỗi bên có trang thanh toán riêng, và chỉ lời gọi đã ký của dịch vụ mới cộng tiền
 */
final class Gates
{
    private const FAILED = 'Failed to start payment';
    private const TOO_LOW = 'Payment amount is too low';
    /** Lời gọi đã ký của Waffo Pancake chỉ có giá trị trong chừng này mili giây */
    private const PANCAKE_AGE = 300000;
    /** Khóa công khai mà Waffo Pancake dùng để ký, lấy từ SDK của họ (github.com/waffo-com/waffo-pancake-sdk-go) */
    private const PANCAKE_KEYS = [
        'test' => 'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAxnmRY6yMMA3lVqmAU6ZGb1sjL/+r/z6E+ZjkXaDAKiqOhk9rpazni0bNsGXwmftTPk9jy2wn+j6JHODD/WH/SCnSfvKkLIjy4Hk7BuCgB174C0ydan7J+KgXLkOwgCAxxB68t2tezldwo74ZpXgnF49opzMvQ9prEwIAWOE+kV9iK6gx/AckSMtHIHpUesoPDkldpmFHlB2qpf1vsFTZ5kD6DmGl+2GIVK01aChy2lk8pLv0yUMu18v44sLkO5M44TkGPJD9qG09wrvVG2wpOTVCn1n5pP8P+HRLcgzbUB3OlZVfdFurn6EZwtyL4ZD9kdkQ4EZE/9inKcp3c1h4xwIDAQAB',
        'prod' => 'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAz+xApdTIb4ua+DgZKQ54iBsD82ybyhGCLRETONW4Jgbb3A8DUM1LqBk6r/CmTOCHqLalTQHNigvP3R5zkDNXiRJz6gA4MJ/+8K0+mnEE2RISQzN+Qu65TNd6svb+INm/kMaftY4uIXr6y6kchtTJdwnQhcKdAL2v7h7IFnkVelQsKxDdb2PqX8xX/qwd01iXvMcpCCaXovUwZsxH2QN5ZKBTseJivbhUeyJCco4fdUyxOMHe2ybCVhyvim2uxAl1nkvL5L8RCWMCAV55LLo09OhmLahz/DYNu13YLVP6dvIT09ZFBYU6Owj1NxdinTynlJCFS9VYwBgmftosSE1UdwIDAQAB'
    ];
    private const SHOPS = 'query { stores(limit: 100) { id name status prodEnabled onetimeProducts { id name status } } }';
    private const NEW_SHOP = 'new-api-store';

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

    private function open(): bool
    {
        return $this->funds->agreed() && $this->funds->hasWallet();
    }

    private function filled(string ...$names): bool
    {
        return !in_array('', array_map([$this, 'set'], $names), true);
    }

    public function creemOn(): bool
    {
        return $this->open() && $this->filled('CreemApiKey') && $this->app->options->json('CreemProducts') !== [];
    }

    /**
     * Cài đặt của Waffo trong môi trường đang bật: thử hay tiền thật
     */
    private function waffo(string $name): string
    {
        return $this->set(($this->app->options->on('WaffoSandbox') ? 'WaffoSandbox' : 'Waffo') . $name);
    }

    public function waffoOn(): bool
    {
        return $this->open() && $this->app->options->on('WaffoEnabled') && $this->waffo('ApiKey') !== '' && $this->waffo('PrivateKey') !== '' && $this->waffo('PublicCert') !== '';
    }

    public function pancakeOn(): bool
    {
        return $this->open() && $this->filled('WaffoPancakeMerchantID', 'WaffoPancakePrivateKey', 'WaffoPancakeProductID');
    }

    /**
     * Địa chỉ của một dịch vụ. Địa chỉ thay thế chỉ đặt được trong CSDL, dùng khi chạy thử
     */
    private function api(string $real): string
    {
        return $this->set('kept.pay_stand_in') ?: $real;
    }

    private static function isLink(mixed $url): bool
    {
        return is_string($url) && preg_match('#^https?://#', $url) === 1;
    }

    // Giá

    /**
     * Một lần mua số dư: giá trước khi làm tròn và số quota nhận được
     *
     * @return array{credit: int, cost: float}|string Hoặc lý do không mua được
     */
    private function sale(Member $me, int $amount, string $kind): array|string
    {
        // Hai dịch vụ này đặt mức nhỏ nhất theo đơn vị người mua nhập
        $least = $this->app->options->int($kind . 'MinTopUp');
        $one = $this->funds->askedUnit();
        $most = intdiv(Funds::MOST, $one);
        $why = match (true) {
            $amount < $least => 'Top-up amount cannot be less than ' . $least,
            $amount <= 0 => 'Invalid top-up amount',
            $amount > $most => 'Top-up amount cannot exceed ' . $most,
            $me->quota > Funds::MOST - $amount * $one => Orders::FULL,
            default => ''
        };
        if ($why !== '') {
            return $why;
        }
        $cost = $this->funds->dollars($amount) * $this->app->options->float($kind . 'UnitPrice') * $this->funds->groupRatio($me) * $this->funds->discount($amount);

        return $cost < 0.01 ? self::TOO_LOW : ['credit' => $amount * $one, 'cost' => $cost];
    }

    private static function cents(float $cost): string
    {
        return number_format((int) ($cost * 100 + 0.500001) / 100, 2, '.', '');
    }

    private function waffoCurrency(): string
    {
        return strtoupper($this->set('WaffoCurrency')) ?: 'USD';
    }

    /**
     * Tổng tiền như Waffo cần, vài loại tiền không có phần lẻ
     */
    private static function waffoTotal(float $cost, string $currency): string
    {
        return in_array($currency, ['IDR', 'JPY', 'KRW', 'VND'], true) ? (string) (int) round($cost) : self::cents($cost);
    }

    /**
     * POST /api/user/waffo/amount và /api/user/waffo-pancake/amount
     */
    public function quote(Member $me, bool $pancake): Reply
    {
        if (!$this->open()) {
            return Funds::payError(Funds::NOT_AGREED);
        }
        $sale = $this->sale($me, $this->app->req->int('amount'), $pancake ? 'WaffoPancake' : 'Waffo');
        if (is_string($sale)) {
            return Funds::payError($sale);
        }
        $total = $pancake ? self::cents($sale['cost']) : self::waffoTotal($sale['cost'], $this->waffoCurrency());

        return (float) $total <= 0 ? Funds::payError(self::TOO_LOW) : Reply::json(200, ['message' => 'success', 'data' => $total]);
    }

    // Trang thanh toán

    public function payCreem(Member $me): Reply
    {
        if (!$this->open()) {
            return Funds::payError(Funds::NOT_AGREED);
        }
        $req = $this->app->req;
        $id = $req->str('product_id');
        if ($req->str('payment_method') !== Orders::CREEM) {
            return Funds::payError('Unsupported payment channel');
        }
        if ($id === '') {
            return Funds::payError('Please select a product');
        }
        $all = array_filter($this->app->options->json('CreemProducts'), fn ($p) => is_array($p) && ($p['productId'] ?? '') === $id);
        $p = reset($all);
        $quota = $p ? (int) ($p['quota'] ?? 0) : 0;
        $why = match (true) {
            $p === false => 'Product does not exist',
            $quota <= 0 => 'Top-up quota must be greater than 0',
            $quota > Funds::MOST || $me->quota > Funds::MOST - $quota => Orders::FULL,
            !$this->filled('CreemApiKey') => self::FAILED,
            default => ''
        };
        if ($why !== '') {
            return Funds::payError($why);
        }
        $tradeNo = 'ref_' . substr(Text::digest('creem-' . $me->id . '-' . Text::random(24)), 0, 40);
        $this->orders->topup($me, $quota, (float) ($p['price'] ?? 0), $tradeNo, Orders::CREEM, Orders::CREEM);

        return $this->creemPage($me, $tradeNo, $id, (string) ($p['name'] ?? ''), $quota);
    }

    private function creemPage(Member $me, string $tradeNo, string $product, string $name, int $quota): Reply
    {
        $call = new Call($this->api($this->app->options->on('CreemTestMode') ? 'https://test-api.creem.io' : 'https://api.creem.io') . '/v1/checkouts', Reply::encode([
            'product_id' => $product, 'request_id' => $tradeNo, 'customer' => ['email' => $me->email],
            'metadata' => ['username' => $me->username, 'reference_id' => $tradeNo, 'product_name' => $name, 'quota' => (string) $quota]
        ]));
        [$status, $reply] = $call->with('x-api-key', $this->set('CreemApiKey'))->send(30);
        $link = json_decode($reply, true)['checkout_url'] ?? '';
        // Đơn vẫn mở khi Creem báo lỗi, vì trang thanh toán có thể đã được tạo
        if ($status < 200 or $status >= 300 or !self::isLink($link)) {
            return Funds::payError(self::FAILED);
        }

        return Reply::json(200, ['data' => ['checkout_url' => $link, 'order_id' => $tradeNo], 'message' => 'success']);
    }

    /**
     * Cách trả mà người mua chọn, theo vị trí trong danh sách hoặc theo hai tên như console cũ gửi. Tên trống thì để Waffo hiện hết
     */
    private function waffoWay(): ?array
    {
        $req = $this->app->req;
        $ways = array_values(array_filter($this->app->options->json('WaffoPayMethods'), 'is_array'));
        if ($req->has('pay_method_index')) {
            return $ways[$req->int('pay_method_index')] ?? null;
        }
        $type = $req->str('pay_method_type');
        if ($type === '') {
            return [];
        }
        foreach ($ways as $w) {
            if (($w['payMethodType'] ?? '') === $type and ($w['payMethodName'] ?? '') === $req->str('pay_method_name')) {
                return $w;
            }
        }

        return null;
    }

    public function payWaffo(Member $me): Reply
    {
        if (!$this->open()) {
            return Funds::payError(Funds::NOT_AGREED);
        }
        if (!$this->app->options->on('WaffoEnabled')) {
            return Funds::payError('Waffo payment is not enabled');
        }
        $amount = $this->app->req->int('amount');
        $sale = $this->sale($me, $amount, 'Waffo');
        if (is_string($sale)) {
            return Funds::payError($sale);
        }
        $way = $this->waffoWay();
        if ($way === null) {
            return Funds::payError('Unsupported payment method');
        }
        $currency = $this->waffoCurrency();
        $total = self::waffoTotal($sale['cost'], $currency);
        if ((float) $total <= 0) {
            return Funds::payError(self::TOO_LOW);
        }
        if (!$this->waffoOn() or Rsa::own($this->waffo('PrivateKey')) === null or Rsa::theirs($this->waffo('PublicCert')) === null) {
            return Funds::payError('Payment configuration error');
        }
        $tradeNo = 'WAFFO-' . $me->id . '-' . (int) (microtime(true) * 1000) . '-' . Text::random(6);
        $back = $this->set('WaffoReturnUrl') ?: $this->app->pageUrl('/wallet?show_history=true');
        $goods = 'Recharge ' . $amount . ' credits';
        $body = Reply::encode([
            'paymentRequestId' => $tradeNo, 'merchantOrderId' => $tradeNo, 'orderCurrency' => $currency, 'orderAmount' => $total,
            'orderDescription' => $goods, 'orderRequestedAt' => gmdate('Y-m-d\TH:i:s') . '.000Z', 'successRedirectUrl' => $back, 'failedRedirectUrl' => $back,
            'notifyUrl' => $this->set('WaffoNotifyUrl') ?: $this->app->callbackUrl('/api/waffo/webhook'), 'merchantInfo' => ['merchantId' => $this->set('WaffoMerchantId')],
            // Không gửi địa chỉ thật của người mua cho dịch vụ
            'userInfo' => ['userId' => (string) $me->id, 'userEmail' => $me->id . '@examples.com', 'userTerminal' => 'WEB'],
            'goodsInfo' => ['goodsName' => $goods, 'appName' => $this->set('SystemName') ?: 'New API'],
            'paymentInfo' => ['productName' => 'ONE_TIME_PAYMENT'] + array_filter(['payMethodType' => (string) ($way['payMethodType'] ?? ''), 'payMethodName' => (string) ($way['payMethodName'] ?? '')])
        ]);
        $this->orders->topup($me, $sale['credit'], (float) $total, $tradeNo, Orders::WAFFO, Orders::WAFFO);
        $call = new Call($this->api($this->app->options->on('WaffoSandbox') ? 'https://api-sandbox.waffo.com' : 'https://api.waffo.com') . '/api/v1/order/create', $body);
        [$status, $reply] = $call->with('X-API-KEY', $this->waffo('ApiKey'))->with('X-SIGNATURE', (string) Rsa::sign($body, $this->waffo('PrivateKey')))->with('X-API-VERSION', '1.0.0')->send(30);
        $link = $this->waffoLink($status, $reply, $call->heard['x-signature'] ?? '');
        if ($link === '') {
            $this->orders->drop($tradeNo, Orders::WAFFO);

            return Funds::payError(self::FAILED);
        }

        return Reply::json(200, ['data' => ['order_id' => $tradeNo, 'payment_url' => $link], 'message' => 'success']);
    }

    /**
     * Nơi Waffo đưa người mua tới, rỗng khi không có trang hoặc câu trả lời không phải của Waffo
     */
    private function waffoLink(int $status, string $reply, string $mark): string
    {
        $r = json_decode($reply, true);
        if ($status < 200 or $status >= 300 or ($mark !== '' and !Rsa::signed($reply, $mark, $this->waffo('PublicCert'))) or ($r['code'] ?? '') !== '0') {
            return '';
        }
        $act = $r['data']['orderAction'] ?? '';
        $a = is_string($act) ? json_decode($act, true) : null;
        if (!is_array($a)) {
            return self::isLink($act) ? $act : '';
        }
        $deep = (string) ($a['deeplinkUrl'] ?? '');
        $link = ($a['actionType'] ?? '') === 'DEEPLINK' && $deep !== '' ? $deep : (string) ($a['webUrl'] ?? '');

        // Liên kết mở ứng dụng có thể mang giao thức riêng, trừ những giao thức chạy ngay trong console
        return preg_match('/^\s*(javascript|data|vbscript):/i', $link) ? '' : $link;
    }

    public function payPancake(Member $me): Reply
    {
        if (!$this->open()) {
            return Funds::payError(Funds::NOT_AGREED);
        }
        if (!$this->pancakeOn()) {
            return Funds::payError('Waffo Pancake configuration is incomplete');
        }
        $sale = $this->sale($me, $this->app->req->int('amount'), 'WaffoPancake');
        if (is_string($sale)) {
            return Funds::payError($sale);
        }
        $total = self::cents($sale['cost']);
        $tradeNo = 'WAFFO_PANCAKE-' . $me->id . '-' . (int) (microtime(true) * 1000) . '-' . Text::random(6);
        $this->orders->topup($me, $sale['credit'], (float) $total, $tradeNo, Orders::PANCAKE, Orders::PANCAKE);

        return $this->pancakePage($me, $tradeNo, $this->set('WaffoPancakeProductID'), $total);
    }

    /**
     * POST /api/subscription/creem/pay và /api/subscription/waffo-pancake/pay
     */
    public function payPlan(Member $me, bool $creem): Reply
    {
        $plan = (new Plans($this->app))->onSale($me);
        if ($creem) {
            if ($plan['creem_product_id'] === '') {
                return Reply::refuse('CreemProductId is not configured for this plan');
            }
            if (!$this->filled('CreemWebhookSecret')) {
                return Reply::refuse('Creem webhook is not configured');
            }
            if (!$this->filled('CreemApiKey')) {
                return Funds::payError(self::FAILED);
            }
            $tradeNo = 'sub_ref_' . substr(Text::digest('sub-creem-' . $me->id . '-' . Text::random(24)), 0, 40);
            $this->orders->plan($me, $plan, $tradeNo, Orders::CREEM, Orders::CREEM);

            return $this->creemPage($me, $tradeNo, $plan['creem_product_id'], $plan['title'], 0);
        }
        if (trim($plan['waffo_pancake_product_id']) === '') {
            return Reply::refuse('WaffoPancakeProductId is not configured for this plan');
        }
        if (!$this->filled('WaffoPancakeMerchantID', 'WaffoPancakePrivateKey')) {
            return Reply::refuse('Waffo Pancake is not configured or key is invalid');
        }
        $tradeNo = 'WAFFO_PANCAKE_SUB-' . $me->id . '-' . (int) (microtime(true) * 1000) . '-' . Text::random(6);
        $this->orders->plan($me, $plan, $tradeNo, Orders::PANCAKE, Orders::PANCAKE);

        return $this->pancakePage($me, $tradeNo, trim($plan['waffo_pancake_product_id']), number_format((float) $plan['price_amount'], 2, '.', ''));
    }

    /**
     * Lời gọi đã ký tới Waffo Pancake
     *
     * @param int $window Lời gọi lặp trong chừng này giây chỉ được làm một lần, 0 là mãi mãi, -1 là không cần
     * @return array|string Dữ liệu trả về, hoặc lý do hỏng
     */
    private function pancake(string $merchant, string $key, string $path, array $body, int $window): array|string
    {
        $body = Reply::encode($body);
        $at = time();
        $mark = Rsa::sign("POST\n" . $path . "\n" . $at . "\n" . base64_encode(hash('sha256', $body, true)), $key);
        if ($mark === null) {
            return 'private key could not be parsed';
        }
        $call = (new Call($this->api('https://api.waffo.ai') . $path, $body))->with('X-Merchant-Id', $merchant)->with('X-Timestamp', (string) $at)->with('X-Signature', $mark);
        if ($window >= 0) {
            $call->with('X-Idempotency-Key', Text::digest($merchant . ':' . $path . ':' . $body . ($window > 0 ? ':' . intdiv($at, $window) : '')));
        }
        [$status, $reply] = Call::clean($merchant) ? $call->send(30) : [0, ''];
        $r = json_decode($reply, true);
        if (!is_array($r)) {
            return 'status ' . $status;
        }
        if (!empty($r['errors'])) {
            return (string) ($r['errors'][0]['message'] ?? '') ?: 'status ' . $status;
        }

        return $status >= 300 ? 'status ' . $status : (array) ($r['data'] ?? []);
    }

    private static function buyer(int $userid): string
    {
        return 'new-api-user-' . $userid;
    }

    private function pancakePage(Member $me, string $tradeNo, string $product, string $price): Reply
    {
        $ask = fn (string $path, array $body) => $this->pancake($this->set('WaffoPancakeMerchantID'), $this->set('WaffoPancakePrivateKey'), $path, $body, 60);
        $token = $this->filled('WaffoPancakeStoreID') ? $ask('/v1/actions/auth/issue-session-token', ['productId' => $product, 'buyerIdentity' => self::buyer($me->id)]) : '';
        $page = is_array($token) && !empty($token['token']) ? $ask('/v1/actions/checkout/create-session', [
            'productId' => $product, 'currency' => 'USD', 'priceSnapshot' => ['amount' => $price, 'taxCategory' => 'saas']
        ] + ($me->email === '' ? [] : ['buyerEmail' => $me->email]) + ['expiresInSeconds' => 2700, 'orderMerchantExternalId' => $tradeNo]) : '';
        if (!is_array($page) or !self::isLink($page['checkoutUrl'] ?? '') or empty($page['sessionId'])) {
            $this->orders->drop($tradeNo, Orders::PANCAKE);

            return Funds::payError(self::FAILED);
        }

        return Reply::json(200, ['data' => [
            'checkout_url' => $page['checkoutUrl'] . '#token=' . $token['token'], 'expires_at' => (string) ($page['expiresAt'] ?? ''), 'order_id' => $tradeNo,
            'session_id' => $page['sessionId'], 'token' => $token['token'], 'token_expires_at' => (string) ($token['expiresAt'] ?? '')
        ], 'message' => 'success']);
    }

    // Cài đặt Waffo Pancake

    /**
     * Khóa vừa gõ được dùng trước khi lưu. Gói đăng ký luôn dùng khóa đã lưu
     *
     * @return array{0: string, 1: string, 2: string} Mã người bán, khóa và cửa hàng
     */
    private function merchant(bool $forPlan): array
    {
        $req = $this->app->req;
        $given = fn (string $name) => trim($req->method === 'GET' ? $req->query($name) : $req->str($name));
        [$merchant, $key] = $forPlan ? ['', ''] : [$given('merchant_id'), $given('private_key')];
        if ($merchant === '' and $key === '') {
            [$merchant, $key] = [$this->set('WaffoPancakeMerchantID'), $this->set('WaffoPancakePrivateKey')];
        }
        $shop = $forPlan ? $this->set('WaffoPancakeStoreID') : '';
        if ($forPlan and in_array('', [$merchant, $key, $shop], true)) {
            throw new Stop(Funds::payError('Waffo Pancake is not fully configured. Complete the gateway binding in payment settings first.'));
        }
        if ($merchant === '' or $key === '') {
            throw new Stop(Funds::payError('Waffo Pancake credentials are not configured'));
        }

        return [$merchant, $key, $shop];
    }

    private static function items(array $shop): array
    {
        // Hàng chưa mở bán sẽ hỏng ở trang thanh toán
        $all = array_filter($shop['onetimeProducts'] ?? [], fn ($p) => strtolower(trim((string) ($p['status'] ?? ''))) === 'active');

        return array_values(array_map(fn ($p) => ['id' => (string) $p['id'], 'name' => (string) ($p['name'] ?? ''), 'status' => (string) $p['status']], $all));
    }

    /**
     * GET và POST /api/option/waffo-pancake/catalog: các cửa hàng và hàng của họ
     */
    public function shops(): Reply
    {
        [$merchant, $key] = $this->merchant(false);
        $got = $this->pancake($merchant, $key, '/v1/graphql', ['query' => self::SHOPS], -1);
        if (is_string($got)) {
            return Funds::payError('Failed to fetch the catalog');
        }

        return Reply::json(200, ['data' => ['stores' => array_map(fn ($s) => [
            'id' => (string) ($s['id'] ?? ''), 'name' => (string) ($s['name'] ?? ''), 'status' => (string) ($s['status'] ?? ''), 'prodEnabled' => !empty($s['prodEnabled']), 'onetimeProducts' => self::items($s)
        ], $got['stores'] ?? [])], 'message' => 'success']);
    }

    /**
     * GET /api/option/waffo-pancake/subscription-product-options
     */
    public function shopItems(): Reply
    {
        [$merchant, $key, $shop] = $this->merchant(true);
        $got = $this->pancake($merchant, $key, '/v1/graphql', ['query' => self::SHOPS], -1);
        if (is_string($got)) {
            return Funds::payError('Failed to fetch the product list');
        }
        $mine = array_filter($got['stores'] ?? [], fn ($s) => ($s['id'] ?? '') === $shop);

        return Reply::json(200, ['data' => ['products' => $mine ? self::items(end($mine)) : [], 'store_id' => $shop], 'message' => 'success']);
    }

    /**
     * Tạo một món hàng có một giá rồi mở bán
     *
     * @return array{0: string, 1: string} Mã món hàng (rỗng khi hỏng) và lý do
     */
    private function makeItem(string $merchant, string $key, string $shop, string $name, string $price, string $back): array
    {
        $got = $this->pancake($merchant, $key, '/v1/actions/onetime-product/create-product', [
            'storeId' => $shop, 'name' => $name, 'prices' => ['USD' => ['amount' => $price, 'taxCategory' => 'saas']]
        ] + ($back === '' ? [] : ['successUrl' => $back]), 0);
        if (is_string($got)) {
            return ['', $got];
        }
        $id = (string) ($got['product']['id'] ?? '');
        if ($id === '') {
            return ['', 'Waffo Pancake answered without an id'];
        }
        $done = $this->pancake($merchant, $key, '/v1/actions/onetime-product/publish-product', ['id' => $id], 0);

        return is_string($done) ? ['', $done] : [$id, ''];
    }

    /**
     * POST /api/option/waffo-pancake/pair: tạo cửa hàng cùng món hàng dùng cho ví. Giá 1.00 chỉ để bắt đầu, mỗi lần mua có giá riêng
     */
    public function pair(): Reply
    {
        [$merchant, $key] = $this->merchant(false);
        $got = $this->pancake($merchant, $key, '/v1/actions/store/create-store', ['name' => self::NEW_SHOP], 0);
        $shop = is_array($got) ? (string) ($got['store']['id'] ?? '') : '';
        if ($shop === '') {
            return Reply::json(200, ['data' => ['error' => is_string($got) ? $got : 'Waffo Pancake answered without an id'], 'message' => 'error']);
        }
        [$id, $why] = $this->makeItem($merchant, $key, $shop, 'new-api-charge-product', '1.00', trim($this->app->req->str('return_url')));
        if ($id === '') {
            // Cửa hàng có thể đã có mà chưa có hàng: nói rõ để không ai tạo thêm cửa hàng nữa
            return Reply::json(200, ['data' => ['error' => $why, 'orphan_store' => true, 'store_id' => $shop, 'store_name' => self::NEW_SHOP], 'message' => 'error']);
        }

        return Reply::json(200, ['data' => ['product_id' => $id, 'product_name' => 'new-api-charge-product', 'store_id' => $shop, 'store_name' => self::NEW_SHOP], 'message' => 'success']);
    }

    /**
     * POST /api/option/waffo-pancake/subscription-product: tạo món hàng cho một gói đăng ký
     */
    public function newPlanItem(): Reply
    {
        $name = trim($this->app->req->str('name'));
        $price = trim($this->app->req->str('amount'));
        if ($name === '' or $price === '') {
            return Funds::payError($name === '' ? 'Plan name cannot be empty' : 'Plan price cannot be empty');
        }
        [$merchant, $key, $shop] = $this->merchant(true);
        [$id] = $this->makeItem($merchant, $key, $shop, $name, $price, $this->set('WaffoPancakeReturnURL'));

        return $id === '' ? Funds::payError('Failed to create the plan product') : Reply::json(200, ['data' => ['product_id' => $id, 'product_name' => $name, 'store_id' => $shop], 'message' => 'success']);
    }

    /**
     * POST /api/option/waffo-pancake/save: lưu năm cài đặt một lần, khóa để trống là giữ khóa cũ
     */
    public function savePancake(): Reply
    {
        $given = fn (string $name) => trim($this->app->req->str($name));
        if (in_array('', [$given('merchant_id'), $given('store_id'), $given('product_id')], true)) {
            return Funds::payError('Failed to save configuration');
        }
        $this->app->options->save([
            'WaffoPancakeMerchantID' => $given('merchant_id'), 'WaffoPancakeReturnURL' => $given('return_url'),
            'WaffoPancakeStoreID' => $given('store_id'), 'WaffoPancakeProductID' => $given('product_id')
        ] + ($given('private_key') === '' ? [] : ['WaffoPancakePrivateKey' => $given('private_key')]));

        return Reply::json(200, ['data' => ['product_id' => $given('product_id'), 'store_id' => $given('store_id')], 'message' => 'success']);
    }

    // Các dịch vụ gọi về

    private static function plain(int $status, string $text = ''): Reply
    {
        return new Reply($status, $text, 'text/plain; charset=utf-8');
    }

    private function noteTopup(array $o, string $name, string $added): void
    {
        $this->orders->note((int) $o['userid'], Books::TOPUP, $name . ' top-up succeeded, amount added: ' . $added . ', payment amount: ' . number_format((float) $o['money'], 2, '.', ''));
    }

    /**
     * POST /api/creem/webhook
     */
    public function creemNews(): Reply
    {
        $secret = $this->set('CreemWebhookSecret');
        if (!$this->open() or !$this->filled('CreemApiKey') or $secret === '') {
            return self::plain(403);
        }
        $body = $this->app->req->raw();
        if (!hash_equals(hash_hmac('sha256', $body, $secret), $this->app->req->header('creem-signature'))) {
            return self::plain(401);
        }
        $news = json_decode($body, true);
        if (!is_array($news)) {
            return self::plain(400);
        }
        $o = is_array($news['object'] ?? null) ? $news['object'] : [];
        if (($news['eventType'] ?? '') !== 'checkout.completed' or ($o['order']['status'] ?? '') !== 'paid') {
            return self::plain(200);
        }
        $tradeNo = is_string($o['request_id'] ?? null) ? $o['request_id'] : '';
        if ($tradeNo === '') {
            return self::plain(400);
        }
        $plan = $this->orders->settlePlan($tradeNo, '', Orders::CREEM);
        if ($plan !== Orders::UNKNOWN) {
            return self::plain(in_array($plan, ['', Orders::ALREADY], true) ? 200 : 500);
        }
        if (($o['order']['type'] ?? '') !== 'onetime') {
            return self::plain(200);
        }
        $done = $this->orders->settle($tradeNo, '', Orders::CREEM);
        if (is_string($done)) {
            return self::plain(match ($done) {
                Orders::UNKNOWN => 400,
                Orders::FULL => 500,
                default => 200
            });
        }
        $this->noteTopup($done, 'Creem', (string) (int) $done['credit_quota']);

        return self::plain(200);
    }

    /**
     * POST /api/waffo/webhook. Waffo cần câu trả lời cũng được ký
     */
    public function waffoNews(): Reply
    {
        if (!$this->waffoOn()) {
            return self::plain(403);
        }
        $body = $this->app->req->raw();
        if (!Rsa::signed($body, $this->app->req->header('X-SIGNATURE'), $this->waffo('PublicCert'))) {
            return self::plain(400);
        }
        $answer = Reply::json(200, ['message' => $this->waffoHeard($body) ? 'success' : 'failed']);

        return $answer->with('X-SIGNATURE', (string) Rsa::sign($answer->body, $this->waffo('PrivateKey')));
    }

    private function waffoHeard(string $body): bool
    {
        $news = json_decode($body, true);
        if (!is_array($news)) {
            return false;
        }
        if (($news['eventType'] ?? '') !== 'PAYMENT_NOTIFICATION') {
            return true;
        }
        $tradeNo = (string) ($news['result']['merchantOrderId'] ?? '');
        $state = $news['result']['orderStatus'] ?? '';
        if ($state !== 'PAY_SUCCESS') {
            // Đơn còn đang trả thì sau này vẫn có thể thành công, chỉ đơn đã đóng mới bỏ
            $state === 'ORDER_CLOSE' && $this->orders->drop($tradeNo, Orders::WAFFO);

            return true;
        }
        $done = $this->orders->settle($tradeNo, '', Orders::WAFFO);
        is_array($done) && $this->noteTopup($done, 'Waffo', $this->app->core->shownQuota((int) $done['credit_quota']));

        return is_array($done) || $done === Orders::ALREADY;
    }

    /**
     * Phần đầu X-Waffo-Signature (t=…,v1=…) có ký cho $body bằng khóa của môi trường này, chưa lâu
     */
    private function isPancake(string $header, string $body, string $place): bool
    {
        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_map('trim', explode('=', $part, 2) + ['', '']);
            $parts[$name] = $value;
        }
        $at = $parts['t'] ?? '';
        if (!ctype_digit($at) or abs((float) $at - microtime(true) * 1000) > self::PANCAKE_AGE) {
            return false;
        }
        $key = $this->set($place === 'prod' ? 'kept.waffo_live_key' : 'kept.waffo_test_key') ?: self::PANCAKE_KEYS[$place];

        return Rsa::signed($at . '.' . $body, $parts['v1'] ?? '', $key);
    }

    /**
     * POST /api/waffo-pancake/webhook/test hoặc /prod: mỗi môi trường của Pancake có địa chỉ riêng
     */
    public function pancakeNews(string $place): Reply
    {
        if (!$this->open() or !$this->filled('WaffoPancakeMerchantID', 'WaffoPancakePrivateKey')) {
            return self::plain(403, 'webhook disabled');
        }
        if (!isset(self::PANCAKE_KEYS[$place])) {
            return self::plain(404, 'unknown env');
        }
        $body = $this->app->req->raw();
        $news = $this->isPancake($this->app->req->header('X-Waffo-Signature'), $body, $place) ? json_decode($body, true) : null;
        $shop = $this->set('WaffoPancakeStoreID');
        if (!is_array($news) or $shop === '' or ($news['storeId'] ?? '') !== $shop) {
            return self::plain(401, 'invalid signature');
        }
        $ok = self::plain(200, 'OK');
        if (strtolower(trim((string) ($news['mode'] ?? ''))) !== $place or ($news['eventType'] ?? '') !== 'order.completed') {
            return $ok;
        }
        $tradeNo = trim((string) ($news['data']['orderMerchantExternalId'] ?? ''));
        $order = $this->orders->find($tradeNo);
        // Gọi lại cũng không cứu được đơn không có ở đây hoặc của người khác
        if ($order === null or $order['payment_provider'] !== Orders::PANCAKE or trim((string) ($news['data']['merchantProvidedBuyerIdentity'] ?? '')) !== self::buyer((int) $order['userid'])) {
            return $ok;
        }
        if ($order['kind'] === 'plan') {
            return in_array($this->orders->settlePlan($tradeNo, '', Orders::PANCAKE), ['', Orders::ALREADY], true) ? $ok : self::plain(500, 'retry');
        }
        $done = $this->orders->settle($tradeNo, '', Orders::PANCAKE);
        is_array($done) && $this->noteTopup($done, 'Waffo Pancake', $this->app->core->shownQuota((int) $done['credit_quota']));

        return is_array($done) || $done === Orders::ALREADY ? $ok : self::plain(500, 'retry');
    }
}
