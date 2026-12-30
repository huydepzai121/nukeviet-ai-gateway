<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Tasks;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Js\Plugin;
use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Field;

/**
 * Plugin tác vụ: mã JavaScript biết định dạng tác vụ của một nhà cung cấp. Plugin của New API đi kèm module trong thư mục
 * plugins, quản trị tối cao tải thêm được plugin khác hoặc bản mới hơn, bản tải lên nằm trong cơ sở dữ liệu và thay bản đi kèm
 */
final class Gears
{
    public const DISABLED = 'TaskPluginDisabledFactoryKeys';
    public const MISSING = 'task plugin not found';
    public const COLUMNS = 'id, plugin_key, version, source_hash, icon, enabled, active, created_at, remark, meta, hooks';

    /** Việc plugin làm được với một yêu cầu trên đường đi, theo thứ tự xảy ra */
    public const STAGES = ['ingress', 'request', 'outbound', 'egress', 'reply', 'report'];

    /** Đường dẫn của chính cổng, địa chỉ của plugin không được che mất */
    private const TAKEN = ['api', 'v1', 'v1beta', 'v1beta1', 'v2', 'pg', 'mj', 'suno', 'assets', 'static', 'dashboard', 'console', 'setup', 'login', 'register', 'oauth', 'pricing', 'about', 'rankings', 'task-plugins', 'favicon.ico', 'logo.png'];

    private const NEEDED_BY = [
        'openai_video' => ['protocols.openai_video.decodeRequest', 'protocols.openai_video.render', 'listArtifacts', 'buildContentRequest'],
        'openai_image' => ['protocols.openai_image.decodeRequest', 'protocols.openai_image.render'],
        'openai_responses' => ['protocols.openai_responses.decodeRequest']
    ];

    private static ?array $builtins = null;
    public string $table;
    /** @var Gear[]|null */
    private ?array $list = null;

    public function __construct(private Core $core)
    {
        $this->table = $core->table . '_task_plugins';
    }

    // Đọc một plugin

