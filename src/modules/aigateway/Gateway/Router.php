<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Core;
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
    /** @var string[] */
    private array $groups = [];

    public function __construct($db, private Core $core)
    {
        $this->db = $db;
        $this->table = $core->table;
        $this->config = $core->config;
    }

    /**
     * Các nhóm giá mà khóa đang gọi được dùng, thử theo thứ tự
     *
     * @param string[] $groups
     */
    public function useGroups(array $groups): void
    {
        $this->groups = $groups;
    }

    /**
     * Nhóm giá phục vụ một model: nhóm đầu tiên có kênh
     */
    public function groupOf(string $model): string
    {
        foreach ($this->groups as $g) {
            if ($this->core->channels->serving($model, $g)) {
                return $g;
            }
        }

        return $this->groups[0] ?? '';
    }

    /**
     * Kênh viết theo khuôn của phần này
     */
    public function seat(Channel $c, string $model): array
    {
        $seat = $c->seat($model, $c->mapped($model, $this->core->names));
        foreach (['plain_key' => 'api_key', 'plain_secret' => 'aws_secret_key'] as $from => $to) {
            if (isset($seat[$from])) {
                $seat[$to] = $seat[$from] === '' ? '' : $this->core->crypt->encrypt($seat[$from]);
            }
        }

        return $seat;
    }

    /**
     * Danh sách upstream theo thứ tự thử
     *
     * @param string $format openai|anthropic|responses|embedding|image|tts|stt|video|search|fetch (định dạng client) để lọc upstream phù hợp
     */
    public function candidates(string $model, string $clientFormat, ?string $sessionHash): array
    {
        $now = time();
        $ready = [];
        $cooling = [];
        $rules = $this->core->options->json('global.chat_completions_to_responses_policy');
        foreach ($this->core->channels->serving($model, $this->groupOf($model)) as $channel) {
            $row = ProviderCatalog::adapt($this->seat($channel, $model), $clientFormat);
            if ($row === null) {
                continue;
            }
            if ($row['api_format'] === 'openai' and in_array($clientFormat, ['openai', 'anthropic'], true) and $channel->wantsResponses($model, $rules)) {
                $row['api_format'] = 'responses';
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
        krsort($groups);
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
        $c = $this->core->channels->find($id);

        return $c !== null && $c->status === Channel::ENABLED ? ProviderCatalog::adapt($this->seat($c, ''), $kind) : null;
    }

    /**
     * Upstream đang bật đầu tiên của một nhà cung cấp trong danh mục
     */
    public function byProvider(string $provider, string $kind): ?array
    {
        foreach ($this->core->channels->live() as $c) {
            $seat = $this->seat($c, '');
            if (($seat['catalog'] ?: $seat['provider']) === $provider) {
                return ProviderCatalog::adapt($seat, $kind);
            }
        }

        return null;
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
        $this->core->sql->exec('UPDATE ' . $this->table . '_channels SET cooldown_until=?, backoff_level=? WHERE id=?', [$cool > 0 ? time() + $cool : 0, $level, $id]);
        $this->core->channels->ban($id, $status, (string) json_encode(['error' => ['message' => $message]], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function backoffLevel(int $id): int
    {
        return (int) $this->core->sql->val('SELECT backoff_level FROM ' . $this->table . '_channels WHERE id=?', [$id]);
    }

    public function markSuccess(int $id): void
    {
        $this->core->sql->exec('UPDATE ' . $this->table . '_channels SET cooldown_until=0, backoff_level=0 WHERE id=? AND (cooldown_until>0 OR backoff_level>0)', [$id]);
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
