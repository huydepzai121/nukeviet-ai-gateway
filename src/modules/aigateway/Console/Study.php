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

/**
 * Thông tin model trong danh mục công khai của New API: khác gì với ở đây, và nhận về. Danh mục được đọc khi xem trước và
 * đọc lại trước khi ghi, nên không có gì được nhận mà người dùng chưa thấy
 */
final class Study
{
    private const CATALOGUE = 'https://basellm.github.io/llm-metadata';
    private const SECONDS = 15;
    private const MOST_BYTES = 33554432;
    /** Các trường được so, theo thứ tự này */
    private const FACTS = ['description', 'icon', 'tags', 'vendor', 'endpoints', 'name_rule', 'status'];
    private const BLANK = ['description' => '', 'icon' => '', 'tags' => '', 'vendor' => '', 'endpoints' => '', 'name_rule' => 0, 'status' => 0];

    private array $vendors;
    /** @var array<string, array> */
    private array $locals = [];

    public function __construct(private App $app, private Catalogue $catalogue)
    {
        $this->vendors = $catalogue->allVendors();
        foreach ($catalogue->all() as $m) {
            $this->locals[$m['model_name']] = $m;
        }
    }

    public function preview(): Reply
    {
        [$source, $cards, $makers] = $this->read($this->app->req->query('locale'));
        $site = $this->locals + array_fill_keys($this->catalogue->missing(), null);
        $every = array_map('strval', array_keys($site + $cards));
        sort($every, SORT_STRING);
        $out = [];
        foreach ($every as $name) {
            $head = ['model_name' => $name, 'scope' => array_key_exists($name, $site) ? 'site' : 'catalog'];
            $card = $cards[$name] ?? null;
            $local = $this->locals[$name] ?? null;
            if ($card === null) {
                $out[] = $head + ['kind' => 'missing_upstream', 'record_version' => '', 'fields' => []];
                continue;
            }
            $head += ['record_version' => $this->version($local, $card), 'upstream' => $card];
            if ($local !== null and $local['sync_official'] === 0) {
                $out[] = $head + ['kind' => 'blocked', 'fields' => []];
                continue;
            }
            if ($card['vendor'] !== '' and $this->vendorNamed($card['vendor']) === null) {
                if (!isset($makers[$card['vendor']])) {
                    $out[] = $head + ['kind' => 'missing_vendor', 'fields' => []];
                    continue;
                }
                $head['vendor_to_create'] = $card['vendor'];
            }
            $mine = $local === null ? self::BLANK : $this->facts($local);
            $fields = [];
            foreach (self::FACTS as $field) {
                if ($local === null or $mine[$field] !== $card[$field]) {
                    $fields[] = ['field' => $field, 'local' => $mine[$field], 'upstream' => $card[$field]];
                }
            }
            $out[] = $head + ['kind' => $local === null ? 'create' : ($fields ? 'update' : 'unchanged'), 'fields' => $fields];
        }

        return Reply::data(['source' => $source, 'candidates' => $out]);
    }

