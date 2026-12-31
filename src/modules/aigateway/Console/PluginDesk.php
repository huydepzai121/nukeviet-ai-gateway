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

use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Tasks\Gears;
use NukeViet\Module\aigateway\Tasks\Look;
use NukeViet\Module\aigateway\Tasks\Shelf;

/**
 * Trang quản lý plugin dưới /api/plugin/task, chỉ cho quản trị tối cao, và danh sách plugin cho các trang khác chọn
 */
final class PluginDesk
{
    private const MOST_SOURCE = 8388608;
    private const MOST_ICON = 700000;
    private const MARKETS = [
        ['name' => 'Official', 'index_url' => 'https://www.newapi.ai/api/v1/plugins/index.json'],
        ['name' => 'GitHub', 'index_url' => 'https://raw.githubusercontent.com/QuantumNous/new-api-plugins/main/index.json'],
        ['name' => 'Community', 'index_url' => 'https://www.newapi.ai/api/v1/community/index.json']
    ];

    private Gears $gears;
    private string $table;

    public function __construct(private App $app)
    {
        $this->gears = new Gears($app->core);
        $this->table = $this->gears->table;
    }

    /**
     * Kênh gắn với plugin theo mã, và số tác vụ của nó chưa xong
     *
     * @return array{0: array, 1: int}
     */
    private function usage(string $key): array
    {
        $list = [];
        foreach ($this->app->core->channels->live() as $c) {
            if (in_array($c->type, [60, 61], true) and $c->plugin === $key) {
                $list[] = ['id' => $c->id, 'name' => $c->name, 'type' => $c->type];
            }
        }

        return [$list, (int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->app->table . '_tasks WHERE platform=? AND ' . Shelf::OPEN, [$key])];
    }

    private static function parts(\stdClass $meta, array $hooks): array
    {
        return ['task' => Look::text($meta, 'fetchMode') !== '', 'provider' => Look::items($meta, 'relay') !== [], 'transform' => $hooks !== [], 'transform_hooks' => $hooks, 'login' => false, 'refresh' => false];
    }

    private static function builtin(string $key): ?\stdClass
    {
        return Gears::builtins()[$key] ?? null;
    }

    /**
     * Bản đang dùng, hoặc bản được hỏi
     */
    private function version(string $key, string $version = ''): ?array
    {
        return $version === ''
            ? $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE plugin_key=? AND active=1', [$key])
            : $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE plugin_key=? AND version=?', [$key, $version]);
    }

    private static function row(array $r): array
    {
        return ['id' => (int) $r['id'], 'key' => $r['plugin_key'], 'api_version' => 1, 'version' => $r['version'], 'source' => $r['source'], 'source_hash' => $r['source_hash'], 'enabled' => (bool) $r['enabled'], 'active' => (bool) $r['active'], 'created_at' => (int) $r['created_at'], 'remark' => $r['remark']];
    }

    private static function detail(array $r): array
    {
        $meta = json_decode($r['meta']);

        return ['plugin' => self::row($r), 'meta' => $meta, 'source' => $r['source'], 'layer' => 'override', 'has_icon' => $r['icon'] !== '', 'skipped_routes' => []] + self::parts($meta, json_decode($r['hooks'], true));
    }

    private function list(): Reply
    {
        $off = $this->gears->off();
        $lines = [];
        $own = $this->app->sql->all('SELECT ' . Gears::COLUMNS . ' FROM ' . $this->table . ' WHERE active=1');
        $taken = array_column($own, 'plugin_key');
        foreach (Gears::builtins() as $key => $b) {
            if (in_array($key, $taken, true)) {
                continue;
            }
            $on = !in_array($key, $off, true);
            $lines[] = ['meta' => $b->meta, 'source' => 'factory', 'enabled' => $on, 'active' => true, 'source_hash' => $b->source_hash, 'has_icon' => (bool) $b->icon, 'remark' => '',
                'runtime_status' => $on ? 'registered' : 'disabled', 'channel_count' => 0, 'in_flight_count' => 0, 'skipped_routes' => []] + self::parts($b->meta, $b->hooks);
        }
        foreach ($own as $o) {
            $key = $o['plugin_key'];
            $below = self::builtin($key);
            $meta = json_decode($o['meta']);
            [$channels, $open] = $below ? [[], 0] : $this->usage($key);
            $lines[] = ['meta' => $meta, 'source' => $below ? 'override_over_factory' : 'override', 'enabled' => (bool) $o['enabled'], 'active' => true, 'source_hash' => $o['source_hash'], 'has_icon' => $o['icon'] !== '', 'remark' => $o['remark'],
                'runtime_status' => $o['enabled'] ? 'registered' : ($below && in_array($key, $off, true) ? 'disabled' : 'disabled_fallback')] + ($below ? ['factory_meta' => $below->meta] : [])
                + ['channel_count' => count($channels), 'in_flight_count' => $open, 'skipped_routes' => []] + self::parts($meta, json_decode($o['hooks'], true));
        }
        usort($lines, fn ($a, $b) => Look::number($b['meta'], 'sortPriority') <=> Look::number($a['meta'], 'sortPriority') ?: strcmp($a['meta']->key, $b['meta']->key));

        return Reply::data($lines);
    }

