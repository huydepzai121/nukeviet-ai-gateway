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
use NukeViet\Module\aigateway\Shared\Billing;
use NukeViet\Module\aigateway\Tasks\Chase;
use NukeViet\Module\aigateway\Tasks\Drawings;
use NukeViet\Module\aigateway\Tasks\Results;
use NukeViet\Module\aigateway\Tasks\Shelf;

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
    public const VERSION = '5.0.14';

    public Members $members;
    public Options $options;
    public Sql $sql;
    public Billing $billing;
    public string $table;
    public string $users;
    public Sessions $sessions;
    public Flows $flows;
    public Site $site;
    /** Có việc nền vừa được xếp, cần chạy ngay sau khi trả lời */
    public bool $afterReply = false;

    /**
     * @param string $base  Đường dẫn của console, ví dụ /console
     * @param array{userid: int, logtime: int, admin: bool, asked: int, since: int}|null $visitor Người đang đăng nhập NukeViet
     */
    public function __construct(
        public Req $req,
        public Core $core,
        public string $clid,
        public string $base,
        public float $usdRate,
        public ?array $visitor
    ) {
        foreach (['sql', 'options', 'billing', 'table', 'users', 'members'] as $name) {
            $this->{$name} = $core->{$name};
        }
        $this->sessions = new Sessions($this);
        $this->flows = new Flows($this->sql, $this->table);
        $this->site = new Site($this);
    }

    /**
     * Bản chỉ dùng để chạy việc nền, không có người đang xem
     *
     * @param \NukeViet\Core\Request $request
     */
    public static function background(Core $core, $request): self
    {
        return new self(new Req($request, 'GET', '/'), $core, '', '', $core->options->float('USDExchangeRate'), null);
    }

    /**
     * Đổi số tiền trong ví sang đơn vị quota
     */
    public function toQuota(float $amount): int
    {
        return (int) round($amount / ($this->billing->currency() === 'USD' ? 1 : $this->usdRate) * self::QUOTA_PER_UNIT);
    }

    /**
     * Địa chỉ đầy đủ của một trang console
     */
    public function pageUrl(string $path): string
    {
        return NV_MY_DOMAIN . $this->base . $path;
    }

    /**
     * Địa chỉ mà dịch vụ ngoài gọi về, theo ô "Callback address" khi quản trị có điền
     */
    public function callbackUrl(string $path): string
    {
        $own = rtrim(trim($this->options->get('CustomCallbackAddress')), '/');

        return $own === '' ? $this->pageUrl($path) : $own . (str_ends_with($own, $this->base) ? '' : $this->base) . $path;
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
        $audit = new Audit($this);
        $noted = $audit->look();
        try {
            $reply = $this->route();
        } catch (Stop $e) {
            $reply = $e->reply;
        }
        $noted && $audit->end($reply);
        $this->sessions->token() === null || $audit->byToken($reply);

        return $reply;
    }

    /**
     * Người gọi từ sân chơi, trang này dùng phiên đăng nhập thay cho khóa API
     */
    public function player(): Member|Reply
    {
        if (!$this->sameOrigin() or $this->req->accessToken() !== '') {
            return Reply::forbidden();
        }

        return $this->sessions->member() ?? Reply::json(401, ['error' => ['message' => 'Unauthorized, invalid access token', 'type' => 'new_api_error', 'param' => '', 'code' => null]]);
    }

    private function route(): Reply
    {
        $path = rtrim($this->req->path, '/');
        $route = $this->req->method . ' ' . $path;
        $told = $this->heard($route);
        if ($told !== null) {
            return $told;
        }
        // Trang được dùng passkey do cài đặt passkey quyết định, xét ngay trong bước này
        if ($this->req->method !== 'GET' and $route !== 'POST /api/user/passkey/login/begin' and !$this->sameOrigin()) {
            return Reply::forbidden();
        }

        if ($this->req->accessToken() !== '') {
            if ($this->sessions->member() === null) {
                return Reply::unauthorized();
            }
            $refused = (new AccessTokens($this))->gate($this->sessions->token(), $this->req->method, $path);
            if ($refused !== null) {
                return $refused;
            }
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
            'POST /api/user/login/passkey/begin' => fn () => (new Passkeys($this))->step(),
            'POST /api/user/login/passkey/finish' => fn () => (new Passkeys($this))->stepEnd(),
            'POST /api/user/passkey/login/begin' => fn () => (new Passkeys($this))->enter(),
            'POST /api/user/passkey/login/finish' => fn () => (new Passkeys($this))->enterEnd(),
            'POST /api/oauth/state' => fn () => (new Oauth($this))->start($this->sessions->member()),
            'GET /api/oauth/telegram/login', 'POST /api/oauth/telegram/bind/start' => fn () => Oauth::retired(),
            'POST /api/user/register' => fn () => (new Register($this))->register(),
            'GET /api/verification' => fn () => (new Register($this))->sendCode(),
            'GET /api/reset_password' => fn () => (new Register($this))->sendReset(),
            'POST /api/user/reset' => fn () => (new Register($this))->reset(),
            'POST /api/user/auth/refresh' => fn () => $auth->refresh(),
            'POST /api/user/auth/logout' => fn () => $auth->logout(),
            'GET /api/pricing' => fn () => (new Square($this))->prices($this->viewer('nav.pricing')),
            'GET /api/rankings' => function () {
                $this->viewer('nav.rankings');

                return (new Rankings($this))->show();
            },
            'GET /api/perf-metrics/summary' => fn () => (new Health($this, $this->viewer('nav.pricing')))->summary(),
            'GET /api/perf-metrics' => fn () => (new Health($this, $this->viewer('nav.pricing')))->of(),
            default => null
        };
        if ($open !== null) {
            return $open();
        }
        if (preg_match('#^GET /api/oauth/([a-z0-9-]{1,64})$#', $route, $m)) {
            return (new Oauth($this))->finish($m[1]);
        }

        $me = $this->sessions->member();
        if ($me === null) {
            return Reply::unauthorized();
        }

        $account = new Account($this, $me);
        $twoStep = new TwoStep($this);
        $passkeys = new Passkeys($this);
        $funds = new Funds($this);
        [$plans, $stripe, $gates] = [new Plans($this), new Stripe($this), new Gates($this)];
        $keys = new ApiKeys($this, $me);
        $mine = new Logbook($this, $me);
        $own = match ($route) {
            'GET /api/user/self' => fn () => Reply::data($me->profile()),
            'PUT /api/user/self' => fn () => $account->update(),
            'DELETE /api/user/self', 'POST /api/user/self/delete' => fn () => (new People($this, $me))->leave(),
            'PUT /api/user/setting' => fn () => $account->saveWishes(),
            'GET /api/user/aff' => fn () => Reply::data($this->members->affCode($me)),
            'GET /api/user/topup/info' => fn () => $funds->info(),
            'GET /api/user/topup/self' => fn () => $funds->orders($me),
            'GET /api/user/topup' => fn () => $me->isAdmin() ? $funds->orders(null) : Reply::forbidden(),
            'POST /api/user/topup/complete' => fn () => $me->isAdmin() ? $funds->complete($me) : Reply::forbidden(),
            'POST /api/user/topup' => fn () => (new Codes($this))->redeem($me),
            'GET /api/user/checkin' => fn () => (new Checkin($this, $me))->status(),
            'POST /api/user/checkin' => fn () => (new Checkin($this, $me))->go(),
            'POST /api/user/stripe/amount' => fn () => $stripe->quote($me),
            'POST /api/user/stripe/pay' => fn () => $stripe->pay($me),
            'POST /api/user/creem/pay' => fn () => $gates->payCreem($me),
            'POST /api/user/waffo/amount' => fn () => $gates->quote($me, false),
            'POST /api/user/waffo/pay' => fn () => $gates->payWaffo($me),
            'POST /api/user/waffo-pancake/amount' => fn () => $gates->quote($me, true),
            'POST /api/user/waffo-pancake/pay' => fn () => $gates->payPancake($me),
            'GET /api/subscription/plans' => fn () => $plans->list(false),
            'GET /api/subscription/self' => fn () => $plans->own($me),
            'PUT /api/subscription/self/preference' => fn () => $plans->prefer($me),
            'POST /api/subscription/balance/pay' => fn () => $plans->buy($me),
            'POST /api/subscription/epay/pay' => fn () => $plans->buyOnline($me),
            'POST /api/subscription/stripe/pay' => fn () => $stripe->payPlan($me),
            'POST /api/subscription/creem/pay' => fn () => $gates->payPlan($me, true),
            'POST /api/subscription/waffo-pancake/pay' => fn () => $gates->payPlan($me, false),
            'POST /api/user/amount' => fn () => $funds->quote($me),
            'POST /api/user/pay' => fn () => $funds->pay($me),
            'POST /api/user/aff_transfer' => fn () => $funds->takeRewards($me),
            'POST /api/option/payment_compliance' => fn () => $funds->agree($me),
            'GET /api/user/sessions' => fn () => Reply::data($this->sessions->list($me)),
            'POST /api/user/sessions/revoke-others' => fn () => Reply::data(['revoked' => $this->sessions->endOthers($me->id, $this->sessions->sid())]),
            'GET /api/user/access-tokens' => fn () => (new AccessTokens($this))->list($me),
            'GET /api/user/access-tokens/catalog' => fn () => (new AccessTokens($this))->catalog($me),
            'GET /api/user/access-tokens/scopes' => fn () => (new AccessTokens($this))->dictionary(),
            'POST /api/user/access-tokens' => fn () => (new AccessTokens($this))->add($me),
            'GET /api/user/oauth/bindings' => fn () => (new Bindings($this))->own($me),
            'POST /api/oauth/wechat/bind' => fn () => (new Oauth($this))->bindWechat($me),
            'POST /api/oauth/email/bind/start' => fn () => (new EmailChange($this, $me))->start(),
            'POST /api/oauth/email/bind/resend' => fn () => (new EmailChange($this, $me))->resend(),
            'POST /api/oauth/email/bind' => fn () => (new EmailChange($this, $me))->finish(),
            'GET /api/user/passkey' => fn () => $passkeys->show($me),
            'POST /api/user/passkey/register/begin' => fn () => $passkeys->register($me),
            'POST /api/user/passkey/register/finish' => fn () => $passkeys->registerEnd($me),
            'POST /api/user/passkey/verify/begin' => fn () => $passkeys->prove($me),
            'POST /api/user/passkey/verify/finish' => fn () => $passkeys->proveEnd($me),
            'DELETE /api/user/passkey', 'POST /api/user/passkey/remove' => fn () => $passkeys->delete($me),
            'PUT /api/option/passkey/domains' => fn () => $me->isRoot() ? $passkeys->saveDomains() : Reply::forbidden(),
            'GET /api/user/2fa/status' => fn () => Reply::data($twoStep->status($me)),
            'POST /api/user/2fa/setup' => fn () => $twoStep->setup($me),
            'POST /api/user/2fa/enable' => fn () => $twoStep->enable($me),
            'POST /api/user/2fa/disable' => fn () => $twoStep->disable($me),
            'POST /api/user/2fa/backup_codes' => fn () => $twoStep->renewCodes($me),
            'GET /api/verify/methods' => fn () => (new Proofs($this))->methods($me),
            'POST /api/verify' => fn () => (new Proofs($this))->verify($me),
            'GET /api/uptime/status' => fn () => Reply::data($this->options->on('console_setting.uptime_kuma_enabled') ? $this->options->json('kept.uptime') : []),
            'GET /api/mj/self' => fn () => (new Drawings($this->core, null))->list($this->req, $me, false),
            'GET /api/mj' => fn () => $me->isAdmin() ? (new Drawings($this->core, null))->list($this->req, $me, true) : Reply::forbidden(),
            'GET /api/task/self' => fn () => (new Shelf($this->core))->list($this->req, $me, false),
            'GET /api/task' => fn () => $me->isAdmin() ? (new Shelf($this->core))->list($this->req, $me, true) : Reply::forbidden(),
            'GET /api/task_plugin_options' => fn () => $me->isAdmin() ? (new PluginDesk($this))->choices() : Reply::forbidden(),
            'GET /api/user/self/groups', 'GET /api/user/groups' => fn () => Reply::data($this->core->groups->shown($me->group)),
            'GET /api/user/models' => fn () => $this->modelsOf($me, $this->req->query('group')),
            'GET /api/token', 'GET /api/token/search' => fn () => $keys->list(),
            'GET /api/token/auto-groups' => fn () => $keys->autoGroups(),
            'POST /api/token' => fn () => $keys->add(),
            'PUT /api/token' => fn () => $keys->update(),
            'GET /api/log/self' => fn () => $mine->list(),
            'GET /api/log/self/stat' => fn () => $mine->stat(),
            'GET /api/log/self/export' => fn () => $mine->export(),
            'GET /api/data/self' => fn () => $mine->hourly(),
            'GET /api/audit/self' => fn () => (new Audit($this))->list($me, true),
            'GET /api/audit' => fn () => $me->isAdmin() ? (new Audit($this))->list($me, false) : Reply::forbidden(),
            'GET /api/option' => fn () => $me->isRoot() ? (new Desk($this))->list() : Reply::forbidden(),
            'PUT /api/option' => fn () => $me->isRoot() ? (new Desk($this))->save(false) : Reply::forbidden(),
            'PUT /api/option/batch' => fn () => $me->isRoot() ? (new Desk($this))->save(true) : Reply::forbidden(),
            default => null
        };
        if ($own !== null) {
            return $own();
        }

        if (preg_match('#^(DELETE /api/user/sessions/([A-Za-z0-9]+)|POST /api/user/sessions/([A-Za-z0-9]+)/revoke)$#', $route, $m)) {
            return $this->sessions->end($me, $m[3] ?? $m[2]) ? Reply::ok() : Reply::refuse('Session not found');
        }

        if (preg_match('#^(PATCH|DELETE|POST) /api/user/access-tokens/(\d{1,9})(/update|/delete)?$#', $route, $m) and ($m[1] === 'POST') === isset($m[3])) {
            return $m[1] === 'PATCH' || ($m[3] ?? '') === '/update' ? (new AccessTokens($this))->update($me, (int) $m[2]) : (new AccessTokens($this))->delete($me, (int) $m[2]);
        }
        if (preg_match('#^(?:DELETE /api/user/oauth/bindings/(\d{1,9})|POST /api/user/oauth/bindings/(\d{1,9})/unbind)$#', $route, $m)) {
            return (new Bindings($this))->drops($me, (int) ($m[2] ?? $m[1]));
        }
        if ($path === '/api/custom-oauth-provider' or str_starts_with($path, '/api/custom-oauth-provider/')) {
            return $me->isRoot() ? (new Realms($this))->serve($route) : Reply::forbidden();
        }
        if (str_starts_with($path, '/api/oauth/telegram/')) {
            return Oauth::retired();
        }
        if (preg_match('#^(GET|DELETE) /api/token/(\d{1,9})$#', $route, $m)) {
            return $m[1] === 'GET' ? $keys->show((int) $m[2]) : $keys->delete((int) $m[2]);
        }
        if (preg_match('#^POST /api/token/(\d{1,9})/key$#', $route, $m)) {
            return $keys->reveal((int) $m[1]);
        }
        if (preg_match('#^GET /api/task/([\w-]{1,64})/artifacts$#', $route, $m)) {
            return Results::forConsole($this->core)->list($me, $m[1], true);
        }
        if ($path === '/api/plugin/task' or str_starts_with($path, '/api/plugin/task/')) {
            return $me->isRoot() ? (new PluginDesk($this))->route($route) : Reply::forbidden();
        }
        if ($path === '/api/deployments' or str_starts_with($path, '/api/deployments/')) {
            return $me->isAdmin() ? (new Rigs($this))->route($this->req->method, substr($path, 16)) : Reply::forbidden();
        }
        if (str_starts_with($path, '/api/request_plugin/')) {
            return (new SieveDesk($this))->route($route, $me);
        }
        if (str_starts_with($path, '/api/system-task/') or str_starts_with($path, '/api/system-info/')) {
            return $me->isRoot() ? $this->systemRoute($route) : Reply::forbidden();
        }
        if (preg_match('#^/api/(channel|log|group|user|redemption|data|option|models|vendors|ratio_sync|subscription/admin)(/|$)#', $path)) {
            return $me->isAdmin() ? $this->adminRoute($route, $me) : Reply::forbidden();
        }

        return Reply::missing($route);
    }

    /**
     * Lời gọi về của các cổng thanh toán. Cổng nào cũng có chữ ký riêng nên không xét trang gửi
     */
    private function heard(string $route): ?Reply
    {
        [$get, $post] = [fn () => $this->req->rawQuery(), fn () => $this->req->raw()];
        $do = match ($route) {
            'GET /api/user/epay/notify' => fn () => (new Funds($this))->epayNews($get()),
            'POST /api/user/epay/notify' => fn () => (new Funds($this))->epayNews($post()),
            'GET /api/subscription/epay/notify' => fn () => (new Plans($this))->epayNews($get()),
            'POST /api/subscription/epay/notify' => fn () => (new Plans($this))->epayNews($post()),
            'GET /api/subscription/epay/return' => fn () => (new Plans($this))->epayReturn($get()),
            'POST /api/subscription/epay/return' => fn () => (new Plans($this))->epayReturn($post()),
            'POST /api/stripe/webhook' => fn () => (new Stripe($this))->news(),
            'POST /api/creem/webhook' => fn () => (new Gates($this))->creemNews(),
            'POST /api/waffo/webhook' => fn () => (new Gates($this))->waffoNews(),
            default => null
        };
        if ($do === null and preg_match('#^POST /api/waffo-pancake/webhook/(\w{1,20})$#', $route, $m)) {
            $do = fn () => (new Gates($this))->pancakeNews($m[1]);
        }

        return $do === null ? null : $do();
    }

    /**
     * Các trang chỉ quản trị tối cao được xem
     */
    private function systemRoute(string $route): Reply
    {
        $chores = new Chores($this);
        $nodes = new Nodes($this);
        $do = match ($route) {
            'POST /api/system-task/log-cleanup' => fn () => $chores->cleanLogs(),
            'GET /api/system-task/list' => fn () => $chores->list(),
            'DELETE /api/system-task/history', 'POST /api/system-task/history/clear' => fn () => $chores->forget(),
            'GET /api/system-task/current' => fn () => $chores->current(),
            'GET /api/system-info/instances' => fn () => $nodes->list(),
            'GET /api/system-info/sync' => fn () => $nodes->sync(),
            'DELETE /api/system-info/stale-instances', 'POST /api/system-info/stale-instances/clear' => fn () => $nodes->forgetStale(),
            default => null
        };
        if ($do !== null) {
            return $do();
        }
        if (preg_match('#^(?:DELETE /api/system-info/instances/([^/]+)|POST /api/system-info/instances/([^/]+)/delete)$#', $route, $m)) {
            return $nodes->forget($m[2] ?? $m[1]);
        }

        return preg_match('#^GET /api/system-task/([\w-]{1,50})$#', $route, $m) ? $chores->show($m[1]) : Reply::missing($route);
    }

    private function adminRoute(string $route, Member $me): Reply
    {
        $desk = new ChannelDesk($this);
        $chores = new Chores($this);
        $models = new Catalogue($this);
        $logs = new Logbook($this, null);
        $people = new People($this, $me);
        $codes = new Codes($this);
        $plans = new Plans($this);
        $gates = new Gates($this);
        $root = fn (callable $do) => fn () => $me->isRoot() ? $do() : Reply::forbidden();
        $do = match ($route) {
            'GET /api/group' => fn () => Reply::data(array_map('strval', array_keys($this->core->groups->all()))),
            'GET /api/channel', 'GET /api/channel/search' => fn () => $desk->list(),
            'POST /api/channel' => fn () => $desk->add(),
            'PUT /api/channel' => fn () => $desk->update(),
            'GET /api/channel/test' => fn () => $chores->testAll(),
            'GET /api/channel/update_balance' => fn () => $chores->weighAll(),
            'DELETE /api/channel/disabled', 'POST /api/channel/disabled/clear' => fn () => $desk->deleteDisabled(),
            'POST /api/channel/batch' => fn () => $desk->many('delete'),
            'POST /api/channel/status/batch' => fn () => $desk->many('status'),
            'POST /api/channel/batch/tag' => fn () => $desk->many('tag'),
            'POST /api/channel/tag/enabled' => fn () => $desk->switchTag(true),
            'POST /api/channel/tag/disabled' => fn () => $desk->switchTag(false),
            'PUT /api/channel/tag' => fn () => $desk->editTag(),
            'GET /api/channel/tag/models' => fn () => $desk->tagModels(),
            'GET /api/channel/models' => fn () => $desk->knownModels(),
            'GET /api/channel/models_enabled' => fn () => $desk->knownModels(true),
            'POST /api/channel/fetch_models' => fn () => $desk->fetchModels(0),
            'POST /api/channel/upstream_updates/detect' => fn () => $desk->detect(),
            'POST /api/channel/upstream_updates/detect_all' => fn () => $chores->detectAll(),
            'POST /api/channel/upstream_updates/apply' => fn () => $desk->applyUpdates(),
            'POST /api/channel/upstream_updates/apply_all' => fn () => $desk->applyAllUpdates(),
            'POST /api/channel/fix' => fn () => $desk->check(),
            'GET /api/user', 'GET /api/user/search' => fn () => $people->list(),
            'POST /api/user' => fn () => $people->add(),
            'PUT /api/user' => fn () => $people->update(),
            'POST /api/user/manage' => fn () => $people->manage(),
            'GET /api/log' => fn () => $logs->list(),
            'DELETE /api/log' => $root(fn () => $logs->clean()),
            'GET /api/log/stat' => fn () => $logs->stat(),
            'GET /api/log/export' => fn () => $logs->export(),
            'GET /api/data' => fn () => $logs->hourly(),
            'GET /api/data/users' => fn () => $logs->hourly(true),
            'GET /api/data/perf-metrics/summary' => fn () => (new Health($this, $me))->summary(),
            'GET /api/models', 'GET /api/models/search' => fn () => $models->list(),
            'POST /api/models' => fn () => $models->add(),
            'PUT /api/models' => fn () => $models->update(),
            'POST /api/models/price' => $root(fn () => $models->savePrice()),
            'GET /api/models/missing' => fn () => Reply::data($models->missing()),
            'GET /api/models/sync_upstream/preview' => fn () => (new Study($this, $models))->preview(),
            'POST /api/models/sync_upstream' => fn () => (new Study($this, $models))->apply(),
            'GET /api/vendors', 'GET /api/vendors/search' => fn () => $models->listVendors(),
            'POST /api/vendors' => fn () => $models->saveVendor(true),
            'PUT /api/vendors' => fn () => $models->saveVendor(false),
            'GET /api/redemption', 'GET /api/redemption/search' => fn () => $codes->list(),
            'POST /api/redemption' => fn () => $codes->add($me),
            'PUT /api/redemption' => fn () => $codes->update(),
            'DELETE /api/redemption/invalid', 'POST /api/redemption/invalid/clear' => fn () => $codes->deleteDead(),
            'POST /api/redemption/batch' => fn () => $codes->deleteMany(),
            'GET /api/subscription/admin/plans' => fn () => $plans->list(true),
            'POST /api/subscription/admin/plans' => fn () => $plans->save(0),
            'POST /api/subscription/admin/bind' => fn () => $plans->grant(0),
            'GET /api/option/waffo-pancake/catalog', 'POST /api/option/waffo-pancake/catalog' => $root(fn () => $gates->shops()),
            'POST /api/option/waffo-pancake/pair' => $root(fn () => $gates->pair()),
            'POST /api/option/waffo-pancake/save' => $root(fn () => $gates->savePancake()),
            'POST /api/option/waffo-pancake/subscription-product' => $root(fn () => $gates->newPlanItem()),
            'GET /api/option/waffo-pancake/subscription-product-options' => $root(fn () => $gates->shopItems()),
            'GET /api/ratio_sync/channels' => $root(fn () => (new Quotes($this))->sources()),
            'POST /api/ratio_sync/fetch' => $root(fn () => (new Quotes($this))->fetch()),
            'POST /api/option/model_pricing' => $root(fn () => (new Quotes($this))->save()),
            default => null
        };
        if ($do !== null) {
            return $do();
        }
        if (preg_match('#^GET /api/channel/update_balance/task/([\w-]{1,50})$#', $route, $m)) {
            return $chores->weighing($m[1]);
        }
        if (preg_match('#^(?:DELETE /api/user/(\d{1,9})/oauth/bindings/(\d{1,9})|POST /api/user/(\d{1,9})/oauth/bindings/(\d{1,9})/unbind)$#', $route, $m)) {
            return (new Bindings($this))->dropsFor($people, (int) ($m[3] ?? $m[1]), (int) ($m[4] ?? $m[2]));
        }
        if (preg_match('#^(?:DELETE /api/user/(\d{1,9})/bindings/([^/]+)|POST /api/user/(\d{1,9})/bindings/([^/]+)/clear)$#', $route, $m)) {
            return (new Bindings($this))->clear($people, (int) ($m[3] ?? $m[1]), $m[4] ?? $m[2]);
        }
        // Mã số trong đường dẫn thay bằng :id để so một lần
        $id = preg_match('#/(\d{1,9})(/|$)#', $route, $m) ? (int) $m[1] : 0;
        $do = match (preg_replace('#/\d{1,9}(?=/|$)#', '/:id', $route, 1)) {
            'GET /api/channel/:id' => fn () => $desk->show($id),
            'DELETE /api/channel/:id' => fn () => $desk->delete($id),
            'POST /api/channel/:id/status' => fn () => $desk->setStatus($id),
            'POST /api/channel/copy/:id' => fn () => $desk->copy($id),
            'GET /api/channel/default_models/:id' => fn () => Reply::data(ModelLists::of($id)),
            'GET /api/channel/test/:id' => fn () => $desk->test($id),
            'GET /api/channel/fetch_models/:id' => fn () => $desk->fetchModels($id),
            'GET /api/channel/update_balance/:id' => fn () => $desk->balance($id),
            'GET /api/channel/:id/vllm/status' => fn () => (new Upstream($this))->engine($id, false),
            'GET /api/channel/:id/sglang/status' => fn () => (new Upstream($this))->engine($id, true),
            'GET /api/user/:id' => fn () => $people->show($id),
            'GET /api/user/:id/oauth/bindings' => fn () => (new Bindings($this))->of($people, $id),
            'DELETE /api/user/:id', 'POST /api/user/:id/delete' => fn () => $people->delete($id),
            'DELETE /api/user/:id/2fa', 'POST /api/user/:id/2fa/disable' => fn () => $people->dropTwoStep($id),
            'DELETE /api/user/:id/reset_passkey', 'POST /api/user/:id/reset_passkey' => fn () => $people->dropPasskeys($id),
            'GET /api/redemption/:id' => fn () => $codes->show($id),
            'DELETE /api/redemption/:id', 'POST /api/redemption/:id/delete' => fn () => $codes->delete($id),
            'PUT /api/subscription/admin/plans/:id' => fn () => $plans->save($id),
            'PATCH /api/subscription/admin/plans/:id', 'POST /api/subscription/admin/plans/:id/status' => fn () => $plans->switch($id),
            'POST /api/subscription/admin/plans/:id/subscriptions/reset' => fn () => $plans->refill($me, 0, $id),
            'GET /api/subscription/admin/users/:id/subscriptions' => fn () => $plans->of($id),
            'POST /api/subscription/admin/users/:id/subscriptions' => fn () => $plans->grant($id),
            'POST /api/subscription/admin/users/:id/subscriptions/reset' => fn () => $plans->refill($me, $id, 0),
            'POST /api/subscription/admin/user_subscriptions/:id/invalidate' => fn () => $plans->finish($id, false),
            'DELETE /api/subscription/admin/user_subscriptions/:id', 'POST /api/subscription/admin/user_subscriptions/:id/delete' => fn () => $plans->finish($id, true),
            'DELETE /api/models/:id', 'POST /api/models/:id/delete' => fn () => $models->delete($me, $id),
            'DELETE /api/vendors/:id', 'POST /api/vendors/:id/delete' => fn () => $models->deleteVendor($id),
            default => null
        };

        return $do === null ? Reply::missing($route) : $do();
    }

    /**
     * Người đang xem một trang của menu đầu trang, null là khách. Trang có thể bị tắt hoặc cần đăng nhập
     */
    private function viewer(string $page): ?Member
    {
        $me = $this->sessions->member();
        if (!$this->options->on($page) or ($me === null and $this->options->on($page . '.login'))) {
            throw new Stop(Reply::forbidden());
        }

        return $me;
    }

    /**
     * Các model mà người này gọi được bằng một nhóm
     */
    private function modelsOf(Member $me, string $group): Reply
    {
        if (!$this->core->groups->may($me->group, $group)) {
            return Reply::refuse("You can't use the group " . $group);
        }
        $all = [];
        foreach ($group === 'auto' ? $this->core->groups->auto($me->group) : [$group === '' ? $me->group : $group] as $g) {
            $all = [...$all, ...$this->core->channels->modelsFor($g)];
        }

        return Reply::data(array_values(array_unique($all)));
    }

    /**
     * Phần làm sau khi đã trả lời: việc nền đang chờ hoặc tới lịch
     */
    public function tick(): void
    {
        $chores = new Chores($this);
        $chase = new Chase($this->core);
        [$work, $ask] = [$chores->due(), $chase->due()];
        if (!$work and !$ask and !$this->core->notices->waiting) {
            return;
        }
        Reply::letGo();
        $ask && $chase->run();
        if ($work) {
            (new Nodes($this))->report();
            $chores->run();
        }
        $this->core->notices->deliver();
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
