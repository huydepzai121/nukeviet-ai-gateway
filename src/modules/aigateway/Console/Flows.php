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
 * Mã dùng một lần có hạn: bước 2 khi đăng nhập, xác nhận trước thao tác nhạy cảm, mã gửi qua email...
 *
 * CSDL chỉ giữ bản băm của mã.
 */
final class Flows
{
    private string $table;

    public function __construct(private Sql $sql, string $table)
    {
        $this->table = $table . '_flows';
    }

    /**
     * Tạo mã mới và trả về mã. $sid là phiên được dùng mã, trống là phiên nào cũng được
     */
    public function open(string $kind, int $userid, array $data, int $seconds, string $sid = ''): string
    {
        $token = Text::random(48);
        $this->keep($kind, $token, $userid, $data, $seconds, $sid);

        return $token;
    }

    /**
     * Ghi một mã biết trước. Trả về false khi mã đó đang còn
     */
    public function keep(string $kind, string $token, int $userid, array $data, int $seconds, string $sid = ''): bool
    {
        $this->sql->exec('DELETE FROM ' . $this->table . ' WHERE expires_at <= ' . time());

        return $this->sql->exec('INSERT IGNORE INTO ' . $this->table . ' (hash, kind, userid, sid, data, tries, expires_at) VALUES (?, ?, ?, ?, ?, 0, ?)', [
            self::hash($kind, $token), $kind, $userid, $sid, Reply::encode($data), time() + $seconds
        ]) === 1;
    }

    /**
     * @return array|null userid, sid, data, tries, expires_at
     */
    public function find(string $kind, string $token): ?array
    {
        $row = $this->sql->row('SELECT userid, sid, data, tries, expires_at FROM ' . $this->table . ' WHERE hash=? AND kind=? AND expires_at > ' . time(), [self::hash($kind, $token), $kind]);
        if ($row === null) {
            return null;
        }
        $row['data'] = json_decode($row['data'], true) ?: [];
        $row['userid'] = (int) $row['userid'];
        $row['tries'] = (int) $row['tries'];

        return $row;
    }

    /**
     * Dùng mã: chỉ một yêu cầu nhận được true
     */
    public function close(string $kind, string $token): bool
    {
        return $this->sql->exec('DELETE FROM ' . $this->table . ' WHERE hash=? AND kind=?', [self::hash($kind, $token), $kind]) === 1;
    }

    /**
     * Đổi dữ liệu của một mã, giữ nguyên giờ hết hạn và số lần sai
     */
    public function change(string $kind, string $token, array $data): void
    {
        $this->sql->exec('UPDATE ' . $this->table . ' SET data=? WHERE hash=? AND kind=?', [Reply::encode($data), self::hash($kind, $token), $kind]);
    }

    public function miss(string $kind, string $token): void
    {
        $this->sql->exec('UPDATE ' . $this->table . ' SET tries=tries+1 WHERE hash=? AND kind=?', [self::hash($kind, $token), $kind]);
    }

    /**
     * Xóa các mã cùng loại của một người
     */
    public function clear(string $kind, int $userid): void
    {
        $this->sql->exec('DELETE FROM ' . $this->table . ' WHERE kind=? AND userid=?', [$kind, $userid]);
    }

    public function count(string $kind, string $sid = ''): int
    {
        return (int) $this->sql->val('SELECT COUNT(*) FROM ' . $this->table . ' WHERE kind=? AND expires_at > ' . time() . ($sid === '' ? '' : ' AND sid=?'), $sid === '' ? [$kind] : [$kind, $sid]);
    }

    private static function hash(string $kind, string $token): string
    {
        return Text::digest($kind . "\n" . $token);
    }
}
