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
use NukeViet\Module\aigateway\Console\Page;
use NukeViet\Module\aigateway\Console\Reply;
use NukeViet\Module\aigateway\Console\Req;
use NukeViet\Module\aigateway\Relay\Books;
use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Channels;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Field;
use NukeViet\Module\aigateway\Relay\Refused;

/**
 * Cổng Midjourney dưới /mj, cho kênh chạy midjourney-proxy: chuyển đơn đi, giữ một tác vụ cho mỗi đơn và trả lời câu hỏi
 * về tác vụ từ cơ sở dữ liệu
 */
final class Drawings
{
    private const DOORS = [
        'submit/action' => '', 'submit/shorten' => 'SHORTEN', 'submit/modal' => 'MODAL', 'submit/imagine' => 'IMAGINE', 'submit/change' => '', 'submit/simple-change' => '', 'submit/describe' => 'DESCRIBE',
        'submit/blend' => 'BLEND', 'submit/edits' => 'EDITS', 'submit/video' => 'VIDEO', 'submit/upload-discord-images' => 'UPLOAD', 'insight-face/swap' => 'SWAP_FACE'
    ];
    private const NEXT = ['submit/action', 'submit/change', 'submit/simple-change', 'submit/modal', 'submit/video'];
    private const NUMBERS = ['id', 'code', 'userid', 'submit_time', 'start_time', 'finish_time', 'channel_id', 'quota', 'token_id'];
    private const OPEN = "progress<>'100%'";

    private string $table;
    private Shelf $shelf;

    public function __construct(private Core $core, private ?Desk $desk)
    {
        $this->table = $core->table . '_drawings';
        $this->shelf = $desk?->shelf ?? new Shelf($core);
    }

    private function rows(string $rest, array $args = []): array
    {
        return array_map(function ($r) {
            foreach (self::NUMBERS as $name) {
                $r[$name] = (int) $r[$name];
            }

            return $r;
        }, $this->core->sql->all('SELECT * FROM ' . $this->table . ' ' . $rest, $args));
    }

    private function owned(string $id, int $userid): ?array
    {
        return $id === '' ? null : ($this->rows('WHERE mj_id=? AND userid=? ORDER BY id LIMIT 1', [$id, $userid])[0] ?? null);
    }

    private static function model(string $action): string
    {
        return $action === 'SWAP_FACE' ? 'swap_face' : 'mj_' . strtolower($action);
    }

    private static function ms(): int
    {
        return (int) (microtime(true) * 1000);
    }

    /**
     * GET /api/mj của quản trị và GET /api/mj/self của mỗi người
     */
    public function list(Req $req, Member $me, bool $all): Reply
    {
        $where = $all ? [] : ['userid=?'];
        $args = $all ? [] : [$me->id];
        if ($req->query('mj_id') !== '') {
            $where[] = 'mj_id=?';
            $args[] = $req->query('mj_id');
        }
        // Thời gian tính bằng mili giây như trong bảng
        foreach (['channel_id' => 'channel_id=', 'start_timestamp' => 'submit_time>=', 'end_timestamp' => 'submit_time<='] as $name => $is) {
            if ($req->queryInt($name) !== 0 and ($all or $name !== 'channel_id')) {
                $where[] = $is . '?';
                $args[] = $req->queryInt($name);
            }
        }
        $where = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $page = new Page($req);
        $own = $this->core->options->on('MjForwardUrlEnabled');

        return $page->reply((int) $this->core->sql->val('SELECT COUNT(*) FROM ' . $this->table . ' ' . $where, $args), array_map(function ($d) use ($own) {
            $image = $own && $d['image_url'] !== '' ? $this->shelf->home() . '/mj/image/' . $d['mj_id'] : $d['image_url'];

            return ['id' => $d['id'], 'code' => $d['code'], 'user_id' => $d['userid'], 'action' => $d['action'], 'mj_id' => $d['mj_id'], 'prompt' => $d['prompt'], 'prompt_en' => $d['prompt_en'], 'description' => $d['description'],
                'state' => $d['state'], 'submit_time' => $d['submit_time'], 'start_time' => $d['start_time'], 'finish_time' => $d['finish_time'], 'image_url' => $image, 'video_url' => $d['video_url'], 'video_urls' => $d['video_urls'],
                'status' => $d['status'], 'progress' => $d['progress'], 'fail_reason' => $d['fail_reason'], 'channel_id' => $d['channel_id'], 'quota' => $d['quota'], 'buttons' => $d['buttons'], 'properties' => $d['properties']];
        }, $this->rows($where . ' ORDER BY id DESC' . $page->limit(), $args)));
    }