    /**
     * Ghi các thay đổi đã chọn: tất cả, hoặc không gì cả khi có mục đã đổi từ lúc xem trước
     */
    public function apply(): Reply
    {
        $f = $this->app->req;
        $picks = $f->body()['selections'] ?? null;
        if (!is_array($picks) or !$picks or $f->str('source_version') === '') {
            return Reply::refuse('Preview and select metadata changes before applying', 400);
        }
        [$source, $cards, $makers] = $this->read($f->str('locale'));
        if ($source['version'] !== $f->str('source_version')) {
            return Reply::refuse('Upstream metadata changed; preview again', 409);
        }
        $rows = $newMakers = $made = $changed = [];
        foreach ($picks as $p) {
            $p = $f->part($p);
            $name = $p->str('model_name');
            $create = $p->bool('create');
            if (trim($name) === '' or isset($rows[$name])) {
                return Reply::refuse('invalid or duplicate model selection', 400);
            }
            $card = $cards[$name] ?? null;
            $local = $this->locals[$name] ?? null;
            if ($card === null) {
                return Reply::refuse('Selected upstream model is no longer available', 409);
            }
            if ($local !== null and $local['sync_official'] === 0) {
                return Reply::refuse('metadata sync is disabled for ' . $name, 400);
            }
            if ($this->version($local, $card) !== $p->str('record_version') or $create !== ($local === null)) {
                return Reply::refuse('metadata changed; preview again before applying: ' . $name, 409);
            }
            $fields = array_values(array_filter((array) ($p->body()['fields'] ?? []), 'is_string'));
            if (!$create and !$fields) {
                return Reply::refuse('select fields to update', 400);
            }
            foreach (array_diff($fields, self::FACTS) as $odd) {
                return Reply::refuse('unsupported metadata field: ' . $odd, 400);
            }
            $facts = $create ? $card : array_replace($this->facts($local), array_intersect_key($card, array_flip($fields)));
            if (($create or in_array('vendor', $fields, true)) and $card['vendor'] !== '' and $this->vendorNamed($card['vendor']) === null) {
                if (!isset($makers[$card['vendor']])) {
                    return Reply::refuse('upstream vendor not found: ' . $card['vendor'], 400);
                }
                $newMakers[$card['vendor']] = $makers[$card['vendor']];
            }
            $rows[$name] = $facts;
            $create ? $made[] = $name : $changed[] = ['model_name' => $name, 'record_version' => $p->str('record_version'), 'create' => false, 'fields' => $fields];
        }
        $this->app->sql->atomic(function () use ($rows, $newMakers) {
            $now = time();
            foreach ($newMakers as $name => $v) {
                $this->app->sql->insert($this->app->table . '_vendors', ['name' => (string) $name, 'description' => $v['description'], 'icon' => mb_substr($v['icon'], 0, 190), 'created_time' => $now, 'updated_time' => $now]);
            }
            $this->vendors = $this->catalogue->allVendors();
            foreach ($rows as $name => $r) {
                $row = [
                    'description' => $r['description'], 'icon' => mb_substr($r['icon'], 0, 190), 'tags' => mb_substr($r['tags'], 0, 255), 'endpoints' => $r['endpoints'], 'status' => $r['status'], 'name_rule' => $r['name_rule'],
                    'vendor_id' => (int) ($this->vendorNamed($r['vendor'])['id'] ?? 0), 'updated_time' => $now
                ];
                if (isset($this->locals[$name])) {
                    $this->app->sql->exec('UPDATE ' . $this->app->table . '_catalogue SET `' . implode('`=?, `', array_keys($row)) . '`=? WHERE id=?', [...array_values($row), $this->locals[$name]['id']]);
                } else {
                    $this->app->sql->insert($this->app->table . '_catalogue', $row + ['model_name' => (string) $name, 'sync_official' => 1, 'created_time' => $now]);
                }
            }
        });

        return Reply::data(['created_models' => $made, 'updated_models' => $changed, 'created_vendors' => array_map('strval', array_keys($newMakers))]);
    }

    /**
     * Tải hai tệp của danh mục
     *
     * @return array{0: array, 1: array<string, array>, 2: array<string, array>} Nguồn, các model và các nhà cung cấp theo tên
     */
    private function read(string $locale): array
    {
        $locale = ['' => 'zh', 'zh' => 'zh', 'zh-cn' => 'zh', 'en' => 'en', 'ja' => 'ja'][strtolower(trim($locale))] ?? Stop::refuse('unsupported metadata language');
        $base = (rtrim($this->app->options->get('kept.sync_base'), '/') ?: self::CATALOGUE) . '/api/i18n/' . $locale . '/newapi';
        $texts = [];
        foreach (['models', 'vendors'] as $what) {
            $url = $base . '/' . $what . '.json';
            [$status, $texts[$what]] = Call::get($url)->send(self::SECONDS, self::MOST_BYTES);
            if ($status !== 200) {
                Stop::refuse('fetch ' . $what . ' (' . $locale . ', ' . $url . '): ' . ($status === 0 ? 'the source could not be reached' : 'status code: ' . $status));
            }
        }
        [$cards, $makers] = self::parse($texts['models'], $texts['vendors']);

        return [['locale' => $locale, 'models_url' => $base . '/models.json', 'vendors_url' => $base . '/vendors.json', 'version' => hash('sha256', $locale . '|' . $texts['models'] . '|' . $texts['vendors'])], $cards, $makers];
    }

