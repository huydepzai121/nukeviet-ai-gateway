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
    public const STRATEGIES = ['fallback', 'round-robin', 'fusion'];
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
}
