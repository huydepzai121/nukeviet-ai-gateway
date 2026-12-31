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

use NukeViet\Module\aigateway\Js\Plugin;
use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Core;

/**
 * Hỏi nhà cung cấp xem các tác vụ đã giao tới đâu, mỗi 15 giây khi còn tác vụ. Việc chạy sau khi đã trả lời một yêu cầu,
 * hoặc do trình lập lịch của NukeViet gọi. Mỗi lúc chỉ có một nơi hỏi
 */
final class Chase
{
    private const MOST_TASKS = 1000;
    private const ROUND_SECONDS = 15;
    private const ASK_SECONDS = 15;
    /** Số câu hỏi gửi cùng lúc */
    private const AT_ONCE = 20;
    /** Tác vụ còn chạy sau ba ngày thì coi như hỏng */
    private const LONGEST = 259200;

    private Gears $gears;
    private Shelf $shelf;
    /** @var array<string, Plugin> */
    private array $ready = [];

    public function __construct(private Core $core)
    {
        $this->gears = new Gears($core);
        $this->shelf = new Shelf($core);
    }

    /**
     * Tới lượt hỏi chưa, và có gì để hỏi không
     */
    public function due(): bool
    {
        $last = $this->core->options->get('kept.chase');
        if (time() - (int) $last < self::ROUND_SECONDS) {
            return false;
        }
        $drawings = $this->core->table . '_drawings';
        if (!$this->core->sql->val('SELECT EXISTS(SELECT 1 FROM ' . $this->shelf->table . ' WHERE ' . Shelf::OPEN . ") OR EXISTS(SELECT 1 FROM " . $drawings . " WHERE progress<>'100%')")) {
            return false;
        }

        // Nhiều yêu cầu cùng thấy tới giờ thì chỉ một yêu cầu đổi được dòng này
        return $this->core->sql->exec('UPDATE ' . $this->core->table . "_options SET value=? WHERE name='kept.chase' AND value=?", [(string) time(), $last]) === 1;
    }

