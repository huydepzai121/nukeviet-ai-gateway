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
use NukeViet\Module\aigateway\Relay\Extras;

/**
 * Trang Channels: danh sách, thêm, sửa, xóa, sao chép và đổi theo nhãn
 */
final class ChannelDesk
{
    private string $table;

    public function __construct(private App $app)
    {
        $this->table = $app->table . '_channels';
    }

    private function find(int $id): ?Channel
    {
        return $this->app->core->channels->find($id);
    }

    public function list(): Reply
    {
        $q = $this->app->req;
        $sql = $this->app->sql;
        $page = new Page($q);
        $where = $args = [];
        [$word, $model, $group, $status] = [$q->query('keyword'), $q->query('model'), $q->query('group'), $q->query('status')];
        $byTag = $q->query('tag_mode') === 'true';
        if ($word !== '') {
            $ids = [preg_match('/^\d{1,10}$/', $word) ? (int) $word : 0, ...$this->withKey($word)];
            $find = '(id IN (' . implode(',', array_fill(0, count($ids), '?')) . ") OR name LIKE ? ESCAPE '!' OR base_url LIKE ? ESCAPE '!')";
            $with = [...$ids, Sql::like($word), Sql::like($word)];
        } else {
            [$find, $with] = ['1=1', []];
        }
        if ($model !== '') {
            $find .= " AND models LIKE ? ESCAPE '!'";
            $with[] = Sql::like($model);
        }
        if ($word !== '' or $model !== '') {
            // Xem theo nhãn: một kênh khớp kéo theo cả nhãn của nó
            $where[] = $byTag ? 'tag IN (SELECT tag FROM ' . $this->table . " WHERE tag<>'' AND " . $find . ')' : $find;
            $args = $with;
        }
        if ($group !== '' and $group !== 'all') {
            $where[] = "CONCAT(',', grp, ',') LIKE ? ESCAPE '!'";
            $args[] = Sql::like(',' . $group . ',');
        }
        if ($status === 'enabled' or $status === '1') {
            $where[] = 'status=1';
        } elseif ($status === 'disabled' or $status === '0') {
            $where[] = 'status<>1';
        }
        $type = $q->queryInt('type', -1);
        $counts = [];
        $total = 0;
        foreach ($sql->all('SELECT type, COUNT(*) AS n FROM ' . $this->table . self::where($where) . ' GROUP BY type ORDER BY type', $args) as $row) {
            $counts[$row['type']] = (int) $row['n'];
            $total += $type < 0 || $type === (int) $row['type'] ? (int) $row['n'] : 0;
        }
        if ($type >= 0) {
            $where[] = 'type=?';
            $args[] = $type;
        }
        $by = $q->query('sort_by');
        $order = ' ORDER BY ' . (in_array($by, ['id', 'name', 'response_time', 'test_time', 'used_quota', 'balance', 'weight'], true) ? $by : 'priority') . ($q->query('sort_order') === 'asc' ? ' ASC' : ' DESC') . ', id DESC';
        $rows = [];
        if ($byTag) {
            $where[] = "tag<>''";
            $total = (int) $sql->val('SELECT COUNT(DISTINCT tag) FROM ' . $this->table . self::where($where), $args);
            foreach ($sql->all('SELECT DISTINCT tag FROM ' . $this->table . self::where($where) . ' ORDER BY tag' . $page->limit(), $args) as $row) {
                array_push($rows, ...$this->app->core->channels->select(self::where([...$where, 'tag=?']) . $order, [...$args, $row['tag']]));
            }
        } else {
            $rows = $this->app->core->channels->select(self::where($where) . $order . $page->limit(), $args);
        }

        return $page->reply($total, array_map(fn (Channel $c) => $c->json(), $rows), ['type_counts' => (object) $counts, 'max_retries' => $this->app->options->int('RetryTimes')]);
    }

