<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Combo model: một tên model đại diện cho nhiều model xếp theo thứ tự
 */
class Combos
{
    public const STRATEGIES = ['fallback', 'round-robin', 'fusion', 'smart'];
    // Smart Router: smart đổi model khi đủ chắc chắn, strict khóa theo phiên, per-turn xét lại mỗi lượt, custom tự đặt ngưỡng
    public const POLICIES = ['smart', 'strict', 'per-turn', 'custom'];
    public const SESSION_TTL = 7200;
    public const NAME_REGEX = '/^[a-zA-Z0-9_.\-]+$/';

    /**
     * Combo đang bật, khóa mảng là tên combo
     */
    public static function all($db, string $table): array
    {
        $out = [];
        $result = $db->query('SELECT * FROM ' . $table . '_combos WHERE status=1 ORDER BY weight ASC, id ASC');
        while ($row = $result->fetch()) {
            $row['models'] = self::parseModels((string) $row['models']);
            $out[$row['name']] = $row;
        }

        return $out;
    }

    /**
     * Danh sách model, mỗi dòng một tên
     *
     * @return string[]
     */
    public static function parseModels(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $text)), fn ($m) => $m !== ''));
    }

    /**
     * Số thứ tự lượt gọi của combo xoay vòng (bắt đầu từ 0), tăng nguyên tử để các request song song không trùng lượt
     */
    public static function nextTurn($db, string $table, int $id): int
    {
        $db->exec('UPDATE ' . $table . '_combos SET rr_seq=LAST_INSERT_ID(rr_seq+1) WHERE id=' . $id);

        return max(0, (int) $db->query('SELECT LAST_INSERT_ID()')->fetchColumn() - 1);
    }

    /**
     * Model mà phiên hội thoại đang dùng trong combo, rỗng nếu chưa có hoặc đã quá 2 giờ
     */
    public static function sessionModel($db, string $table, string $hash): string
    {
        $sth = $db->prepare('SELECT model FROM ' . $table . '_combo_sessions WHERE session_hash=:h AND last_used>=:t');
        $sth->bindValue(':h', $hash, \PDO::PARAM_STR);
        $sth->bindValue(':t', time() - self::SESSION_TTL, \PDO::PARAM_INT);
        $sth->execute();

        return (string) $sth->fetchColumn();
    }

    public static function setSessionModel($db, string $table, string $hash, string $model): void
    {
        $sth = $db->prepare('INSERT INTO ' . $table . '_combo_sessions (session_hash, model, last_used) VALUES (:h, :m, :t)
            ON DUPLICATE KEY UPDATE model=VALUES(model), last_used=VALUES(last_used)');
        $sth->bindValue(':h', $hash, \PDO::PARAM_STR);
        $sth->bindValue(':m', $model, \PDO::PARAM_STR);
        $sth->bindValue(':t', time(), \PDO::PARAM_INT);
        $sth->execute();
    }

    public static function clearSession($db, string $table, string $hash): void
    {
        $sth = $db->prepare('DELETE FROM ' . $table . '_combo_sessions WHERE session_hash=:h');
        $sth->bindValue(':h', $hash, \PDO::PARAM_STR);
        $sth->execute();
    }
}
