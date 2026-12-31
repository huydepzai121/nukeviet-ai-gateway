<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Tasks;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Console\Member;
use NukeViet\Module\aigateway\Console\Nodes;
use NukeViet\Module\aigateway\Console\Reply;
use NukeViet\Module\aigateway\Console\Text;
use NukeViet\Module\aigateway\Js\Plugin;
use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Channels;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Field;
use NukeViet\Module\aigateway\Relay\Refused;
use NukeViet\Module\aigateway\Relay\Token;

/**
 * Đơn mà plugin lo: plugin đọc đơn, nói phải gọi gì và câu trả lời nghĩa là gì. Cổng giữ tiền, chọn kênh, gọi và trả lời
 * cho tác vụ. Tên các hàm là của New API
 */
final class Orders
{
    private const UNREADABLE = 'plugin returned an invalid route result';
    /** Dữ liệu riêng của plugin được giữ nhiều nhất chừng này */
    public const MOST_KEPT = 1048576;
    private const CALL_SECONDS = 300;

    public function __construct(private Desk $desk, private Core $core)
    {
    }

    // Địa chỉ video của cổng

    /**
     * Plugin làm video với model này, null là để cổng tự làm
     */
    private function videoGear(string $model, bool $protocol): ?Gear
    {
        foreach ($this->desk->gears->all() as $g) {
            if (($g->key === Task::SORA and $g->row === 0) or ($protocol and !$g->speaks('openai_video'))) {
                continue;
            }
            if ($g->knows($this->core, $model, $protocol ? $g->modelsFor('openai_video') : $g->models()) === null) {
                continue;
            }
            foreach ($this->core->channels->live() as $c) {
                if ($c->serves($model) and $g->serves($c)) {
                    return $g;
                }
            }
        }

        return null;
    }

    /**
     * POST /v1/videos và POST /v1/video/generations khi có plugin làm được, null là không
     */
    public function video(string $path, Sent $sent): ?Reply
    {
        $model = $sent->model();
        $protocol = $path === '/v1/videos';
        $g = $model === '' ? null : $this->videoGear($model, $protocol);
        if ($g === null) {
            return null;
        }
        [$token, $user] = $this->desk->caller();
        $sight = new Sight($path, 'POST', [], $this->desk->query, $this->desk->headers, $sent);
        if ($sight->problem !== '') {
            return $this->desk->sorry($sight->badStatus, 'invalid_request', $sight->problem);
        }
        $request = $sight->kind === 'json' ? $sight->value() : new \stdClass();
        $ids = null;
        if ($protocol) {
            try {
                $p = $this->desk->start($g);
            } catch (Trouble $e) {
                return $this->desk->sorry(500, 'plugin_error', $e->getMessage());
            }
            $known = $g->knows($this->core, $model, $g->modelsFor('openai_video')) ?? $model;
            try {
                $out = $p->ask('protocols.openai_video.decodeRequest', $sight->told(['protocol' => 'openai_video', 'operation' => 'create', 'model' => $model] + ($known === $model ? [] : ['upstreamModel' => $known]) + ['stream' => false]));
            } catch (Trouble $e) {
                return $this->desk->sorry(400, 'invalid_request', $e->getMessage());
            }
            if (Look::text($out, 'kind') !== 'submit') {
                return $this->desk->sorry(400, 'invalid_request', self::UNREADABLE);
            }
            if (Look::text($out, 'model') !== $model) {
                return $this->desk->sorry(400, 'invalid_request', 'model "' . Look::text($out, 'model') . '" is not served by this plugin');
            }
            $action = Look::text($out, 'action');
            property_exists($out, 'requestBody') && $request = $out->requestBody;
            $ids = Look::at($out, 'originTaskIds');
        } else {
            $action = Clips::read($sent)['action'];
        }

        return $this->begin($g, null, $sight, $request, $action, $ids, $token, $user, $model);
    }

    // Địa chỉ của chính các plugin

