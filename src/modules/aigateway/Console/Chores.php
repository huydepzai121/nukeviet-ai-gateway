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

use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Pool;

/**
 * Việc chạy nền của cổng: thử kênh, hỏi số dư, dò model mới, dọn nhật ký. Việc chạy sau khi đã trả lời xong một yêu cầu,
 * hoặc khi trình lập lịch của NukeViet gọi tới. Mỗi lúc chỉ có một nơi chạy
 */
final class Chores
{
    /** Số dòng nhật ký xóa mỗi lượt, giữa các lượt nghỉ một chút để cổng vẫn trả lời nhanh */
    private const CLEAN_BATCH = 20000;
    /** Giây giữa hai lần dò model của mọi kênh, và ít nhất giữa hai lần của một kênh */
    private const CHECK_EVERY = 1800;
    private const CHECK_GAP = 300;
    /** Không báo lại cùng một kết quả trong thời gian này */
    private const QUIET = 86400;

    private string $table;

    public function __construct(private App $app)
    {
        $this->table = $app->table . '_system_tasks';
    }

    // Hàng đợi

    public function active(string $type): ?array
    {
        return $this->app->sql->row('SELECT * FROM ' . $this->table . " WHERE type=? AND status IN ('pending', 'running') ORDER BY id DESC LIMIT 1", [$type]);
    }