    public function run(): void
    {
        $lock = 'aigw_chase_' . md5($this->shelf->table . NV_ROOTDIR);
        if ((int) $this->core->sql->val('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return;
        }
        ignore_user_abort(true);
        set_time_limit(0);
        try {
            $this->core->channels->forget();
            $this->round();
        } finally {
            $this->core->sql->val('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function round(): void
    {
        $asks = (new Drawings($this->core, null))->questions();
        foreach ($this->shelf->open(self::MOST_TASKS) as $t) {
            if (time() - $t->submit_time > self::LONGEST) {
                $this->shelf->fail($t, 'Task timed out');
                continue;
            }
            $c = $this->core->channels->find($t->channel_id);
            if ($c === null) {
                $this->shelf->fail($t, 'Failed to get channel info, channel ID: ' . $t->channel_id);
                continue;
            }
            if ($t->isSora()) {
                Call::clean(trim($c->key)) && $asks[] = [Call::get($c->origin() . '/v1/videos/' . rawurlencode($t->upstream_id), trim($c->key))->via($c), fn (int $s, string $r) => Clips::hear($this->shelf, $t, $s, $r)];
                continue;
            }
            $call = $this->question($t, $c);
            $call && $call->via($c) && $asks[] = [$call, fn (int $s, string $r) => $this->hear($t, $c, $s, $r)];
        }
        self::ask($asks);
    }

    /**
     * Gửi nhiều câu hỏi song song, có câu trả lời nào thì xử lý câu đó
     *
     * @param array<int, array{0: Call, 1: \Closure}> $asks
     */
    private static function ask(array $asks): void
    {
        $many = curl_multi_init();
        $going = [];
        while ($asks or $going) {
            while ($asks and count($going) < self::AT_ONCE) {
                [$call, $told] = array_shift($asks);
                $ch = $call->handle(5, self::ASK_SECONDS);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_multi_add_handle($many, $ch);
                $going[spl_object_id($ch)] = [$ch, $told];
            }
            curl_multi_exec($many, $running);
            while ($done = curl_multi_info_read($many)) {
                $ch = $done['handle'];
                $told = $going[spl_object_id($ch)][1];
                $lost = $done['result'] !== CURLE_OK;
                [$status, $reply] = [$lost ? 502 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $lost ? '' : (string) curl_multi_getcontent($ch)];
                curl_multi_remove_handle($many, $ch);
                unset($going[spl_object_id($ch)]);
                try {
                    $told($status, $reply);
                } catch (\Throwable $e) {
                    trigger_error('AI Gateway: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), E_USER_WARNING);
                }
            }
            $running && curl_multi_select($many, 0.5);
        }
        curl_multi_close($many);
    }

    // Tác vụ do plugin lo

    /**
     * @throws Trouble
     */
    private function plugin(Gear $g): Plugin
    {
        return $this->ready[$g->key] ??= $this->gears->start($g->key, $g->row);
    }

    private function batch(Task $t, Channel $c): array
    {
        return ['baseUrl' => $c->origin(), 'tasks' => [$t->question($c)]] + Task::keysOf($c);
    }

    private function question(Task $t, Channel $c): ?Call
    {
        $g = $this->gears->find($t->plugin);
        if ($g === null) {
            return null;
        }
        try {
            $p = $this->plugin($g);
        } catch (Trouble) {
            return null;
        }
        try {
            $about = $t->question($c);
            $plan = Look::text($g->meta, 'fetchMode') === 'batch' ? $p->ask('buildBatchQueryRequest', $this->batch($t, $c), [$about]) : $p->ask('buildQueryRequest', $about);
            $call = $g->callOf($plan, $c->origin(), 'GET');
        } catch (Trouble $e) {
            $call = $e->getMessage();
        }
        if ($call instanceof Call) {
            return $call;
        }
        $this->shelf->countFailure($t);

        return null;
    }

    private function hear(Task $t, Channel $c, int $status, string $reply): void
    {
        if ($status === 404 or $status === 410) {
            $this->shelf->fail($t, 'Upstream task not found');

            return;
        }
        $g = $this->gears->find($t->plugin);
        if ($g === null) {
            return;
        }
        $told = null;
        $heard = Orders::asJson($reply);
        $batch = Look::text($g->meta, 'fetchMode') === 'batch';
        if (!in_array($status, [401, 403, 429], true) and $status < 500) {
            $head = ['status' => $status, 'statusCode' => $status, 'headers' => new \stdClass()];
            try {
                $p = $this->plugin($g);
                $told = $batch ? $p->ask('parseBatchResult', $this->batch($t, $c), $heard, $head) : $p->ask('parseTaskResult', $t->question($c), $heard, $head);
            } catch (Trouble) {
            }
        }
        if ($batch and is_array($told)) {
            $mine = array_values(array_filter($told, fn ($one) => Look::text($one, 'taskId') === $t->upstream_id));
            if (!$mine) {
                // Nhà cung cấp bỏ sót tác vụ này trong danh sách, lượt sau hỏi lại
                return;
            }
            $told = $mine[0];
        }
        $state = strtoupper(trim(Look::text($told, 'status')));
        if (!in_array($state, ['NOT_START', 'SUBMITTED', 'QUEUED', 'IN_PROGRESS', 'SUCCESS', 'FAILURE'], true)) {
            $this->shelf->countFailure($t);

            return;
        }
        $data = Shelf::encode($batch ? Look::at($told, 'data') ?? $heard : $heard);
        // Kết quả nằm ngay trong câu trả lời thì quá lớn để giữ
        $data = strlen($data) < Orders::MOST_KEPT ? $data : 'null';
        if ($state === 'FAILURE') {
            $this->shelf->fail($t, Look::text($told, 'reason') ?: 'task failed', $data);

            return;
        }
        $memory = Shelf::encode(Look::at($told, 'state'));
        $values = [
            'data' => $data, 'state' => $memory === '' || strlen($memory) > Orders::MOST_KEPT ? $t->state : $memory,
            'start_time' => ($state === 'IN_PROGRESS' || $state === 'SUCCESS') && $t->start_time === 0 ? time() : $t->start_time, 'failures' => 0
        ];
        if ($state !== 'SUCCESS') {
            $this->shelf->change($t, ['status' => $state, 'progress' => Look::text($told, 'progress') ?: (['SUBMITTED' => '10%', 'QUEUED' => '20%', 'IN_PROGRESS' => '30%'][$state] ?? $t->progress)] + $values);

            return;
        }
        $url = Look::text($told, 'url');
        $values['result_url'] = $url === '' || str_starts_with($url, 'data:') ? $this->shelf->videoUrl($t->task_id) : $url;
        [$quota, $why] = $this->byTokens($t, $this->plugin($g), $c, $told, $heard) ?? [$t->quota, ''];
        $this->shelf->finish($t, $values, $quota, $why);
    }

    /**
     * Giá theo số token mà nhà cung cấp báo khi xong, cho model không có giá mỗi lượt
     *
     * @return array{0: int, 1: string}|null Quota và lời giải thích, null là giữ giá lúc giao
     */
    public function byTokens(Task $t, Plugin $p, Channel $c, mixed $told, mixed $body): ?array
    {
        $price = $this->core->prices->find($t->origin_model);
        if ($price === null or $price->perCall >= 0 or $price->model <= 0 or $price->kind !== '') {
            return null;
        }
        $tokens = Look::number($told, 'totalTokens') ?: Look::number($told, 'completionTokens');
        if ($p->has('extractUsageOnComplete')) {
            try {
                $facts = $p->ask('extractUsageOnComplete', $t->question($c), $told, $body);
                foreach (['completionTokens', 'totalTokens', 'upstreamUnits'] as $name) {
                    $tokens = Look::number($facts, $name) > 0 ? Look::number($facts, $name) : $tokens;
                }
            } catch (Trouble) {
            }
        }
        if ($tokens <= 0) {
            return null;
        }
        $rest = array_product($t->ratios());
        $two = fn (float $n, int $most = 2) => number_format($n, $most, '.', '');

        return [(int) min($tokens * $price->model * $t->factor * $rest, 2000000000), 'Recalculated from tokens: tokens ' . (int) $tokens . ', model ratio ' . $two($price->model) . ', group ratio ' . $two($t->factor) . ', other multiplier ' . $two($rest, 4)];
    }
}
