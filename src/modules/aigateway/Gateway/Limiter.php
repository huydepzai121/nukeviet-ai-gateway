<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Shared\Keys;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Xác thực key và áp giới hạn: trạng thái, hết hạn, hạn mức chi tiêu, số request/phút, số request đồng thời
 */
class Limiter
{
    private $db;
    private string $table;
    private array $config;
    private string $usersTable;
    private array $held = [];

    public function __construct($db, string $table, array $config, string $usersTable)
    {
        $this->db = $db;
        $this->table = $table;
        $this->config = $config;
        $this->usersTable = $usersTable;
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
     * @throws ApiError
     */
    public function authenticate(string $rawKey): array
    {
        if ($rawKey === '' or !str_starts_with($rawKey, Keys::PREFIX)) {
            throw new ApiError(401, 'authentication_error', 'Invalid API key');
        }
        $sth = $this->db->prepare('SELECT k.*, u.username, u.active AS user_active, u.in_groups, u.group_id
            FROM ' . $this->table . '_keys k LEFT JOIN ' . $this->usersTable . ' u ON u.userid=k.userid WHERE k.key_hash=:h');
        $sth->bindValue(':h', Keys::hash($rawKey), \PDO::PARAM_STR);
        $sth->execute();
        $key = $sth->fetch();
        if (empty($key)) {
            throw new ApiError(401, 'authentication_error', 'Invalid API key');
        }
        if ((int) $key['status'] !== 1) {
            throw new ApiError(403, 'permission_error', 'This API key has been disabled');
        }
        if (empty($key['username']) or (int) $key['user_active'] !== 1) {
            throw new ApiError(403, 'permission_error', 'The account that owns this key is not active');
        }
        if ((int) $key['expire_time'] > 0 and (int) $key['expire_time'] < time()) {
            throw new ApiError(403, 'permission_error', 'This API key has expired');
        }
        $groups = array_filter(array_map('intval', explode(',', (string) $this->config['allowed_groups'])));
        if (!empty($groups)) {
            $mine = array_map('intval', explode(',', $key['in_groups'] . ',' . $key['group_id']));
            if (empty(array_intersect($groups, $mine))) {
                throw new ApiError(403, 'permission_error', 'Your account group is not allowed to use the gateway');
            }
        }

        return $key;
    }

    /**
     * Kiểm tra hạn mức chi tiêu của key (theo tiền của site)
     *
     * @throws ApiError
     */
    public function checkSpend(array $key): void
    {
        $day = (int) date('Ymd');
        $month = (int) date('Ym');
        $dayCost = (int) $key['day_key'] === $day ? (float) $key['day_cost'] : 0.0;
        $monthCost = (int) $key['month_key'] === $month ? (float) $key['month_cost'] : 0.0;
        if ((float) $key['daily_limit'] > 0 and $dayCost >= (float) $key['daily_limit']) {
            throw new ApiError(429, 'rate_limit_error', 'Daily spending limit of this key has been reached');
        }
        if ((float) $key['monthly_limit'] > 0 and $monthCost >= (float) $key['monthly_limit']) {
            throw new ApiError(429, 'rate_limit_error', 'Monthly spending limit of this key has been reached');
        }
        if ((float) $key['total_limit'] > 0 and (float) $key['total_cost'] >= (float) $key['total_limit']) {
            throw new ApiError(429, 'rate_limit_error', 'Total spending limit of this key has been reached');
        }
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
