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


use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Price;

/**
 * So giá ở đây với giá của các cổng khác và các bảng giá công khai. Mỗi nguồn một khuôn dạng, đều được đổi về cùng vài con số.
 * Giá theo biểu thức chỉ được hiện ra, không nhận về được
 */
final class Quotes
{
    /** Hai số gần nhau hơn mức này là cùng một giá */
    private const SAME = 0.000000001;
    private const MOST_SOURCES = 50;
    private const MOST_BYTES = 33554432;
    private const FIELDS = ['model_price', 'model_ratio', 'completion_ratio', 'cache_ratio', 'create_cache_ratio'];
    private const KEYS = ['ModelPrice', 'ModelRatio', 'CompletionRatio', 'CacheRatio', 'CreateCacheRatio'];
    private const MODELS_DEV = 'https://models.dev/api.json';

    public function __construct(private App $app)
    {
    }

    // Một giá là mảng các trường có mặt: năm số ở FIELDS, billing_mode và billing_expr

    /**
     * Chỉ giữ phần có tác dụng: biểu thức thay các số, giá mỗi lượt thay các tỷ lệ
     *
     * @param array $q Các số âm hoặc thiếu nghĩa là không nói tới
     */
    private static function plain(array $q): ?array
    {
        if (($q['billing_mode'] ?? '') === 'tiered_expr') {
            $expr = trim((string) ($q['billing_expr'] ?? ''));

            return $expr === '' ? null : ['billing_mode' => 'tiered_expr', 'billing_expr' => $expr];
        }
        $nums = array_filter(array_intersect_key($q, array_flip(self::FIELDS)), fn ($x) => $x >= 0);
        if (isset($nums['model_price'])) {
            return ['model_price' => $nums['model_price'], 'billing_mode' => 'ratio'];
        }

        return isset($nums['model_ratio']) ? array_filter(array_replace(array_fill_keys(self::FIELDS, null), $nums), fn ($x) => $x !== null) + ['billing_mode' => 'ratio'] : null;
    }

    private static function same(array $a, array $b, string $field): bool
    {
        [$x, $y] = [$a[$field] ?? null, $b[$field] ?? null];

        return is_float($x) && is_float($y) ? abs($x - $y) < self::SAME : $x === $y;
    }

    /**
     * New API báo 75 đô la cho cả vào lẫn ra với model chưa ai đặt giá
     */
    private static function doubtful(array $q): bool
    {
        return abs(($q['model_ratio'] ?? -1) - 37.5) < self::SAME && abs(($q['completion_ratio'] ?? -1) - 1) < self::SAME;
    }

    private static function num(mixed $x): float
    {
        return (is_int($x) || is_float($x)) && $x >= 0 && $x < 1e12 ? (float) $x : -1.0;
    }

    private static function round(float $x): float
    {
        return floor($x * 1000000 + 0.5) / 1000000;
    }

    // Đọc từng nguồn

    /**
     * {"model_ratio": {"tên": 1.5}, ...} như /api/ratio_config của New API
     */
    private static function tables(array $data): array
    {
        $raw = [];
        foreach (self::FIELDS as $field) {
            foreach ((array) ($data[$field] ?? []) as $name => $x) {
                $raw[$name][$field] = self::num($x);
            }
        }
        foreach (['billing_mode', 'billing_expr'] as $field) {
            foreach ((array) ($data[$field] ?? []) as $name => $x) {
                $raw[$name][$field] = is_string($x) ? $x : '';
            }
        }

        return $raw;
    }

    /**
     * Danh sách mỗi model một mục, như /api/pricing
     */
    private static function lines(array $data): array
    {
        $raw = [];
        foreach ($data as $one) {
            $name = is_array($one) ? (string) ($one['model_name'] ?? '') : '';
            if ($name === '') {
                continue;
            }
            if (($one['billing_mode'] ?? '') === 'tiered_expr') {
                $raw[$name] = ['billing_mode' => 'tiered_expr', 'billing_expr' => $one['billing_expr'] ?? ''];
                continue;
            }
            $use = (int) ($one['quota_type'] ?? 0) === 1 ? ['model_price'] : ['model_ratio', 'completion_ratio'];
            foreach ([...$use, 'cache_ratio', 'create_cache_ratio'] as $field) {
                $raw[$name][$field] = self::num($one[$field] ?? null);
            }
        }

        return $raw;
    }