    /**
     * Tác vụ theo lời của midjourney-proxy
     */
    private function told(array $d): array
    {
        $image = $d['image_url'];
        if ($image !== '' and $this->core->options->on('MjForwardUrlEnabled')) {
            // Ảnh đang vẽ còn thay đổi nên mỗi lần một địa chỉ mới
            $image = $this->shelf->home() . '/mj/image/' . $d['mj_id'] . ($d['status'] === 'SUCCESS' ? '' : '?rand=' . hrtime(true));
        }

        return ['id' => $d['mj_id'], 'action' => $d['action'], 'customId' => '', 'botType' => '', 'prompt' => $d['prompt'], 'promptEn' => $d['prompt_en'], 'description' => $d['description'], 'state' => $d['state'],
            'submitTime' => $d['submit_time'], 'startTime' => $d['start_time'], 'finishTime' => $d['finish_time'], 'imageUrl' => $image, 'videoUrl' => $d['video_url'], 'videoUrls' => Look::kept($d['video_urls']), 'status' => $d['status'],
            'progress' => $d['progress'], 'failReason' => $d['fail_reason'], 'buttons' => Look::kept($d['buttons']), 'maskBase64' => '', 'properties' => Look::kept($d['properties'])];
    }

    // Đơn hàng

    /**
     * Lỗi theo khuôn của midjourney-proxy. Bản gốc có dấu cách ở cuối câu
     */
    private static function error(int $code, string $why): Reply
    {
        return Reply::json(400, ['description' => $why . ' ', 'type' => 'upstream_error', 'code' => $code]);
    }

    /**
     * Phần sau /mj/ của /mj/... hoặc /{mode}/mj/..., và đường dẫn gửi tới kênh. Chế độ như mj-fast là của riêng cổng
     *
     * @return array{0: string, 1: string}|null
     */
    public static function door(string $path): ?array
    {
        if (str_starts_with($path, '/mj/')) {
            return [substr($path, 4), $path];
        }
        if (!preg_match('#^/([^/]+)/mj/(.*)$#Ds', $path, $m) or $m[1] === 'api' or $m[1] === 'v1') {
            return null;
        }

        return [$m[2], str_starts_with($m[1], 'mj-') ? '/mj/' . $m[2] : $path];
    }

    /**
     * Nút của ảnh nghĩa là gì, đọc từ MJ::JOB::upsample::2::...
     *
     * @return array{0: string, 1: int}|string Lý do khi không hiểu
     */
    public static function button(string $custom): array|string
    {
        if ($custom === '') {
            return 'custom_id_is_required';
        }
        $parts = explode('::', $custom);
        $name = $parts[1] ?? '';
        $name = count($parts) < 3 ? '' : ($name === 'JOB' ? $parts[2] : $name);
        if ($name === '') {
            return 'unknown_action';
        }
        $number = isset($parts[3]) && preg_match('/^\d{1,9}$/D', $parts[3]) ? (int) $parts[3] : -1;
        if (str_contains($name, 'upsample') or $name === 'variation') {
            return $number < 0 ? 'index_parse_failed' : [$name === 'variation' ? 'VARIATION' : 'UPSCALE', $number];
        }
        $action = ['low_variation' => 'LOW_VARIATION', 'high_variation' => 'HIGH_VARIATION', 'Outpaint' => 'ZOOM', 'CustomZoom' => 'CUSTOM_ZOOM', 'Inpaint' => 'INPAINT'][$name]
            ?? (str_contains($name, 'pan') ? 'PAN' : (str_contains($name, 'reroll') ? 'REROLL' : ''));

        return $action === '' ? 'unknown_action:' . $custom : [$action, 1];
    }

    /**
     * Tác vụ, việc và số trong "1320098173412546 U2"
     *
     * @return array{0: string, 1: string, 2: int}|null
     */
    public static function shortChange(string $text): ?array
    {
        if (!preg_match('/^(\S*) (?:(r)|([uv])([1-4]))$/Di', $text, $m)) {
            return null;
        }

        return ($m[2] ?? '') !== '' ? [$m[1], 'REROLL', 1] : [$m[1], strtolower($m[3]) === 'u' ? 'UPSCALE' : 'VARIATION', (int) $m[4]];
    }

