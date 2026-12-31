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

use NukeViet\Module\aigateway\Console\Nodes;
use NukeViet\Module\aigateway\Console\Reply;
use NukeViet\Module\aigateway\Console\Text;
use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Channels;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Field;
use NukeViet\Module\aigateway\Relay\Refused;
use NukeViet\Module\aigateway\Relay\Voice;

/**
 * Video theo định dạng của OpenAI, cho kênh loại OpenAI và Sora: tạo, làm lại từ video cũ, và hỏi tình trạng
 */
final class Clips
{
    private const MOST_SECONDS = 3600;
    private const BAD_SECONDS = 'seconds must be between 1 and 3600';

    public function __construct(private Desk $desk, private Core $core)
    {
    }

    /**
     * Đọc một đơn đặt video, problem nói chỗ sai
     *
     * @return array{model: string, prompt: string, action: string, seconds: float, problem: string}
     */
    public static function read(Sent $sent): array
    {
        $ask = ['model' => '', 'prompt' => '', 'action' => 'text_to_video', 'seconds' => 4.0, 'problem' => ''];
        $bad = fn (string $why) => ['problem' => $why] + $ask;
        $seconds = '';
        if ($sent->parts !== null) {
            if ($sent->isBroken()) {
                return $bad('invalid multipart request body');
            }
            $seen = [];
            foreach ($sent->parts as $p) {
                $name = $p['name'];
                if (isset($seen[$name])) {
                    return $bad($name . ' must be provided once');
                }
                if ($p['file'] and $name !== 'input_reference') {
                    return $bad('unexpected file field: ' . $name);
                }
                $seen[$name] = $p['value'] ?? 'file';
            }
            $ask['model'] = trim($seen['model'] ?? '');
            $ask['prompt'] = $seen['prompt'] ?? '';
            $seconds = ($seen['seconds'] ?? '') ?: ($seen['duration'] ?? '');
            $image = ($seen['input_reference'] ?? '') . ($seen['image'] ?? '') !== '';
        } else {
            $c = json_decode($sent->raw);
            if ($c === null) {
                return $bad('invalid JSON request body');
            }
            if (!$c instanceof \stdClass) {
                return $bad('JSON object required');
            }
            foreach (['model', 'prompt'] as $name) {
                if (isset($c->{$name}) and !is_string($c->{$name})) {
                    return $bad('invalid JSON request body');
                }
            }
            $ask['model'] = trim(Look::text($c, 'model'));
            $ask['prompt'] = Look::text($c, 'prompt');
            $seconds = Look::loose($c, 'seconds');
            $seconds = $seconds === '' ? Look::loose($c, 'duration') : $seconds;
            $image = array_filter(['input_reference', 'image', 'images'], fn ($n) => !in_array($c->{$n} ?? null, [null, '', []], true)) !== [];
        }
        $image && $ask['action'] = 'image_to_video';
        trim($ask['prompt']) === '' && $ask['problem'] = 'field prompt is required';
        if (trim($seconds) !== '') {
            $n = is_numeric(trim($seconds)) ? (float) $seconds : 0;
            if ($n > 0 and $n <= self::MOST_SECONDS) {
                $ask['seconds'] = $n;
            } else {
                $ask['problem'] = self::BAD_SECONDS;
            }
        }

        return $ask;
    }

    private function call(Channel $c, string $door, Sent $sent, string $model): ?Call
    {
        $key = trim($c->key);
        if (!Call::clean($key) or $c->origin() === '') {
            return null;
        }
        $upstream = $c->mapped($model, $this->core->names);
        if ($sent->parts === null) {
            $body = json_decode($sent->raw);
            $body->model = $upstream;
            [$body, $kind] = [Field::encode($body), 'application/json'];
        } else {
            [$body, $kind] = Sent::form(array_map(fn ($p) => $p['name'] === 'model' && !$p['file'] ? ['value' => $upstream] + $p : $p, $sent->parts));
        }

        return (new Call($c->origin() . $door, $body))->with('Content-Type', $kind)->with('Authorization', 'Bearer ' . $key)->via($c);
    }