    /**
     * Danh sách của OpenRouter, USD mỗi token
     */
    private static function router(array $reply): array
    {
        $raw = [];
        foreach ((array) ($reply['data'] ?? []) as $one) {
            $price = $one['pricing'] ?? null;
            if (!is_array($price) or (!is_numeric($price['prompt'] ?? null) and !is_numeric($price['completion'] ?? null))) {
                continue;
            }
            [$input, $output] = [(float) ($price['prompt'] ?? 0), (float) ($price['completion'] ?? 0)];
            // Số âm nghĩa là giá tùy model được chọn
            if ($input < 0 or $output < 0 or ($input == 0.0 and $output > 0)) {
                continue;
            }
            $q = ['model_ratio' => self::round($input * 500000)];
            if ($input > 0) {
                $q['completion_ratio'] = self::round($output / $input);
                if (is_numeric($price['input_cache_read'] ?? null) and $price['input_cache_read'] >= 0) {
                    $q['cache_ratio'] = self::round($price['input_cache_read'] / $input);
                }
            }
            $raw[(string) ($one['id'] ?? '')] = $q;
        }

        return $raw;
    }

    /**
     * models.dev, USD cho 1 triệu token. Nhiều nơi bán cùng model thì lấy nơi rẻ nhất mà không miễn phí
     */
    private static function modelsDev(array $reply): array
    {
        ksort($reply, SORT_STRING);
        $best = [];
        foreach ($reply as $shop) {
            foreach ((array) ($shop['models'] ?? []) as $name => $card) {
                $cost = $card['cost'] ?? null;
                if (!is_array($cost)) {
                    continue;
                }
                [$input, $output] = [self::num($cost['input'] ?? null), self::num($cost['output'] ?? null)];
                if ($input < 0 or ($output < 0 and isset($cost['output'])) or ($input == 0.0 and $output > 0)) {
                    continue;
                }
                $now = $best[$name][0] ?? null;
                if ($now === null or ($now == 0.0 and $input > 0) or ($input > 0 and $input < $now - self::SAME)) {
                    $best[$name] = [$input, $output, self::num($cost['cache_read'] ?? null)];
                }
            }
        }
        $raw = [];
        foreach ($best as $name => [$input, $output, $read]) {
            $raw[$name] = ['model_ratio' => self::round($input / 2)];
            if ($input > 0) {
                $output >= 0 && $raw[$name]['completion_ratio'] = self::round($output / $input);
                $read >= 0 && $raw[$name]['cache_ratio'] = self::round($read / $input);
            }
        }

        return $raw;
    }

    /**
     * Một nguồn nói gì
     *
     * @return array{name: string, problem: string, quotes: array<string, array>}
     */
    public static function read(array $src, int $status, string $reply): array
    {
        $lost = fn (string $why) => ['name' => $src['name'], 'problem' => $why, 'quotes' => []];
        $got = fn (array $raw) => ['name' => $src['name'], 'problem' => '', 'quotes' => array_filter(array_map([self::class, 'plain'], $raw))];
        if ($status !== 200) {
            return $lost($status === 0 ? 'the source could not be reached' : 'status code: ' . $status);
        }
        $v = json_decode($reply, true);
        if (!is_array($v)) {
            return $lost('failed to parse the upstream response');
        }
        if ($src['router']) {
            return $got(self::router($v));
        }
        if (rtrim($src['url'], '/') === self::MODELS_DEV) {
            $sheet = $got(self::modelsDev($v));

            return $sheet['quotes'] ? $sheet : $lost('no valid models.dev pricing entries found');
        }
        if (($v['success'] ?? false) !== true) {
            return $lost(is_string($v['message'] ?? null) && $v['message'] !== '' ? $v['message'] : 'the source reported a failure');
        }
        if (!is_array($v['data'] ?? null)) {
            return $lost('failed to parse the upstream response');
        }

        return $got(array_is_list($v['data']) ? self::lines($v['data']) : self::tables($v['data']));
    }

    // Hỏi