    /**
     * Mọi thứ dưới /mj trừ chính các tấm ảnh
     */
    public function handle(string $rest, string $path): Reply
    {
        $core = $this->core;
        // Client của midjourney-proxy có thể gửi khóa trong mj-api-secret
        $own = trim($this->desk->headers['mj-api-secret'] ?? '');
        $sent = trim((string) preg_replace('/^Bearer\s+/i', '', $this->desk->headers['authorization'] ?? ''));
        [$token, $user] = $this->desk->caller($own !== '' && ($sent === '' || $sent === 'midjourney-proxy') ? $own : '');
        $method = $this->desk->method;
        $parts = explode('/', $rest);
        $about = $method === 'GET' && count($parts) === 3 && $parts[0] === 'task';
        if ($about and $parts[2] === 'fetch') {
            $d = $this->owned($parts[1], $user->id);

            return $d === null ? self::error(4, 'task_no_found') : Reply::json(200, $this->told($d));
        }
        $raw = $method === 'POST' ? (string) file_get_contents('php://input') : '';
        $form = json_decode($raw);
        if ($method === 'POST' and $rest === 'task/list-by-condition') {
            if (!$form instanceof \stdClass) {
                return self::error(4, 'do_request_failed');
            }
            $out = array_filter(array_map(fn ($id) => $this->owned($id, $user->id), Look::texts($form, 'ids')));

            return new Reply(200, Field::encode(array_values(array_map($this->told(...), $out))));
        }
        $seed = $about && $parts[2] === 'image-seed';
        if (!$seed and ($method !== 'POST' or !isset(self::DOORS[$rest]))) {
            return Reply::json(404, ['error' => ['message' => 'Invalid URL (' . $method . ' ' . $path . ')', 'type' => 'invalid_request_error', 'param' => '', 'code' => '']]);
        }
        if (!$seed and !$form instanceof \stdClass) {
            return $this->desk->sorry(400, 'invalid_request', 'The request body is not valid JSON');
        }
        $action = $seed ? '' : (self::DOORS[$rest] ?: Look::text($form, 'action'));
        // Tác vụ mà đơn này làm tiếp
        $base = $seed ? $parts[1] : Look::text($form, 'taskId');
        $prompt = Look::text($form, 'prompt');
        if ($rest === 'submit/action') {
            $got = self::button(Look::text($form, 'customId'));
            if (is_string($got)) {
                return self::error(4, $got);
            }
            $action = $got[0];
        } elseif ($rest === 'submit/simple-change') {
            $got = self::shortChange(Look::text($form, 'content'));
            if ($got === null) {
                return self::error(4, Look::text($form, 'content') === '' ? 'content_is_required' : 'content_parse_failed');
            }
            [$base, $action] = $got;
        }
        $why = match (true) {
            $rest === 'submit/change' && $base === '' => 'task_id_is_required',
            $rest === 'submit/change' && $action === '' => 'action_is_required',
            $rest === 'submit/change' && $action !== 'REROLL' && Look::number($form, 'index') == 0 => 'index_is_required',
            $rest === 'submit/imagine' && $prompt === '' => 'prompt_is_required',
            $action === 'SWAP_FACE' && (Look::text($form, 'sourceBase64') === '' || Look::text($form, 'targetBase64') === '') => 'sour_base64_and_target_base64_is_required',
            default => ''
        };
        if ($why !== '') {
            return self::error(4, $why);
        }
        $model = self::model($action);
        if (!$seed and !$token->allows($model, $core->names)) {
            return $this->desk->sorry(403, '', 'This token has no access to model ' . $model);
        }
        $groups = $core->tokens->groupsOf($token, $user);
        if (!$groups) {
            return $this->desk->sorry(503, '', 'None of the auto groups is open to this user');
        }
        $group = $groups[0];
        $c = null;
        $prompt = $action === 'SWAP_FACE' ? 'InsightFace' : $prompt;
        if ($seed or ($base !== '' and in_array($rest, self::NEXT, true))) {
            $old = $this->owned($base, $user->id);
            if ($old === null) {
                return self::error(4, $seed ? 'task_no_found' : 'task_not_found');
            }
            if (!$seed and $old['status'] !== 'SUCCESS' and $action !== 'MODAL' and $core->options->on('MjActionCheckSuccessEnabled')) {
                return self::error(4, 'task_status_not_success');
            }
            // Nhà cung cấp chỉ biết ảnh ở nơi đã vẽ ra nó
            $c = $core->channels->find($old['channel_id']);
            if ($c === null or $c->status !== Channel::ENABLED) {
                return self::error(4, $c === null ? 'get_channel_info_failed' : 'The channel of this task is disabled');
            }
            $prompt = $old['prompt'];
        } else {
            foreach ($groups as $one) {
                $found = $core->channels->serving($model, $one);
                if ($found) {
                    [$group, $c] = [$one, $found[Channels::choose($found)]];
                    break;
                }
            }
        }
        $why = $seed ? null : $core->tokens->overLimit($user->id, $group);
        if ($why !== null) {
            return $this->desk->sorry(429, 'rate_limit_exceeded', $why);
        }
        if ($c === null) {
            return $this->desk->sorry(503, 'model_not_found', 'Model ' . $model . ' is not configured for any group available to this request');
        }
        if ($c->origin() === '' or !Call::clean(trim($c->key))) {
            return self::error(5, 'create_request_failed');
        }
        $call = ($seed ? Call::get($c->origin() . $path) : new Call($c->origin() . $path, $this->body($form)))->with('mj-api-secret', trim($c->key))->via($c);
        if ($seed) {
            [$status, $reply] = Desk::ask($call, 60);

            return self::lost($status, $reply) ?? new Reply($status, $reply);
        }
        $price = $this->shelf->price($model);
        if ($price === null) {
            return self::error(4, 'Model ' . $model . ' has no price');
        }
        [$factor, $special] = $this->shelf->factor($user->group, $group);
        $paid = $action !== 'INPAINT' && $action !== 'CUSTOM_ZOOM';
        $cost = Shelf::quota($price * $factor);
        try {
            // Luôn lấy từ số dư, không lấy từ gói đăng ký
            $hold = $core->funds->setAsideBalance($user, $token, $paid ? $cost : 0, $this->desk->rid);
        } catch (Refused) {
            return self::error(4, 'quota_not_enough');
        }
        [$status, $reply] = Desk::ask($call, 60);
        $lost = self::lost($status, $reply);
        if ($lost !== null) {
            $this->shelf->dropHold($hold, $user->id, $token->id, $this->desk->rid);

            return $lost;
        }

        return $this->end((object) ['userid' => $user->id, 'token' => $token->id, 'group' => $group, 'model' => $model, 'action' => $action, 'prompt' => $prompt, 'channel' => $c, 'path' => $path, 'cost' => $paid ? $cost : 0,
            'paid' => $paid, 'price' => $price, 'factor' => $factor, 'special' => $special, 'hold' => $hold], $status, $reply);
    }

