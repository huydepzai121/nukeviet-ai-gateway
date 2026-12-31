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
use NukeViet\Module\aigateway\Gateway\ApiError;
use NukeViet\Module\aigateway\Gateway\CapacityAdapter;
use NukeViet\Module\aigateway\Gateway\Limiter;
use NukeViet\Module\aigateway\Gateway\Output;
use NukeViet\Module\aigateway\Gateway\Thinking;
use NukeViet\Module\aigateway\Shared\Combos;
use NukeViet\Module\aigateway\Sieves\Sieves;
use NukeViet\Module\aigateway\Sieves\Sift;
use NukeViet\Module\aigateway\Sieves\Stopped;

/**
 * Cổng gọi API theo cách của New API: xét khóa, chọn kênh, chuyển yêu cầu đi và tính tiền theo mức dùng mà kênh báo
 */
final class Relay
{
    public const PLAYGROUND = '/pg/chat/completions';

    /**
     * @param \PDO $db
     */
    public function __construct(private Core $core, private $db, private Limiter $limiter)
    {
    }

    /**
     * Định dạng mà một đường dẫn được hỏi bằng
     */
    public static function speechOf(string $path): string
    {
        return $path === '/v1/messages' ? Ask::CLAUDE : (preg_match('#^/v1(beta)?/models/#', $path) ? Ask::GEMINI : Ask::OPENAI);
    }

    private static function refuse(string $way, int $status, string $code, string $message, string $rid): void
    {
        self::say($status, Voice::error($way, $status, $code, $message . ' (request id: ' . $rid . ')'), $rid);
    }