    private static function where(array $where): string
    {
        return $where ? ' WHERE ' . implode(' AND ', $where) : '';
    }

    /**
     * Các kênh có đúng khóa này. Khóa lưu dạng mã hóa nên phải so từng kênh
     *
     * @return int[]
     */
    private function withKey(string $key): array
    {
        return strlen($key) < 16 ? [] : array_map(fn (Channel $c) => $c->id, array_filter($this->app->core->channels->select(), fn (Channel $c) => $c->key === $key));
    }

    /**
     * Tên bỏ khoảng trắng và bỏ trùng, nối bằng dấu phẩy
     */
    private static function csv(string $text): string
    {
        return implode(',', Channel::csv($text));
    }

    private static function checkAddress(string $url): void
    {
        if ($url !== '' and !Channel::isPlan($url) and !preg_match('#^https?://#', $url)) {
            Stop::refuse('Base URL must start with http:// or https://');
        }
        strlen($url) > 255 && Stop::refuse('Base URL is too long');
    }

    /**
     * Luật riêng của kênh, chỉ nhận đối tượng JSON
     */
    private static function rules(string $text): string
    {
        return json_decode($text) instanceof \stdClass ? $text : '';
    }

    private static function orNull(string $text, int $most): ?string
    {
        return $text === '' ? null : mb_substr($text, 0, $most);
    }

    private static function checkNumbers(array $row): void
    {
        if ($row['type'] < 0 or $row['type'] > 65535 or $row['weight'] < 0 or $row['weight'] > 4294967295) {
            Stop::refuse('Invalid parameters');
        }
    }

    /**
     * Các ô ghi đè của kênh, dừng lại khi có ô không dùng được
     */
    private static function extras(Req $f, string $setting, ?Channel $old = null): array
    {
        $out = [
            'param_override' => trim($f->str('param_override', $old->paramOverride ?? '')), 'header_override' => trim($f->str('header_override', $old->headerOverride ?? '')),
            'status_code_mapping' => trim($f->str('status_code_mapping', $old->statusMapping ?? ''))
        ];
        $why = Extras::problem($setting, ...array_values($out));
        $why === '' || Stop::refuse($why);

        return array_map(fn ($s) => $s === '' ? null : $s, $out);
    }

    public function add(): Reply
    {
        $body = $this->app->req->body();
        $f = $this->app->req->part($body['channel'] ?? null);
        [$name, $models, $keys] = [trim($f->str('name')), self::csv($f->str('models')), trim($f->str('key'))];
        if ($name === '' or $keys === '' or $models === '') {
            return Reply::refuse('Name, key and models are required');
        }
        $base = trim($f->str('base_url'));
        self::checkAddress($base);
        $row = [
            'type' => $f->int('type', 1), 'status' => $f->int('status', 1) === 1 ? 1 : 2, 'name' => mb_substr($name, 0, 190), 'weight' => $f->int('weight'), 'created_time' => time(),
            'base_url' => $base, 'models' => $models, 'grp' => self::csv($f->str('group', 'default')) ?: 'default', 'model_mapping' => $f->str('model_mapping') ?: null,
            'priority' => $f->int('priority'), 'auto_ban' => $f->int('auto_ban', 1) === 1, 'tag' => self::orNull($f->str('tag'), 190), 'remark' => self::orNull($f->str('remark'), 255),
            'test_model' => self::orNull($f->str('test_model'), 190), 'openai_organization' => self::orNull($f->str('openai_organization'), 190),
            'setting' => self::rules($f->str('setting')), 'settings' => Watch::edited($f->str('settings'), '')
        ];
        $row += self::extras($f, $row['setting']);
        self::checkNumbers($row);
        $list = array_filter(array_map('trim', ($body['mode'] ?? 'single') === 'batch' ? explode("\n", $keys) : [$keys]), 'strlen');
        $ids = $this->app->sql->atomic(fn () => array_map(fn ($key) => $this->app->sql->insert($this->table, $row + ['api_key' => $this->app->core->crypt->encrypt($key)]), array_values($list)));

        return Reply::data(['id' => $ids[0], 'ids' => $ids, 'results' => array_map(fn ($i, $id) => ['channel_id' => $id, 'input_index' => $i], array_keys($ids), $ids)]);
    }