    /**
     * Xếp một việc, trừ khi việc cùng loại đang chờ hoặc đang chạy
     *
     * @return array{0: array, 1: bool} Việc và nó có phải việc mới không
     */
    public function queue(string $type, array $payload = []): array
    {
        $old = $this->active($type);
        if ($old !== null) {
            return [$old, false];
        }
        $now = time();
        $id = $this->app->sql->insert($this->table, [
            'task_id' => 'systask_' . Text::random(32), 'type' => $type, 'status' => 'pending', 'payload' => $payload ? Reply::encode($payload) : '', 'state' => '', 'result' => '', 'error' => '', 'created_at' => $now, 'updated_at' => $now
        ]);
        $this->app->afterReply = true;

        return [$this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE id=?', [$id]), true];
    }

    private function begin(array $c, int $total): void
    {
        $this->app->sql->exec('UPDATE ' . $this->table . " SET status='running', locked_by=? WHERE id=?", [Nodes::name(), $c['id']]);
        $this->progress($c, 0, $total);
    }

    private function progress(array $c, int $done, int $total): void
    {
        $state = ['total' => $total, 'processed' => $done, 'progress' => $total <= 0 ? 100 : min(intdiv($done * 100, $total), 100), 'remaining' => max($total - $done, 0)];
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET state=?, updated_at=? WHERE id=?', [Reply::encode($state), time(), $c['id']]);
    }

    private function end(array $c, array $result, string $error = ''): void
    {
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET status=?, result=?, error=?, updated_at=? WHERE id=?', [$error === '' ? 'succeeded' : 'failed', $result ? Reply::encode($result) : '', $error, time(), $c['id']]);
    }

    public static function json(array $c): array
    {
        $raw = fn (string $text) => $text === '' ? null : json_decode($text);

        return ['id' => (int) $c['id'], 'task_id' => $c['task_id'], 'type' => $c['type'], 'status' => $c['status']]
            + (in_array($c['status'], ['pending', 'running'], true) ? ['active_key' => $c['type']] : [])
            + ['payload' => $raw($c['payload']), 'state' => $raw($c['state']), 'result' => $raw($c['result']), 'error' => $c['error'], 'locked_by' => $c['locked_by'], 'created_at' => (int) $c['created_at'], 'updated_at' => (int) $c['updated_at']];
    }

    // Câu trả lời cho console

    private static function brief(array $c): array
    {
        return ['task_id' => $c['task_id'], 'status' => $c['status']];
    }

    public function testAll(): Reply
    {
        [$c, $new] = $this->queue('channel_test', ['mode' => 'scheduled_all', 'notify' => true]);

        return $new ? Reply::data(self::brief($c)) : Reply::refuse('A channel test task is already running or queued. Cannot start this manual task', 409);
    }

    public function weighAll(): Reply
    {
        [$c, $new] = $this->queue('channel_balance');

        return Reply::data(['started' => $new] + self::brief($c), $new ? 'Balance update started in the background' : 'A balance update is already running');
    }

    public function weighing(string $id): Reply
    {
        $c = $this->app->sql->row('SELECT * FROM ' . $this->table . " WHERE task_id=? AND type='channel_balance'", [$id]);

        return $c === null ? Reply::refuse('Balance update task not found') : Reply::data(self::brief($c) + ['state' => $c['state'] === '' ? null : json_decode($c['state']), 'error' => $c['error']]);
    }

    public function detectAll(): Reply
    {
        [$c, $new] = $this->queue('model_update', ['manual' => true]);

        return $new ? Reply::data(self::brief($c)) : Reply::json(409, ['success' => false, 'message' => 'A model update task is already running or queued. Cannot start this manual task', 'data' => self::brief($c) + ['type' => 'model_update']]);
    }

    public function cleanLogs(): Reply
    {
        $before = $this->app->req->queryInt('target_timestamp');
        if ($before <= 0) {
            return Reply::refuse('target timestamp is required');
        }

        return Reply::data(self::json($this->queue('log_cleanup', ['target_timestamp' => $before, 'batch_size' => self::CLEAN_BATCH])[0]));
    }

    /**
     * Điều kiện của danh sách việc
     *
     * @return array{0: string[], 1: array}
     */
    private function filters(bool $history): array
    {
        $q = $this->app->req;
        $where = $args = [];
        $bad = fn () => Stop::refuse('invalid system task filters', 400);
        $scope = $history ? 'history' : $q->query('scope');
        match ($scope) {
            '' => null,
            'active' => $where[] = "status IN ('pending', 'running')",
            'history' => $where[] = "status IN ('succeeded', 'failed')",
            default => $bad()
        };
        $status = $q->query('status');
        in_array($status, ['', 'pending', 'running', 'succeeded', 'failed'], true) || $bad();
        strlen($q->query('type')) > 64 && $bad();
        foreach (['status', 'type'] as $name) {
            if ($q->query($name) !== '') {
                $where[] = $name . '=?';
                $args[] = $q->query($name);
            }
        }

        return [$where, $args];
    }

    public function list(): Reply
    {
        [$where, $args] = $this->filters(false);
        $from = ' FROM ' . $this->table . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $offset = $this->app->req->queryInt('offset');
        $limit = $this->app->req->queryInt('limit');
        if ($offset < 0) {
            return Reply::refuse('invalid system task filters', 400);
        }
        $rows = $this->app->sql->all('SELECT *' . $from . ' ORDER BY id DESC LIMIT ' . ($limit <= 0 ? 20 : min($limit, 100)) . ' OFFSET ' . $offset, $args);

        return Reply::json(200, ['data' => array_map([self::class, 'json'], $rows), 'message' => '', 'success' => true, 'total' => (int) $this->app->sql->val('SELECT COUNT(*)' . $from, $args)]);
    }

    /**
     * Quên các việc đã xong. Việc mới nhất của mỗi loại được giữ vì nó cho biết khi nào tới lượt sau
     */
    public function forget(): Reply
    {
        [$where, $args] = $this->filters(true);

        return Reply::data(['deleted_count' => $this->drop($where, $args)]);
    }

    private function drop(array $where, array $args): int
    {
        $where[] = 'id NOT IN (SELECT id FROM (SELECT MAX(id) AS id FROM ' . $this->table . ' GROUP BY type) AS newest)';

        return $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE ' . implode(' AND ', $where), $args);
    }

    public function current(): Reply
    {
        $type = $this->app->req->query('type');
        if ($type === '') {
            return Reply::refuse('type is required');
        }
        $c = $this->active($type);

        return Reply::data($c === null ? null : self::json($c));
    }

    public function show(string $id): Reply
    {
        $c = $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE task_id=?', [$id]);

        return $c === null ? Reply::refuse('task not found', 404) : Reply::data(self::json($c));
    }

    // Chạy

    /**
     * Có việc cần làm ngay bây giờ không. Việc theo lịch được xem mỗi phút một lần
     */
    public function due(): bool
    {
        if ($this->app->afterReply) {
            return true;
        }
        $o = $this->app->options;
        $last = $o->get('kept.tick');
        if (time() - (int) $last < 60) {
            return false;
        }

        // Nhiều yêu cầu cùng thấy tới giờ thì chỉ một yêu cầu đổi được dòng này
        return $this->app->sql->exec('UPDATE ' . $this->app->table . "_options SET value=? WHERE name='kept.tick' AND value=?", [(string) time(), $last]) === 1;
    }

    /**
     * Làm mọi việc đang chờ hoặc tới lịch
     */
    public function run(): void
    {
        $lock = 'aigw_chores_' . md5($this->table . NV_ROOTDIR);
        if ((int) $this->app->sql->val('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return;
        }
        ignore_user_abort(true);
        set_time_limit(0);
        try {
            // Giữ được khóa thì không còn nơi nào khác đang chạy, việc dở là của lần bị ngắt. Dọn nhật ký thì làm tiếp được
            $this->app->sql->exec('UPDATE ' . $this->table . " SET status='failed', error='task lease expired', updated_at=? WHERE status='running' AND type<>'log_cleanup'", [time()]);
            $this->app->core->funds->returnStale();
            $this->app->core->prices->forget();
            $this->app->core->subs->tend();
            (new Plans($this->app))->collect();
            foreach (['cleanRecords', 'cleanLog', 'testChannels', 'weighChannels', 'checkModels', 'readPages'] as $job) {
                $this->app->core->channels->forget();
                $this->{$job}();
            }
        } finally {
            $this->app->sql->val('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function lastRun(string $type): int
    {
        return (int) $this->app->sql->val('SELECT COALESCE(MAX(created_at), 0) FROM ' . $this->table . ' WHERE type=?', [$type]);
    }

    private function cleanRecords(): void
    {
        if (time() - $this->lastRun('system_task_cleanup') < 86400) {
            return;
        }
        [$c] = $this->queue('system_task_cleanup');
        $this->begin($c, 0);
        $edge = time() - max($this->app->options->int('system_task_setting.retention_days'), 1) * 86400;
        $n = $this->drop(["status IN ('succeeded', 'failed')", 'updated_at < ?'], [$edge]);
        $this->progress($c, $n, $n);
        $this->end($c, ['deleted_count' => $n]);
    }

    private function cleanLog(): void
    {
        $c = $this->active('log_cleanup');
        if ($c === null) {
            return;
        }
        $edge = (int) (json_decode($c['payload'], true)['target_timestamp'] ?? 0);
        $state = json_decode($c['state'], true) ?: [];
        $table = $this->app->table . '_usage_logs';
        [$total, $done] = [(int) ($state['total'] ?? 0), (int) ($state['processed'] ?? 0)];
        if ($c['status'] === 'pending') {
            $total = (int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $table . ' WHERE created_at < ?', [$edge]);
            $this->begin($c, $total);
        }
        do {
            $n = $this->app->sql->exec('DELETE FROM ' . $table . ' WHERE created_at < ? LIMIT ' . self::CLEAN_BATCH, [$edge]);
            $done += $n;
            $this->progress($c, $done, max($total, $done));
            $n === self::CLEAN_BATCH && usleep(200000);
        } while ($n === self::CLEAN_BATCH);
        $this->end($c, ['deleted_count' => $done]);
    }

    private function testChannels(): void
    {
        $o = $this->app->options;
        $c = $this->active('channel_test');
        if ($c === null) {
            $every = max($o->float('monitor_setting.auto_test_channel_minutes'), 0.1) * 60;
            if (!$o->on('monitor_setting.auto_test_channel_enabled') or time() - $this->lastRun('channel_test') < $every) {
                return;
            }
            [$c] = $this->queue('channel_test');
        }
        $ask = json_decode($c['payload'], true) ?: [];
        $mode = ($ask['mode'] ?? '') ?: $o->get('monitor_setting.channel_test_mode');
        // Kênh tắt bằng tay thì để yên
        $list = $this->app->core->channels->select('WHERE ' . match ($mode) {
            'auto_ban_only' => 'status IN (1, 3) AND auto_ban=1',
            'passive_recovery' => 'status=3',
            default => 'status IN (1, 3)'
        } . ' ORDER BY id');
        $list = array_values(array_filter($list, fn (Channel $ch) => $ch->isUsable()));
        $sum = ['fine' => 0, 'bad' => 0, 'off' => 0, 'on' => 0];
        $this->begin($c, count($list));
        $done = 0;
        $jobs = array_map(function (Channel $ch) use ($c, $mode, $list, &$sum, &$done) {
            return function () use ($ch, $c, $mode, $list, &$sum, &$done) {
                $test = new ChannelTest($this->app->core);
                try {
                    $why = $test->run($ch);
                } catch (\Throwable $e) {
                    // Một kênh khai sai không được làm dừng cả lượt thử
                    trigger_error($e->getMessage(), E_USER_WARNING);
                    [$test->ms, $why] = [0, $e->getMessage()];
                }
                // Kênh chưa hỏi được, ví dụ không khai model nào, thì không nói gì về nhà cung cấp
                ++$sum[$test->ms === 0 ? 'bad' : $test->file($ch, $why, $mode)];
                $this->progress($c, ++$done, count($list));
            };
        }, $list);
        Pool::run($jobs, min(max($o->int('monitor_setting.channel_test_concurrency'), 1), 32));
        empty($ask['notify']) || $this->app->core->tell('channels_tested', $sum);
        $this->end($c, ['tested' => count($list), 'succeeded' => $sum['fine'] + $sum['on'], 'failed' => $sum['bad'] + $sum['off'], 'disabled' => $sum['off'], 'enabled' => $sum['on']]);
    }

    private function weighChannels(): void
    {
        $c = $this->active('channel_balance');
        if ($c === null) {
            return;
        }
        $list = array_values(array_filter($this->app->core->channels->select('WHERE status=1 ORDER BY id'), fn (Channel $ch) => Upstream::canWeigh($ch->type)));
        $up = new Upstream($this->app);
        $this->begin($c, count($list));
        foreach ($list as $i => $ch) {
            $told = $up->balance($ch);
            $up->fileBalance($ch->id, $told);
            if (is_float($told) and $told <= 0 and $this->app->sql->exec('UPDATE ' . $this->app->table . '_channels SET status=3 WHERE id=? AND auto_ban=1 AND status=1', [$ch->id])) {
                $this->app->core->tell('channel_off', ['id' => $ch->id, 'why' => 'Insufficient balance']);
            }
            $this->progress($c, $i + 1, count($list));
        }
        $this->end($c, ['queried' => count($list)]);
    }

    private function checkModels(): void
    {
        $c = $this->active('model_update');
        if ($c === null) {
            if (time() - $this->lastRun('model_update') < self::CHECK_EVERY) {
                return;
            }
            [$c] = $this->queue('model_update');
        }
        // Việc do người bấm: kênh vừa kiểm tra cũng kiểm tra lại, và không tự thêm model
        $manual = !empty(json_decode($c['payload'], true)['manual']);
        $list = array_values(array_filter($this->app->core->channels->select('WHERE status=1 ORDER BY id'), function (Channel $ch) use ($manual) {
            $w = Watch::read($ch->settings);

            return $w->on && ($manual || time() - $w->checked >= self::CHECK_GAP);
        }));
        [$up, $desk] = [new Upstream($this->app), new ChannelDesk($this->app)];
        $sum = ['checked_channels' => count($list), 'changed_channels' => 0, 'detected_add_models' => 0, 'detected_remove_models' => 0, 'failed_channels' => 0, 'auto_added_models' => 0];
        $names = ['lines' => [], 'new' => [], 'old' => [], 'lost' => []];
        $this->begin($c, count($list));
        foreach ($list as $i => $ch) {
            $told = $up->models($ch);
            $auto = $desk->fileModels($ch->id, $told, !$manual);
            $this->progress($c, $i + 1, count($list));
            if (is_string($told)) {
                ++$sum['failed_channels'];
                $names['lost'][] = $ch->id;
                continue;
            }
            $w = Watch::read((string) $this->app->core->channels->find($ch->id)?->settings);
            $add = count($w->found) + $auto;
            $sum['detected_add_models'] += $add;
            $sum['detected_remove_models'] += count($w->gone);
            $sum['auto_added_models'] += $auto;
            if ($add + count($w->gone) > 0) {
                ++$sum['changed_channels'];
                $names['lines'][] = '- ' . $ch->name . ' (+' . $add . ' / -' . count($w->gone) . ')';
            }
            $names['new'] = array_values(array_unique([...$names['new'], ...$w->found]));
            $names['old'] = array_values(array_unique([...$names['old'], ...$w->gone]));
        }
        $this->tellChanges($sum, $names);
        $this->end($c, $sum);
    }

    private function tellChanges(array $sum, array $names): void
    {
        if ($sum['changed_channels'] + $sum['failed_channels'] === 0) {
            return;
        }
        $mark = '|' . $sum['changed_channels'] . '|' . $sum['failed_channels'];
        $last = $this->app->options->get('kept.model_notice');
        if (str_ends_with($last, $mark) and time() - (int) $last < self::QUIET) {
            return;
        }
        $this->app->options->save(['kept.model_notice' => time() . $mark]);
        $this->app->core->tell('model_update', $sum + $names);
    }

    // Trang trạng thái Uptime Kuma hiện ở bảng điều khiển

    private function readPages(): void
    {
        $o = $this->app->options;
        $list = $o->on('console_setting.uptime_kuma_enabled') ? $o->json('list.uptime') : [];
        $out = [];
        foreach ($list as $p) {
            $base = rtrim(trim((string) ($p['url'] ?? '')), '/');
            $slug = (string) ($p['slug'] ?? '');
            $monitors = $base === '' || $slug === '' ? [] : self::monitors(self::fetch($base . '/api/status-page/' . rawurlencode($slug)), self::fetch($base . '/api/status-page/heartbeat/' . rawurlencode($slug)));
            $out[] = ['categoryName' => (string) ($p['category'] ?? ''), 'monitors' => $monitors];
        }
        $text = $out ? Reply::encode($out) : '';
        $text === $o->get('kept.uptime') || $o->save(['kept.uptime' => $text]);
    }

    private static function fetch(string $url): array
    {
        if (!preg_match('#^https?://#', $url)) {
            return [];
        }
        [$status, $body] = \NukeViet\Module\aigateway\Relay\Call::get($url)->send(10);

        return $status === 200 ? (array) json_decode($body, true) : [];
    }

    /**
     * Ghép trang trạng thái với nhịp của nó: tên, nhóm, lần cuối ra sao và tỷ lệ chạy trong một ngày
     */
    public static function monitors(array $page, array $beats): array
    {
        $out = [];
        foreach ((array) ($page['publicGroupList'] ?? []) as $g) {
            foreach ((array) ($g['monitorList'] ?? []) as $m) {
                $id = (int) ($m['id'] ?? 0);
                $line = (array) ($beats['heartbeatList'][$id] ?? []);
                $out[] = ['name' => (string) ($m['name'] ?? ''), 'uptime' => (float) ($beats['uptimeList'][$id . '_24'] ?? 0), 'status' => (int) (end($line)['status'] ?? 0), 'group' => (string) ($g['name'] ?? '')];
            }
        }

        return $out;
    }
}