    private static function isKey(string $t): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $t);
    }

    public static function isSemver(string $t): bool
    {
        return (bool) preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)([-+][0-9A-Za-z.+-]*[0-9A-Za-z.])?$/D', $t);
    }

    /**
     * Phần tự giới thiệu của plugin theo khuôn của New API, trường không khai cũng có giá trị
     */
    private static function tidy(\stdClass $raw): \stdClass
    {
        $out = new \stdClass();
        $name = $raw->name ?? null;
        if ($name instanceof \stdClass) {
            $all = array_filter((array) $name, 'is_string');
            $out->name = ($all['en'] ?? '') ?: (string) (reset($all) ?: '');
            $out->name_i18n = $name;
        } else {
            $out->name = $name;
        }
        foreach ((array) $raw as $k => $v) {
            if ($k === 'name' or $k === 'auth') {
                continue;
            }
            if ($k === 'protocols') {
                $v = array_map(fn ($one) => is_string($one) ? (object) ['name' => $one] : $one, (array) $v);
            } elseif ($k === 'routes') {
                $v = array_map(function ($one) {
                    if (!Field::has($one, 'taskIdParam') and str_contains(Look::text($one, 'path'), '/:task_id')) {
                        $one->taskIdParam = 'task_id';
                    }

                    return $one;
                }, (array) $v);
            }
            $out->{$k} = $v;
        }
        foreach (['submitResponseTypes' => ['json'], 'models' => null, 'fetchMode' => '', 'allowedHosts' => null, 'routes' => null, 'protocols' => null] as $k => $v) {
            property_exists($raw, $k) || $out->{$k} = $v;
        }
        $auth = $raw->auth ?? '';
        $out->auth = $auth instanceof \stdClass ? $auth : (object) ['type' => is_string($auth) ? $auth : ''];

        return $out;
    }

    /**
     * Chạy phần đầu của plugin và xét những gì nó nói về mình
     *
     * @return array{key: string, version: string, meta: \stdClass, hooks: string[]}
     * @throws Trouble
     */
    public static function read(string $source, int $now): array
    {
        $no = fn (string $why) => throw new Trouble($why);
        $p = Plugin::load($source, $now);
        $raw = json_decode($p->json('meta'));
        $raw instanceof \stdClass || $no('plugin meta must be an object');
        $c = self::tidy($raw);
        $key = Look::text($c, 'key');
        $version = Look::text($c, 'version');
        ($c->apiVersion ?? null) === 1 || $no('unsupported plugin apiVersion ' . Field::encode($c->apiVersion ?? 0));
        if (trim($key) === '' or trim(Look::text($c, 'name')) === '' or trim($version) === '') {
            $no('plugin meta key, name, and version are required');
        }
        strlen($key) > 30 && $no('plugin meta key must not exceed 30 characters');
        self::isKey($key) || $no('plugin meta key must match ^[a-z0-9][a-z0-9_-]*$');
        in_array($key, self::TAKEN, true) && $no('plugin meta key "' . $key . '" is a reserved path segment');
        self::isSemver($version) || $no('plugin meta version must be semver');
        trim(Look::text(Look::at($c, 'author'), 'name')) === '' && $no('plugin meta author name is required');
        $mode = Look::text($c, 'fetchMode');
        $stages = array_values(array_filter(self::STAGES, fn ($s) => $p->has($s)));
        if (($mode !== '' or ($stages === [] and Look::items($c, 'relay') === [])) and $mode !== 'per_task' and $mode !== 'batch') {
            $no('plugin meta fetchMode must be per_task or batch');
        }
        if ($mode !== '') {
            $models = Look::items($c, 'models');
            $models === [] && $no('plugin meta models must contain at least one model');
            $seen = [];
            foreach ($models as $m) {
                if (!is_string($m) or trim($m) === '' or trim($m) !== $m) {
                    $no('plugin meta models must contain non-empty canonical names');
                }
                isset($seen[strtolower($m)]) && $no('plugin meta models must be unique case-insensitively');
                $seen[strtolower($m)] = true;
            }
            $needed = ['buildSubmitRequest', 'parseSubmitResponse', ...($mode === 'batch' ? ['buildBatchQueryRequest', 'parseBatchResult'] : ['buildQueryRequest', 'parseTaskResult'])];
            foreach (Look::items($c, 'protocols') as $claim) {
                $name = Look::text($claim, 'name');
                array_push($needed, ...(self::NEEDED_BY[$name] ?? $no('plugin meta protocol "' . $name . '" is unknown')));
            }
            foreach (Look::items($c, 'routes') as $r) {
                if (!str_starts_with(Look::text($r, 'path'), '/') or Look::text($r, 'method') === '') {
                    $no('plugin meta routes must have a method and an absolute path');
                }
                foreach (['decode', 'render'] as $k) {
                    Look::text($r, $k) !== '' && $needed[] = 'native.' . Look::text($r, $k);
                }
            }
            foreach ($needed as $h) {
                $p->has($h) || $no('plugin must export ' . $h);
            }
        }
        foreach (Look::items($c, 'channelTypes') as $n) {
            if (!is_int($n) or $n <= 0) {
                $no('plugin meta channelTypes must contain positive channel types');
            }
            $n === 61 && $no('plugin meta channelTypes must not contain the task plugin channel type');
            $n === 60 && $no('plugin meta channelTypes must not contain the New API channel type; bind the plugin through task_extend_plugin_keys instead');
        }

        return ['key' => $key, 'version' => $version, 'meta' => $c, 'hooks' => $stages];
    }

    // Plugin đi kèm

    private static function folder(): string
    {
        return dirname(__DIR__) . '/plugins/';
    }

    /**
     * Danh sách plugin đi kèm, soạn sẵn bằng tools/aigateway-console/plugins.php để khỏi chạy từng plugin mỗi lần cần tới
     *
     * @return array<string, \stdClass> version, source_hash, icon, meta, hooks
     */
    public static function builtins(): array
    {
        return self::$builtins ??= (array) json_decode((string) file_get_contents(self::folder() . 'index.json'));
    }

    public static function builtinSource(string $key): string
    {
        return isset(self::builtins()[$key]) ? (string) file_get_contents(self::folder() . $key . '/plugin.js') : '';
    }

    public static function builtinIcon(string $key): string
    {
        return empty(self::builtins()[$key]->icon) ? '' : 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents(self::folder() . $key . '/icon.svg'));
    }

    // Plugin đang dùng

    /**
     * @return string[]
     */
    public function off(): array
    {
        return array_values(array_filter($this->core->options->json(self::DISABLED), 'is_string'));
    }

    public function on(): bool
    {
        return $this->core->options->on('TaskPluginEnabled');
    }

    /**
     * Mọi plugin đang bật theo mã, bản tải lên thay bản đi kèm
     *
     * @return array<string, array{row: int, version: string, icon: bool, meta: \stdClass, hooks: string[]}>
     */
    public function live(): array
    {
        $out = [];
        $off = $this->off();
        foreach (self::builtins() as $key => $b) {
            in_array($key, $off, true) || $out[$key] = ['row' => 0, 'version' => $b->version, 'icon' => (bool) $b->icon, 'meta' => $b->meta, 'hooks' => $b->hooks];
        }
        foreach ($this->core->sql->all('SELECT ' . self::COLUMNS . ' FROM ' . $this->table . ' WHERE active=1 AND enabled=1') as $r) {
            $out[$r['plugin_key']] = ['row' => (int) $r['id'], 'version' => $r['version'], 'icon' => $r['icon'] !== '', 'meta' => json_decode($r['meta']), 'hooks' => json_decode($r['hooks'], true)];
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /**
     * Các plugin tác vụ đang dùng
     *
     * @return array<string, Gear>
     */
    public function all(): array
    {
        if ($this->list === null) {
            $this->list = [];
            foreach ($this->on() ? $this->live() : [] as $key => $p) {
                Look::text($p['meta'], 'fetchMode') === '' || $this->list[$key] = new Gear((string) $key, $p['version'], $p['meta'], $p['row']);
            }
        }

        return $this->list;
    }

    public function find(string $key): ?Gear
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * Plugin sẵn sàng chạy
     *
     * @param int $row Dòng của bản tải lên, 0 là bản đi kèm
     * @throws Trouble
     */
    public function start(string $key, int $row): Plugin
    {
        $source = $row > 0 ? (string) $this->core->sql->val('SELECT source FROM ' . $this->table . ' WHERE id=?', [$row]) : self::builtinSource($key);

        return $source === '' ? throw new Trouble(self::MISSING) : Plugin::start(Plugin::read($source), time(), bin2hex(random_bytes(12)));
    }
}
