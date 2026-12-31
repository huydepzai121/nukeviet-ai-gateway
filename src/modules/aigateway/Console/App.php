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

use NukeViet\Module\aigateway\Shared\Billing;

/**
 * Máy chủ của giao diện console: nhận yêu cầu /console/api/... và trả lời như New API
 */
final class App
{
    /**
     * Một đô la Mỹ bằng bao nhiêu đơn vị quota
     */
    public const QUOTA_PER_UNIT = 500000;

    /**
     * Bản của module, giao diện hiện ở góc trang. Đổi cùng version.php
     */
    public const VERSION = '5.0.08';

    public Members $members;
    public Sessions $sessions;
    public Flows $flows;
    public Site $site;

    /**
     * @param string $table Tiền tố bảng của module, ví dụ nv5_aigateway
     * @param string $users Bảng users
     * @param string $base  Đường dẫn của console, ví dụ /console
     * @param array{userid: int, logtime: int, admin: bool, asked: int, since: int}|null $visitor Người đang đăng nhập NukeViet
     */
    public function __construct(
        public Req $req,
        public Sql $sql,
        public Options $options,
        public Billing $billing,
        public string $table,
        public string $users,
        public string $clid,
        public string $moduleAdmins,
        public string $base,
        public float $usdRate,
        public ?array $visitor
    ) {
        $this->members = new Members($this);
        $this->sessions = new Sessions($this);
        $this->flows = new Flows($sql, $table);
        $this->site = new Site($this);
    }

    /**
     * Đổi số tiền trong ví sang đơn vị quota
     */
    public function toQuota(float $amount): int
    {
        return (int) round($amount / ($this->billing->currency() === 'USD' ? 1 : $this->usdRate) * self::QUOTA_PER_UNIT);
    }

    /**
     * Số quota viết theo loại tiền mà site hiển thị
     */
    public function shownQuota(int $quota): string
    {
        [$sign, $rate] = match ($this->options->get('general_setting.quota_display_type')) {
            'TOKENS' => ['', 0.0],
            'CNY' => ['¥', $this->options->float('USDExchangeRate')],
            'CUSTOM' => [trim($this->options->get('general_setting.custom_currency_symbol')) ?: '¤', $this->options->float('general_setting.custom_currency_exchange_rate')],
            default => ['＄', 1.0]
        };

        return $rate == 0.0 ? $quota . ' quota points' : $sign . number_format($quota / self::QUOTA_PER_UNIT * $rate, 6, '.', '');
    }

    /**
     * Quản trị viên bỏ không quá số giây này thì phải xác nhận lại mật khẩu
     */
    public function adminIdleSeconds(): int
    {
        global $global_config;

        // Mã truy cập sống 15 phút nên phiên chỉ được ghi nhận hoạt động mỗi 15 phút một lần
        return max((int) $global_config['admin_check_pass_time'], 60) + Sessions::ACCESS_SECONDS;
    }

    public function run(): Reply
    {
        try {
            return $this->route();
        } catch (Stop $e) {
            return $e->reply;
        }
    }