    /**
     * Câu trả lời không dùng được, null là dùng được
     */
    private static function lost(int $status, string $reply): ?Reply
    {
        if (trim($reply) === '' or $status === 502 or $status === 504) {
            return self::error(5, trim($reply) === '' ? 'empty_response_body' : 'do_request_failed');
        }

        return json_decode($reply) instanceof \stdClass ? null : self::error(5, 'unmarshal_response_body_failed');
    }

    /**
     * Đơn không còn những thứ mà cấu hình giữ lại, không cho nhà cung cấp biết
     */
    private function body(\stdClass $form): string
    {
        $o = $this->core->options;
        $form = clone $form;
        if (!$o->on('MjAccountFilterEnabled')) {
            unset($form->accountFilter);
        }
        if (!$o->on('MjNotifyEnabled')) {
            unset($form->notifyHook);
        }
        if ($o->on('MjModeClearEnabled') and Look::text($form, 'prompt') !== '') {
            $form->prompt = str_replace(['--fast', '--relax', '--turbo'], '', $form->prompt);
        }

        return Field::encode($form);
    }

    /**
     * Lưu tác vụ, tính tiền và trả lời người gọi
     */
    private function end(\stdClass $o, int $status, string $reply): Reply
    {
        $heard = json_decode($reply);
        $code = (int) Look::number($heard, 'code');
        $props = Look::object($heard, 'properties');
        $about = Look::text($heard, 'description');
        // Tải ảnh lên trả về một danh sách, sau đó không còn gì để hỏi
        $id = Look::text($heard, 'result');
        $accepted = in_array($code, [1, 21, 22], true);
        $paid = $o->paid && $status === 200 && $accepted;
        $cost = $paid ? $o->cost : 0;
        $now = self::ms();
        [$state, $progress, $start, $finish, $told] = ['', '0%', 0, 0, $reply];
        if ($code === 21) {
            // Nhà cung cấp đã có sẵn tác vụ này
            $state = Look::text($props, 'status');
            $state === 'SUCCESS' && [$progress, $start, $finish] = ['100%', $now, $now];
        }
        if ($code === 22 or ($code === 21 and $o->paid)) {
            $told = str_replace(['"code":' . $code, '"code": ' . $code], ['"code":1', '"code": 1'], $told);
        }
        if ($code === 1 and $o->action === 'UPLOAD') {
            [$progress, $state] = ['100%', 'SUCCESS'];
        }
        $o->action === 'SWAP_FACE' && $start = $now;
        // Đơn bị từ chối thì kết thúc luôn, không hỏi mãi về nó
        $accepted || [$progress, $state] = ['100%', 'FAILURE'];
        $sql = $this->core->sql;
        $two = fn (float $n) => number_format($n, 2, '.', '');
        $sql->atomic(function () use ($o, $sql, $code, $state, $progress, $start, $finish, $id, $about, $props, $accepted, $paid, $cost, $now, $two) {
            $this->core->funds->settle($o->hold, $o->userid, $o->token, $cost, $this->desk->rid, $paid ? 1 : 0);
            $sql->insert($this->table, [
                'code' => $code === 21 && $state === 'SUCCESS' ? 1 : $code, 'userid' => $o->userid, 'action' => $o->action, 'mj_id' => $id, 'prompt' => $o->prompt, 'prompt_en' => '', 'description' => $about, 'state' => '',
                'submit_time' => $now, 'start_time' => $start, 'finish_time' => $finish, 'image_url' => Look::text($props, 'imageUrl'), 'video_url' => '', 'video_urls' => '', 'status' => $state, 'progress' => $progress,
                'fail_reason' => $accepted ? '' : $about, 'channel_id' => $o->channel->id, 'quota' => $cost, 'buttons' => '', 'properties' => '', 'token_id' => $o->token
            ]);
            if (!$paid) {
                return;
            }
            $this->shelf->countChannel($o->channel->id, $cost);
            $sql->exec('UPDATE ' . $this->core->table . '_relay_hits SET ok=1 WHERE userid=? AND ok=0 ORDER BY id DESC LIMIT 1', [$o->userid]);
            if ($this->core->options->on('LogConsumeEnabled')) {
                $this->shelf->log([
                    'userid' => $o->userid, 'token_id' => $o->token, 'channel_id' => $o->channel->id, 'model_name' => $o->model, 'quota' => $cost, 'grp' => $o->group, 'request_id' => $this->desk->rid, 'ip' => $this->core->ip,
                    'content' => 'Model fixed price ' . $two($o->price) . ', group ratio ' . $two($o->factor) . ', action ' . $o->action . ($o->action === 'SWAP_FACE' ? '' : ', ID ' . $id),
                    'other' => ['model_price' => $o->price, 'group_ratio' => $o->factor] + ($o->special === null ? [] : ['user_group_ratio' => $o->special]) + ['request_path' => $o->path, 'admin_info' => ['use_channel' => [(string) $o->channel->id]]]
                ]);
            }
        });
        $this->core->billing->settleIfDue($o->userid);
        $paid && $this->core->notices->low($o->userid, $o->hold, 0, $cost);
        // Mã 3 nói nhà cung cấp không còn tài khoản nào để vẽ
        if ($code === 3 and $this->core->options->on('AutomaticDisableChannelEnabled')
            and $sql->exec('UPDATE ' . $this->core->table . '_channels SET status=3 WHERE id=? AND auto_ban=1 AND status=1', [$o->channel->id])) {
            $this->core->channels->forget();
            $this->core->tell('channel_off', ['id' => $o->channel->id, 'why' => 'No available account instance']);
        }

        return new Reply($status, $told);
    }