    /**
     * Bắt đầu một video
     *
     * @param string $remix Tác vụ mà video này làm lại từ đó, rỗng là video mới
     */
    public function start(string $path, string $remix): Reply
    {
        $core = $this->core;
        [$token, $user] = $this->desk->caller();
        $sent = $this->desk->sent();
        $ask = self::read($sent);
        $err = Desk::taskError(...);
        $no = $this->desk->sorry(...);
        if ($ask['problem'] !== '') {
            return $err(400, 'invalid_request', $ask['problem']);
        }
        $old = null;
        if ($remix !== '') {
            $old = $this->desk->shelf->owned($remix, $user->id);
            if ($old === null) {
                return $err(400, 'task_not_exist', 'task_origin_not_exist');
            }
            $ask = ['model' => $old->origin_model ?: $old->upstream_model, 'action' => 'remix', 'seconds' => $old->seconds > 0 ? $old->seconds : 4.0] + $ask;
        }
        $model = $ask['model'];
        if ($model === '') {
            return $no(400, '', 'Model name not specified, model name cannot be empty');
        }
        if (!$token->allows($model, $core->names)) {
            return $no(403, '', 'This token has no access to model ' . $model);
        }
        $groups = $core->tokens->groupsOf($token, $user);
        if (!$groups) {
            return $no(503, '', 'None of the auto groups is open to this user');
        }
        [$group, $found] = [$groups[0], []];
        if ($old !== null) {
            // Nhà cung cấp chỉ biết video cũ ở nơi đã làm ra nó
            $c = $core->channels->find($old->channel_id);
            if ($c === null) {
                return $err(400, 'channel_not_found', 'record not found');
            }
            if ($c->status !== Channel::ENABLED) {
                return $err(400, 'task_channel_disable', 'the channel of the origin task is disabled');
            }
            $found = [$c];
        } else {
            foreach ($groups as $one) {
                $found = array_values(array_filter($core->channels->serving($model, $one), fn (Channel $c) => $c->type === 1 || $c->type === 55));
                if ($found) {
                    $group = $one;
                    break;
                }
            }
        }
        $why = $core->tokens->overLimit($user->id, $group);
        if ($why !== null) {
            return $no(429, 'rate_limit_exceeded', $why);
        }
        if (!$found or $this->desk->gears->find(Task::SORA)?->row !== 0) {
            return $no(503, 'model_not_found', 'Model ' . $model . ' is not configured for any group available to this request');
        }
        $price = $this->desk->shelf->price($model);
        if ($price === null) {
            return $err(400, 'model_price_error', 'Model ' . $model . ' has no price');
        }
        [$factor, $special] = $this->desk->shelf->factor($user->group, $group);
        $quota = Shelf::quota($price * $factor * $ask['seconds']);
        try {
            $hold = $core->funds->setAside($user, $token, $quota, $quota === 0, $this->desk->rid);
        } catch (Refused $e) {
            return $err(403, 'insufficient_user_quota', $e->getMessage());
        }
        $drop = function (Reply $r) use ($hold, $user, $token) {
            $this->desk->shelf->dropHold($hold, $user->id, $token->id, $this->desk->rid);

            return $r;
        };
        $door = $old === null ? '/v1/videos' : '/v1/videos/' . rawurlencode($old->upstream_id) . '/remix';
        $tries = $core->options->int('RetryTimes');
        while (true) {
            [$c] = array_splice($found, Channels::choose($found), 1);
            $call = $this->call($c, $door, $sent, $model);
            if ($call === null) {
                return $drop($err(500, 'build_request_failed', "The channel's address or key can't be used"));
            }
            [$status, $reply] = Desk::ask($call, 180);
            $fine = intdiv($status, 100) === 2;
            $said = $fine ? json_decode($reply) : null;
            $upstream = Look::loose($said, 'id') ?: Look::loose($said, 'task_id');
            if ($upstream !== '') {
                break;
            }
            $core->channels->ban($c->id, $status, $reply);
            if (!$fine and $tries-- > 0 and $found and Core::codeIn($core->options->get('AutomaticRetryStatusCodes'), $status)) {
                continue;
            }

            return $drop(match (true) {
                $fine => $err(502, 'plugin_submit_response_invalid', 'task_id is empty'),
                $status === 429 => $err(429, 'fail_to_fetch_task', 'The upstream load of the current group is saturated, please try again later'),
                default => $err($status, $status === 502 || $status === 504 ? 'do_request_failed' : 'fail_to_fetch_task', Desk::toldError($reply))
            });
        }
        $at = time();
        $t = new Task([
            'task_id' => 'task_' . Text::random(32), 'upstream_id' => $upstream, 'platform' => (string) $c->type, 'userid' => $user->id, 'grp' => $group, 'channel_id' => $c->id, 'quota' => $quota,
            'action' => $ask['action'], 'status' => 'NOT_START', 'fail_reason' => '', 'result_url' => '', 'submit_time' => $at, 'start_time' => 0, 'finish_time' => 0, 'progress' => '0%', 'input' => '',
            'origin_model' => $model, 'upstream_model' => $c->mapped($model, $core->names), 'data' => Shelf::encode($said), 'created_at' => $at, 'updated_at' => $at, 'token_id' => $token->id, 'sub_id' => $hold->subId,
            'request_id' => $this->desk->rid, 'request_path' => $path, 'plugin' => Task::SORA, 'node' => Nodes::name(), 'failures' => 0, 'price' => $price, 'factor' => $factor, 'seconds' => $ask['seconds'],
            'state' => '', 'ratios' => '', 'producer' => '', 'native' => ''
        ]);
        $this->desk->shelf->keep($t, $hold, 'Action ' . $t->action . ($t->seconds == 1 ? '' : ', Billing parameters: seconds: ' . number_format($t->seconds, 2, '.', '')), $special);

        return $path === '/v1/videos' ? Reply::json(200, $t->video()) : Orders::generation($t);
    }