    public function update(): Reply
    {
        $f = $this->app->req;
        // Như New API, trạng thái có đường dẫn riêng
        if ($f->has('status')) {
            return Reply::refuse('Invalid parameters');
        }
        $old = $this->find($f->int('id'));
        if ($old === null) {
            return Reply::refuse('Channel not found');
        }
        $base = trim($f->str('base_url', $old->baseUrl));
        self::checkAddress($base);
        $models = self::csv($f->str('models', $old->models));
        if ($models === '') {
            return Reply::refuse('Models are required');
        }
        $key = trim($f->str('key'));
        $row = [
            'type' => $f->int('type', $old->type), 'name' => mb_substr($f->str('name', $old->name), 0, 190), 'weight' => $f->int('weight', $old->weight), 'base_url' => $base, 'models' => $models,
            'grp' => self::csv($f->str('group', $old->group)) ?: 'default', 'model_mapping' => $f->str('model_mapping', (string) $old->mapping) ?: null, 'priority' => $f->int('priority', $old->priority),
            'auto_ban' => $f->int('auto_ban', $old->autoBan) === 1, 'tag' => self::orNull($f->str('tag', (string) $old->tag), 190), 'remark' => self::orNull($f->str('remark', (string) $old->remark), 255),
            'test_model' => self::orNull($f->str('test_model', (string) $old->testModel), 190), 'setting' => self::rules($f->str('setting', $old->setting)),
            'settings' => $f->has('settings') ? Watch::edited($f->str('settings'), $old->settings) : $old->settings
        ];
        $row += self::extras($f, $row['setting'], $old);
        self::checkNumbers($row);
        // Danh sách không bao giờ trả khóa nên để trống nghĩa là không đổi
        if ($key !== '') {
            $row += ['api_key' => $this->app->core->crypt->encrypt($key), 'access_token' => null];
        }
        $legacy = $old->legacy;
        if ($row['type'] !== $old->type or ($old->type === 33 and $key !== '')) {
            // Phần khai báo của bản trước nói về loại kênh và khóa cũ
            $legacy = [];
        } elseif ($legacy and $base !== $old->baseUrl) {
            // Địa chỉ nhập ở đây theo cách của New API, không có phiên bản API ở cuối
            $legacy['tail'] = ($legacy['api_format'] ?? '') === 'anthropic' || preg_match('#/v\d+[a-z]*(/|$)#', $base) ? '' : '/v1';
        }
        if ($legacy !== $old->legacy) {
            $row['legacy'] = $legacy ? Reply::encode($legacy) : null;
        }
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET `' . implode('`=?, `', array_keys($row)) . '`=? WHERE id=?', [...array_values($row), $old->id]);

        return Reply::data($this->find($old->id)->json());
    }

    public function show(int $id): Reply
    {
        $c = $this->find($id);

        return $c === null ? Reply::refuse('Channel not found') : Reply::data($c->json());
    }

    public function delete(int $id): Reply
    {
        return $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE id=?', [$id]) ? Reply::ok() : Reply::refuse('Channel not found');
    }

    /**
     * 1 bật kênh, 2 tắt. Trả lời kênh có thay đổi hay không
     */
    public function setStatus(int $id): Reply
    {
        $status = $this->status();

        return Reply::data($this->switch($id, $status) > 0);
    }

    private function status(): int
    {
        $status = $this->app->req->int('status');
        in_array($status, [1, 2], true) || Stop::refuse('Invalid parameters');

        return $status;
    }

