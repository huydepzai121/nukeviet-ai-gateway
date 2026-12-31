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
 * Trang xếp hạng: model và nhà cung cấp được dùng nhiều nhất, tính từ nhật ký gọi
 */
final class Rankings
{
    private const DAY = 86400;
    /** Kỳ => [số ngày, số giây của một cột biểu đồ] */
    private const PERIODS = ['today' => [1, 3600], 'week' => [7, self::DAY], 'month' => [30, self::DAY], 'year' => [365, 7 * self::DAY]];
    private const NOBODY = ['Unknown', ''];

    /** @var array<string, array{0: string, 1: string}> Model => tên và biểu tượng của nhà cung cấp */
    private array $makers = [];

    public function __construct(private App $app)
    {
    }

    /**
     * Cộng một năm nhật ký thì chậm mà ai cũng mở được trang này, nên giữ kết quả 5 phút
     */
    public function show(): Reply
    {
        global $nv_Cache;

        $period = $this->app->req->query('period') ?: 'week';
        if (!isset(self::PERIODS[$period])) {
            return Reply::refuse('invalid ranking period: ' . $period);
        }
        $file = 'rankings_' . $period . '_' . NV_CACHE_PREFIX . '.cache';
        $kept = json_decode((string) $nv_Cache->getItem($this->app->core->module, $file, '', 300), true);
        if (!is_array($kept)) {
            $kept = $this->build(...self::PERIODS[$period]);
            $nv_Cache->setItem($this->app->core->module, $file, Reply::encode($kept), '', 300);
        }

        return Reply::data($kept);
    }