    /**
     * GET /v1/videos/:id theo khuôn của OpenAI, GET /v1/video/generations/:id theo khuôn của bản gốc
     *
     * @return Reply|null Null khi không phải tác vụ của người gọi
     */
    public function show(string $id, bool $openai): ?Reply
    {
        $t = $this->desk->shelf->owned($id, $this->desk->caller()[1]->id);
        if ($t === null) {
            return null;
        }
        if (!$openai) {
            return Reply::json(200, ['code' => 'success', 'message' => '', 'data' => $t->json(0, true)]);
        }
        $more = Look::kept($t->data);
        if (!$t->isSora()) {
            $more = null;
            $g = $this->desk->gears->find($t->plugin);
            try {
                $more = $g === null ? null : $this->desk->start($g)->ask('protocols.openai_video.render', ['protocol' => 'openai_video', 'operation' => 'retrieve'], $t->view());
            } catch (Trouble) {
            }
        }

        return Reply::json(200, $t->video($more instanceof \stdClass ? (array) $more : []));
    }

    /**
     * Câu trả lời của nhà cung cấp về một video
     */
    public static function hear(Shelf $shelf, Task $t, int $status, string $reply): void
    {
        if ($status === 404 or $status === 410) {
            $shelf->fail($t, 'Upstream task not found');

            return;
        }
        $c = intdiv($status, 100) === 2 ? json_decode($reply) : null;
        $said = Look::text($c, 'status');
        if ($said === 'failed' or $said === 'cancelled') {
            $shelf->fail($t, Voice::failure($reply) ?: 'task failed', $reply);

            return;
        }
        if ($said === 'completed') {
            $shelf->finish($t, ['data' => $reply, 'result_url' => $shelf->videoUrl($t->task_id)], $t->quota, '');

            return;
        }
        $runs = $said === 'processing' || $said === 'in_progress';
        if (!$runs and $said !== 'queued' and $said !== 'pending') {
            $shelf->countFailure($t);

            return;
        }
        $share = Look::loose($c, 'progress');
        $shelf->change($t, [
            'status' => $runs ? 'IN_PROGRESS' : 'QUEUED', 'progress' => (float) $share > 0 && (float) $share < 100 ? $share . '%' : ($runs ? '30%' : '20%'), 'data' => $reply,
            'start_time' => $runs && $t->start_time === 0 ? time() : $t->start_time, 'failures' => 0
        ]);
    }
}