    /**
     * Giá trị của các phần :tên khi đường dẫn khớp
     *
     * @return array<string, string>|null
     */
    public static function fits(string $pattern, string $path): ?array
    {
        [$want, $have] = [explode('/', $pattern), explode('/', $path)];
        if (count($want) !== count($have)) {
            return null;
        }
        $out = [];
        foreach ($want as $i => $w) {
            if (str_starts_with($w, ':')) {
                if ($have[$i] === '') {
                    return null;
                }
                $out[substr($w, 1)] = rawurldecode($have[$i]);
            } elseif ($w !== $have[$i]) {
                return null;
            }
        }

        return $out;
    }

    /**
     * Đường dẫn có thể là của plugin không, để khỏi xét plugin với mọi lời gọi chat
     */
    public static function mayBeNative(string $path): bool
    {
        if (str_starts_with($path, '/v1beta/models/')) {
            return str_ends_with($path, ':predictLongRunning') || str_contains($path, '/operations/');
        }

        return $path !== '/' && !preg_match('#^/(v1/(videos$|video/generations(/|$)|messages|chat/|completions|responses|embeddings|moderations|models|images/|audio/|tasks/|search|web/|dashboard/|systemone|api/(chat|tags)$|messages/)|v1beta/models$|mj(/|-|$)|status$|webhook/)#', $path);
    }

