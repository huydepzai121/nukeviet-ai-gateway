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

/**
 * Nhật ký gọi API, tổng của nó và số liệu theo giờ cho bảng điều khiển
 */
final class Logbook
{
    /** Số dòng đọc mỗi lần khi xuất nhật ký */
    private const EXPORT_CHUNK = 2000;
    private const HOUR = 'created_at - created_at % 3600';

    private string $table;

    /**
     * @param Member|null $owner Chỉ xem nhật ký của người này, null là của mọi người
     */
    public function __construct(private App $app, private ?Member $owner)
    {
        $this->table = $app->table . '_usage_logs';
    }

    /**
     * Điều kiện lọc chung của danh sách và tổng
     *
     * @return array{0: string[], 1: array}
     */
    private function filters(bool $range): array
    {
        $q = $this->app->req;
        $where = $args = [];
        $add = function (string $sql, $value) use (&$where, &$args) {
            $where[] = $sql;
            $args[] = $value;
        };
        $all = $this->owner === null;
        $all || $add('l.userid=?', $this->owner->id);
        $q->query('model_name') === '' || $add("l.model_name LIKE ? ESCAPE '!'", Sql::like($q->query('model_name')));
        $q->query('token_name') === '' || $add('l.token_name=?', $q->query('token_name'));
        $all && $q->query('username') !== '' && $add('l.username=?', $q->query('username'));
        $q->query('group') === '' || $add('l.grp=?', $q->query('group'));
        $q->query('request_id') === '' || $add('l.request_id=?', $q->query('request_id'));
        $all && $q->queryInt('channel') > 0 && $add('l.channel_id=?', $q->queryInt('channel'));
        if ($range) {
            $q->queryInt('start_timestamp') > 0 && $add('l.created_at >= ?', $q->queryInt('start_timestamp'));
            $q->queryInt('end_timestamp') > 0 && $add('l.created_at <= ?', $q->queryInt('end_timestamp'));
        }

        return [$where, $args];
    }

    private static function where(array $where): string
    {
        return $where ? ' WHERE ' . implode(' AND ', $where) : '';
    }

    private function days(): int
    {
        return max($this->app->options->int('log_setting.max_range_days'), 1);
    }

    /**
     * Lý do không cho xem khoảng thời gian này, rỗng khi được
     */
    private function tooLong(): string
    {
        $from = $this->app->req->queryInt('start_timestamp');
        $to = $this->app->req->queryInt('end_timestamp');
        $end = $to > 0 ? min($to, time()) : time();

        return $from > 0 && $end - $from > $this->days() * 86400 ? 'The time range cannot exceed ' . $this->days() . ' days' : '';
    }

    private function rows(string $where, array $args, string $limit): array
    {
        return $this->app->sql->all('SELECT l.*, COALESCE(c.name, \'\') AS channel_name FROM ' . $this->table . ' l LEFT JOIN ' . $this->app->table . '_channels c ON c.id=l.channel_id' . $where . ' ORDER BY l.created_at DESC, l.id DESC' . $limit, $args);
    }

    private function json(array $l): array
    {
        $all = $this->owner === null;
        $other = $l['other'];
        if (!$all and $other !== '') {
            // Kênh nào và quản trị nào tham gia không phải việc của chủ tài khoản
            $o = json_decode($other);
            if ($o instanceof \stdClass) {
                unset($o->admin_info);
                $other = Reply::encode($o);
            }
        }

        return [
            'id' => (int) $l['id'], 'user_id' => (int) $l['userid'], 'created_at' => (int) $l['created_at'], 'type' => (int) $l['type'], 'content' => $l['content'],
            'username' => $l['username'], 'token_name' => $l['token_name'], 'model_name' => $l['model_name'], 'quota' => (int) $l['quota'], 'prompt_tokens' => (int) $l['prompt_tokens'],
            'completion_tokens' => (int) $l['completion_tokens'], 'use_time' => (int) $l['use_time'], 'is_stream' => (bool) $l['is_stream'], 'channel' => $all ? (int) $l['channel_id'] : 0,
            'channel_name' => $all ? $l['channel_name'] : '', 'token_id' => (int) $l['token_id'], 'group' => $l['grp'], 'ip' => $l['ip'], 'request_id' => $l['request_id'], 'other' => $other
        ];
    }

    public function list(): Reply
    {
        $why = $this->owner === null ? '' : $this->tooLong();
        if ($why !== '') {
            return Reply::refuse($why);
        }
        $page = new Page($this->app->req);
        [$where, $args] = $this->filters(true);
        if ($this->app->req->queryInt('type') > 0) {
            $where[] = 'l.type=?';
            $args[] = $this->app->req->queryInt('type');
        }
        $where = self::where($where);

        return $page->reply((int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->table . ' l' . $where, $args), array_map([$this, 'json'], $this->rows($where, $args, $page->limit())));
    }

