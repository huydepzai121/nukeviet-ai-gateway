<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

declare(strict_types=1);

namespace NukeViet\Module\wallet\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Nơi duy nhất cộng, trừ tiền trong ví
 *
 * Mỗi thao tác chạy trong một giao dịch CSDL và khóa dòng đang xử lý, nên webhook gọi lặp,
 * hai tab cùng bấm hay hai cổng cùng báo về đều chỉ cộng hoặc trừ một lần.
 */
final class Ledger
{
    /** Không tìm thấy giao dịch */
    public const NOT_FOUND = 0;

    /** Giao dịch đã được xử lý trước đó */
    public const DONE = 1;

    /** Đã cập nhật giao dịch */
    public const OK = 4;

    /** Số tiền không khớp */
    public const BAD_AMOUNT = 5;

    /** Trạng thái giao dịch thành công */
    public const PAID = 4;

    /**
     * @param \PDO   $db
     * @param string $table Tiền tố bảng của module, ví dụ nv5_wallet
     */
    public function __construct(private $db, private string $table)
    {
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
     * Số dư hiện tại, chưa có ví thì là 0
     */
    public function total(int $userid, string $unit): float
    {
        return (float) $this->run('SELECT money_total FROM ' . $this->table . '_money WHERE userid=? AND money_unit=?', [$userid, $unit])->fetchColumn();
    }

    /**
     * Tạo ví nếu thành viên chưa có
     */
    public function open(int $userid, string $unit, int $by = 0): void
    {
        $this->run("INSERT IGNORE INTO " . $this->table . "_money (
            userid, created_time, created_userid, status, money_unit, money_in, money_out, money_total, note, tokenkey
        ) VALUES (?, ?, ?, 1, ?, 0, 0, 0, '', '')", [$userid, time(), $by, $unit]);
    }

    /**
     * Cộng tiền, chưa có ví thì tạo
     */
    public function add(int $userid, string $unit, float $amount, int $by = 0): void
    {
        $sql = 'UPDATE ' . $this->table . '_money SET money_in=money_in+?, money_total=money_total+? WHERE userid=? AND money_unit=?';
        // Cập nhật trước rồi mới tạo ví khi thiếu: tạo trước sẽ khóa chung dòng có sẵn, hai lượt cùng lúc phải chờ nhau
        if (!$this->run($sql, [$amount, $amount, $userid, $unit])->rowCount()) {
            $this->open($userid, $unit, $by);
            $this->run($sql, [$amount, $amount, $userid, $unit]);
        }
    }

    /**
     * Trừ tiền
     *
     * @param bool $overdraft Cho phép số dư âm, dùng khi dịch vụ đã cung cấp xong rồi mới biết chi phí
     * @return bool false nếu không đủ tiền, khi đó không đổi gì
     */
    public function take(int $userid, string $unit, float $amount, bool $overdraft = false): bool
    {
        $args = [$amount, $amount, $userid, $unit];
        $sql = 'UPDATE ' . $this->table . '_money SET money_out=money_out+?, money_total=money_total-? WHERE userid=? AND money_unit=?';
        if (!$overdraft) {
            $sql .= ' AND money_total>=?';
            $args[] = $amount;
        }

        if ($this->run($sql, $args)->rowCount() > 0) {
            return true;
        }
        if (!$overdraft) {
            return false;
        }
        $this->open($userid, $unit);

        return $this->run($sql, $args)->rowCount() > 0;
    }

    /**
     * Ghi một giao dịch
     *
     * @param int   $sign 1 là cộng tiền, -1 là trừ tiền
     * @param array $more Các cột khác cần ghi
     * @return int ID giao dịch
     */
    public function record(int $userid, string $unit, int $sign, float $amount, string $info, array $more = []): int
    {
        $row = $more + [
            'created_time' => time(),
            'status' => $sign < 0 ? -1 : 1,
            'money_unit' => $unit,
            'money_total' => $amount,
            'money_net' => $amount,
            'money_discount' => 0,
            'money_revenue' => $amount,
            'userid' => $userid,
            'adminid' => 0,
            'customer_id' => $userid,
            'customer_info' => '',
            'transaction_type' => -1,
            'transaction_status' => self::PAID,
            'transaction_time' => time(),
            'transaction_info' => $info,
            'transaction_data' => '',
            'payment' => ''
        ];
        $this->run('INSERT INTO ' . $this->table . '_transaction (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));

        return (int) $this->db->lastInsertId();
    }

    /**
     * Cộng hoặc trừ tiền kèm ghi giao dịch
     *
     * @return int ID giao dịch, 0 nếu trừ tiền mà không đủ số dư
     */
    public function move(int $userid, string $unit, int $sign, float $amount, string $info, array $more = [], bool $overdraft = false): int
    {
        return $this->atomic(function () use ($userid, $unit, $sign, $amount, $info, $more, $overdraft) {
            if ($sign < 0) {
                if (!$this->take($userid, $unit, $amount, $overdraft)) {
                    return 0;
                }
            } else {
                $this->add($userid, $unit, $amount, (int) ($more['adminid'] ?? 0));
            }

            return $this->record($userid, $unit, $sign, $amount, $info, $more);
        });
    }

    /**
     * Đổi tiền giữa hai loại trong ví của một thành viên
     */
    public function swap(int $userid, string $from, float $sub, string $fromInfo, string $to, float $plus, string $toInfo): bool
    {
        return $this->atomic(function () use ($userid, $from, $sub, $fromInfo, $to, $plus, $toInfo) {
            if (!$this->move($userid, $from, -1, $sub, $fromInfo, ['money_revenue' => 0])) {
                return false;
            }
            $this->move($userid, $to, 1, $plus, $toInfo, ['money_revenue' => 0]);

            return true;
        });
    }

    /**
     * Ghi kết quả cổng thanh toán báo về cho một giao dịch, dùng cho cả nạp ví và thanh toán đơn hàng
     *
     * @param int        $id      ID giao dịch
     * @param string     $payment Cổng đang báo về, phải đúng cổng đã tạo giao dịch
     * @param int        $status  Trạng thái chuẩn của module
     * @param array      $data    transaction_id, transaction_time, transaction_data
     * @param float|null $amount  Số tiền cổng báo, null nếu cổng không báo
     * @param bool       $enough  true thì khách trả dư vẫn nhận (chuyển khoản)
     */
    public function settle(int $id, string $payment, int $status, array $data = [], ?float $amount = null, bool $enough = false): int
    {
        return $this->atomic(function () use ($id, $payment, $status, $data, $amount, $enough) {
            $tran = $this->run('SELECT * FROM ' . $this->table . '_transaction WHERE id=? FOR UPDATE', [$id])->fetch(\PDO::FETCH_ASSOC);
            if (!$tran or $tran['payment'] !== $payment) {
                return self::NOT_FOUND;
            }
            if ((int) $tran['transaction_status'] !== 0) {
                return self::DONE;
            }
            $order = null;
            if (!empty($tran['order_id'])) {
                $order = $this->run('SELECT * FROM ' . $this->table . '_orders WHERE id=? FOR UPDATE', [(int) $tran['order_id']])->fetch(\PDO::FETCH_ASSOC);
                if (!$order) {
                    return self::NOT_FOUND;
                }
                if ((int) $order['paid_status'] !== 0) {
                    return self::DONE;
                }
            }

            $code = self::OK;
            if ($status === self::PAID and $amount !== null) {
                $need = (float) $tran['money_net'];
                if ($enough ? $amount < $need - 0.005 : abs($amount - $need) > 0.005) {
                    if ($enough) {
                        // Chuyển khoản thiếu thì để nguyên cho khách chuyển lại
                        return self::BAD_AMOUNT;
                    }
                    $status = 6;
                    $code = self::BAD_AMOUNT;
                }
            }

            $time = (int) ($data['transaction_time'] ?? 0) ?: time();
            $this->run('UPDATE ' . $this->table . '_transaction SET transaction_id=?, transaction_status=?, transaction_time=?, transaction_data=? WHERE id=?', [
                mb_substr((string) ($data['transaction_id'] ?? ''), 0, 200), $status, $time, (string) ($data['transaction_data'] ?? $tran['transaction_data']), $id
            ]);
            if ($code === self::BAD_AMOUNT) {
                return $code;
            }

            if ($order) {
                $this->run('UPDATE ' . $this->table . '_orders SET paid_status=?, paid_id=?, paid_time=? WHERE id=?', [(string) $status, sprintf('WP%010s', $id), $time, (int) $order['id']]);
            } elseif ($status === self::PAID) {
                $this->add((int) $tran['userid'], $tran['money_unit'], (float) $tran['money_total']);
            }

            return $code;
        });
    }

    /**
     * Quản trị viên đổi trạng thái một giao dịch. Giao dịch đã thành công thì không đổi được nữa
     *
     * @return array|null Giao dịch trước khi đổi, null nếu không đổi được
     */
    public function mark(int $id, int $status): ?array
    {
        return $this->atomic(function () use ($id, $status) {
            $tran = $this->run('SELECT * FROM ' . $this->table . '_transaction WHERE id=? FOR UPDATE', [$id])->fetch(\PDO::FETCH_ASSOC);
            if (!$tran or $status < 1 or (int) $tran['transaction_status'] === $status or (int) $tran['transaction_status'] === self::PAID or !empty($tran['is_expired'])) {
                return null;
            }
            if (!empty($tran['order_id'])) {
                $paid = $this->run('SELECT paid_status FROM ' . $this->table . '_orders WHERE id=? FOR UPDATE', [(int) $tran['order_id']])->fetchColumn();
                if ((int) $paid === self::PAID) {
                    // Đơn đã trả bằng giao dịch khác
                    return null;
                }
                $this->run('UPDATE ' . $this->table . '_orders SET paid_status=?, paid_id=?, paid_time=? WHERE id=?', [(string) $status, sprintf('WP%010s', $id), time(), (int) $tran['order_id']]);
            } elseif ($status === self::PAID) {
                if ((int) $tran['status'] < 0) {
                    if (!$this->take((int) $tran['userid'], $tran['money_unit'], (float) $tran['money_total'])) {
                        return null;
                    }
                } else {
                    $this->add((int) $tran['userid'], $tran['money_unit'], (float) $tran['money_total']);
                }
            }
            $this->run('UPDATE ' . $this->table . '_transaction SET transaction_status=?, transaction_time=? WHERE id=?', [$status, time(), $id]);

            return $tran;
        });
    }

    /**
     * Trả một đơn hàng bằng tiền trong ví
     *
     * @return int ID giao dịch trừ tiền, 0 nếu không đủ tiền hoặc đơn đã được trả
     */
    public function payOrder(int $orderId, int $userid, string $info): int
    {
        return $this->atomic(function () use ($orderId, $userid, $info) {
            $order = $this->run('SELECT * FROM ' . $this->table . '_orders WHERE id=? FOR UPDATE', [$orderId])->fetch(\PDO::FETCH_ASSOC);
            if (!$order or (int) $order['paid_status'] !== 0) {
                return 0;
            }
            $id = $this->move($userid, $order['money_unit'], -1, (float) $order['money_amount'], $info);
            if ($id) {
                $this->run('UPDATE ' . $this->table . '_orders SET paid_status=?, paid_id=?, paid_time=? WHERE id=?', [(string) self::PAID, sprintf('WP%010s', $id), time(), $orderId]);
            }

            return $id;
        });
    }

    private function run(string $sql, array $args = []): \PDOStatement
    {
        $sth = $this->db->prepare($sql);
        foreach ($args as $key => $value) {
            // Số thực gửi dạng chuỗi đủ chữ số để không mất phần lẻ
            if (is_float($value)) {
                $value = rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');
            }
            $sth->bindValue($key + 1, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $sth->execute();

        return $sth;
    }
}