    private function route(): Reply
    {
        $path = rtrim($this->req->path, '/');
        $route = $this->req->method . ' ' . $path;
        if ($this->req->method !== 'GET' and !$this->sameOrigin()) {
            return Reply::forbidden();
        }

        $auth = new Auth($this);
        $open = match ($route) {
            'GET /api/status' => fn () => Reply::data($this->site->status()),
            'GET /api/setup' => fn () => Reply::data(['status' => true, 'root_init' => true, 'database_type' => 'mysql']),
            'POST /api/setup' => fn () => Reply::refuse('System has already been initialized'),
            'GET /api/notice' => fn () => Reply::data($this->options->get('Notice')),
            'GET /api/about' => fn () => Reply::data($this->options->get('About')),
            'GET /api/user-agreement' => fn () => Reply::data($this->options->get('legal.user_agreement')),
            'GET /api/privacy-policy' => fn () => Reply::data($this->options->get('legal.privacy_policy')),
            'GET /api/home_page_content' => fn () => Reply::data($this->options->get('HomePageContent')),
            'POST /api/user/login' => fn () => $auth->login(),
            'POST /api/user/login/2fa' => fn () => $auth->loginCode(),
            'POST /api/user/register' => fn () => (new Register($this))->register(),
            'GET /api/verification' => fn () => (new Register($this))->sendCode(),
            'GET /api/reset_password' => fn () => (new Register($this))->sendReset(),
            'POST /api/user/reset' => fn () => (new Register($this))->reset(),
            'POST /api/user/auth/refresh' => fn () => $auth->refresh(),
            'POST /api/user/auth/logout' => fn () => $auth->logout(),
            default => null
        };
        if ($open !== null) {
            return $open();
        }

        $me = $this->sessions->member();
        if ($me === null) {
            return Reply::unauthorized();
        }

        $account = new Account($this, $me);
        $twoStep = new TwoStep($this);
        $funds = new Funds($this);
        $own = match ($route) {
            'GET /api/user/self' => fn () => Reply::data($me->profile()),
            'PUT /api/user/self' => fn () => $account->update(),
            'PUT /api/user/setting' => fn () => $account->saveWishes(),
            'GET /api/user/aff' => fn () => Reply::data($this->members->affCode($me)),
            'GET /api/user/topup/info' => fn () => $funds->info(),
            'GET /api/user/topup/self' => fn () => $funds->orders($me),
            'GET /api/user/topup' => fn () => $me->isAdmin() ? $funds->orders(null) : Reply::forbidden(),
            'POST /api/user/topup/complete' => fn () => $me->isAdmin() ? $funds->complete($me) : Reply::forbidden(),
            'POST /api/user/amount' => fn () => $funds->quote($me),
            'POST /api/user/pay' => fn () => $funds->pay($me),
            'POST /api/user/aff_transfer' => fn () => $funds->takeRewards($me),
            'POST /api/option/payment_compliance' => fn () => $funds->agree($me),
            'GET /api/user/sessions' => fn () => Reply::data($this->sessions->list($me)),
            'POST /api/user/sessions/revoke-others' => fn () => Reply::data(['revoked' => $this->sessions->endOthers($me->id, $this->sessions->sid())]),
            'GET /api/user/oauth/bindings' => fn () => Reply::data([]),
            'GET /api/user/passkey' => fn () => Reply::data(['enabled' => false]),
            'GET /api/user/2fa/status' => fn () => Reply::data($twoStep->status($me)),
            'POST /api/user/2fa/setup' => fn () => $twoStep->setup($me),
            'POST /api/user/2fa/enable' => fn () => $twoStep->enable($me),
            'POST /api/user/2fa/disable' => fn () => $twoStep->disable($me),
            'POST /api/user/2fa/backup_codes' => fn () => $twoStep->renewCodes($me),
            'GET /api/verify/methods' => fn () => (new Proofs($this))->methods($me),
            'POST /api/verify' => fn () => (new Proofs($this))->verify($me),
            'GET /api/uptime/status' => fn () => Reply::data([]),
            'GET /api/data/self' => fn () => Reply::data([]),
            'GET /api/data/perf-metrics/summary' => fn () => $me->isAdmin() ? (new Health($this))->summary() : Reply::forbidden(),
            default => null
        };
        if ($own !== null) {
            return $own();
        }

        if (preg_match('#^(DELETE /api/user/sessions/([A-Za-z0-9]+)|POST /api/user/sessions/([A-Za-z0-9]+)/revoke)$#', $route, $m)) {
            return $this->sessions->end($me, $m[3] ?? $m[2]) ? Reply::ok() : Reply::refuse('Session not found');
        }

        return Reply::missing($route);
    }

    /**
     * Trang khác không được gửi yêu cầu thay đổi thay người dùng. Trình duyệt luôn gửi Origin kèm yêu cầu khác GET
     */
    private function sameOrigin(): bool
    {
        $origin = $this->req->header('Origin');

        // Chỉ so tên miền: đứng sau proxy thì giao thức và cổng mà PHP thấy có thể khác trình duyệt
        return $origin === '' or strcasecmp((string) parse_url($origin, PHP_URL_HOST), (string) parse_url(NV_MY_DOMAIN, PHP_URL_HOST)) === 0;
    }
}