    private function findMakers(): void
    {
        $catalogue = new Catalogue($this->app);
        $vendors = array_column($catalogue->allVendors(), null, 'id');
        $icons = array_column($vendors, 'icon', 'name');
        foreach ($this->app->core->channels->select('WHERE status=1 ORDER BY id') as $c) {
            foreach ($this->app->core->channels->namesOf($c) as $name) {
                $name = (string) $name;
                if (isset($this->makers[$name])) {
                    continue;
                }
                $m = $catalogue->entryFor($name);
                if ($m !== null) {
                    if ($m['status'] === 1 and isset($vendors[$m['vendor_id']])) {
                        $this->makers[$name] = [$vendors[$m['vendor_id']]['name'], $vendors[$m['vendor_id']]['icon']];
                    }
                    continue;
                }
                $guess = Square::makerOf($name);
                if ($guess !== null) {
                    $this->makers[$name] = [$guess[0], $icons[$guess[0]] ?? $guess[1]];
                }
            }
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function maker(string $model): array
    {
        return $this->makers[$model] ?? self::NOBODY;
    }

    /**
     * @return array<string, int> Model => số token, nhiều nhất trước
     */
    private function used(int $from, int $to): array
    {
        $rows = $this->app->sql->all('SELECT model_name, SUM(prompt_tokens + completion_tokens) AS tokens FROM ' . $this->app->table . '_usage_logs WHERE type=' . Books::CONSUME . " AND model_name!='' AND created_at BETWEEN ? AND ? GROUP BY model_name HAVING tokens > 0 ORDER BY tokens DESC, model_name", [$from, $to]);

        return array_map('intval', array_column($rows, 'tokens', 'model_name'));
    }

    private static function share(int $part, int $whole): float
    {
        return $part <= 0 || $whole <= 0 ? 0.0 : round($part / $whole, 4);
    }

    private static function growth(int $now, int $before): float
    {
        return $before > 0 ? round(($now - $before) / $before * 100, 4) : ($now > 0 ? 100.0 : 0.0);
    }

    private function build(int $days, int $step): array
    {
        $this->findMakers();
        $now = time();
        $from = $now - $days * self::DAY;
        $used = $this->used($from, $now);
        $past = $this->used($from - 1 - $days * self::DAY, $from - 1);
        $places = array_flip(array_map('strval', array_keys($past)));
        $whole = array_sum($used);
        $models = $moves = $makers = [];
        $rank = 0;
        foreach ($used as $name => $tokens) {
            $name = (string) $name;
            ++$rank;
            [$maker, $icon] = $this->maker($name);
            $up = self::growth($tokens, $past[$name] ?? 0);
            $who = ['model_name' => $name, 'vendor' => $maker, 'vendor_icon' => $icon, 'growth_pct' => $up];
            $was = isset($places[$name]) ? $places[$name] + 1 : 0;
            if ($rank <= 20) {
                $models[] = ['rank' => $rank] + ($was ? ['previous_rank' => $was] : []) + $who + ['category' => 'all', 'total_tokens' => $tokens, 'share' => self::share($tokens, $whole)];
            }
            if ($was and $was !== $rank) {
                $moves[] = $who + ['rank_delta' => $was - $rank, 'current_rank' => $rank];
            }
            // Model dùng nhiều đứng trước nên model đầu tiên của mỗi nhà cung cấp là model đứng đầu
            $makers[$maker] ??= ['name' => (string) $maker, 'icon' => $icon, 'now' => 0, 'before' => 0, 'count' => 0, 'best' => $name];
            $makers[$maker]['now'] += $tokens;
            ++$makers[$maker]['count'];
        }
        foreach ($past as $name => $tokens) {
            $maker = $this->maker((string) $name)[0];
            isset($makers[$maker]) && $makers[$maker]['before'] += $tokens;
        }
        $makers = array_values($makers);
        usort($makers, fn ($a, $b) => $b['now'] <=> $a['now'] ?: strcmp($a['name'], $b['name']));
        usort($moves, fn ($a, $b) => $b['rank_delta'] <=> $a['rank_delta'] ?: $b['growth_pct'] <=> $a['growth_pct']);
        $vendors = [];
        foreach ($makers as $i => $m) {
            $vendors[] = [
                'rank' => $i + 1, 'vendor' => $m['name'], 'vendor_icon' => $m['icon'], 'total_tokens' => $m['now'], 'share' => self::share($m['now'], $whole),
                'growth_pct' => self::growth($m['now'], $m['before']), 'models_count' => $m['count'], 'top_model' => $m['best']
            ];
        }

        return [
            'models' => $models,
            'vendors' => $vendors,
            'top_movers' => array_slice(array_values(array_filter($moves, fn ($m) => $m['rank_delta'] > 0)), 0, 6),
            'top_droppers' => array_slice(array_values(array_filter(array_reverse($moves), fn ($m) => $m['rank_delta'] < 0)), 0, 6)
        ] + $this->charts($used, $makers, $whole, $from, $now, $step);
    }

    /**
     * Hai biểu đồ theo thời gian: 10 model và 5 nhà cung cấp đứng đầu, phần còn lại gộp thành Others
     */
    private function charts(array $used, array $makers, int $whole, int $from, int $to, int $step): array
    {
        $top = array_slice($used, 0, 10, true);
        $topMakers = array_slice($makers, 0, 5);
        $modelKey = $byModel = $byMaker = [];
        foreach ($top as $name => $tokens) {
            $modelKey[] = ['name' => (string) $name, 'vendor' => $this->maker((string) $name)[0], 'total' => $tokens];
        }
        $rest = array_sum($used) - array_sum($top);
        if ($rest > 0) {
            $modelKey[] = ['name' => 'Others', 'vendor' => 'Various', 'total' => $rest];
        }
        $makerKey = array_map(fn ($m) => ['name' => $m['name'], 'total' => $m['now'], 'share' => self::share($m['now'], $whole)], $topMakers);
        $rest = array_sum(array_column(array_slice($makers, 5), 'now'));
        if ($rest > 0) {
            $makerKey[] = ['name' => 'Others', 'total' => $rest, 'share' => self::share($rest, $whole)];
        }
        $names = array_column($topMakers, 'name');
        foreach ($this->app->sql->all('SELECT model_name, created_at - created_at % ' . $step . ' AS bucket, SUM(prompt_tokens + completion_tokens) AS tokens FROM ' . $this->app->table . '_usage_logs WHERE type=' . Books::CONSUME . " AND model_name!='' AND created_at BETWEEN ? AND ? GROUP BY bucket, model_name HAVING tokens > 0 ORDER BY bucket, model_name", [$from, $to]) as $r) {
            $name = isset($top[$r['model_name']]) ? $r['model_name'] : 'Others';
            $byModel[$r['bucket']][$name] = ($byModel[$r['bucket']][$name] ?? 0) + (int) $r['tokens'];
            $maker = $this->maker($r['model_name'])[0];
            $maker = in_array($maker, $names, true) ? $maker : 'Others';
            $byMaker[$r['bucket']][$maker] = ($byMaker[$r['bucket']][$maker] ?? 0) + (int) $r['tokens'];
        }

        return [
            'models_history' => $this->history($byModel, [...array_map('strval', array_keys($top)), 'Others'], 'model', $step < self::DAY) + ['models' => $modelKey],
            'vendor_share_history' => $this->history($byMaker, [...$names, 'Others'], 'vendor', $step < self::DAY) + ['vendors' => $makerKey]
        ];
    }

    /**
     * @param array<int, array<string, int>> $buckets Cột không ai dùng thì không có mặt
     */
    private function history(array $buckets, array $names, string $key, bool $hours): array
    {
        $points = [];
        foreach ($buckets as $at => $sums) {
            $whole = array_sum($sums);
            foreach ($names as $name) {
                if (empty($sums[$name])) {
                    continue;
                }
                $points[] = ['ts' => gmdate('Y-m-d\TH:i:s\Z', (int) $at), 'label' => gmdate($hours ? 'H:i' : 'M j', (int) $at), $key => $name]
                    + ($key === 'model' ? ['vendor' => $name === 'Others' ? 'Various' : $this->maker($name)[0]] : [])
                    + ['tokens' => $sums[$name], 'share' => self::share($sums[$name], $whole)];
            }
        }

        return ['points' => $points, 'buckets' => count($buckets)];
    }
}