    /**
     * Các kênh có địa chỉ, và hai bảng giá công khai
     */
    public function sources(): Reply
    {
        $out = [];
        foreach ($this->app->core->channels->select('ORDER BY priority DESC, id DESC') as $c) {
            if ($c->origin() !== '') {
                $out[] = ['id' => $c->id, 'name' => $c->name, 'base_url' => $c->origin(), 'status' => $c->status, 'type' => $c->type];
            }
        }
        $out[] = ['id' => -100, 'name' => '官方倍率预设', 'base_url' => 'https://basellm.github.io', 'status' => 1, 'type' => 0];
        $out[] = ['id' => -101, 'name' => 'models.dev 价格预设', 'base_url' => 'https://models.dev', 'status' => 1, 'type' => 0];

        return Reply::data($out);
    }

    private function source(int $id, string $name, string $base, string $way = ''): array
    {
        $src = ['name' => $id === 0 ? $name : $name . '(' . $id . ')', 'url' => '', 'key' => '', 'router' => false, 'problem' => ''];
        $base = rtrim($base, '/');
        $way = trim($way);
        if ($way === 'openrouter') {
            $c = $this->app->core->channels->find($id);
            if ($c === null) {
                return ['problem' => 'OpenRouter requires a valid channel with API key'] + $src;
            }
            $key = trim(explode("\n", trim($c->key))[0]);

            // Khóa của kênh chỉ gửi tới đúng địa chỉ của kênh
            return ['url' => rtrim($c->origin(), '/') . '/v1/models', 'router' => true, 'key' => $key, 'problem' => $key === '' ? 'no API key configured for this channel' : ''] + $src;
        }

        return ['url' => match (true) {
            (bool) preg_match('#^https?://#', $way) => $way,
            $way === '' => $base . '/api/pricing',
            default => $base . '/' . ltrim($way, '/')
        }] + $src;
    }

    /**
     * Hỏi các nguồn đã chọn, trả lời mỗi giá cạnh giá ở đây
     */
    public function fetch(): Reply
    {
        $f = $this->app->req;
        $list = [];
        foreach ((array) ($f->body()['upstreams'] ?? []) as $one) {
            $one = $f->part($one);
            if (str_starts_with($one->str('base_url'), 'http')) {
                $list[] = $this->source($one->int('id'), $one->str('name'), $one->str('base_url'), $one->str('endpoint'));
            }
        }
        if (!$list) {
            foreach ((array) ($f->body()['channel_ids'] ?? []) as $id) {
                $c = is_int($id) ? $this->app->core->channels->find($id) : null;
                if ($c !== null and str_starts_with($c->origin(), 'http')) {
                    $list[] = $this->source($id, $c->name, $c->origin());
                }
            }
        }
        if (!$list) {
            return Reply::refuse('No valid upstream channel');
        }
        if (count($list) > self::MOST_SOURCES) {
            return Reply::refuse('Too many price sources');
        }
        $seconds = min(max($f->int('timeout') ?: 10, 1), 60);
        $heard = [];
        foreach ($list as $src) {
            if ($src['problem'] === '' and $src['key'] !== '' and !Call::clean($src['key'])) {
                $src['problem'] = 'the key cannot be sent';
            }
            $heard[] = $src['problem'] === '' ? self::read($src, ...Call::get($src['url'], $src['key'])->send($seconds, self::MOST_BYTES)) : ['name' => $src['name'], 'problem' => $src['problem'], 'quotes' => []];
        }

        return $this->answer($heard, $f->bool('include_unchanged'));
    }

    /**
     * Giá ở đây, trong phạm vi đã đặt hoặc có trong bảng đi kèm
     */
    private function local(string $name): ?array
    {
        $r = $this->app->core->prices->own()[$name] ?? null;
        $nums = $r === null ? Price::entry($name) : [$r['per_call'] < 0 && $r['unit_price'] > 0 ? $r['unit_price'] : $r['per_call'], $r['input'], $r['completion'], $r['cache'], $r['cache_write']];

        return $nums === null ? null : self::plain(array_combine(self::FIELDS, array_map('floatval', $nums)));
    }

    /**
     * Đổi mỗi khi giá đổi
     */
    private function version(string $name): string
    {
        $r = $this->app->core->prices->own()[$name] ?? null;

        return $r === null ? 'none' : hash('sha256', implode('|', $r));
    }