    /**
     * Ảnh phải là PNG, hoặc hình vẽ SVG không chạy mã và không tải gì từ nơi khác
     */
    public static function iconProblem(string $icon): string
    {
        if (strlen($icon) > self::MOST_ICON) {
            return 'plugin icon must not exceed ' . self::MOST_ICON . ' bytes';
        }
        if (!preg_match('#^data:image/(png|svg\+xml);base64,(.*)$#Ds', $icon, $m)) {
            return 'plugin icon must be data:image/png;base64,... or data:image/svg+xml;base64,...';
        }
        $bytes = base64_decode($m[2], true);
        if ($bytes === false) {
            return 'plugin icon payload is not valid base64';
        }
        if ($m[1] === 'png') {
            return strlen($bytes) > 8 && substr($bytes, 1, 3) === 'PNG' ? '' : 'plugin icon PNG payload is not a PNG image';
        }
        $text = strtolower($bytes);
        $has = fn (array $list) => array_values(array_filter($list, fn ($bad) => str_contains($text, $bad)))[0] ?? '';
        if (!str_contains($text, '<svg')) {
            return 'plugin icon SVG root element must be svg';
        }
        if (preg_match('/<!(?!--)/', $text)) {
            return 'plugin icon SVG must not contain a DOCTYPE or other directives';
        }
        $bad = $has(['<script', '<foreignobject']);
        if ($bad !== '') {
            return 'plugin icon SVG must not contain ' . substr($bad, 1) . ' elements';
        }
        if ($has(['javascript:', 'href="http', "href='http", 'url(http', '@import']) !== '') {
            return 'plugin icon SVG must not reference scripts or external resources';
        }

        return preg_match('/[\s"\'\/]on[a-z]+\s*=/', $text) ? 'plugin icon SVG must not contain event handler attributes' : '';
    }

    private function upload(): Reply
    {
        $req = $this->app->req;
        $source = $req->str('source');
        if ($source === '') {
            return Reply::refuse("Key: 'taskPluginUploadRequest.Source' Error:Field validation for 'Source' failed on the 'required' tag");
        }
        if (strlen($source) > self::MOST_SOURCE) {
            return Reply::refuse('plugin source exceeds 8 MiB');
        }
        $hash = hash('sha256', $source);
        $told = strtolower(trim($req->str('sourceSha256')));
        if ($told !== '' and $told !== $hash) {
            return Reply::refuse('plugin source sha256 mismatch');
        }
        try {
            $p = Gears::read($source, time());
        } catch (Trouble $e) {
            return Reply::refuse($e->getMessage());
        }
        if (Look::items($p['meta'], 'relay')) {
            return Reply::refuse('Plugins that relay chat requests are not supported by this gateway yet');
        }
        $icon = trim($req->str('icon'));
        $why = $icon === '' ? '' : self::iconProblem($icon);
        if ($why !== '') {
            return Reply::refuse($why);
        }
        $values = ['enabled' => $req->bool('enabled', true) ? 1 : 0, 'remark' => mb_substr($req->str('remark'), 0, 255), 'meta' => Reply::encode($p['meta']), 'hooks' => Reply::encode($p['hooks'])];
        $sql = $this->app->sql;
        $old = $this->version($p['key'], $p['version']);
        if ($old !== null) {
            if ($old['source_hash'] !== $hash) {
                return Reply::refuse('plugin key and version already exist with different source');
            }
            $values['icon'] = $icon ?: $old['icon'];
            $sql->exec('UPDATE ' . $this->table . ' SET ' . implode('=?, ', array_keys($values)) . '=? WHERE id=?', [...array_values($values), $old['id']]);
        } else {
            $sql->insert($this->table, ['plugin_key' => $p['key'], 'version' => $p['version'], 'source' => $source, 'source_hash' => $hash, 'icon' => $icon, 'active' => $this->version($p['key']) === null ? 1 : 0, 'created_at' => time()] + $values);
        }

        return Reply::data(self::detail($this->version($p['key'], $p['version'])));
    }

