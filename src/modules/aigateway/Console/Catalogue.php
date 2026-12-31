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
use NukeViet\Module\aigateway\Relay\Price;

/**
 * Trang Models: tên, nhà cung cấp và giá của những gì các kênh phục vụ
 */
final class Catalogue
{
    /** Tên trong danh mục khớp với tên trong kênh ra sao */
    private const EXACT = 0;
    private const PREFIX = 1;
    private const CONTAINS = 2;
    private const SUFFIX = 3;

    /** USD cho 1 triệu token đầu vào khi tỷ lệ là 1 */
    private const RATIO_DOLLARS = 2;

    private string $table;
    private string $vendors;
    /** @var array[]|null */
    private ?array $entries = null;
    /** @var array{0: Channel, 1: array<string, bool>}[]|null Các kênh kèm tên model của chúng */
    private ?array $served = null;

    public function __construct(private App $app)
    {
        $this->table = $app->table . '_catalogue';
        $this->vendors = $app->table . '_vendors';
    }

    /**
     * @return array[]
     */
    public function all(): array
    {
        return $this->entries ??= array_map(function ($m) {
            foreach (['id', 'vendor_id', 'status', 'sync_official', 'created_time', 'updated_time', 'name_rule'] as $name) {
                $m[$name] = (int) $m[$name];
            }

            return $m;
        }, $this->app->sql->all('SELECT * FROM ' . $this->table . ' ORDER BY id DESC'));
    }

    /**
     * @return array[]
     */
    public function allVendors(): array
    {
        return $this->app->sql->all('SELECT v.*, (SELECT COUNT(*) FROM ' . $this->table . ' m WHERE m.vendor_id=v.id) AS model_count FROM ' . $this->vendors . ' v ORDER BY v.id');
    }

    private function served(): array
    {
        return $this->served ??= array_map(fn (Channel $c) => [$c, array_fill_keys($this->app->core->channels->namesOf($c), true)], $this->app->core->channels->select());
    }

    /**
     * Tên mọi model có trong kênh, theo thứ tự chữ cái
     *
     * @return string[]
     */
    private function names(bool $enabledOnly = false): array
    {
        $all = [];
        foreach ($this->served() as [$c, $names]) {
            !$enabledOnly || $c->status === Channel::ENABLED ? $all += $names : null;
        }
        $all = array_map('strval', array_keys($all));
        sort($all, SORT_STRING);

        return $all;
    }

    private static function matches(array $m, string $name): bool
    {
        return match ($m['name_rule']) {
            self::PREFIX => str_starts_with($name, $m['model_name']),
            self::CONTAINS => str_contains($name, $m['model_name']),
            self::SUFFIX => str_ends_with($name, $m['model_name']),
            default => $name === $m['model_name']
        };
    }

    /**
     * Mục mà một model theo: đúng tên trước, rồi tới bắt đầu, kết thúc và chứa
     */
    public function entryFor(string $name): ?array
    {
        foreach ([self::EXACT, self::PREFIX, self::SUFFIX, self::CONTAINS] as $rule) {
            foreach ($this->all() as $m) {
                if ($m['name_rule'] === $rule and self::matches($m, $name)) {
                    return $m;
                }
            }
        }

        return null;
    }

    /**
     * Mọi người có thấy model này ở trang giá không
     */
    private function stateOf(string $name): string
    {
        if (($this->entryFor($name)['status'] ?? 1) !== 1) {
            return 'hidden';
        }
        foreach ($this->served() as [$c, $names]) {
            if ($c->status === Channel::ENABLED and isset($names[$name])) {
                return 'visible';
            }
        }

        return 'unavailable';
    }

