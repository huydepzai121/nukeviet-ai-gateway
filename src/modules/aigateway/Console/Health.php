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
 * Tỷ lệ thành công, độ trễ và tốc độ của các model, tính từ nhật ký gọi API
 */
final class Health
{
    private const SUMS = 'COUNT(*) AS requests, SUM(status_code BETWEEN 200 AND 299) AS good, SUM(duration_ms) AS latency, SUM(output_tokens) AS tokens, SUM(IF(duration_ms > ttft_ms, duration_ms - ttft_ms, 0)) AS writing';

    public function __construct(private App $app)
    {
    }

    /**
     * Mọi model trong các giờ gần đây, model nhiều lượt gọi nhất đứng đầu
     */
    public function summary(): Reply
    {
        $asked = $this->app->req->queryInt('hours', 24);
        $hours = min($asked <= 0 ? 24 : $asked, 720);
        $now = time();
        $from = $now - $now % 3600 - ($hours - 1) * 3600;
        $rows = $this->app->sql->all('SELECT model, add_time - add_time % 3600 AS ts, ' . self::SUMS . ' FROM ' . $this->app->table . "_logs WHERE add_time >= ? AND model != '' GROUP BY model, ts ORDER BY model, ts", [$from]);

        $all = self::none();
        $models = [];
        $series = [];
        foreach ($rows as $row) {
            $name = $row['model'];
            $models[$name] ??= self::none();
            foreach ($all as $key => $sum) {
                $all[$key] += (int) $row[$key];
                $models[$name][$key] += (int) $row[$key];
            }
            $series[$name][] = ['ts' => (int) $row['ts'], 'success_rate' => self::rate($row)];
        }
        uasort($models, fn ($a, $b) => $b['requests'] <=> $a['requests']);
        $items = [];
        foreach ($models as $name => $sums) {
            $items[] = ['model_name' => (string) $name] + self::shown($sums) + ['recent_success_series' => $series[$name]];
        }

        return Reply::data(['summary' => self::shown($all), 'window_start' => $from, 'window_end' => $now, 'models' => $items]);
    }

    private static function none(): array
    {
        return ['requests' => 0, 'good' => 0, 'latency' => 0, 'tokens' => 0, 'writing' => 0];
    }

    private static function rate(array $sums): float
    {
        return $sums['requests'] > 0 ? round($sums['good'] / $sums['requests'] * 100, 2) : 0;
    }

    private static function shown(array $sums): array
    {
        return [
            'avg_latency_ms' => $sums['requests'] > 0 ? intdiv($sums['latency'], $sums['requests']) : 0,
            'success_rate' => self::rate($sums),
            'avg_tps' => $sums['writing'] > 0 ? round($sums['tokens'] / ($sums['writing'] / 1000), 2) : 0
        ];
    }
}
