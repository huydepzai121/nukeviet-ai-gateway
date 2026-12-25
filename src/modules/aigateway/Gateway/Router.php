<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Shared\ProviderCatalog;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Chọn upstream: lọc theo model, ưu tiên, trọng số, phiên dính, tạm nghỉ khi lỗi
 */
class Router
{
    private $db;
    private string $table;
    private array $config;

    public function __construct($db, string $table, array $config)
    {
        $this->db = $db;
        $this->table = $table;
        $this->config = $config;
    }

    /**
     * Kiểm tra upstream có phục vụ model không, trả về tên model gửi lên upstream hoặc null
     */
    public static function mapModel(string $models, string $model): ?string
    {
        $lines = preg_split('/[\r\n,]+/', $models);
        $wild = null;
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $target = null;
            if (str_contains($line, '=')) {
                [$line, $target] = array_map('trim', explode('=', $line, 2));
            }
            if ($line === $model) {
                return $target ?: $model;
            }
            if ($line === '*') {
                $wild ??= $target ?: $model;
            } elseif (str_ends_with($line, '*') and str_starts_with($model, substr($line, 0, -1))) {
                $wild ??= $target ?: $model;
            }
        }

        return $wild;
    }

    /**
     * Danh sách upstream theo thứ tự thử
     *
     * @param string $format openai|anthropic|responses|embedding|image|tts|stt|video|search|fetch (định dạng client) để lọc upstream phù hợp
     */
    public function candidates(string $model, string $clientFormat, ?string $sessionHash): array
    {
        $now = time();
        $rows = $this->db->query('SELECT * FROM ' . $this->table . '_upstreams WHERE status=1 ORDER BY priority ASC, id ASC')->fetchAll();
        $ready = [];
        $cooling = [];
        foreach ($rows as $row) {
            $mapped = self::mapModel((string) $row['models'], $model);
            if ($mapped === null) {
                continue;
            }
            $row['upstream_model'] = $mapped;
            $row['client_model'] = $model;
            $row = ProviderCatalog::adapt($row, $clientFormat);
            if ($row === null) {
                continue;
            }
            $row['_cooling'] = false;
            if ((int) $row['max_concurrency'] > 0 and $this->inflight((int) $row['id'], (int) $row['timeout']) >= (int) $row['max_concurrency']) {
                $row['_busy'] = true;
                $row['_cooling'] = true;
                $cooling[] = $row;
                continue;
            }
            if ((int) $row['cooldown_until'] > $now) {
                $row['_cooling'] = true;
                $cooling[] = $row;
                continue;
            }
            $ready[] = $row;
        }

        // Nhóm theo mức ưu tiên, trong nhóm xáo trộn theo trọng số
        $groups = [];
        foreach ($ready as $row) {
            $groups[(int) $row['priority']][] = $row;
        }
        ksort($groups);
        $ordered = [];
        foreach ($groups as $group) {
            $ordered = array_merge($ordered, self::weightedShuffle($group));
        }

        // Phiên dính lên đầu nếu upstream vẫn sẵn sàng
        if ($sessionHash !== null) {
            $stickyId = $this->stickyGet($sessionHash);
            if ($stickyId > 0) {
                foreach ($ordered as $i => $row) {
                    if ((int) $row['id'] === $stickyId) {
                        unset($ordered[$i]);
                        array_unshift($ordered, $row);
                        break;
                    }
                }
            }
        }

        // Nếu mọi upstream đều đang nghỉ thì vẫn thử, cái hết nghỉ sớm nhất trước
        usort($cooling, fn ($a, $b) => (int) $a['cooldown_until'] <=> (int) $b['cooldown_until']);

        return array_values(array_merge($ordered, $cooling));
    }

    /**
     * Upstream theo mã, chuẩn bị sẵn cho một loại endpoint. Null khi đã tắt, đã xóa hoặc không hỗ trợ
     */
    public function upstream(int $id, string $kind): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . $this->table . '_upstreams WHERE status=1 AND id=' . $id)->fetch();

        return $row ? ProviderCatalog::adapt($row + ['client_model' => '', 'upstream_model' => ''], $kind) : null;
    }

    /**
     * Upstream đang bật đầu tiên của một nhà cung cấp trong danh mục
     */
    public function byProvider(string $provider, string $kind): ?array
    {
        $sth = $this->db->prepare('SELECT id FROM ' . $this->table . "_upstreams WHERE status=1 AND (catalog=:c OR (catalog='' AND provider=:p)) ORDER BY priority ASC, id ASC LIMIT 1");
        $sth->bindValue(':c', $provider, \PDO::PARAM_STR);
        $sth->bindValue(':p', $provider, \PDO::PARAM_STR);
        $sth->execute();
        $id = (int) $sth->fetchColumn();

        return $id > 0 ? $this->upstream($id, $kind) : null;
    }

    private static function weightedShuffle(array $rows): array
    {
        $out = [];
        while (!empty($rows)) {
            $sum = 0;
            foreach ($rows as $r) {
                $sum += max(1, (int) $r['weight']);
            }
            $pick = random_int(1, $sum);
            foreach ($rows as $i => $r) {
                $pick -= max(1, (int) $r['weight']);
                if ($pick <= 0) {
                    $out[] = $r;
                    unset($rows[$i]);
                    break;
                }
            }
        }

        return $out;
    }

    private function inflight(int $upstreamId, int $timeout): int
    {
        $sth = $this->db->prepare('SELECT COUNT(*) FROM ' . $this->table . '_inflight WHERE upstream_id=:u AND start_time>:t');
        $sth->bindValue(':u', $upstreamId, \PDO::PARAM_INT);
        $sth->bindValue(':t', time() - max(60, $timeout), \PDO::PARAM_INT);
        $sth->execute();

        return (int) $sth->fetchColumn();
    }

    public function stickyGet(string $hash): int
    {
        $sth = $this->db->prepare('SELECT upstream_id FROM ' . $this->table . '_sticky WHERE session_hash=:h AND expire_time>:t');
        $sth->bindValue(':h', $hash, \PDO::PARAM_STR);
        $sth->bindValue(':t', time(), \PDO::PARAM_INT);
        $sth->execute();

        return (int) $sth->fetchColumn();
    }

    /**
     * @param int $ttl Số giây ghi nhớ, 0 là theo cấu hình
     */
    public function stickySet(string $hash, int $upstreamId, int $ttl = 0): void
    {
        $ttl = $ttl ?: max(60, (int) $this->config['sticky_ttl']);
        $sth = $this->db->prepare('INSERT INTO ' . $this->table . '_sticky (session_hash, upstream_id, expire_time) VALUES (:h, :u, :e)
            ON DUPLICATE KEY UPDATE upstream_id=VALUES(upstream_id), expire_time=VALUES(expire_time)');
        $sth->bindValue(':h', $hash, \PDO::PARAM_STR);
        $sth->bindValue(':u', $upstreamId, \PDO::PARAM_INT);
        $sth->bindValue(':e', time() + $ttl, \PDO::PARAM_INT);
        $sth->execute();
    }

    /**
     * Đánh dấu upstream lỗi và cho nghỉ một thời gian
     */
    public function markFailure(int $id, int $status, string $message): void
    {
        $cool = max(5, (int) $this->config['cooldown_seconds']);
        $level = $this->backoffLevel($id);
        $rule = ErrorRules::check($status, $message, $level);
        if ($rule['backoff']) {
            // Bị giới hạn tốc độ hoặc hết hạn mức: nghỉ 2s, 4s, 8s... tối đa 5 phút
            $level = $rule['level'];
            $cool = (int) ceil($rule['cooldown_ms'] / 1000);
        } elseif ($status === 401 or $status === 403) {
            // Key sai hoặc bị khóa: nghỉ lâu hơn
            $cool *= 10;
        } elseif ($status === 400 or $status === 404 or $status === 413 or $status === 422) {
            $cool = 0;
        }
        $sth = $this->db->prepare('UPDATE ' . $this->table . '_upstreams SET fail_count=fail_count+1, total_errors=total_errors+1, total_requests=total_requests+1,
            cooldown_until=:c, backoff_level=:l, last_error=:e, last_error_time=:t WHERE id=:id');
        $sth->bindValue(':c', $cool > 0 ? time() + $cool : 0, \PDO::PARAM_INT);
        $sth->bindValue(':l', $level, \PDO::PARAM_INT);
        $sth->bindValue(':e', mb_substr(($status ? $status . ' ' : '') . $message, 0, 250), \PDO::PARAM_STR);
        $sth->bindValue(':t', time(), \PDO::PARAM_INT);
        $sth->bindValue(':id', $id, \PDO::PARAM_INT);
        $sth->execute();
    }

    private function backoffLevel(int $id): int
    {
        return (int) $this->db->query('SELECT backoff_level FROM ' . $this->table . '_upstreams WHERE id=' . $id)->fetchColumn();
    }

    public function markSuccess(int $id): void
    {
        $sth = $this->db->prepare('UPDATE ' . $this->table . '_upstreams SET fail_count=0, cooldown_until=0, backoff_level=0, last_used=:t, total_requests=total_requests+1 WHERE id=:id');
        $sth->bindValue(':t', time(), \PDO::PARAM_INT);
        $sth->bindValue(':id', $id, \PDO::PARAM_INT);
        $sth->execute();
    }

    /**
     * Có nên thử upstream khác không
     */
    public static function retryable(int $status, int $errno, string $message = ''): bool
    {
        // Có nhà cung cấp báo hết hạn mức bằng mã 400 hoặc 413, nên xét cả nội dung lỗi
        if ($errno !== 0 or $status === 0 or ErrorRules::check($status, $message)['backoff']) {
            return true;
        }

        return in_array($status, [401, 403, 408, 409, 425, 429, 500, 502, 503, 504, 520, 521, 522, 524, 529], true);
    }
}