    private function answer(array $heard, bool $all): Reply
    {
        $names = [];
        foreach ($heard as $h) {
            $names += $h['quotes'];
        }
        ksort($names, SORT_STRING);
        $gaps = $prices = [];
        $fields = [...self::FIELDS, 'billing_mode', 'billing_expr'];
        foreach (array_map('strval', array_keys($names)) as $name) {
            $here = $this->local($name) ?? [];
            $quotes = [];
            foreach ($heard as $h) {
                isset($h['quotes'][$name]) && $quotes[] = [$h['name'], $h['quotes'][$name]];
            }
            $ruled = (bool) array_filter($quotes, fn ($q) => $q[1]['billing_mode'] === 'tiered_expr');
            $rows = [];
            $differs = false;
            foreach ($quotes as [$from, $q]) {
                if ($ruled and $q['billing_mode'] !== 'tiered_expr') {
                    continue;
                }
                $rows[$from] = $q;
                $differs = $differs || array_filter($fields, fn ($field) => !self::same($q, $here, $field));
            }
            if (!$rows or !($differs or $all)) {
                continue;
            }
            $prices[$name] = ['current' => (object) $here, 'version' => $this->version($name), 'upstreams' => $rows];
            $differs && $gaps[$name] = (object) self::differences($heard, $here, $name, $ruled, $fields);
        }

        return Reply::data(['differences' => (object) $gaps, 'prices' => (object) $prices, 'test_results' => array_map(fn ($h) => ['name' => $h['name'], 'status' => $h['problem'] === '' ? 'success' : 'error'] + ($h['problem'] === '' ? [] : ['error' => $h['problem']]), $heard)]);
    }

    /**
     * Mỗi trường mà có nguồn khác, kèm lời của từng nguồn: giá trị, "same" hoặc null
     */
    private static function differences(array $heard, array $here, string $name, bool $ruled, array $fields): array
    {
        $out = [];
        foreach ($fields as $i => $field) {
            if ($ruled and $i < 5) {
                continue;
            }
            $values = $trust = [];
            $differs = false;
            foreach ($heard as $h) {
                $q = $h['quotes'][$name] ?? [];
                if ($h['problem'] !== '' or ($ruled and ($q['billing_mode'] ?? '') !== 'tiered_expr')) {
                    continue;
                }
                $same = self::same($q, $here, $field);
                $differs = $differs || (!$same && isset($q[$field]));
                $values[$h['name']] = $same ? 'same' : ($q[$field] ?? null);
                $trust[$h['name']] = !self::doubtful($q);
            }
            if ($differs) {
                $out[$field] = ['current' => $here[$field] ?? null, 'upstreams' => $values, 'confidence' => $trust];
            }
        }

        return $out;
    }

    // Nhận giá về

    /**
     * Tất cả hoặc không gì cả. Giá có người đổi từ lúc đọc thì để yên
     */
    public function save(): Reply
    {
        $f = $this->app->req;
        $list = $f->body()['changes'] ?? null;
        $bad = fn (string $why = 'Invalid parameters', int $status = 400) => Stop::refuse($why, $status);
        is_array($list) || $bad();
        $list || $bad('select model pricing changes before saving');
        $rows = [];
        foreach ($list as $one) {
            $one = is_array($one) ? $f->part($one) : $bad();
            $name = trim($one->str('model_name'));
            ($name === '' or mb_strlen($name) > 190) && $bad('Model name cannot be empty');
            isset($rows[$name]) && $bad('duplicate model pricing change');
            $one->str('expected_version') === $this->version($name) || $bad('model pricing changed; reload before saving: ' . $name, 409);
            $price = $one->body()['pricing'] ?? null;
            is_array($price) || $bad();
            $nums = [];
            foreach (self::KEYS as $key) {
                $n = self::num($price[$key] ?? null);
                $n < 0 && isset($price[$key]) && $bad($key . ' must be a finite, non-negative number');
                $nums[] = $n;
            }
            ($price['billing_setting.billing_mode'] ?? '') === 'tiered_expr' && $bad('Prices by expression are not supported yet');
            $nums[0] < 0 && $nums[1] < 0 && $bad('Input price is required');
            $rows[$name] = $nums;
        }
        $this->app->sql->atomic(function () use ($rows) {
            foreach ($rows as $name => $nums) {
                (new Catalogue($this->app))->keepPrice((string) $name, $nums);
            }
        });
        $names = array_map('strval', array_keys($rows));

        return Reply::data(['updated_models' => $names, 'versions' => (object) array_combine($names, array_map([$this, 'version'], $names))]);
    }
}