    /**
     * GET /mj/image/:id: tấm ảnh, không lộ địa chỉ thật. Ai biết mã thì xem được
     */
    public function picture(string $id): Reply|Call
    {
        $d = $id === '' ? null : ($this->rows('WHERE mj_id=? ORDER BY id LIMIT 1', [$id])[0] ?? null);
        if ($d === null) {
            return Reply::json(400, ['error' => 'midjourney_task_not_found']);
        }

        return Files::outside($this->core, $d['image_url']) ?? Reply::json(403, ['error' => 'request blocked']);
    }

    // Tin về tác vụ

    /**
     * Mỗi kênh một câu hỏi về mọi ảnh đang vẽ ở đó
     *
     * @return array<int, array{0: Call, 1: \Closure}>
     */
    public function questions(): array
    {
        $by = [];
        foreach ($this->rows('WHERE ' . self::OPEN . ' ORDER BY id') as $d) {
            if ($d['mj_id'] === '') {
                $this->fail($d, $d['fail_reason'], '');
            } else {
                $by[$d['channel_id']][] = $d;
            }
        }
        $out = [];
        foreach ($by as $id => $list) {
            $c = $this->core->channels->find($id);
            if ($c === null or !Call::clean(trim($c->key))) {
                foreach ($list as $d) {
                    $this->fail($d, 'Failed to get the channel information. Please contact the administrator', '');
                }
                continue;
            }
            $call = (new Call($c->origin() . '/mj/task/list-by-condition', Field::encode(['ids' => array_column($list, 'mj_id')])))->with('mj-api-secret', trim($c->key))->via($c);
            $out[] = [$call, function (int $status, string $reply) use ($id) {
                $status === 200 && $this->hear($id, json_decode($reply));
            }];
        }

        return $out;
    }