    /**
     * Một dòng của danh sách: mục trong danh mục và những gì các kênh cho biết về nó
     */
    private function shown(array $m): array
    {
        $exact = $m['name_rule'] === self::EXACT;
        $matched = $exact ? [$m['model_name']] : array_values(array_filter($this->names(), fn ($n) => self::matches($m, $n)));
        $states = array_unique(array_map([$this, 'stateOf'], $matched));
        $configured = 0;
        $bound = $groups = [];
        foreach ($this->served() as [$c, $names]) {
            if ($exact ? !isset($names[$m['model_name']]) : !array_filter(array_keys($names), fn ($n) => self::matches($m, (string) $n))) {
                continue;
            }
            ++$configured;
            if ($c->status === Channel::ENABLED) {
                $bound[] = ['name' => $c->name, 'type' => $c->type];
                $groups += array_flip(Channel::csv($c->group));
            }
        }
        $groups = array_map('strval', array_keys($groups));
        sort($groups, SORT_STRING);

        return array_diff_key($m, ['name_rule' => 1]) + [
            'supported_endpoints' => $bound ? ['openai'] : [], 'bound_channels' => $bound, 'enable_groups' => $groups, 'name_rule' => $m['name_rule']
        ] + ($exact ? [] : ['matched_models' => $matched, 'matched_count' => count($matched)]) + [
            'has_metadata' => $m['id'] > 0, 'configured_channel_count' => $configured, 'square_state' => $states ? (count($states) === 1 ? reset($states) : 'partial') : 'unavailable',
            'price' => $exact ? $this->priceOf($m['model_name']) : null
        ];
    }

    /**
     * Giá bằng đô la như console hiện, null khi chưa có
     */
    private function priceOf(string $name): ?array
    {
        $p = $this->app->core->prices->find($name);
        if ($p === null) {
            return null;
        }
        $input = $p->model * self::RATIO_DOLLARS;
        $call = $p->perCall >= 0 ? $p->perCall : ($p->unit > 0 ? $p->unit : null);

        return ['per_call' => $call, 'input' => $input, 'output' => $input * $p->completion, 'cache_read' => $input * $p->cache, 'cache_write' => $input * $p->write, 'own' => isset($this->app->core->prices->own()[$name])];
    }

    public function list(): Reply
    {
        $q = $this->app->req;
        $page = new Page($q);
        $word = strtolower($q->query('keyword'));
        [$vendor, $status, $sync, $state] = [$q->queryInt('vendor'), $q->queryInt('status', -1), $q->queryInt('sync_official', -1), $q->query('square_state')];
        $has = fn (string $text) => $word === '' || str_contains(strtolower($text), $word);
        $hits = array_values(array_filter($this->all(), fn ($m) => $has($m['model_name'] . ' ' . $m['description']) && ($vendor === 0 || $m['vendor_id'] === $vendor)
            && ($status < 0 || $m['status'] === $status) && ($sync < 0 || $m['sync_official'] === $sync)));
        // Tên chỉ có trong kênh thì không có phần khai nào để lọc
        if ($q->query('include_channel_models') === 'true' and $vendor === 0 and $status < 0 and $sync < 0) {
            foreach ($this->names() as $name) {
                if ($has($name) and $this->entryFor($name) === null) {
                    $hits[] = ['id' => 0, 'model_name' => $name, 'description' => '', 'icon' => '', 'tags' => '', 'vendor_id' => 0, 'endpoints' => '', 'status' => 0, 'sync_official' => 0, 'created_time' => 0, 'updated_time' => 0, 'name_rule' => self::EXACT];
                }
            }
        }
        $from = ($page->number - 1) * $page->size;
        if ($state !== '') {
            $hits = array_values(array_filter(array_map([$this, 'shown'], $hits), fn ($m) => $m['square_state'] === $state));

            return $page->reply(count($hits), array_slice($hits, $from, $page->size));
        }

        return $page->reply(count($hits), array_map([$this, 'shown'], array_slice($hits, $from, $page->size)));
    }

