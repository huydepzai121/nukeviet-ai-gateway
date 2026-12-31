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
 * Truy vấn có tham số, mọi giá trị đều đi qua prepare
 */
final class Sql
{
    /**
     * @param \PDO $db
     */
    public function __construct(private $db)
    {
    }

    /**
     * Kết nối của NukeViet, cho phần Gateway dùng PDO trực tiếp
     *
     * @return \PDO
     */
    public function db()
    {
        return $this->db;
    }

    public function run(string $sql, array $args = []): \PDOStatement
    {
        $sth = $this->db->prepare($sql);
        foreach ($args as $key => $value) {
            $type = is_int($value) || is_bool($value) ? \PDO::PARAM_INT : ($value === null ? \PDO::PARAM_NULL : \PDO::PARAM_STR);
            $sth->bindValue(is_int($key) ? $key + 1 : $key, is_bool($value) ? (int) $value : $value, $type);
        }
        $sth->execute();

        return $sth;
    }

    /**
     * Số dòng bị thay đổi. MySQL không tính dòng có giá trị mới trùng giá trị cũ
     */
    public function exec(string $sql, array $args = []): int
    {
        return $this->run($sql, $args)->rowCount();
    }

    public function row(string $sql, array $args = []): ?array
    {
        $sth = $this->run($sql, $args);
        $row = $sth->fetch(\PDO::FETCH_ASSOC);
        $sth->closeCursor();

        return $row ?: null;
    }

    public function all(string $sql, array $args = []): array
    {
        return $this->run($sql, $args)->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Giá trị cột đầu của dòng đầu, null khi không có dòng nào
     */
    public function val(string $sql, array $args = [])
    {
        $sth = $this->run($sql, $args);
        $value = $sth->fetchColumn();
        $sth->closeCursor();

        return $value === false ? null : $value;
    }

    public function insert(string $table, array $row): int
    {
        $this->run('INSERT INTO ' . $table . ' (`' . implode('`, `', array_keys($row)) . '`) VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));

        return (int) $this->db->lastInsertId();
    }

    /**
     * Chạy trong một giao dịch, lỗi thì hoàn lại hết. $work có thể được chạy lại từ đầu
     */
    public function atomic(callable $work)
    {
        if ($this->db->inTransaction()) {
            return $work();
        }
        for ($left = 4; ; --$left) {
            $this->db->beginTransaction();
            try {
                $result = $work();
                $this->db->commit();

                return $result;
            } catch (\Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                // Hai giao dịch chờ nhau thì cơ sở dữ liệu hủy một bên, làm lại là được
                if ($left <= 0 or !($e instanceof \PDOException) or (int) ($e->errorInfo[1] ?? 0) !== 1213) {
                    throw $e;
                }
                usleep(random_int(2000, 20000));
            }
        }
    }

    /**
     * Mẫu LIKE tìm $text ở bất kỳ đâu, dùng kèm ESCAPE '!'
     */
    public static function like(string $text): string
    {
        return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text) . '%';
    }
}
