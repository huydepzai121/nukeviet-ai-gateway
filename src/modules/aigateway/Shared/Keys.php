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
 * Tạo và tra cứu key người dùng. Chỉ lưu SHA-256 của key, key đầy đủ chỉ hiện một lần.
 */
class Keys
{
    public const PREFIX = 'sk-aigw-';

    public static function generate(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $key = '';
        for ($i = 0; $i < 40; $i++) {
            $key .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return self::PREFIX . $key;
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    public static function hint(string $key): string
    {
        return substr($key, 0, strlen(self::PREFIX) + 4) . '…' . substr($key, -4);
    }

    /**
     * Tạo key mới cho thành viên, trả về key đầy đủ
     */
    public static function create($db, string $table, int $userid, string $title, array $config, array $limits = []): array
    {
        $key = self::generate();
        $sth = $db->prepare('INSERT INTO ' . $table . '_keys (userid, title, key_hash, key_hint, status, allowed_models, rpm_limit, concurrency_limit, daily_limit, monthly_limit, total_limit, expire_time, add_time)
            VALUES (:userid, :title, :hash, :hint, 1, :models, :rpm, :conc, :daily, :monthly, :total, :expire, :t)');
        $sth->bindValue(':userid', $userid, \PDO::PARAM_INT);
        $sth->bindValue(':title', $title, \PDO::PARAM_STR);
        $sth->bindValue(':hash', self::hash($key), \PDO::PARAM_STR);
        $sth->bindValue(':hint', self::hint($key), \PDO::PARAM_STR);
        $sth->bindValue(':models', (string) ($limits['allowed_models'] ?? ''), \PDO::PARAM_STR);
        $sth->bindValue(':rpm', (int) ($limits['rpm_limit'] ?? $config['default_rpm']), \PDO::PARAM_INT);
        $sth->bindValue(':conc', (int) ($limits['concurrency_limit'] ?? $config['default_concurrency']), \PDO::PARAM_INT);
        $sth->bindValue(':daily', number_format((float) ($limits['daily_limit'] ?? $config['default_daily_limit']), 4, '.', ''));
        $sth->bindValue(':monthly', number_format((float) ($limits['monthly_limit'] ?? $config['default_monthly_limit']), 4, '.', ''));
        $sth->bindValue(':total', number_format((float) ($limits['total_limit'] ?? 0), 4, '.', ''));
        $sth->bindValue(':expire', (int) ($limits['expire_time'] ?? 0), \PDO::PARAM_INT);
        $sth->bindValue(':t', time(), \PDO::PARAM_INT);
        $sth->execute();

        return ['id' => (int) $db->lastInsertId(), 'key' => $key, 'hint' => self::hint($key)];
    }

    /**
     * Danh sách model được phép (mỗi dòng một tên, hỗ trợ dấu * ở cuối)
     */
    public static function modelAllowed(string $allowed, string $model): bool
    {
        $allowed = trim($allowed);
        if ($allowed === '') {
            return true;
        }
        foreach (preg_split('/[\r\n,]+/', $allowed) as $pattern) {
            $pattern = trim($pattern);
            if ($pattern === '') {
                continue;
            }
            if ($pattern === '*' or $pattern === $model) {
                return true;
            }
            if (str_ends_with($pattern, '*') and str_starts_with($model, substr($pattern, 0, -1))) {
                return true;
            }
        }

        return false;
    }
}