    private static function lines(string $text, string $what): array
    {
        $r = json_decode($text, true);
        is_array($r) || Stop::refuse('the list of ' . $what . ' cannot be read');
        if (!array_is_list($r) or $r === []) {
            if ($r !== [] and ($r['success'] ?? false) !== true) {
                Stop::refuse(is_string($r['message'] ?? null) && $r['message'] !== '' ? $r['message'] : 'upstream metadata source reported failure');
            }
            $r = $r['data'] ?? [];
        }

        return array_filter((array) $r, 'is_array');
    }

    /**
     * Đọc cả hai tệp, dừng ngay khi có chỗ sai
     */
    public static function parse(string $models, string $vendors): array
    {
        $makers = $cards = [];
        foreach (self::lines($vendors, 'vendors') as $v) {
            $name = trim((string) ($v['name'] ?? ''));
            $name === '' || $makers[$name] = ['description' => (string) ($v['description'] ?? ''), 'icon' => (string) ($v['icon'] ?? '')];
        }
        foreach (self::lines($models, 'models') as $m) {
            $name = (string) ($m['model_name'] ?? '');
            if (trim($name) === '') {
                continue;
            }
            $ends = $m['endpoints'] ?? '';
            $ends = is_string($ends) ? $ends : Reply::encode($ends);
            [$rule, $status] = [(int) ($m['name_rule'] ?? 0), (int) ($m['status'] ?? 0)];
            $why = match (true) {
                $rule < 0 || $rule > 3 => 'invalid metadata matching rule',
                $status !== 0 && $status !== 1 => 'invalid catalog visibility',
                default => self::endpointsProblem($ends)
            };
            $why === '' || Stop::refuse('model ' . $name . ': ' . $why);
            isset($cards[$name]) && Stop::refuse('duplicate upstream model: ' . $name);
            $text = fn (string $field) => is_string($m[$field] ?? null) ? $m[$field] : '';
            $cards[$name] = ['description' => $text('description'), 'icon' => $text('icon'), 'tags' => $text('tags'), 'vendor' => trim($text('vendor_name')), 'endpoints' => $ends, 'name_rule' => $rule, 'status' => $status];
        }

        return [$cards, $makers];
    }

    /**
     * Chỉ nhận đường dẫn theo từng loại hoặc danh sách các loại
     */
    public static function endpointsProblem(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }
        $v = json_decode($text);
        if ($v === null) {
            return 'invalid endpoints';
        }
        if (is_array($v)) {
            return array_filter($v, fn ($x) => !is_string($x) || trim($x) === '') ? 'endpoint types must be non-empty strings' : '';
        }
        if (!$v instanceof \stdClass) {
            return 'endpoints must be a JSON object or array';
        }
        foreach (get_object_vars($v) as $type => $x) {
            if (trim((string) $type) === '') {
                return 'endpoint type is required';
            }
            if ($x instanceof \stdClass) {
                if (isset($x->method) and !in_array($x->method, ['', 'GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'], true)) {
                    return 'invalid endpoint HTTP method';
                }
                $x = $x->path ?? '';
            } elseif (!is_string($x)) {
                return 'endpoint configuration must be a path or object';
            }
            if (!is_string($x) or !str_starts_with($x, '/')) {
                return 'endpoint paths must start with /';
            }
        }

        return '';
    }

    private function vendorNamed(string $name): ?array
    {
        foreach ($name === '' ? [] : $this->vendors as $v) {
            if (strtolower(trim($v['name'])) === strtolower(trim($name))) {
                return $v;
            }
        }

        return null;
    }

    private function vendorOf(array $m): ?array
    {
        return array_values(array_filter($this->vendors, fn ($v) => (int) $v['id'] === $m['vendor_id']))[0] ?? null;
    }

    private function facts(array $m): array
    {
        return ['vendor' => $this->vendorOf($m)['name'] ?? ''] + array_intersect_key($m, self::BLANK);
    }

    /**
     * Đổi mỗi khi mục ở đây, nhà cung cấp của nó hoặc nhà cung cấp nó sắp nhận đổi
     */
    private function version(?array $local, array $card): string
    {
        $mark = fn (?array $v) => $v === null ? [] : [$v['id'], $v['updated_time'], $v['name']];

        return hash('sha256', Reply::encode([$local, $local === null ? [] : $mark($this->vendorOf($local)), $mark($this->vendorNamed($card['vendor']))]));
    }
}
