<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Console\Member;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Refused;
use NukeViet\Module\aigateway\Relay\Token;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Xác thực key và áp giới hạn: trạng thái, hết hạn, số request/phút, số request đồng thời
 */
class Limiter
{
    private $db;
    private string $table;
    private array $held = [];

    public function __construct($db, private Core $core)
    {
        $this->db = $db;
        $this->table = $core->table;
    }

    /**
     * Lấy key từ header: Authorization Bearer, x-api-key hoặc x-goog-api-key
     */
    public static function extractKey(array $headers): string
    {
        $auth = $headers['authorization'] ?? '';
        if (preg_match('/^Bearer\s+(\S+)/i', $auth, $m)) {
            return $m[1];
        }

        return trim((string) ($headers['x-api-key'] ?? ($headers['x-goog-api-key'] ?? '')));
    }

    /**
     * @return array id, userid, allowed_models, rpm_limit, concurrency_limit, token, user
     * @throws ApiError
     */
    public function authenticate(string $rawKey): array
    {
        try {
            [$token, $user] = $this->core->tokens->check($rawKey);
        } catch (Refused $e) {
            throw new ApiError($e->status, $e->status === 401 ? 'authentication_error' : 'permission_error', $e->getMessage());
        }

        return self::keyOf($token, $user);
    }

    /**
     * Khóa dạng mảng mà phần Gateway dùng
     */
    public static function keyOf(Token $token, Member $user): array
    {
        return [
            'id' => $token->id, 'userid' => $user->id, 'allowed_models' => $token->limitsModels ? ($token->models ?: "\n") : '',
            'rpm_limit' => $token->rpm, 'concurrency_limit' => $token->concurrency, 'token' => $token, 'user' => $user
        ];
    }

    /**
     * Đếm request trong phút hiện tại
     *
     * @throws ApiError
     */
    public function checkRpm(array $key): void
    {
        $limit = (int) $key['rpm_limit'];
        if ($limit <= 0) {
            return;
        }
        $minute = intdiv(time(), 60);
        $sth = $this->db->prepare('INSERT INTO ' . $this->table . '_rate (key_id, minute, cnt) VALUES (:k, :m, 1) ON DUPLICATE KEY UPDATE cnt=cnt+1');
        $sth->bindValue(':k', (int) $key['id'], \PDO::PARAM_INT);
        $sth->bindValue(':m', $minute, \PDO::PARAM_INT);
        $sth->execute();
        $sth = $this->db->prepare('SELECT cnt FROM ' . $this->table . '_rate WHERE key_id=:k AND minute=:m');
        $sth->bindValue(':k', (int) $key['id'], \PDO::PARAM_INT);
        $sth->bindValue(':m', $minute, \PDO::PARAM_INT);
        $sth->execute();
        if ((int) $sth->fetchColumn() > $limit) {
            throw new ApiError(429, 'rate_limit_error', 'Rate limit exceeded: ' . $limit . ' requests per minute');
        }
    }

    /**
     * Giữ một chỗ chạy đồng thời. Trả về id để nhả sau
     *
     * @throws ApiError
     */
    public function acquire(array $key): int
    {
        $staleBefore = time() - 1800;
        $this->db->exec('DELETE FROM ' . $this->table . '_inflight WHERE start_time<' . $staleBefore);
        $limit = (int) $key['concurrency_limit'];
        if ($limit > 0) {
            // Đếm và ghi phải liền nhau, nếu không nhiều request đến cùng lúc đều lọt qua giới hạn
            $lock = $this->db->quote('aigw_' . md5($this->table) . '_' . (int) $key['id']);
            $this->db->query('SELECT GET_LOCK(' . $lock . ', 5)')->fetchColumn();
            $sth = $this->db->prepare('SELECT COUNT(*) FROM ' . $this->table . '_inflight WHERE key_id=:k');
            $sth->bindValue(':k', (int) $key['id'], \PDO::PARAM_INT);
            $sth->execute();
            if ((int) $sth->fetchColumn() >= $limit) {
                $this->db->query('SELECT RELEASE_LOCK(' . $lock . ')')->fetchColumn();
                throw new ApiError(429, 'rate_limit_error', 'Too many concurrent requests for this key (limit ' . $limit . ')');
            }
        }
        $sth = $this->db->prepare('INSERT INTO ' . $this->table . '_inflight (key_id, userid, upstream_id, start_time) VALUES (:k, :u, 0, :t)');
        $sth->bindValue(':k', (int) $key['id'], \PDO::PARAM_INT);
        $sth->bindValue(':u', (int) $key['userid'], \PDO::PARAM_INT);
        $sth->bindValue(':t', time(), \PDO::PARAM_INT);
        $sth->execute();
        $id = (int) $this->db->lastInsertId();
        if ($limit > 0) {
            $this->db->query('SELECT RELEASE_LOCK(' . $lock . ')')->fetchColumn();
        }
        $this->held[$id] = true;

        return $id;
    }

    public function setUpstream(int $inflightId, int $upstreamId): void
    {
        $sth = $this->db->prepare('UPDATE ' . $this->table . '_inflight SET upstream_id=:u WHERE id=:id');
        $sth->bindValue(':u', $upstreamId, \PDO::PARAM_INT);
        $sth->bindValue(':id', $inflightId, \PDO::PARAM_INT);
        $sth->execute();
    }

    public function release(int $inflightId): void
    {
        if (!isset($this->held[$inflightId])) {
            return;
        }
        unset($this->held[$inflightId]);
        $this->db->exec('DELETE FROM ' . $this->table . '_inflight WHERE id=' . $inflightId);
    }

    public function releaseAll(): void
    {
        foreach (array_keys($this->held) as $id) {
            $this->release((int) $id);
        }
    }
}