    private function show(string $key, string $version): Reply
    {
        $r = $this->version($key, $version);
        if ($r !== null) {
            return Reply::data(self::detail($r));
        }
        $b = self::builtin($key);
        if ($version !== '' or $b === null) {
            return Reply::refuse($version === '' ? Gears::MISSING : 'record not found');
        }

        return Reply::data(['meta' => $b->meta, 'source' => Gears::builtinSource($key), 'layer' => 'factory', 'has_icon' => (bool) $b->icon, 'skipped_routes' => []] + self::parts($b->meta, $b->hooks));
    }

    /**
     * Chính tấm ảnh, trình duyệt chỉ vẽ nó
     */
    private function icon(string $key, string $version): Reply
    {
        $icon = $this->version($key, $version)['icon'] ?? '';
        if ($icon === '' and $version === '') {
            $icon = Gears::builtinIcon($key);
        }
        if (!preg_match('#^data:(image/(?:png|svg\+xml));base64,(.*)$#Ds', $icon, $m)) {
            return new Reply(404, '', 'text/plain');
        }

        return (new Reply(200, (string) base64_decode($m[2]), $m[1]))->with('Cache-Control', 'private, max-age=3600')->with('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
    }

    private static function inUse(array $channels, int $open): Reply
    {
        return Reply::json(200, ['success' => false, 'message' => 'task plugin is still in use', 'data' => ['channels' => $channels, 'in_flight_count' => $open]]);
    }

    private function activate(string $key): Reply
    {
        $r = $this->version($key, $this->app->req->str('version'));
        if ($r === null) {
            return Reply::refuse('plugin version not found');
        }
        $this->app->sql->atomic(function () use ($key, $r) {
            $this->app->sql->exec('UPDATE ' . $this->table . ' SET active=0 WHERE plugin_key=?', [$key]);
            $this->app->sql->exec('UPDATE ' . $this->table . ' SET active=1, enabled=1 WHERE id=?', [$r['id']]);
        });

        return Reply::data(['pricing_issues' => []]);
    }

    private function toggle(string $key): Reply
    {
        $req = $this->app->req;
        if (!is_bool($req->body()['enabled'] ?? null)) {
            return Reply::refuse('enabled is required');
        }
        $on = $req->bool('enabled');
        $own = $this->version($key);
        $below = self::builtin($key) !== null;
        if ($own === null and !$below) {
            return Reply::refuse('record not found');
        }
        $stopped = $freed = 0;
        $table = $this->app->table . '_channels';
        if (!$on) {
            [$channels, $open] = $this->usage($key);
            $cascade = $req->query('cascade') === 'true';
            if (($channels and !$cascade) or ($open > 0 and $req->query('force') !== 'true')) {
                return self::inUse($channels, $open);
            }
            if ($cascade) {
                $freed = $this->app->sql->exec('UPDATE ' . $table . " SET plugin='' WHERE type=60 AND status=1 AND plugin=?", [$key]);
                $stopped = $this->app->sql->exec('UPDATE ' . $table . ' SET status=2 WHERE type=61 AND status=1 AND plugin=?', [$key]);
                $this->app->core->channels->forget();
            }
        }
        if ($below) {
            $list = array_values(array_diff($this->gears->off(), [$key]));
            $on || $list[] = $key;
            sort($list);
            $this->app->options->save([Gears::DISABLED => Reply::encode($list)]);
        }
        $own && $this->app->sql->exec('UPDATE ' . $this->table . ' SET enabled=? WHERE id=?', [$on ? 1 : 0, $own['id']]);

        return Reply::data(['plugin_enabled' => $on, 'disabled_channels' => $stopped, 'unbound_channels' => $freed] + ($on ? ['pricing_issues' => []] : []));
    }

    private function drop(string $key, string $version): Reply
    {
        $r = $version === '' ? null : $this->version($key, $version);
        if ($r === null) {
            return Reply::refuse('override plugin version not found; factory plugins cannot be deleted');
        }
        if ($r['active'] and self::builtin($key) === null) {
            [$channels, $open] = $this->usage($key);
            if (($channels or $open > 0) and $this->app->req->query('force') !== 'true') {
                return self::inUse($channels, $open);
            }
        }
        $this->app->sql->atomic(function () use ($key, $r) {
            $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE id=?', [$r['id']]);
            $r['active'] && $this->app->sql->exec('UPDATE ' . $this->table . ' SET active=1 WHERE plugin_key=? ORDER BY created_at DESC, id DESC LIMIT 1', [$key]);
        });

        return Reply::data($r['active'] ? ['pricing_issues' => []] : null);
    }

    /**
     * Gọi thử một hàm của plugin với giá trị cho sẵn
     */
    private function dryRun(string $key): Reply
    {
        $c = json_decode($this->app->req->raw());
        $hook = Look::text($c, 'hook');
        if ($hook === '') {
            return Reply::refuse("Key: 'taskPluginDryRunRequest.Hook' Error:Field validation for 'Hook' failed on the 'required' tag");
        }
        $r = $this->version($key);
        $member = Look::text($c, 'member');
        try {
            return Reply::data($this->gears->start($key, (int) ($r['id'] ?? 0))->ask($hook . ($member === '' ? '' : '.' . $member), ...Look::items($c, 'args')));
        } catch (Trouble $e) {
            return Reply::refuse($e->getMessage());
        }
    }

    private function saveMarkets(): Reply
    {
        $out = [];
        $list = json_decode($this->app->req->raw());
        foreach (is_array($list) ? $list : [] as $one) {
            [$name, $url] = [trim(Look::text($one, 'name')), trim(Look::text($one, 'index_url'))];
            if ($name === '') {
                return Reply::refuse('marketplace source name is required');
            }
            if (!preg_match('#^https?://[^/\s]+#i', $url) or parse_url($url) === false) {
                return Reply::refuse('marketplace source index_url must be an absolute http(s) URL');
            }
            $out[] = ['name' => $name, 'index_url' => $url];
        }
        $this->app->options->save(['TaskPluginMarketplaceSources' => Reply::encode($out)]);

        return Reply::data($out);
    }

    /**
     * Mọi thứ dưới /api/plugin/task
     */
    public function route(string $route): Reply
    {
        $none = Reply::json(404, ['error' => ['message' => 'Invalid URL', 'type' => 'invalid_request_error']]);
        $version = $this->app->req->query('version');
        switch ($route) {
            case 'GET /api/plugin/task': return $this->list();
            case 'POST /api/plugin/task':
            case 'PUT /api/plugin/task': return $this->upload();
            case 'GET /api/plugin/task/marketplace/sources':
                $list = $this->app->options->get('TaskPluginMarketplaceSources');

                return Reply::data($list === '' ? self::MARKETS : json_decode($list));
            case 'PUT /api/plugin/task/marketplace/sources': return $this->saveMarkets();
        }
        if (!preg_match('#^(\w+) /api/plugin/task/([^/]+)(?:/(.*))?$#D', $route, $m)) {
            return $none;
        }
        [, $method, $key] = $m;
        $rest = $m[3] ?? '';
        if (preg_match('#^versions/([^/]+)(/delete)?$#D', $rest, $v) and $method === (isset($v[2]) ? 'POST' : 'DELETE')) {
            return $this->drop($key, $v[1]);
        }

        return match (rtrim($method . ' ' . $rest)) {
            'GET' => $this->show($key, $version),
            'GET icon' => $this->icon($key, $version),
            'GET versions' => Reply::data(array_map(self::row(...), $this->app->sql->all('SELECT * FROM ' . $this->table . ' WHERE plugin_key=? ORDER BY created_at DESC, id DESC', [$key]))),
            'POST activate' => $this->activate($key),
            'POST status' => $this->toggle($key),
            'POST dryrun' => $this->dryRun($key),
            default => $none
        };
    }

    /**
     * GET /api/task_plugin_options: plugin đang dùng. Tắt plugin tác vụ thì plugin xử lý yêu cầu vẫn còn
     */
    public function choices(): Reply
    {
        $whole = $this->gears->on();
        $empty = [
            'name' => '', 'description' => null, 'icon' => '', 'baseUrl' => '', 'sortPriority' => 0, 'website' => '', 'models' => null, 'channelTypes' => null, 'upstreams' => [], 'usageSchema' => null, 'usageProfiles' => null,
            'configSchema' => null, 'samples' => [], 'optional' => false, 'scope' => null, 'channelConfig' => null, 'keyHint' => null
        ];
        $out = [];
        foreach ($this->gears->live() as $key => $p) {
            if (!$whole and !$p['hooks']) {
                continue;
            }
            $one = ['key' => (string) $key];
            foreach ($empty as $name => $v) {
                $one[$name] = $p['meta']->{$name} ?? $v;
                $name === 'name' && isset($p['meta']->name_i18n) && $one['name_i18n'] = $p['meta']->name_i18n;
            }
            $out[] = $one + ['hasIcon' => $p['icon']] + self::parts($whole ? $p['meta'] : new \stdClass(), $p['hooks']) + ['checkKey' => false, 'balance' => false, 'relayPaths' => [], 'relayRoutes' => [], 'responsesWebsocket' => false];
        }

        return Reply::data($out);
    }
}
