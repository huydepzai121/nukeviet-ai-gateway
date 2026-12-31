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
use NukeViet\Module\aigateway\Console\Reply;
use NukeViet\Module\aigateway\Gateway\Limiter;
use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Core;

/**
 * Kết quả của tác vụ: liệt kê, xem tình trạng, và nơi lấy tệp
 */
final class Results
{
    public function __construct(private Desk $desk, private Core $core)
    {
    }

    /**
     * Cho console, nơi người xem đã đăng nhập nên không cần khóa
     */
    public static function forConsole(Core $core): self
    {
        return new self(new Desk($core, new Limiter($core->sql->db(), $core), [], '', 'GET'), $core);
    }

    /**
     * Lỗi về một kết quả: theo khuôn của console dưới /api/, theo khuôn của OpenAI ở nơi khác
     */
    private static function problem(bool $console, int $status, string $code, string $why): Reply
    {
        return Reply::json($status, $console ? ['success' => false, 'code' => $code, 'message' => $why] : ['error' => ['message' => $why, 'type' => $code, 'code' => $code]]);
    }

    private static function none(bool $console = false): Reply
    {
        return self::problem($console, 404, 'artifact_not_found', 'Task or artifact not found');
    }

    public static function lost(int $status): Reply
    {
        return $status === 404 || $status === 410 ? self::problem(false, 410, 'artifact_gone', 'Artifact content is no longer available') : self::problem(false, 502, 'artifact_upstream_error', 'Failed to fetch artifact content');
    }

    public static function pictureLost(int $status): Reply
    {
        return Reply::json($status < 400 || $status === 502 || $status === 504 ? 500 : $status, ['error' => 'http_get_image_failed']);
    }

    private static function refuse(int $status, string $why): Reply
    {
        return Reply::json($status, ['error' => ['message' => $why, 'type' => 'invalid_request_error']]);
    }

    /**
     * Các tệp mà plugin nói tác vụ đã làm ra
     *
     * @return array<int, array{key: string, type: string, mime: string}>
     */
    public function pieces(Task $t): array
    {
        $g = $t->isDone() ? $this->desk->gears->find($t->plugin) : null;
        if ($g === null) {
            return [];
        }
        try {
            $p = $this->desk->start($g);
            $list = $p->has('listArtifacts') ? $p->ask('listArtifacts', $t->artifact()) : [];
        } catch (Trouble) {
            return [];
        }
        $out = [];
        foreach (is_array($list) ? $list : [] as $one) {
            $key = Look::text($one, 'key');
            $key === '' || str_contains($key, '/') || $out[] = ['key' => $key, 'type' => Look::text($one, 'type'), 'mime' => Look::text($one, 'mimeType')];
        }

        return $out;
    }

    /**
     * Danh sách kết quả, cho console hoặc cho người gọi bằng khóa
     */
    public function list(Member $user, string $id, bool $console): Reply
    {
        $t = $console && $user->isAdmin() ? $this->desk->shelf->named($id) : $this->desk->shelf->owned($id, $user->id);
        if ($t === null) {
            return self::none($console);
        }
        $items = [];
        foreach ($t->isSora() && $t->isDone() ? [['key' => 'video', 'type' => 'video', 'mime' => '']] : ($t->isSora() ? [] : $this->pieces($t)) as $p) {
            $items[] = ['key' => $p['key'], 'type' => $p['type']] + ($p['mime'] === '' ? [] : ['mime_type' => $p['mime']]) + ['content_url' => $this->desk->shelf->resultUrl($id, $p['key'])];
        }
        $out = ['task_id' => $id, 'artifacts' => $items];

        return $console ? Reply::data($out) : Reply::json(200, $out);
    }

    /**
     * GET /v1/tasks/:id
     */
    public function state(Member $user, string $id): Reply
    {
        $t = $this->desk->shelf->owned($id, $user->id);

        return $t === null ? self::refuse(404, 'Task not found') : Reply::json(200, [
            'task_id' => $t->task_id, 'platform' => $t->platform, 'status' => $t->status, 'progress' => $t->progress, 'fail_reason' => $t->fail_reason, 'created_at' => $t->created_at, 'finished_at' => $t->finish_time
        ]);
    }

    /**
     * Tệp của một tác vụ
     *
     * @param string $key Kết quả nào, rỗng là video chính
     */
    public function content(string $id, string $key): Reply|Call
    {
        $sealed = Sight::lists($this->desk->query)['access'][0] ?? '';
        $whole = $key === '';
        if ($sealed !== '' and !$whole) {
            $t = hash_equals($this->desk->shelf->seal($id, $key), $sealed) ? $this->desk->shelf->named($id) : null;
            if ($t === null or $this->core->members->find($t->userid)?->status !== 1) {
                return self::none();
            }
        } else {
            $t = $this->desk->shelf->owned($id, $this->desk->caller()[1]->id);
        }
        if ($t === null) {
            return $whole ? self::refuse(404, 'Task not found') : self::none();
        }
        if (!$t->isDone()) {
            return $whole ? self::refuse(400, 'Task is not completed yet, current status: ' . $t->status) : self::problem(false, 409, 'artifact_not_ready', 'Task artifacts are not ready');
        }
        if (!$t->isSora()) {
            return $this->pieceCall($t, $key) ?? self::none();
        }
        if (!$whole and $key !== 'video') {
            return self::none();
        }
        $c = $this->core->channels->find($t->channel_id);
        if ($c === null or !Call::clean(trim($c->key))) {
            return self::lost(502);
        }

        return Call::get($c->origin() . '/v1/videos/' . rawurlencode($t->upstream_id) . '/content', trim($c->key))->via($c);
    }

    /**
     * Nhờ plugin nói lấy một kết quả ở đâu
     */
    private function pieceCall(Task $t, string $key): ?Call
    {
        $list = $this->pieces($t);
        if ($key === '') {
            // Không nói lấy gì thì là video sau cùng, không có video thì là tệp đầu
            $videos = array_filter($list, fn ($p) => $p['type'] === 'video');
            $key = ($videos ? end($videos) : ($list[0] ?? ['key' => '']))['key'];
        }
        $g = $this->desk->gears->find($t->plugin);
        $c = $this->core->channels->find($t->channel_id);
        if ($key === '' or !in_array($key, array_column($list, 'key'), true) or $g === null or $c === null) {
            return null;
        }
        try {
            $plan = $this->desk->start($g)->ask('buildContentRequest', $t->artifact() + [
                'upstreamTaskId' => $t->upstream_id, 'artifactKey' => $key, 'baseUrl' => $c->origin(), 'clientRequest' => ['method' => 'GET', 'headers' => new \stdClass()]
            ] + Task::keysOf($c));
        } catch (Trouble) {
            return null;
        }
        if (Look::at($plan, 'credentialless') === true) {
            return (array) Look::object($plan, 'headers') || Look::at($plan, 'body') !== null ? null : Files::outside($this->core, Look::text($plan, 'url'));
        }
        $call = $g->callOf($plan, $c->origin(), 'GET');

        return $call instanceof Call ? $call : null;
    }
}