    /**
     * Mọi nhật ký khớp, mỗi dòng một đối tượng JSON, dòng cuối là số dòng
     */
    public function export(): Reply
    {
        if ($this->owner !== null and !$this->owner->isAdmin() and !$this->app->options->on('log_setting.user_export_enabled')) {
            return Reply::refuse('Log export is disabled');
        }
        $why = $this->tooLong();
        if ($why !== '') {
            return Reply::refuse($why);
        }
        [$where, $args] = $this->filters(true);
        if ($this->app->req->queryInt('type') > 0) {
            $where[] = 'l.type=?';
            $args[] = $this->app->req->queryInt('type');
        }
        if ($this->app->req->queryInt('start_timestamp') <= 0) {
            $where[] = 'l.created_at >= ?';
            $args[] = time() - $this->days() * 86400;
        }

        return Reply::stream('application/x-ndjson; charset=utf-8', function () use ($where, $args) {
            $count = 0;
            $last = null;
            do {
                // Đi tiếp từ dòng cuối của lần trước để nhật ký lớn không phải đọc lại từ đầu
                $more = $last === null ? [] : ['(l.created_at < ? OR (l.created_at = ? AND l.id < ?))'];
                $rows = $this->rows(self::where([...$where, ...$more]), $last === null ? $args : [...$args, $last['created_at'], $last['created_at'], $last['id']], ' LIMIT ' . self::EXPORT_CHUNK);
                foreach ($rows as $row) {
                    echo Reply::encode($this->json($row)), "\n";
                }
                $count += count($rows);
                $last = end($rows);
            } while (count($rows) === self::EXPORT_CHUNK);
            echo Reply::encode(['success' => true, 'message' => '', 'data' => ['count' => $count]]), "\n";
        });
    }

    /**
     * Quota đã dùng trong khoảng đang chọn, số yêu cầu và token trong phút vừa qua
     */
    public function stat(): Reply
    {
        $why = $this->owner === null ? '' : $this->tooLong();
        if ($why !== '') {
            return Reply::refuse($why);
        }
        [$where, $args] = $this->filters(true);
        $quota = (int) $this->app->sql->val('SELECT COALESCE(SUM(l.quota), 0) FROM ' . $this->table . ' l' . self::where([...$where, 'l.type=' . Books::CONSUME]), $args);
        [$where, $args] = $this->filters(false);
        $rate = $this->app->sql->row('SELECT COUNT(*) AS rpm, COALESCE(SUM(l.prompt_tokens + l.completion_tokens), 0) AS tpm FROM ' . $this->table . ' l' . self::where([...$where, 'l.type=' . Books::CONSUME, 'l.created_at >= ?']), [...$args, time() - 60]);

        return Reply::data(['quota' => $quota, 'rpm' => (int) $rate['rpm'], 'tpm' => (int) $rate['tpm']]);
    }

    /**
     * Mức dùng theo giờ và model, hoặc theo giờ và người dùng
     */
    public function hourly(bool $byUser = false): Reply
    {
        $q = $this->app->req;
        if (!$this->app->options->on('DataExportEnabled')) {
            return Reply::data([]);
        }
        $where = ['type=' . Books::CONSUME, 'created_at >= ?', 'created_at < ?'];
        // Giờ của một dòng là mốc đầu giờ, nên cận trên lấy hết giờ chứa nó
        $from = $q->queryInt('start_timestamp');
        $to = $q->queryInt('end_timestamp');
        $args = [(int) ceil($from / 3600) * 3600, $to - $to % 3600 + 3600];
        if ($this->owner !== null) {
            $where[] = 'userid=?';
            $args[] = $this->owner->id;
        } elseif ($q->query('username') !== '') {
            $where[] = 'username=?';
            $args[] = $q->query('username');
        }
        $who = $byUser || $this->owner !== null ? 'username' : "''";
        $what = $byUser ? "''" : 'model_name';
        $rows = $this->app->sql->all('SELECT ' . $who . ' AS who, ' . $what . ' AS what, ' . self::HOUR . ' AS hour, COUNT(*) AS n, COALESCE(SUM(quota), 0) AS quota, COALESCE(SUM(prompt_tokens + completion_tokens), 0) AS tokens FROM ' . $this->table . ' WHERE ' . implode(' AND ', $where) . ' GROUP BY who, what, hour ORDER BY hour, what, who', $args);

        return Reply::data(array_map(fn ($h) => [
            'id' => 0, 'user_id' => $this->owner?->id ?? 0, 'username' => $h['who'], 'model_name' => $h['what'], 'created_at' => (int) $h['hour'], 'use_group' => '', 'token_id' => 0,
            'channel_id' => 0, 'node_name' => '', 'token_used' => (int) $h['tokens'], 'count' => (int) $h['n'], 'quota' => (int) $h['quota'], 'cache_read_tokens' => 0, 'cache_creation_tokens' => 0
        ], $rows));
    }

    /**
     * Quên mọi dòng cũ hơn một thời điểm
     */
    public function clean(): Reply
    {
        $before = $this->app->req->queryInt('target_timestamp');

        return $before <= 0 ? Reply::refuse('Invalid parameters') : Reply::data($this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE created_at < ?', [$before]));
    }
}