    private function hear(int $channel, mixed $list): void
    {
        foreach (is_array($list) ? $list : [] as $n) {
            if (Look::text($n, 'id') === '') {
                continue;
            }
            foreach ($this->rows('WHERE mj_id=? AND channel_id=? AND ' . self::OPEN, [Look::text($n, 'id'), $channel]) as $d) {
                $this->news($d, $n);
            }
        }
    }

    private function news(array $d, \stdClass $n): void
    {
        [$why, $status, $progress, $english] = [Look::text($n, 'failReason'), Look::text($n, 'status'), Look::text($n, 'progress'), Look::text($n, 'promptEn')];
        if (self::ms() - $d['submit_time'] > 3600000 and $progress !== '100%') {
            [$why, $status] = ['Upstream task timed out (over 1 hour)', 'FAILURE'];
        }
        if (($progress !== '100%' and $why !== '') or ($progress === '100%' and $status === 'FAILURE')) {
            $this->fail($d, $why, $english);

            return;
        }
        $kept = function (string $name) use ($n) {
            $v = Look::at($n, $name);

            return $v === null || $v === [] ? '' : Field::encode($v);
        };
        $set = [
            'code' => 1, 'progress' => $progress, 'prompt_en' => $english, 'state' => Look::text($n, 'state'), 'submit_time' => (int) Look::number($n, 'submitTime') ?: $d['submit_time'], 'start_time' => (int) Look::number($n, 'startTime'),
            'finish_time' => (int) Look::number($n, 'finishTime'), 'image_url' => Look::text($n, 'imageUrl'), 'status' => $status, 'video_url' => Look::text($n, 'videoUrl'), 'video_urls' => $kept('videoUrls'),
            'buttons' => $kept('buttons') ?: $d['buttons'], 'properties' => $kept('properties') ?: $d['properties']
        ];
        $this->core->sql->exec('UPDATE ' . $this->table . ' SET ' . implode('=?, ', array_keys($set)) . '=? WHERE id=? AND ' . self::OPEN, [...array_values($set), $d['id']]);
    }

    /**
     * Kết thúc một tác vụ hỏng và trả lại tiền, chỉ một lần
     */
    private function fail(array $d, string $why, string $english): void
    {
        $this->core->sql->atomic(function () use ($d, $why, $english) {
            $n = $this->core->sql->exec('UPDATE ' . $this->table . " SET code=1, status='FAILURE', progress='100%', fail_reason=?, prompt_en=?, quota=0, finish_time=? WHERE id=? AND " . self::OPEN, [$why, $english ?: $d['prompt_en'], $d['finish_time'] ?: self::ms(), $d['id']]);
            if ($n === 1 and $d['quota'] > 0) {
                $this->core->funds->amend($d['userid'], $d['token_id'], 0, -$d['quota']);
                $this->shelf->countChannel($d['channel_id'], -$d['quota']);
                $this->shelf->log([
                    'type' => Books::REFUND, 'userid' => $d['userid'], 'token_id' => $d['token_id'], 'channel_id' => $d['channel_id'], 'model_name' => self::model($d['action']), 'quota' => $d['quota'],
                    'other' => ['task_id' => $d['mj_id'], 'reason' => 'Composition failed']
                ]);
            }
        });
        $this->core->billing->returnDue($d['userid']);
    }
}