    /**
     * @return array<int, array{0: Gear, 1: \stdClass, 2: array<string, string>}>
     */
    private function routes(string $method, string $path): array
    {
        $out = [];
        foreach ($this->desk->gears->all() as $g) {
            foreach (Look::items($g->meta, 'routes') as $r) {
                if (strtoupper(Look::text($r, 'method')) !== $method) {
                    continue;
                }
                $pattern = Look::text($r, 'path');
                $params = self::fits($pattern, $path);
                // Địa chỉ cũng dùng được dưới tên của plugin, trừ khi nó đã bắt đầu bằng tên đó
                if ($params === null and !str_starts_with($g->key, explode('/', $pattern)[1]) and str_starts_with($path, '/' . $g->key . '/')) {
                    $params = self::fits($pattern, substr($path, strlen($g->key) + 1));
                }
                if ($params !== null) {
                    $out[] = [$g, $r, $params];
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * Lời gọi tới địa chỉ của một plugin, null khi không plugin nào có địa chỉ đó
     */
    public function native(string $path): ?Reply
    {
        $method = $this->desk->method;
        if (!self::mayBeNative($path)) {
            return null;
        }
        $found = $this->routes($method, $path);
        if (!$found) {
            // Base URL của cổng là https://domain/v1 nên địa chỉ của plugin cũng dùng được sau /v1
            if (!str_starts_with($path, '/v1/') or !($found = $this->routes($method, substr($path, 3)))) {
                return null;
            }
            $path = substr($path, 3);
        }
        $given = $this->desk->headers['authorization'] ?? '';
        [$token, $user] = $this->desk->caller(stripos($given, 'token ') === 0 ? trim(substr($given, 6)) : '');
        $sent = $this->desk->sent();
        $failures = [];
        $sorry = null;
        // Nhiều plugin có thể chung một địa chỉ, plugin đầu tiên nhận được yêu cầu thì làm
        foreach ($found as [$g, $route, $params]) {
            $sight = new Sight($path, $method, $params, $this->desk->query, $this->desk->headers, $sent);
            $no = fn (int $status, string $why) => $this->desk->nativeError($g, $sight, $status, $why);
            if ($sight->problem !== '') {
                return $no($sight->badStatus, $sight->problem);
            }
            $how = Look::text($route, 'type');
            if ($how === 'query') {
                if ($sight->kind !== 'none') {
                    return $no(415, 'unsupported request body for this operation');
                }
                $name = Look::text($route, 'taskIdParam') ?: 'task_id';
                $id = $params[$name] ?? '' ?: trim($sight->query[$name][0] ?? '');
                // Địa chỉ trùng với địa chỉ của cổng thì tác vụ của cổng vẫn hiện như cũ
                if (str_starts_with($path, '/v1/videos/') and !($this->desk->shelf->owned($id, $user->id)?->native ?? '')) {
                    return null;
                }
                if ($id === '') {
                    return $no(400, $name . ' is required');
                }
                $r = $this->show($g, $route, $sight, [$id], $user);
                if ($r !== null) {
                    return $r;
                }
                $sorry = $no(404, '');
                continue;
            }
            $models = Look::texts($route, 'models');
            if ($sight->kind !== 'json' and ($sight->kind !== 'multipart' or $models)) {
                return $no(415, $models ? 'this route requires a JSON body' : 'this route requires a JSON or multipart body');
            }
            try {
                $p = $this->desk->start($g);
            } catch (Trouble $e) {
                return $no(500, $e->getMessage());
            }
            $problem = '';
            $out = null;
            if ($models) {
                $asked = Look::text($sight->value(), 'model');
                $problem = $g->knows($this->core, $asked, $models) === null ? 'model "' . $asked . '" is not allowed on this route' : '';
            }
            if ($problem === '') {
                try {
                    $out = $p->ask('native.' . Look::text($route, 'decode'), $sight->told());
                    $problem = $out instanceof \stdClass ? '' : self::UNREADABLE;
                } catch (Trouble $e) {
                    $problem = $e->getMessage();
                }
            }
            $what = Look::text($out, 'kind');
            if ($problem === '' and $what === 'query' and $how === 'dynamic') {
                $ids = Look::texts($out, 'taskIds');
                if (!$ids) {
                    return $no(400, self::UNREADABLE);
                }
                $r = $this->show($g, $route, $sight, $ids, $user);
                if ($r !== null) {
                    return $r;
                }
                $sorry = $no(404, '');
                continue;
            }
            $model = trim(Look::text($out, 'model'));
            if ($problem === '') {
                $problem = $what !== 'submit' ? self::UNREADABLE : ($model === '' ? 'decoded request is missing a model' : ($g->knows($this->core, $model, $g->models()) === null ? 'model "' . $model . '" is not served by this plugin' : ''));
            }
            if ($problem !== '') {
                // Video kiểu danh mục nhà cung cấp đã có từ trước ở cùng địa chỉ
                if (preg_match('#^/v1/videos/(generations|edits|extensions)$#', $path)) {
                    continue;
                }
                $failures[] = count($found) > 1 ? $g->key . ': ' . $problem : $problem;
                $sorry = $no(400, implode('; ', array_unique($failures)));
                continue;
            }
            $action = trim(Look::text($out, 'action')) ?: Look::text($route, 'action');
            $request = property_exists($out, 'requestBody') ? $out->requestBody : ($sight->kind === 'json' ? $sight->value() : new \stdClass());

            return $this->begin($g, $route, $sight, $request, $action, Look::at($out, 'originTaskIds'), $token, $user, $model);
        }

        return $sorry;
    }

    /**
     * Hiện tác vụ theo khuôn của nhà cung cấp, null khi có tác vụ không phải của người gọi hoặc của plugin
     */
    private function show(Gear $g, \stdClass $route, Sight $sight, array $ids, Member $user): ?Reply
    {
        $many = Look::text($route, 'type') === 'dynamic';
        $collects = Look::text($route, 'missing') === 'collect';
        $views = $missed = $files = [];
        $results = new Results($this->desk, $this->core);
        foreach ($ids as $id) {
            $t = $this->desk->shelf->owned($id, $user->id);
            if ($t === null or ($t->plugin !== $g->key and $t->platform !== $g->key)) {
                if (!$collects) {
                    return null;
                }
                $missed[] = $id;
                continue;
            }
            $views[] = $t->view();
            foreach ($many ? [] : $results->pieces($t) as $x) {
                $files[$x['key']] = ['key' => $x['key'], 'type' => $x['type'], 'url' => $this->desk->shelf->resultUrl($t->task_id, $x['key'])] + ($x['mime'] === '' ? [] : ['mimeType' => $x['mime']]);
            }
        }
        try {
            $out = $this->desk->start($g)->ask('native.' . Look::text($route, 'render'), $sight->told(['artifacts' => (object) $files] + ($collects ? ['missedTaskIds' => $missed] : [])), $many ? $views : ($views[0] ?? null));
        } catch (Trouble $e) {
            return $this->desk->nativeError($g, $sight, $e->getMessage() === 'artifact_not_found' ? 404 : 500, '');
        }

        return Desk::nativeReply(200, $out) ?? $this->desk->nativeError($g, $sight, 500, '');
    }

    // Đơn hàng

    /**
     * Tìm kênh, giữ tiền, gửi đơn đi rồi ghi lại tác vụ
     *
     * @param \stdClass|null $route Địa chỉ riêng của plugin mà đơn đi vào, null là địa chỉ của cổng
     */
    private function begin(Gear $g, ?\stdClass $route, Sight $sight, mixed $request, string $action, mixed $ids, Token $token, Member $user, string $model): Reply
    {
        $core = $this->core;
        $unfit = fn (int $status, string $code, string $why) => $route === null ? $this->desk->sorry($status, $code, $why) : $this->desk->nativeError($g, $sight, $status, $why);
        if (!$token->allows($model, $core->names)) {
            return $unfit(403, '', 'This token has no access to model ' . $model);
        }
        $groups = $core->tokens->groupsOf($token, $user);
        if (!$groups) {
            return $unfit(503, '', 'None of the auto groups is open to this user');
        }
        // Các tác vụ mà đơn này làm tiếp, nhà cung cấp chỉ biết chúng ở nơi đã làm
        $origins = [];
        $place = 0;
        foreach (is_array($ids) ? $ids : [] as $id) {
            $id = is_string($id) ? trim($id) : '';
            if ($id === '' or strlen($id) > 200) {
                return $unfit(400, 'invalid_origin_task_ids', 'origin task ids are invalid');
            }
            $t = $this->desk->shelf->owned($id, $user->id);
            if ($t === null) {
                return $unfit(400, 'origin_task_not_found', 'origin task not found or not owned by you');
            }
            if ($t->plugin !== $g->key) {
                return $unfit(400, 'origin_task_platform_mismatch', 'origin task does not belong to this plugin');
            }
            if ($place !== 0 and $place !== $t->channel_id) {
                return $unfit(400, 'origin_task_channel_conflict', 'origin tasks must belong to the same channel');
            }
            $place = $t->channel_id;
            $origins[] = ['taskId' => $t->task_id, 'upstreamTaskId' => $t->upstream_id, 'action' => $t->action, 'status' => $t->status, 'data' => Look::kept($t->data)];
        }
        [$group, $found] = [$groups[0], []];
        if ($place !== 0) {
            $c = $core->channels->find($place);
            if ($c === null or $c->status !== Channel::ENABLED) {
                return $unfit(400, 'origin_task_channel_disabled', 'origin task channel is disabled');
            }
            $found = [$c];
        } else {
            foreach ($groups as $one) {
                $found = array_values(array_filter($core->channels->serving($model, $one), $g->serves(...)));
                if ($found) {
                    $group = $one;
                    break;
                }
            }
        }
        $why = $core->tokens->overLimit($user->id, $group);
        if ($why !== null) {
            return $unfit(429, 'rate_limit_exceeded', $why);
        }
        if (!$found) {
            return $unfit(503, 'model_not_found', 'Model ' . $model . ' is not configured for any group available to this request');
        }
        $price = $this->desk->shelf->price($model);
        if ($price === null) {
            return $unfit(400, 'model_price_error', 'Model ' . $model . ' has no price');
        }
        [$factor, $special] = $this->desk->shelf->factor($user->group, $group);
        [$c] = array_splice($found, Channels::choose($found), 1);
        $o = (object) [
            'gear' => $g, 'route' => $route, 'sight' => $sight, 'request' => $request, 'action' => $action, 'origins' => $origins, 'model' => $model, 'id' => 'task_' . Text::random(32),
            'channel' => $c, 'upstreamModel' => $c->mapped($model, $core->names), 'ratios' => []
        ];
        $sorry = fn (int $status, string $code, string $why) => $route === null ? Desk::taskError($status, $code, $why) : $this->desk->nativeError($g, $sight, $status, $why);
        try {
            $p = $this->desk->start($g);
        } catch (Trouble $e) {
            return $sorry(500, 'plugin_error', $e->getMessage());
        }
        $call = $this->build($o, $p);
        if (is_string($call)) {
            return $sorry(str_starts_with($call, 'plugin ') ? 500 : 400, 'build_request_failed', $call);
        }
        if ($p->has('extractUsage')) {
            try {
                $ratios = $g->facts($o->upstreamModel, $p->ask('extractUsage', $this->ctx($o) + ['usagePurpose' => 'billing_ratios']));
            } catch (Trouble $e) {
                return $sorry(400, 'invalid_request', $e->thrown ? $e->getMessage() : 'plugin usage hook failed');
            }
            if (is_string($ratios)) {
                return $sorry(400, 'invalid_request', $ratios);
            }
            $o->ratios = $ratios;
        }
        $cost = fn () => Shelf::quota($price * $factor * array_product($o->ratios));
        $quota = $cost();
        try {
            $hold = $core->funds->setAside($user, $token, $quota, $quota === 0, $this->desk->rid);
        } catch (Refused $e) {
            return $sorry($e->status, 'insufficient_user_quota', $e->getMessage());
        }
        $drop = function (Reply $r) use ($hold, $user, $token) {
            $this->desk->shelf->dropHold($hold, $user->id, $token->id, $this->desk->rid);

            return $r;
        };

        // Hỏi kênh, hỏng thì sang kênh khác
        $tries = $core->options->int('RetryTimes');
        while (true) {
            [$status, $reply] = Desk::ask($call, self::CALL_SECONDS);
            if (intdiv($status, 100) === 2) {
                break;
            }
            $core->channels->ban($o->channel->id, $status, $reply);
            $next = null;
            while ($tries > 0 and $found and !$next instanceof Call and Core::codeIn($core->options->get('AutomaticRetryStatusCodes'), $status)) {
                --$tries;
                [$o->channel] = array_splice($found, Channels::choose($found), 1);
                $o->upstreamModel = $o->channel->mapped($model, $core->names);
                $next = $this->build($o, $p);
            }
            if ($next instanceof Call) {
                $call = $next;
                continue;
            }

            return $drop($status === 429
                ? $sorry(429, 'fail_to_fetch_task', 'The upstream load of the current group is saturated, please try again later')
                : $sorry($status, $status === 502 || $status === 504 ? 'do_request_failed' : 'fail_to_fetch_task', Desk::toldError($reply)));
        }

        // Đọc câu trả lời
        $c = $o->channel;
        try {
            $answer = $p->ask('parseSubmitResponse', $this->ctx($o), ['statusCode' => $status, 'status' => $status, 'headers' => new \stdClass(), 'body' => self::asJson($reply)]);
        } catch (Trouble $e) {
            return $drop($sorry(502, 'plugin_submit_response_failed', $e->getMessage()));
        }
        $upstream = Look::text($answer, 'taskId');
        if ($upstream === '') {
            return $drop($sorry(502, 'plugin_submit_response_invalid', $answer instanceof \stdClass ? 'plugin returned an empty taskId' : 'plugin submit result must be an object'));
        }
        $data = Look::at($answer, 'taskData');
        $now = Look::object($answer, 'immediate');
        $done = strtoupper(trim(Look::text($now, 'status')));
        $ended = $done === 'SUCCESS' || $done === 'FAILURE';
        if ($data !== null and $p->has('extractUsageOnSubmit')) {
            try {
                $ratios = $g->facts($o->upstreamModel, $p->ask('extractUsageOnSubmit', $this->ctx($o), $data));
            } catch (Trouble) {
                $ratios = [];
            }
            if (is_array($ratios) and $ratios) {
                $o->ratios = $ratios;
                $quota = $cost();
            }
        }
        $at = time();
        $url = Look::text($now, 'url');
        $state = Shelf::encode(Look::at($answer, 'state'));
        $t = new Task([
            'task_id' => $o->id, 'upstream_id' => $upstream, 'platform' => $g->key, 'userid' => $user->id, 'grp' => $group, 'channel_id' => $c->id, 'quota' => $done === 'FAILURE' ? 0 : $quota,
            'action' => $o->action, 'status' => $done === '' ? 'NOT_START' : $done, 'fail_reason' => $done === 'FAILURE' ? Look::text($now, 'reason') : '',
            'result_url' => $done === 'SUCCESS' ? ($url === '' || str_starts_with($url, 'data:') ? $this->desk->shelf->videoUrl($o->id) : $url) : '',
            'submit_time' => $at, 'start_time' => 0, 'finish_time' => $ended ? $at : 0, 'progress' => $ended ? '100%' : (Look::text($now, 'progress') ?: '0%'), 'input' => '',
            'origin_model' => $model, 'upstream_model' => $o->upstreamModel, 'data' => Shelf::encode($data), 'created_at' => $at, 'updated_at' => $at, 'token_id' => $token->id, 'sub_id' => $hold->subId,
            'request_id' => $this->desk->rid, 'request_path' => $sight->path, 'plugin' => $g->key, 'node' => Nodes::name(), 'failures' => 0, 'price' => $price, 'factor' => $factor, 'seconds' => 0,
            'state' => strlen($state) > self::MOST_KEPT ? '' : $state, 'ratios' => Field::encode((object) $o->ratios), 'producer' => Field::encode($g->producer()), 'native' => $route === null ? '' : Field::encode($route)
        ]);
        if ($done === 'SUCCESS') {
            $t->row['quota'] = (new Chase($this->core))->byTokens($t, $p, $c, $now, $data)[0] ?? $t->quota;
        }
        $shown = [];
        foreach ($o->ratios as $name => $n) {
            $n == 1 || $shown[] = $name . ': ' . number_format($n, 2, '.', '');
        }
        // Địa chỉ của plugin có thể dặn không giữ kết quả sau khi đã trả lời
        $kept = clone $t;
        $ended && Look::at($route, 'retainResult') === false && $kept->row['data'] = '';
        $this->desk->shelf->keep($kept, $hold, 'Action ' . $o->action . ($shown ? ', Billing parameters: ' . implode(', ', $shown) : ''), $special);

        return $this->accepted($t, $o, $p)->with('X-New-Api-Other-Ratios', $t->ratios);
    }

    private function accepted(Task $t, \stdClass $o, Plugin $p): Reply
    {
        if ($o->route === null) {
            return $o->sight->path === '/v1/videos' ? Reply::json(200, $t->video()) : self::generation($t);
        }
        $plain = Reply::json(200, ['task_id' => $t->task_id]);
        try {
            return Desk::nativeReply(200, $p->ask('native.' . Look::text($o->route, 'render'), $o->sight->told(), $t->view())) ?? $plain;
        } catch (Trouble) {
            return $plain;
        }
    }

    public static function generation(Task $t): Reply
    {
        return Reply::json(200, ['created_at' => $t->created_at, 'id' => $t->task_id, 'model' => $t->origin_model, 'status' => 'queued', 'task_id' => $t->task_id]);
    }

    public static function asJson(string $body): mixed
    {
        return json_decode($body) ?? (trim($body) === 'null' ? null : $body);
    }

    private function ctx(\stdClass $o): array
    {
        return $o->sight->told([
            'requestBody' => $o->request, 'files' => $o->sight->files, 'action' => $o->action, 'originTaskId' => ''
        ] + ($o->origins ? ['originTasks' => $o->origins] : []) + [
            'publicTaskId' => $o->id, 'model' => $o->model, 'upstreamModel' => $o->upstreamModel, 'baseUrl' => $o->channel->origin(), 'userSetting' => new \stdClass()
        ] + Task::keysOf($o->channel));
    }

    /**
     * Nhờ plugin soạn cuộc gọi giao tác vụ cho kênh
     */
    private function build(\stdClass $o, Plugin $p): Call|string
    {
        try {
            $plan = $p->ask('buildSubmitRequest', $this->ctx($o));
        } catch (Trouble $e) {
            return $e->getMessage();
        }
        if (Look::text($plan, 'responseType') === 'sse') {
            return 'this gateway does not read submissions that answer with a stream';
        }
        $o->action = Look::text($plan, 'action') ?: $o->action;
        $o->upstreamModel = Look::text($plan, 'rewriteModel') ?: $o->upstreamModel;

        $call = $o->gear->callOf($plan, $o->channel->origin(), 'POST', $o->sight->sent);

        return is_string($call) ? $call : $call->via($o->channel);
    }
}
