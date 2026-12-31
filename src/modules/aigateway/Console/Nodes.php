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
 * Phần máy chủ của trang System Info: mỗi máy chạy site tự báo tình trạng của nó mỗi phút khi có yêu cầu tới
 */
final class Nodes
{
    /** Máy không báo quá số giây này thì coi như đã tắt */
    private const STALE = 90;
    private const EVERY = 30;
    /** Các phần cấu hình mà nhiều máy chủ của bản gốc phải chép của nhau. Ở đây mọi máy đọc chung cơ sở dữ liệu */
    private const TOPICS = ['authz', 'channels', 'models', 'oauth_providers', 'options', 'plugins', 'subscription_plans'];

    private string $table;

    public function __construct(private App $app)
    {
        $this->table = $app->table . '_nodes';
    }

    public static function name(): string
    {
        return mb_substr((string) (getenv('NODE_NAME') ?: gethostname() ?: 'node'), 0, 100);
    }

    /**
     * Báo tình trạng của máy này nếu lần báo trước đã lâu. Mốc thời gian nằm ở tệp tạm của máy nên không tốn truy vấn
     */
    public function report(): void
    {
        $file = sys_get_temp_dir() . '/aigw_node_' . md5(NV_ROOTDIR . $this->table);
        $last = @is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        if (is_array($last) and time() - (int) ($last['at'] ?? 0) < self::EVERY) {
            return;
        }
        $ticks = self::ticks();
        if (!isset($last['busy'], $last['all']) or $last['all'] >= $ticks[1]) {
            // Lần đầu chưa có số cũ để so
            $last = ['busy' => $ticks[0], 'all' => $ticks[1]];
            usleep(200000);
            $ticks = self::ticks();
        }
        @file_put_contents($file, json_encode(['at' => time(), 'busy' => $ticks[0], 'all' => $ticks[1]]), LOCK_EX);
        $this->save(self::percent($ticks[0] - $last['busy'], $ticks[1] - $last['all']));
    }

    private function save(float $cpu): void
    {
        $name = self::name();
        $named = getenv('NODE_NAME') !== false && getenv('NODE_NAME') !== '';
        $total = (int) @disk_total_space(NV_ROOTDIR);
        $free = (int) @disk_free_space(NV_ROOTDIR);
        $started = self::startedAt();
        $arch = php_uname('m');
        $info = Reply::encode([
            'schema_version' => 1,
            'node' => ['name' => $name, 'source' => $named ? 'env' : 'hostname', 'manually_configured' => $named, 'should_configure_manually' => !$named],
            'role' => ['is_master' => true],
            'runtime' => ['version' => App::VERSION, 'goos' => strtolower(PHP_OS_FAMILY), 'goarch' => ['x86_64' => 'amd64', 'aarch64' => 'arm64'][$arch] ?? $arch, 'started_at' => $started],
            'host' => ['hostname' => (string) gethostname()],
            'resources' => [
                'cpu' => ['usage_percent' => $cpu],
                'memory' => ['usage_percent' => self::memory()],
                'storage' => ['total_bytes' => $total, 'used_bytes' => max($total - $free, 0), 'free_bytes' => $free, 'used_percent' => self::percent($total - $free, $total)]
            ]
        ]);
        $now = time();
        if ($this->app->sql->exec('UPDATE ' . $this->table . ' SET info=?, started_at=?, last_seen_at=? WHERE node_name=?', [$info, $started, $now, $name]) === 0) {
            $this->app->sql->exec('INSERT IGNORE INTO ' . $this->table . ' (node_name, info, started_at, last_seen_at, created_at) VALUES (?, ?, ?, ?, ?)', [$name, $info, $started, $now, $now]);
        }
    }

    private static function percent(float $part, float $whole): float
    {
        return $whole <= 0 ? 0.0 : round(min(max($part, 0) * 100 / $whole, 100), 2);
    }

    /**
     * Hosting có thể chặn /proc bằng open_basedir, khi đó các số này là 0
     */
    private static function proc(string $file): string
    {
        return PHP_OS_FAMILY === 'Linux' ? (string) @file_get_contents('/proc/' . $file) : '';
    }

    /**
     * Thời gian bận và tổng thời gian của mọi bộ xử lý
     *
     * @return int[]
     */
    private static function ticks(): array
    {
        if (!preg_match('/^cpu +([\d ]+)/m', self::proc('stat'), $m)) {
            return [0, 0];
        }
        $n = array_map('intval', array_slice(explode(' ', $m[1]), 0, 8));
        $all = array_sum($n);

        return [$all - ($n[3] ?? 0) - ($n[4] ?? 0), $all];
    }

    private static function memory(): float
    {
        preg_match_all('/^(MemTotal|MemAvailable): +(\d+)/m', self::proc('meminfo'), $m);
        $n = array_combine($m[1], array_map('intval', $m[2]));

        return isset($n['MemTotal'], $n['MemAvailable']) ? self::percent($n['MemTotal'] - $n['MemAvailable'], $n['MemTotal']) : 0.0;
    }

    /**
     * PHP không chạy liên tục nên lấy lúc PHP-FPM khởi động, không có thì lấy lúc máy khởi động
     */
    private static function startedAt(): int
    {
        $fpm = function_exists('fpm_get_status') ? fpm_get_status() : false;
        if (!empty($fpm['start-time'])) {
            return (int) $fpm['start-time'];
        }
        $up = (float) self::proc('uptime');

        return $up > 0 ? (int) (time() - $up) : 0;
    }

    private function rows(string $order): array
    {
        $this->report();

        return $this->app->sql->all('SELECT node_name, info, started_at, last_seen_at FROM ' . $this->table . ' ORDER BY ' . $order);
    }

    private static function online(array $n): bool
    {
        return time() - (int) $n['last_seen_at'] <= self::STALE;
    }

    public function list(): Reply
    {
        return Reply::data(array_map(fn ($n) => [
            'node_name' => $n['node_name'], 'status' => self::online($n) ? 'online' : 'stale', 'stale_after_seconds' => self::STALE,
            'started_at' => (int) $n['started_at'], 'last_seen_at' => (int) $n['last_seen_at'], 'info' => json_decode($n['info'])
        ], $this->rows('last_seen_at DESC')));
    }

    public function sync(): Reply
    {
        $none = new \stdClass();
        $nodes = array_map(fn ($n) => [
            'node_name' => $n['node_name'], 'online' => self::online($n),
            'topics' => array_fill_keys(self::TOPICS, ['synced' => true, 'applied_at' => (int) $n['started_at'], 'error' => '', 'errors' => $none])
        ], $this->rows('node_name'));

        return Reply::data(['topics' => array_map(fn ($t) => ['topic' => $t, 'revision' => 0, 'updated_at' => 0, 'updated_by' => ''], self::TOPICS), 'nodes' => $nodes]);
    }

    public function forgetStale(): Reply
    {
        return Reply::data(['deleted_count' => $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE last_seen_at < ?', [time() - self::STALE])]);
    }

    public function forget(string $name): Reply
    {
        if ($this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE node_name=? AND last_seen_at < ?', [$name, time() - self::STALE]) === 0) {
            return Reply::refuse('instance is not stale or no longer exists');
        }

        return Reply::data(['deleted_count' => 1]);
    }
}