    private function switch(int $id, int $status): int
    {
        // Bật bằng tay cũng bỏ thời gian nghỉ sau lỗi
        return $this->app->sql->exec('UPDATE ' . $this->table . ' SET status=?, cooldown_until=0, backoff_level=0 WHERE id=? AND status<>?', [$status, $id, $status]);
    }

    public function deleteDisabled(): Reply
    {
        return Reply::data($this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE status IN (2, 3)'));
    }

    /**
     * Xóa, bật tắt hoặc gắn nhãn nhiều kênh một lần
     *
     * @param string $what delete, status, tag
     */
    public function many(string $what): Reply
    {
        $ids = $this->app->req->body()['ids'] ?? [];
        if (!is_array($ids) or !$ids or array_filter($ids, fn ($id) => !is_int($id))) {
            return Reply::refuse('Invalid parameters');
        }
        $status = $what === 'status' ? $this->status() : 0;
        $tag = self::orNull(trim($this->app->req->str('tag')), 190);
        $n = 0;
        foreach ($ids as $id) {
            $n += match ($what) {
                'status' => $this->switch($id, $status),
                'tag' => $this->app->sql->exec('UPDATE ' . $this->table . ' SET tag=? WHERE id=?', [$tag, $id]),
                default => $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE id=?', [$id])
            };
        }

        return Reply::data($what === 'tag' ? count($ids) : $n);
    }

    /**
     * Kênh giống hệt dưới tên khác, gồm cả khóa
     */
    public function copy(int $id): Reply
    {
        $row = $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE id=?', [$id]);
        if ($row === null) {
            return Reply::refuse('Failed to fetch channel. Please try again later');
        }
        $row['name'] = mb_substr($row['name'] . $this->app->req->query('suffix', '_copy'), 0, 190);
        $row['created_time'] = time();
        if (!in_array(strtolower($this->app->req->query('reset_balance')), ['false', '0', 'f'], true)) {
            $row['balance'] = $row['used_quota'] = 0;
        }
        unset($row['id']);

        return Reply::data(['id' => $this->app->sql->insert($this->table, $row)]);
    }

    /**
     * Cổng đọc thẳng bảng kênh nên không có bảng phụ nào phải dựng lại
     */
    public function check(): Reply
    {
        return Reply::data(['success' => (int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->table), 'fails' => 0]);
    }

    /**
     * Tên các model để chọn khi khai kênh
     */
    public function knownModels(bool $enabledOnly = false): Reply
    {
        $names = [];
        foreach ($this->app->core->channels->select($enabledOnly ? 'WHERE status=1' : '') as $c) {
            $names += array_flip($this->app->core->channels->namesOf($c));
        }
        $names = array_map('strval', array_keys($names));
        sort($names, SORT_STRING);

        return Reply::data($enabledOnly ? $names : array_map(fn ($m) => ['id' => $m, 'object' => 'model'], $names));
    }

    // Theo nhãn

    public function switchTag(bool $on): Reply
    {
        $tag = $this->app->req->str('tag');
        if ($tag === '') {
            return Reply::refuse('Invalid parameters');
        }
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET status=?, cooldown_until=0, backoff_level=0 WHERE tag=?', [$on ? 1 : 2, $tag]);

        return Reply::ok();
    }

    /**
     * Phần nào được gửi thì thay giá trị của mọi kênh có nhãn. Tên mới để trống là gỡ nhãn
     */
    public function editTag(): Reply
    {
        $f = $this->app->req;
        $tag = $f->str('tag');
        if ($tag === '') {
            return Reply::refuse('Tag cannot be empty');
        }
        $set = [];
        if ($f->has('model_mapping')) {
            $text = trim($f->str('model_mapping'));
            if ($text !== '' and !str_starts_with($text, '{')) {
                return Reply::refuse('Model mapping must be a valid JSON object');
            }
            if ($text !== '' and !json_decode($text) instanceof \stdClass) {
                return Reply::refuse('Model mapping must be valid JSON');
            }
            $set['model_mapping'] = $text === '' || $text === '{}' ? null : $text;
        }
        foreach (['models' => 'models', 'groups' => 'grp'] as $name => $column) {
            $list = self::csv($f->str($name));
            $list === '' || $set[$column] = $list;
        }
        $f->has('priority') && $set['priority'] = $f->int('priority');
        $f->has('weight') && $set['weight'] = max($f->int('weight'), 0);
        if ($f->has('new_tag') and trim($f->str('new_tag')) !== $tag) {
            $set['tag'] = self::orNull(trim($f->str('new_tag')), 190);
        }
        if ($set) {
            $this->app->sql->exec('UPDATE ' . $this->table . ' SET `' . implode('`=?, `', array_keys($set)) . '`=? WHERE tag=?', [...array_values($set), $tag]);
        }

        return Reply::ok();
    }

    /**
     * Danh sách model dài nhất trong các kênh có nhãn
     */
    public function tagModels(): Reply
    {
        $tag = $this->app->req->query('tag');
        if ($tag === '') {
            return Reply::json(400, ['success' => false, 'message' => 'Tag cannot be empty']);
        }
        $best = '';
        foreach ($this->app->sql->all('SELECT models FROM ' . $this->table . ' WHERE tag=? ORDER BY id', [$tag]) as $row) {
            if ($row['models'] !== '' and ($best === '' or substr_count($row['models'], ',') > substr_count($best, ','))) {
                $best = $row['models'];
            }
        }

        return Reply::data($best);
    }

    // Hỏi nhà cung cấp

    public function test(int $id): Reply
    {
        $c = $this->find($id);
        if ($c === null) {
            return Reply::refuse('Channel not found');
        }
        $q = $this->app->req;
        $test = new ChannelTest($this->app->core);
        $why = $test->run($c, trim($q->query('model')), $q->query('endpoint_type'), in_array($q->query('stream'), ['true', '1'], true));
        if ($test->ms === 0) {
            return Reply::refuse($why);
        }
        $test->file($c, $why, null);

        return Reply::json(200, ['success' => $why === '', 'message' => $why, 'time' => $test->ms / 1000]);
    }

    /**
     * Model mà nhà cung cấp có, của kênh đã lưu hoặc của kênh đang khai
     */
    public function fetchModels(int $id): Reply
    {
        $f = $this->app->req;
        $c = $id > 0 ? $this->find($id) : Channel::blank($f->int('type'), $f->str('key'), trim($f->str('base_url')));
        if ($c === null) {
            return Reply::refuse('Channel not found');
        }
        $told = (new Upstream($this->app))->models($c);

        return is_string($told) ? Reply::refuse('Failed to fetch models: ' . $told) : Reply::data($told);
    }

    public function balance(int $id): Reply
    {
        $c = $this->find($id);
        if ($c === null) {
            return Reply::refuse('Channel not found');
        }
        if (!Upstream::canWeigh($c->type)) {
            return Reply::refuse('Not implemented yet');
        }
        $up = new Upstream($this->app);
        $told = $up->balance($c);
        $up->fileBalance($id, $told);

        return is_string($told) ? Reply::refuse($told) : Reply::json(200, ['success' => true, 'message' => '', 'balance' => $told, 'balance_detail' => $this->find($id)?->detail()]);
    }

    // Theo dõi model của nhà cung cấp

    private function keepWatch(int $id, Watch $w, ?array $models): void
    {
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET settings=?' . ($models === null ? '' : ', models=?') . ' WHERE id=?', [$w->text(), ...($models === null ? [] : [implode(',', $models)]), $id]);
    }

    /**
     * Ghi lại kết quả kiểm tra. $apply cho phép kênh tự đồng bộ nhận luôn model mới, trả về số model đã thêm
     */
    public function fileModels(int $id, array|string $told, bool $apply): int
    {
        $c = $this->find($id);
        if ($c === null) {
            return 0;
        }
        $w = Watch::read($c->settings);
        $w->checked = time();
        if (is_string($told)) {
            $this->keepWatch($id, $w, null);

            return 0;
        }
        $have = Channel::csv($c->models);
        [$add, $w->gone] = Watch::changes($have, $told, $w->ignored, json_decode((string) $c->mapping, true) ?: []);
        if ($apply and $w->sync and $add) {
            $w->found = [];
            $this->keepWatch($id, $w, [...$have, ...$add]);

            return count($add);
        }
        $w->found = $add;
        $this->keepWatch($id, $w, null);

        return 0;
    }

    private static function names(mixed $list): array
    {
        return is_array($list) ? Watch::tidy(array_filter($list, 'is_string')) : [];
    }

    private function asked(): Channel
    {
        $id = $this->app->req->int('id');
        $id > 0 || Stop::refuse('invalid channel id');

        return $this->find($id) ?? Stop::refuse('Channel not found');
    }

    public function detect(): Reply
    {
        $c = $this->asked();
        $told = (new Upstream($this->app))->models($c);
        $this->fileModels($c->id, $told, false);
        if (is_string($told)) {
            return Reply::refuse($told);
        }
        $w = Watch::read($this->find($c->id)->settings);

        return Reply::data(['channel_id' => $c->id, 'channel_name' => $c->name, 'add_models' => $w->found, 'remove_models' => $w->gone, 'last_check_time' => $w->checked, 'auto_added_models' => 0]);
    }

    /**
     * Chỉ chọn được những tên mà lần kiểm tra gần nhất tìm thấy
     */
    private function change(Channel $c, array $add, array $ignore, array $remove): array
    {
        $w = Watch::read($c->settings);
        $within = fn (array $a, array $b) => array_values(array_intersect($a, $b));
        $without = fn (array $a, array $b) => array_values(array_diff($a, $b));
        $adding = $within($add, $w->found);
        $ignoring = $within($ignore, $w->found);
        $removing = $without($within($remove, $w->gone), $adding);
        $have = Channel::csv($c->models);
        $next = $without(Watch::tidy([...$have, ...$adding]), $removing);
        $w->ignored = $without(Watch::tidy([...$w->ignored, ...$ignoring]), $adding);
        $w->found = $without($w->found, [...$adding, ...$ignoring]);
        $w->gone = $without($w->gone, $removing);
        $w->checked = time();
        $this->keepWatch($c->id, $w, $next === $have ? null : $next);

        return ['added_models' => $adding, 'removed_models' => $removing, 'ignored_models' => $ignoring, 'remaining_models' => $w->found, 'remaining_remove_models' => $w->gone, 'models' => implode(',', $next), 'settings' => $w->text()];
    }

    public function applyUpdates(): Reply
    {
        $c = $this->asked();
        $f = $this->app->req->body();

        return Reply::data(['id' => $c->id] + $this->change($c, self::names($f['add_models'] ?? null), self::names($f['ignore_models'] ?? null), self::names($f['remove_models'] ?? null)));
    }

    public function applyAllUpdates(): Reply
    {
        $lines = [];
        $added = $removed = 0;
        foreach ($this->app->core->channels->select('WHERE status=1 ORDER BY id') as $c) {
            $w = Watch::read($c->settings);
            if (!$w->on or (!$w->found and !$w->gone)) {
                continue;
            }
            $d = $this->change($c, $w->found, [], $w->gone);
            $added += count($d['added_models']);
            $removed += count($d['removed_models']);
            $lines[] = ['channel_id' => $c->id, 'channel_name' => $c->name] + array_diff_key($d, ['ignored_models' => 1, 'models' => 1, 'settings' => 1]);
        }

        return Reply::data(['processed_channels' => count($lines), 'added_models' => $added, 'removed_models' => $removed, 'failed_channel_ids' => [], 'results' => $lines]);
    }
}