    /**
     * Các cột của một mục trong yêu cầu, đã kiểm tra
     */
    private function sent(int $id): array
    {
        $f = $this->app->req;
        $name = trim($f->str('model_name'));
        $why = match (true) {
            $name === '' => 'Model name cannot be empty',
            strlen($name) > 128 => 'Model name is too long',
            !in_array($f->int('status'), [0, 1], true) => 'invalid catalog visibility',
            $f->int('name_rule') < 0 || $f->int('name_rule') > 3 => 'invalid name rule',
            (int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->table . ' WHERE model_name=? AND id<>?', [$name, $id]) > 0 => 'Model name already exists',
            default => ''
        };
        $why === '' || Stop::refuse($why);

        return [
            'model_name' => $name, 'description' => $f->str('description'), 'icon' => mb_substr($f->str('icon'), 0, 190), 'tags' => mb_substr($f->str('tags'), 0, 255), 'vendor_id' => max($f->int('vendor_id'), 0),
            'endpoints' => $f->str('endpoints'), 'status' => $f->int('status'), 'sync_official' => $f->int('sync_official') === 1 ? 1 : 0, 'updated_time' => time(), 'name_rule' => $f->int('name_rule')
        ];
    }

    public function add(): Reply
    {
        $this->app->sql->insert($this->table, $this->sent(0) + ['created_time' => time()]);

        return Reply::ok();
    }

    public function update(): Reply
    {
        $f = $this->app->req;
        $id = $f->int('id');
        if ($id <= 0) {
            return Reply::refuse('Missing model ID');
        }
        if ($f->query('status_only') !== '') {
            if (!in_array($f->int('status'), [0, 1], true)) {
                return Reply::refuse('invalid catalog visibility');
            }
            $row = ['status' => $f->int('status'), 'updated_time' => time()];
        } else {
            $row = $this->sent($id);
        }
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET `' . implode('`=?, `', array_keys($row)) . '`=? WHERE id=?', [...array_values($row), $id]);

        return Reply::ok();
    }

    /**
     * Xóa một mục, và nếu được yêu cầu thì bỏ các model của nó khỏi mọi kênh và quên giá của chúng
     */
    public function delete(Member $me, int $id): Reply
    {
        $q = $this->app->req;
        $withPrice = $q->query('remove_pricing') === 'true';
        if ($withPrice and !$me->isRoot()) {
            return Reply::refuse('Model pricing is managed by a super administrator.');
        }
        $m = current(array_filter($this->all(), fn ($m) => $m['id'] === $id));
        if (!$m) {
            return Reply::refuse('Model not found');
        }

        return Reply::data(['updated_channels' => $this->app->sql->atomic(function () use ($m, $q, $withPrice) {
            $sql = $this->app->sql;
            $sql->exec('DELETE FROM ' . $this->table . ' WHERE id=?', [$m['id']]);
            if ($withPrice) {
                foreach ([$m['model_name'], ...array_filter($this->names(), fn ($n) => self::matches($m, $n))] as $name) {
                    $sql->exec('DELETE FROM ' . $this->app->table . '_model_prices WHERE model_name=?', [$name]);
                }
            }
            $n = 0;
            foreach ($q->query('remove_from_channels') === 'true' ? $this->served() : [] as [$c]) {
                $have = Channel::csv($c->models);
                $left = array_filter($have, fn ($name) => !self::matches($m, $name));
                if (count($left) < count($have)) {
                    $sql->exec('UPDATE ' . $this->app->table . '_channels SET models=? WHERE id=?', [implode(',', $left), $c->id]);
                    ++$n;
                }
            }

            return $n;
        })]);
    }

    /**
     * Các tên mà kênh đang bật phục vụ nhưng chưa có trong danh mục
     *
     * @return string[]
     */
    public function missing(): array
    {
        return array_values(array_diff($this->names(true), array_column($this->all(), 'model_name')));
    }

