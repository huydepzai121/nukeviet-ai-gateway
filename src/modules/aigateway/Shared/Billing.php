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
 * Số dư và trừ tiền
 *
 * Ba chế độ:
 * - none: chỉ đếm token và chi phí, không trừ tiền
 * - balance: số dư riêng của module (bảng _balance), nạp qua VietQR/SePay hoặc admin cộng tay
 * - wallet: dùng số dư của module wallet (bảng {prefix}_wallet_money). Chi phí cộng dồn vào
 *   wallet_pending, đủ ngưỡng thì ghi một giao dịch trừ tiền vào wallet để sổ sách wallet khớp
 */
class Billing
{
    private $db;
    private string $table;
    private array $config;
    private string $dbPrefix;
    private ?bool $walletReady = null;

    public function __construct($db, string $table, array $config, string $dbPrefix)
    {
        $this->db = $db;
        $this->table = $table;
        $this->config = $config;
        $this->dbPrefix = $dbPrefix;
    }

    public function mode(): string
    {
        $mode = $this->config['billing_mode'];
        if ($mode === 'wallet' and !$this->walletReady()) {
            return 'none';
        }

        return in_array($mode, ['none', 'balance', 'wallet'], true) ? $mode : 'none';
    }

    public function currency(): string
    {
        return $this->mode() === 'wallet' ? 'VND' : $this->config['currency'];
    }

    /**
     * Tên bảng của module wallet
     */
    public function walletTable(): string
    {
        $mod = preg_replace('/[^a-z0-9_]/', '', strtolower($this->config['wallet_module'] ?: 'wallet'));

        return $this->dbPrefix . '_' . $mod;
    }

    /**
     * Có module wallet (bảng _money và _transaction) hay không
     */
    public function walletReady(): bool
    {
        if ($this->walletReady === null) {
            try {
                $sth = $this->db->prepare('SHOW TABLES LIKE :t');
                $t = $this->walletTable() . '_money';
                $sth->bindParam(':t', $t, \PDO::PARAM_STR);
                $sth->execute();
                $this->walletReady = (bool) $sth->fetchColumn();
            } catch (\Throwable $e) {
                $this->walletReady = false;
            }
        }

        return $this->walletReady;
    }

    /**
     * Đảm bảo có dòng số dư
     */
    public function ensureRow(int $userid): void
    {
        $this->db->exec('INSERT IGNORE INTO ' . $this->table . '_balance (userid, balance, updated_time) VALUES (' . $userid . ', 0, ' . time() . ')');
    }

    /**
     * Thông tin số dư
     *
     * @return array balance, total_topup, total_spent, pending
     */
    public function info(int $userid): array
    {
        $row = $this->db->query('SELECT * FROM ' . $this->table . '_balance WHERE userid=' . $userid)->fetch() ?: [];
        $info = [
            'balance' => (float) ($row['balance'] ?? 0),
            'total_topup' => (float) ($row['total_topup'] ?? 0),
            'total_spent' => (float) ($row['total_spent'] ?? 0),
            'pending' => (float) ($row['wallet_pending'] ?? 0)
        ];
        if ($this->mode() === 'wallet') {
            $sth = $this->db->prepare('SELECT money_total, money_in FROM ' . $this->walletTable() . "_money WHERE userid=" . $userid . " AND money_unit='VND'");
            $sth->execute();
            $w = $sth->fetch() ?: ['money_total' => 0, 'money_in' => 0];
            $info['balance'] = (float) $w['money_total'] - $info['pending'];
            $info['total_topup'] = (float) $w['money_in'];
        }

        return $info;
    }

    /**
     * Số dư khả dụng
     */
    public function available(int $userid): float
    {
        return $this->info($userid)['balance'];
    }

    /**
     * Còn đủ tiền để gọi API không
     */
    public function canSpend(int $userid): bool
    {
        if ($this->mode() === 'none') {
            return true;
        }

        return $this->available($userid) > (float) $this->config['min_balance'];
    }

    /**
     * Trừ tiền sau mỗi request
     */
    public function charge(int $userid, float $amount): void
    {
        if ($amount <= 0) {
            return;
        }
        $this->ensureRow($userid);
        $amt = number_format($amount, 4, '.', '');
        $mode = $this->mode();
        if ($mode === 'balance') {
            $this->db->exec('UPDATE ' . $this->table . '_balance SET balance=balance-' . $amt . ', total_spent=total_spent+' . $amt . ', updated_time=' . time() . ' WHERE userid=' . $userid);
        } elseif ($mode === 'wallet') {
            $this->db->exec('UPDATE ' . $this->table . '_balance SET wallet_pending=wallet_pending+' . $amt . ', total_spent=total_spent+' . $amt . ', updated_time=' . time() . ' WHERE userid=' . $userid);
            $pending = (float) $this->db->query('SELECT wallet_pending FROM ' . $this->table . '_balance WHERE userid=' . $userid)->fetchColumn();
            if ($pending >= max(1.0, (float) $this->config['wallet_settle_amount'])) {
                $this->settleWallet($userid);
            }
        } else {
            $this->db->exec('UPDATE ' . $this->table . '_balance SET total_spent=total_spent+' . $amt . ', updated_time=' . time() . ' WHERE userid=' . $userid);
        }
    }

