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


/**
 * Tỷ lệ thành công, độ trễ và tốc độ của các model
 */
final class Health
{
    private const SUMS = 'SUM(request_count) AS requests, SUM(success_count) AS good, SUM(total_latency_ms) AS latency, SUM(ttft_sum_ms) AS ttft, SUM(ttft_count) AS ttfts, SUM(output_tokens) AS tokens, SUM(generation_ms) AS writing';
    private const NONE = ['requests' => 0, 'good' => 0, 'latency' => 0, 'ttft' => 0, 'ttfts' => 0, 'tokens' => 0, 'writing' => 0];

    private int $from;
    private int $now;

    /**
     * @param Member|null $user Chỉ tính các nhóm mà người này được chọn
     */
    public function __construct(private App $app, private ?Member $user)
    {
        $asked = $app->req->queryInt('hours', 24);
        $hours = min($asked <= 0 ? 24 : $asked, 720);
        $this->now = time();
        $this->from = $this->now - $this->now % 3600 - ($hours - 1) * 3600;
    }

    private function rows(string $columns, string $where, array $args, string $by): array
    {
        $groups = array_map('strval', array_keys($this->app->core->groups->usable($this->user?->group ?? ''))) ?: [''];

        return $this->app->sql->all('SELECT ' . $columns . ', ' . self::SUMS . ' FROM ' . $this->app->table . '_perf_metrics WHERE bucket_ts >= ? AND grp IN (' . implode(',', array_fill(0, count($groups), '?')) . ')' . $where . ' GROUP BY ' . $by . ' ORDER BY ' . $by, [$this->from, ...$groups, ...$args]);
    }

    /**
     * Mọi model trong các giờ gần đây, model nhiều lượt gọi nhất đứng đầu
     */
    public function summary(): Reply
    {
        $all = self::NONE;
        $models = $series = [];
        foreach ($this->rows('model_name, bucket_ts - bucket_ts % 3600 AS ts', '', [], 'model_name, ts') as $row) {
            $name = $row['model_name'];
            $all = self::add($all, $row);
            $models[$name] = self::add($models[$name] ?? self::NONE, $row);
            $series[$name][] = ['ts' => (int) $row['ts'], 'success_rate' => self::rate($row)];
        }
        uasort($models, fn ($a, $b) => $b['requests'] <=> $a['requests']);
        $items = [];
        foreach ($models as $name => $sums) {
            $items[] = ['model_name' => (string) $name] + self::shown($sums) + ['recent_success_series' => $series[$name]];
        }

        return Reply::data(['summary' => self::shown($all), 'window_start' => $this->from, 'window_end' => $this->now, 'models' => $items]);
    }

    /**
     * Một model, theo nhóm và theo khoảng thời gian
     */
    public function of(): Reply
    {
        $model = $this->app->req->query('model');
        if ($model === '') {
            return Reply::json(400, ['success' => false, 'message' => 'model is required']);
        }
        $all = self::NONE;
        $line = $groups = $series = [];
        foreach ($this->rows('bucket_ts AS ts', ' AND model_name=?', [$model], 'ts') as $row) {
            $all = self::add($all, $row);
            $line[] = ['ts' => (int) $row['ts']] + self::shown($row, true);
        }
        foreach ($this->rows('grp, bucket_ts AS ts', ' AND model_name=?', [$model], 'grp, ts') as $row) {
            $groups[$row['grp']] = self::add($groups[$row['grp']] ?? self::NONE, $row);
            $series[$row['grp']][] = ['ts' => (int) $row['ts']] + self::shown($row, true);
        }
        $items = [];
        foreach ($groups as $name => $sums) {
            $items[] = ['group' => (string) $name] + self::shown($sums, true) + ['series' => $series[$name]];
        }

        return Reply::data(['model_name' => $model, 'summary' => self::shown($all), 'window_start' => $this->from, 'window_end' => $this->now, 'series' => $line, 'groups' => $items]);
    }

    private static function add(array $sums, array $row): array
    {
        foreach ($sums as $key => $n) {
            $sums[$key] = $n + (int) $row[$key];
        }

        return $sums;
    }

    private static function rate(array $sums): float
    {
        return $sums['requests'] > 0 ? round($sums['good'] / $sums['requests'] * 100, 2) : 0;
    }

    private static function shown(array $sums, bool $first = false): array
    {
        return ($first ? ['avg_ttft_ms' => $sums['ttfts'] > 0 ? intdiv((int) $sums['ttft'], (int) $sums['ttfts']) : 0] : []) + [
            'avg_latency_ms' => $sums['requests'] > 0 ? intdiv((int) $sums['latency'], (int) $sums['requests']) : 0,
            'success_rate' => self::rate($sums),
            'avg_tps' => $sums['writing'] > 0 ? round($sums['tokens'] / ($sums['writing'] / 1000), 2) : 0
        ];
    }
}