    /**
     * Đặt hoặc bỏ giá của một model. Giá gửi bằng đô la, lưu bằng tỷ lệ
     */
    public function savePrice(): Reply
    {
        $f = $this->app->req;
        $name = trim($f->str('model_name'));
        if ($name === '' or mb_strlen($name) > 190) {
            return Reply::refuse($name === '' ? 'Model name cannot be empty' : 'Model name is too long');
        }
        if ($f->bool('reset')) {
            $this->app->sql->exec('DELETE FROM ' . $this->app->table . '_model_prices WHERE model_name=?', [$name]);

            return Reply::ok();
        }
        [$call, $input, $output, $read, $write] = array_map([$f, 'number'], ['per_call', 'input', 'output', 'cache_read', 'cache_write']);
        foreach ([$call, $input, $output, $read, $write] as $x) {
            if ($x !== null and !($x >= 0 and $x <= 1000000)) {
                return Reply::refuse('Price must be a number from 0 to 1000000');
            }
        }
        if ($call === null and $input === null) {
            return Reply::refuse('Input price is required');
        }
        $input ??= 0.0;
        if ($input == 0.0 and (float) $output + (float) $read + (float) $write > 0) {
            return Reply::refuse('Other prices need an input price above 0');
        }
        $part = fn (?float $x, float $usual) => $x === null ? $usual : ($input > 0 ? $x / $input : 0.0);
        $this->keepPrice($name, [$call ?? -1.0, $input / self::RATIO_DOLLARS, $part($output, Price::builtin($name)->completion ?? 1.0), $part($read, 1.0), $part($write, Price::CACHE_WRITE)]);

        return Reply::ok();
    }

    /**
     * Ghi giá: mỗi lượt gọi, đầu vào, đầu ra, đọc cache, ghi cache
     *
     * @param float[] $nums
     */
    public function keepPrice(string $name, array $nums): void
    {
        $nums = array_map(fn ($x) => sprintf('%.8F', $x), $nums);
        $this->app->sql->exec('INSERT INTO ' . $this->app->table . '_model_prices (model_name, per_call, input, completion, cache, cache_write) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE per_call=VALUES(per_call), input=VALUES(input), completion=VALUES(completion), cache=VALUES(cache), cache_write=VALUES(cache_write), unit_price=0', [$name, ...$nums]);
        $this->app->core->prices->forget();
    }

    // Nhà cung cấp

    public static function vendorJson(array $v): array
    {
        return ['model_count' => (int) $v['model_count'], 'id' => (int) $v['id'], 'name' => $v['name'], 'description' => $v['description'], 'icon' => $v['icon'], 'status' => (int) $v['status'], 'created_time' => (int) $v['created_time'], 'updated_time' => (int) $v['updated_time']];
    }

    public function listVendors(): Reply
    {
        $page = new Page($this->app->req);
        $word = $this->app->req->query('keyword');
        $rows = array_reverse(array_filter($this->allVendors(), fn ($v) => $word === '' || mb_stripos($v['name'] . "\n" . $v['description'], $word) !== false));

        return $page->reply(count($rows), array_map([self::class, 'vendorJson'], array_slice($rows, ($page->number - 1) * $page->size, $page->size)));
    }

    public function saveVendor(bool $isNew): Reply
    {
        $f = $this->app->req;
        $id = $isNew ? 0 : $f->int('id');
        if (!$isNew and $id <= 0) {
            return Reply::refuse('Missing vendor ID');
        }
        $name = trim($f->str('name'));
        if ($name === '' or strlen($name) > 128) {
            return Reply::refuse('Vendor name cannot be empty');
        }
        if ((int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->vendors . ' WHERE name=? AND id<>?', [$name, $id]) > 0) {
            return Reply::refuse('Vendor name already exists');
        }
        [$about, $icon] = [$f->str('description'), mb_substr($f->str('icon'), 0, 190)];
        if ($isNew) {
            $this->app->sql->insert($this->vendors, ['name' => $name, 'description' => $about, 'icon' => $icon, 'created_time' => time(), 'updated_time' => time()]);
        } else {
            $this->app->sql->exec('UPDATE ' . $this->vendors . ' SET name=?, description=?, icon=?, updated_time=? WHERE id=?', [$name, $about, $icon, time(), $id]);
        }

        return Reply::ok();
    }

    public function deleteVendor(int $id): Reply
    {
        if ((int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->table . ' WHERE vendor_id=?', [$id]) > 0) {
            return Reply::refuse('Vendors with linked models cannot be deleted.');
        }
        $this->app->sql->exec('DELETE FROM ' . $this->vendors . ' WHERE id=?', [$id]);

        return Reply::ok();
    }
}