    public static function say(int $status, string $answer, string $rid): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Oneapi-Request-Id: ' . $rid);
        echo $answer;
    }

    /**
     * Ghi lại một yêu cầu bị plugin dừng trước khi gửi đi
     */
    public static function noteStop(Core $core, Stopped $e, Sieves $s, Token $token, string $username, string $model, string $group, string $path, bool $stream, string $rid): void
    {
        [$admin, $own] = $s->logFields();
        $core->books->write([
            'userid' => $token->userid, 'type' => Books::ERROR, 'content' => 'status_code=' . $e->status() . ', ' . $e->told(false), 'username' => $username, 'token_name' => $token->name, 'model_name' => $model,
            'is_stream' => $stream, 'token_id' => $token->id, 'grp' => $group, 'ip' => $core->ip, 'request_id' => $rid,
            'other' => ['admin_info' => ['use_channel' => []] + $admin] + $own + ['request_path' => $path]
        ]);
    }

    /**
     * Trả lời một yêu cầu
     *
     * @param array<string, string> $headers Tên viết thường
     * @param string      $query  Khóa trong ?key=
     * @param Member|null $person Người đang đăng nhập, khi gọi từ sân chơi thay vì bằng khóa
     * @return bool false khi yêu cầu cần phần Gateway: combo, kênh khai theo danh mục, Bedrock, Vertex, Azure
     */
    public function handle(string $asked, array $headers, string $raw, string $query = '', ?Member $person = null): bool
    {
        $rid = Core::requestId();
        $path = $asked === self::PLAYGROUND ? '/v1/chat/completions' : $asked;
        $way = self::speechOf($path);
        $seat = 0;
        try {
            Load::check($this->core);
            $flight = $this->plan($path, $way, $headers, $raw, $query, $person, $rid);
            if ($flight === null) {
                return false;
            }
            $seat = $this->occupy($flight->token);
            Output::prepare();
            try {
                $why = $flight->fly();
            } catch (Stopped $e) {
                $this->giveBack($flight);
                self::noteStop($this->core, $e, $flight->sieves, $flight->token, $flight->username, $flight->model, $flight->group, $path, $flight->stream, $rid);
                throw $e;
            } catch (\Throwable $e) {
                $this->giveBack($flight);
                throw $e;
            }
            if ($why !== '') {
                $this->giveBack($flight);
                $theirs = $why === Bodies::BAD || $why === Embed::ONLY_TEXT || str_starts_with($why, 'input is ') || str_starts_with($why, 'unsupported reasoning effort');
                throw new Refused($theirs ? 400 : 500, $theirs ? 'invalid_request' : 'channel_error', $why);
            }
            $flight->settle();
        } catch (Stopped $e) {
            self::say($e->status(), $e->answer($way, false, $rid), $rid);
        } catch (Refused $e) {
            self::refuse($way, $e->status, $e->reason, $e->getMessage(), $rid);
        } catch (BadBody) {
            self::refuse($way, 400, 'invalid_request', Bodies::BAD, $rid);
        } catch (ApiError $e) {
            self::refuse($way, $e->status, 'rate_limit_exceeded', $e->getMessage(), $rid);
        } finally {
            $seat && $this->limiter->release($seat);
        }

        return true;
    }

    private function giveBack(Flight $f): void
    {
        if ($f->hold->taken > 0) {
            $this->core->sql->atomic(fn () => $this->core->funds->settle($f->hold, $f->token->userid, $f->token->id, 0, $f->rid, 0));
            $f->hold->taken = 0;
        }
    }

    /**
     * Giới hạn tốc độ và số lượt đồng thời mà quản trị đặt riêng cho khóa
     *
     * @throws ApiError
     */
    private function occupy(Token $t): int
    {
        if ($t->id === 0 or $t->rpm + $t->concurrency === 0) {
            return 0;
        }

        return $this->limiter->acquire(['id' => $t->id, 'userid' => $t->userid, 'concurrency_limit' => $t->concurrency]);
    }

    /**
     * Các kênh trả lời được yêu cầu ở định dạng của bên gọi
     *
     * @param Channel[] $found
     * @return Channel[]
     */
    private static function able(array $found, string $way, string $path): array
    {
        return array_values(array_filter($found, function (Channel $c) use ($way, $path) {
            $own = $c->speech();

            // Chỉ chat dịch được, đường dẫn khác cần kênh nói đúng định dạng
            return $own !== null && ($own === $way || $way !== Ask::OPENAI || $path === '/v1/chat/completions' || ($own === Ask::GEMINI && $path === '/v1/embeddings'));
        }));
    }

    /**
     * Yêu cầu này có thứ chỉ phần Gateway làm được
     *
     * @param Channel[] $found
     */
    private function needsGateway(string $path, string $model, array $found): bool
    {
        if (!in_array($path, ['/v1/messages', '/v1/chat/completions', '/v1/responses', '/v1/embeddings'], true) and self::speechOf($path) !== Ask::GEMINI) {
            return false;
        }
        [$chat, $rules] = [$path === '/v1/messages' || $path === '/v1/chat/completions', $this->core->options->json('global.chat_completions_to_responses_policy')];
        foreach ($found as $c) {
            // Kênh dạng OpenAI của bản trước chưa chắc có Responses, phần Gateway đổi sang chat cho nó
            if (!$c->isPlain() or ($chat && $c->wantsResponses($model, $rules)) or ($path === '/v1/responses' and (!$c->speaksOpenai() or ($c->legacy['provider'] ?? '') === 'openai_compat'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws Refused|Stopped
     */
    private function plan(string $path, string $way, array $headers, string $raw, string $query, ?Member $person, string $rid): ?Flight
    {
        $core = $this->core;
        $body = json_decode($raw);
        $given = $body instanceof \stdClass;
        if ($person !== null) {
            $asked = Field::str($body, 'group');
            if (!$core->groups->may($person->group, $asked)) {
                throw new Refused(403, '', "You can't use the group " . $asked);
            }
            $core->tokens->admitUser($person);
            [$token, $user] = [Token::playground($person->id, $asked === '' ? $person->group : $asked), $person];
        } else {
            [$token, $user] = $core->tokens->check(Tokens::sent($headers, $query));
        }
        if (!$given and $way !== Ask::GEMINI) {
            throw new Refused(400, 'invalid_request', 'The request body is not valid JSON');
        }
        $body = $given ? $body : new \stdClass();
        $model = $way === Ask::GEMINI ? (preg_match('#^/v1(?:beta)?/models/(.+):[^:]*$#', $path, $m) ? $m[1] : '') : Field::str($body, 'model');
        if ($way === Ask::GEMINI and str_starts_with($model, 'gemini/')) {
            $model = substr($model, 7);
        }
        if ($model === '') {
            throw new Refused(400, '', 'Model name not specified, model name cannot be empty');
        }
        $stream = $way === Ask::GEMINI ? str_ends_with($path, ':streamGenerateContent') : Field::bool($body, 'stream');
        if (Thinking::suffix($model)[1] !== null or isset(Combos::all($this->db, $core->table)[$model])) {
            return null;
        }
        if (!$token->allows($model, $core->names)) {
            throw new Refused(403, '', 'This token has no access to model ' . $model);
        }
        $groups = $core->tokens->groupsOf($token, $user);
        if (!$groups) {
            throw new Refused(503, '', 'None of the auto groups is open to this user');
        }
        [$group, $found] = [$groups[0], []];
        foreach ($groups as $g) {
            $found = $core->channels->serving($model, $g);
            if ($found) {
                $group = $g;
                break;
            }
        }
        if ($this->needsGateway($path, $model, $found) or ($found and CapacityAdapter::models(CapacityAdapter::pools((string) $core->config['capacity_adapter'])) !== [])) {
            return null;
        }
        $price = $core->prices->find($model);
        if ($price !== null and $price->kind !== '') {
            // Ảnh, giọng nói, video và tìm kiếm tính tiền theo đơn vị nên không bán được qua đường chat
            if ($way === Ask::GEMINI) {
                return null;
            }
            throw new Refused(404, 'model_not_found', 'Model ' . $model . ' is not available on this endpoint');
        }
        $token->id > 0 && $token->rpm > 0 && $this->limiter->checkRpm(['id' => $token->id, 'rpm_limit' => $token->rpm]);
        $why = $core->tokens->overLimit($user->id, $group);
        if ($why !== null) {
            throw new Refused(429, 'rate_limit_exceeded', $why);
        }
        $options = self::able($found, $way, $path);
        $tie = new Affinity($core, $path, $model, $group, $body);
        if (!$tie->apply($options)) {
            throw new Refused(503, 'strict_session_binding_unavailable', 'The channel of this session is not available');
        }
        if (!$options) {
            throw new Refused(404, 'model_not_found', 'Model ' . $model . ' is not configured for any group available to this request');
        }
        $later = [];
        if ($token->crossGroup and $token->group === 'auto') {
            foreach (array_slice($groups, array_search($group, $groups, true) + 1) as $g) {
                $more = array_values(array_filter(self::able($core->channels->serving($model, $g), $way, $path), fn (Channel $c) => $c->isPlain()));
                $more && $later[] = [$g, $more];
            }
        }
        if ($price === null and !$core->options->on('SelfUseModeEnabled') and empty($user->setting['accept_unset_model_ratio_model'])) {
            throw new Refused(500, 'model_price_error', 'Model ' . $model . ' has no price. Turn on self-use mode or set one.');
        }
        $sieves = Sieves::live($core);
        if ($sieves->all) {
            $ask = new Sift(Flight::format($way, $path), $path, $model, $given ? $raw : '{}');
            [$ask->stage, $ask->base, $ask->group, $ask->userid, $ask->username] = ['ingress', $core->names->base($model), $group, $user->id, $user->username];
            [$ask->tokenId, $ask->tokenName] = [$token->id, $token->id > 0 ? $token->name : ''];
            try {
                $sieves->run($ask);
            } catch (Stopped $e) {
                self::noteStop($core, $e, $sieves, $token, $user->username, $model, $group, $path, $stream, $rid);
                throw $e;
            }
            $raw = $ask->body;
            $body = json_decode($raw);
        }
        $flight = new Flight($core, $token, $way, $path, $model, $group, $rid, $raw, $body);
        $flight->sieves = $sieves;
        $flight->guess = Bodies::guess($body);
        $guess = ($price ?? Price::unknown())->estimate($flight->guess, $core->groups->factorFor($user->group, $group), $core->options->float('quota_setting.pre_consume_multiplier'));
        $flight->hold = $core->funds->setAside($user, $token, $guess, $guess === 0 && !$core->options->on('quota_setting.enable_free_model_pre_consume'), $rid);
        [$flight->username, $flight->ownGroup, $flight->stream, $flight->beta] = [$user->username, $user->group, $stream, $headers['anthropic-beta'] ?? ''];
        $flight->voice = new Voice($way, $stream, $model, time(), 'chatcmpl-' . $rid, Field::bool(Field::get($body, 'stream_options'), 'include_usage'));
        [$flight->rest, $flight->later, $flight->tries, $flight->retryOn, $flight->session] = [$options, $later, 1 + $core->options->int('RetryTimes'), $core->options->get('AutomaticRetryStatusCodes'), $tie->hash];
        $flight->asked = $headers;
        $flight->savers = strtolower($headers['x-aigw-token-saver'] ?? $headers['x-9router-token-saver'] ?? '') !== 'off';

        return $flight;
    }

    /**
     * Các model mà khóa này gọi được
     *
     * @return string[]
     */
    public function models(Token $token, Member $user): array
    {
        $all = array_map('strval', array_keys(Combos::all($this->db, $this->core->table)));
        foreach ($this->core->tokens->groupsOf($token, $user) as $g) {
            array_push($all, ...$this->core->channels->modelsFor($g));
        }

        return array_values(array_filter(array_unique($all), fn ($m) => $token->allows($m, $this->core->names)));
    }

    /**
     * Số dư theo cách OpenAI trả lời, vài client đọc nó để hiện cho người dùng
     *
     * @return array{0: int, 1: array}
     */
    public function billing(array $headers, bool $usage): array
    {
        try {
            [$token, $user] = $this->core->tokens->check(Tokens::sent($headers));
        } catch (Refused $e) {
            return [$e->status, json_decode(Voice::error(Ask::OPENAI, $e->status, $e->reason, $e->getMessage()), true)];
        }
        $o = $this->core->options;
        $byKey = $o->on('DisplayTokenStatEnabled');
        // Các số này theo nhân dân tệ và theo token, nhưng không theo loại tiền riêng của site, như bản gốc
        $coin = $o->get('general_setting.quota_display_type');
        $shown = fn (int $quota) => $coin === 'TOKENS' ? $quota : $quota / Price::QUOTA_PER_UNIT * ($coin === 'CNY' ? $o->float('USDExchangeRate') : 1);
        $used = $byKey ? $token->used : $user->usedQuota;
        if ($usage) {
            return [200, ['object' => 'list', 'total_usage' => $shown($used) * 100]];
        }
        $limit = $byKey && $token->unlimited ? 100000000.0 : $shown(($byKey ? $token->remain : $user->quota) + $used);

        return [200, ['object' => 'billing_subscription', 'has_payment_method' => true, 'soft_limit_usd' => $limit, 'hard_limit_usd' => $limit, 'system_hard_limit_usd' => $limit, 'access_until' => $byKey ? max($token->expiredTime, 0) : 0]];
    }
}