    /**
     * Quyết toán số tiền đang chờ sang module wallet: ghi một giao dịch trừ tiền
     * (cùng cấu trúc với nukeviet_wallet::update) rồi trừ số dư wallet
     */
    public function settleWallet(int $userid): float
    {
        if (!$this->walletReady()) {
            return 0.0;
        }
        $this->db->beginTransaction();
        try {
            $pending = (float) $this->db->query('SELECT wallet_pending FROM ' . $this->table . '_balance WHERE userid=' . $userid . ' FOR UPDATE')->fetchColumn();
            $money = round($pending, 2);
            if ($money <= 0) {
                $this->db->commit();

                return 0.0;
            }
            $wt = $this->walletTable();
            $this->db->exec('INSERT IGNORE INTO ' . $wt . "_money (userid, created_time, created_userid, status, money_unit, money_in, money_out, money_total, note, tokenkey) VALUES (" . $userid . ', ' . time() . ", 0, 1, 'VND', 0, 0, 0, '', '')");
            $info = 'AI Gateway: phí sử dụng API';
            $sth = $this->db->prepare('INSERT INTO ' . $wt . "_transaction (
                created_time, status, money_unit, money_total, money_net, money_discount, money_revenue,
                userid, adminid, customer_id, customer_name, customer_email, customer_phone, customer_address, customer_info,
                transaction_id, transaction_type, transaction_status, transaction_time, transaction_info, transaction_data,
                payment, provider, tokenkey
            ) VALUES (
                " . time() . ", -1, 'VND', :m1, :m2, 0, :m3, " . $userid . ', 0, ' . $userid . ", '', '', '', '', '', '', -1, 4,
                " . time() . ", :info, '', '', '', ''
            )");
            $sth->bindValue(':m1', $money);
            $sth->bindValue(':m2', $money);
            $sth->bindValue(':m3', $money);
            $sth->bindValue(':info', $info, \PDO::PARAM_STR);
            $sth->execute();
            $m = number_format($money, 2, '.', '');
            $this->db->exec('UPDATE ' . $wt . '_money SET money_out=money_out+' . $m . ', money_total=money_total-' . $m . ' WHERE userid=' . $userid . " AND money_unit='VND'");
            $this->db->exec('UPDATE ' . $this->table . '_balance SET wallet_pending=wallet_pending-' . $m . ' WHERE userid=' . $userid);
            $this->db->commit();
            $this->log($userid, -$money, 'settle', null, 'Quyết toán sang ví', 0);

            return $money;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            trigger_error($e->getMessage(), E_USER_WARNING);

            return 0.0;
        }
    }

    /**
     * Cộng hoặc trừ tiền (nạp tiền, admin điều chỉnh)
     *
     * @param string|null $ref Mã giao dịch ngoài, trùng thì bỏ qua (chống cộng hai lần)
     * @return bool true nếu đã ghi nhận
     */
    public function credit(int $userid, float $amount, string $type, ?string $ref, string $note, int $adminId = 0): bool
    {
        if ($amount == 0.0) {
            return false;
        }
        $this->ensureRow($userid);
        $amt = number_format($amount, 4, '.', '');
        $this->db->beginTransaction();
        try {
            if ($ref !== null) {
                $sth = $this->db->prepare('SELECT id FROM ' . $this->table . '_transactions WHERE ref=:ref');
                $sth->bindParam(':ref', $ref, \PDO::PARAM_STR);
                $sth->execute();
                if ($sth->fetchColumn()) {
                    $this->db->rollBack();

                    return false;
                }
            }
            if ($this->mode() === 'wallet') {
                // Cộng thẳng vào ví (giao dịch nạp ngoài module wallet)
                $wt = $this->walletTable();
                $this->db->exec('INSERT IGNORE INTO ' . $wt . "_money (userid, created_time, created_userid, status, money_unit, money_in, money_out, money_total, note, tokenkey) VALUES (" . $userid . ', ' . time() . ", 0, 1, 'VND', 0, 0, 0, '', '')");
                if ($amount > 0) {
                    $this->db->exec('UPDATE ' . $wt . '_money SET money_in=money_in+' . $amt . ', money_total=money_total+' . $amt . ' WHERE userid=' . $userid . " AND money_unit='VND'");
                } else {
                    $abs = number_format(-$amount, 4, '.', '');
                    $this->db->exec('UPDATE ' . $wt . '_money SET money_out=money_out+' . $abs . ', money_total=money_total-' . $abs . ' WHERE userid=' . $userid . " AND money_unit='VND'");
                }
            } else {
                $this->db->exec('UPDATE ' . $this->table . '_balance SET balance=balance+' . $amt . ($amount > 0 ? ', total_topup=total_topup+' . $amt : '') . ', updated_time=' . time() . ' WHERE userid=' . $userid);
            }
            $this->log($userid, $amount, $type, $ref, $note, $adminId);
            $this->db->commit();

            return true;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            trigger_error($e->getMessage(), E_USER_WARNING);

            return false;
        }
    }

    private function log(int $userid, float $amount, string $type, ?string $ref, string $note, int $adminId): void
    {
        $after = $this->available($userid);
        $sth = $this->db->prepare('INSERT INTO ' . $this->table . '_transactions (userid, amount, balance_after, type, ref, note, admin_id, add_time) VALUES (:userid, :amount, :after, :type, :ref, :note, :admin_id, :t)');
        $sth->bindValue(':userid', $userid, \PDO::PARAM_INT);
        $sth->bindValue(':amount', number_format($amount, 4, '.', ''));
        $sth->bindValue(':after', number_format($after, 4, '.', ''));
        $sth->bindValue(':type', $type, \PDO::PARAM_STR);
        $sth->bindValue(':ref', $ref, $ref === null ? \PDO::PARAM_NULL : \PDO::PARAM_STR);
        $sth->bindValue(':note', mb_substr($note, 0, 250), \PDO::PARAM_STR);
        $sth->bindValue(':admin_id', $adminId, \PDO::PARAM_INT);
        $sth->bindValue(':t', time(), \PDO::PARAM_INT);
        $sth->execute();
    }
}
