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

use NukeViet\Module\wallet\Shared\Ledger;

/**
 * Số dư và trừ tiền
 *
 * Tiền của thành viên nằm ở một nơi duy nhất là ví của module wallet. Bảng _balance chỉ có hai khoản tạm:
 * - owed: VND đã dùng mà chưa trừ vào ví, đủ ngưỡng thì ghi một giao dịch trừ tiền
 * - held: quota giữ trước cho các lượt gọi chưa xong, xong thì đổi thành giá thật
 * Số dư dùng được là số trong ví trừ đi hai khoản này. Quota là đơn vị của New API, 500000 quota bằng 1 USD.
 *
 * Hai chế độ:
 * - wallet: trừ tiền vào ví. Chưa cài module wallet thì không ai gọi được API, tránh dùng mà không tính tiền
 * - none: chỉ đếm token và chi phí, không trừ tiền
 *
 * Trừ các hàm nói rõ là quota, số tiền vào ra tính theo tiền của site (cấu hình currency). Tiền USD trong ví cũng dùng
 * được, quy đổi theo cấu hình usd_rate.
 */
class Billing
{
    public const QUOTA_PER_UNIT = 500000;

    private $db;
    private string $table;
    private array $config;
    private string $dbPrefix;
    private ?bool $walletReady = null;
    private ?Ledger $ledger = null;

    public function __construct($db, string $table, array $config, string $dbPrefix)
    {
        $this->db = $db;
        $this->table = $table;
        $this->config = $config;
        $this->dbPrefix = $dbPrefix;
    }

    public function mode(): string
    {
        return $this->config['billing_mode'] === 'none' ? 'none' : 'wallet';
    }

    public function currency(): string
    {
        return $this->config['currency'] === 'USD' ? 'USD' : 'VND';
    }

    /**
     * Một đơn vị tiền của site bằng bao nhiêu VND
     */
    private function unit(): float
    {
        return $this->currency() === 'USD' ? $this->usdRate() : 1.0;
    }

    private function usdRate(): float
    {
        return max((float) $this->config['usd_rate'], 0.000001);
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
     * Module wallet đã có mã nguồn và đã cài hay chưa
     */
    public function walletReady(): bool
    {
        if ($this->walletReady === null) {
            try {
                // SHOW TABLES không nhận tham số ràng buộc trên MariaDB, tên bảng chỉ còn a-z, 0-9 và gạch dưới
                $found = $this->db->query("SHOW TABLES LIKE '" . addcslashes($this->walletTable(), '_') . "\\_money'")->fetchColumn();
                $this->walletReady = $found !== false && is_file(NV_ROOTDIR . '/modules/wallet/Shared/Ledger.php');
            } catch (\Throwable $e) {
                $this->walletReady = false;
            }
        }

        return $this->walletReady;
    }

    /**
     * Sổ của module wallet, nơi duy nhất cộng trừ tiền trong ví
     */
    public function ledger(): Ledger
    {
        if ($this->ledger === null) {
            require_once NV_ROOTDIR . '/modules/wallet/Shared/Ledger.php';
            $this->ledger = new Ledger($this->db, $this->walletTable());
        }

        return $this->ledger;
    }

    /**
     * Đảm bảo có dòng số dư
     */
    public function ensureRow(int $userid): void
    {
        $this->db->exec('INSERT IGNORE INTO ' . $this->table . '_balance (userid, updated_time) VALUES (' . $userid . ', ' . time() . ')');
    }

    /**
     * Tiền trong ví quy ra VND: còn lại và đã nạp
     *
     * @return float[]
     */
    private function walletVnd(int $userid): array
    {
        $total = $in = 0.0;
        if ($this->mode() === 'wallet' and $this->walletReady()) {
            foreach ($this->db->query('SELECT money_unit, money_total, money_in FROM ' . $this->walletTable() . '_money WHERE userid=' . $userid . " AND money_unit IN ('VND', 'USD')")->fetchAll() as $w) {
                $rate = $w['money_unit'] === 'USD' ? $this->usdRate() : 1.0;
                $total += (float) $w['money_total'] * $rate;
                $in += (float) $w['money_in'] * $rate;
            }
        }

        return [$total, $in];
    }

    /**
     * Quota đổi ra VND
     */
    private function quotaVnd(int $quota): float
    {
        return $quota / self::QUOTA_PER_UNIT * $this->usdRate();
    }

    /**
     * Tiền của site đổi ra quota
     */
    public function toQuota(float $amount): int
    {
        return (int) round($amount * $this->unit() / $this->usdRate() * self::QUOTA_PER_UNIT);
    }

    /**
     * Quota đổi ra tiền của site
     */
    public function fromQuota(int $quota): float
    {
        return $this->quotaVnd($quota) / $this->unit();
    }

    /**
     * Số dư theo quota
     *
     * @param bool $lock Khóa dòng của thành viên tới hết giao dịch
     * @return int[] quota, used, count
     */
    public function account(int $userid, bool $lock = false): array
    {
        $row = $this->db->query('SELECT owed, held, used_quota, request_count FROM ' . $this->table . '_balance WHERE userid=' . $userid . ($lock ? ' FOR UPDATE' : ''))->fetch() ?: [];

        return [
            'quota' => (int) floor(($this->walletVnd($userid)[0] - (float) ($row['owed'] ?? 0)) / $this->usdRate() * self::QUOTA_PER_UNIT + 0.0001) - (int) ($row['held'] ?? 0),
            'used' => (int) ($row['used_quota'] ?? 0),
            'count' => (int) ($row['request_count'] ?? 0)
        ];
    }

    /**
     * Quota phải còn lại trong tài khoản thì mới được gọi, theo cấu hình min_balance
     */
    public function reserve(): int
    {
        return $this->toQuota(max((float) $this->config['min_balance'], 0));
    }

    /**
     * Giữ thêm quota, số âm là nhả bớt
     */
    public function hold(int $userid, int $quota): void
    {
        $this->db->exec('UPDATE ' . $this->table . '_balance SET held=held+(' . $quota . ') WHERE userid=' . $userid);
    }

    /**
     * Ghi phí của một lượt gọi đã xong
     *
     * @param bool $charge false khi gói đăng ký đã trả, chỉ ghi mức đã dùng
     */
    public function spend(int $userid, int $quota, int $calls = 1, bool $charge = true): void
    {
        $owed = $this->mode() === 'none' || !$charge ? '0' : number_format($this->quotaVnd($quota), 6, '.', '');
        $this->db->exec('UPDATE ' . $this->table . '_balance SET owed=owed+' . $owed . ', used_quota=used_quota+' . $quota . ', request_count=request_count+' . $calls . ', updated_time=' . time() . ' WHERE userid=' . $userid);
    }

    /**
     * Trừ vào ví khi phần nợ đã đủ ngưỡng
     */
    public function settleIfDue(int $userid): void
    {
        if ($this->mode() === 'wallet' and (float) $this->db->query('SELECT owed FROM ' . $this->table . '_balance WHERE userid=' . $userid)->fetchColumn() >= max(1.0, (float) $this->config['wallet_settle_amount'])) {
            $this->settleWallet($userid);
        }
    }

    /**
     * Đưa tiền được trả lại về ví: phần nợ đang âm là tiền của thành viên, phần tròn đồng quay về ví ngay
     */
    public function returnDue(int $userid): void
    {
        if ($this->mode() !== 'wallet' or !$this->walletReady()) {
            return;
        }
        $this->ledger()->atomic(function () use ($userid) {
            $back = floor(-(float) $this->db->query('SELECT owed FROM ' . $this->table . '_balance WHERE userid=' . $userid . ' FOR UPDATE')->fetchColumn());
            if ($back >= 1 and $this->ledger()->move($userid, 'VND', 1, $back, 'AI Gateway: trả lại phí')) {
                $this->db->exec('UPDATE ' . $this->table . '_balance SET owed=owed+' . number_format($back, 6, '.', '') . ' WHERE userid=' . $userid);
                $this->log($userid, $back / $this->unit(), 'refund', null, 'Trả lại phí', 0);
            }
        });
    }

    /**
     * Thông tin số dư, theo tiền của site
     *
     * @return array balance, total_topup, total_spent, pending
     */
    public function info(int $userid): array
    {
        $row = $this->db->query('SELECT owed, held, used_quota FROM ' . $this->table . '_balance WHERE userid=' . $userid)->fetch() ?: [];
        [$total, $in] = $this->walletVnd($userid);
        $pending = (float) ($row['owed'] ?? 0);

        return [
            'balance' => round(($total - $pending - $this->quotaVnd((int) ($row['held'] ?? 0))) / $this->unit(), 6),
            'total_topup' => round($in / $this->unit(), 6),
            'total_spent' => round($this->fromQuota((int) ($row['used_quota'] ?? 0)), 6),
            'pending' => round($pending / $this->unit(), 6)
        ];
    }

    /**
     * Tổng của mọi thành viên từng dùng cổng, theo tiền của site
     *
     * @return array balance, topup, spent, pending
     */
    public function totals(): array
    {
        $own = $this->db->query('SELECT SUM(used_quota) AS spent, SUM(owed) AS pending FROM ' . $this->table . '_balance')->fetch();
        $sum = ['balance' => 0.0, 'topup' => 0.0];
        if ($this->walletReady()) {
            $rate = number_format($this->usdRate(), 6, '.', '');
            $sum = $this->db->query("SELECT SUM(m.money_total * IF(m.money_unit='USD', " . $rate . ", 1)) AS balance, SUM(m.money_in * IF(m.money_unit='USD', " . $rate . ', 1)) AS topup FROM ' . $this->walletTable() . '_money m INNER JOIN ' . $this->table . "_balance b ON b.userid=m.userid WHERE m.money_unit IN ('VND', 'USD')")->fetch();
        }

        return [
            'balance' => ((float) $sum['balance'] - (float) $own['pending']) / $this->unit(),
            'topup' => (float) $sum['topup'] / $this->unit(),
            'spent' => $this->fromQuota((int) $own['spent']),
            'pending' => (float) $own['pending'] / $this->unit()
        ];
    }

    /**
     * Số dư khả dụng
     */
    public function available(int $userid): float
    {
        return $this->info($userid)['balance'];
    }

    /**
     * Quyết toán số tiền đang chờ sang ví. Trừ phần VND trước, thiếu thì trừ tiếp phần USD, vẫn thiếu thì để ví âm VND
     * vì dịch vụ đã cung cấp rồi
     *
     * @return float Số tiền đã trừ, theo tiền của site
     */
    public function settleWallet(int $userid): float
    {
        if (!$this->walletReady()) {
            return 0.0;
        }
        try {
            $money = $this->ledger()->atomic(function () use ($userid) {
                $pending = (float) $this->db->query('SELECT owed FROM ' . $this->table . '_balance WHERE userid=' . $userid . ' FOR UPDATE')->fetchColumn();
                $money = floor($pending);
                if ($money <= 0) {
                    return 0.0;
                }
                $note = 'AI Gateway: phí sử dụng API';
                $left = $money;
                $vnd = floor(max($this->ledger()->total($userid, 'VND'), 0));
                if ($vnd < $left) {
                    $usd = min(floor($this->ledger()->total($userid, 'USD') * 100) / 100, ceil(($left - $vnd) / $this->usdRate() * 100) / 100);
                    if ($usd > 0 and $this->ledger()->move($userid, 'USD', -1, $usd, $note)) {
                        // Làm tròn lên một xu thì phần dư được bù lại vào lần sau
                        $left -= round($usd * $this->usdRate(), 4);
                    }
                }
                if ($left >= 1) {
                    $this->ledger()->move($userid, 'VND', -1, floor($left), $note, [], true);
                    $left -= floor($left);
                }
                $money -= $left;
                $this->db->exec('UPDATE ' . $this->table . '_balance SET owed=owed-' . number_format($money, 6, '.', '') . ' WHERE userid=' . $userid);
                $this->log($userid, -$money / $this->unit(), 'settle', null, 'Quyết toán sang ví', 0);

                return $money;
            });

            return round($money / $this->unit(), 6);
        } catch (\Throwable $e) {
            trigger_error($e->getMessage(), E_USER_WARNING);

            return 0.0;
        }
    }

    /**
     * Cộng hoặc trừ tiền trong ví (quà tặng, quản trị điều chỉnh)
     *
     * @param string|null $ref Mã giao dịch ngoài, trùng thì bỏ qua (chống cộng hai lần)
     * @return bool true nếu đã ghi nhận
     */
    public function credit(int $userid, float $amount, string $type, ?string $ref, string $note, int $adminId = 0): bool
    {
        return $this->creditVnd($userid, $amount * $this->unit(), $type, $ref, $note, $adminId);
    }

    /**
     * Như credit() nhưng số tiền là VND
     */
    public function creditVnd(int $userid, float $amount, string $type, ?string $ref, string $note, int $adminId = 0): bool
    {
        $amount = round($amount);
        if ($amount == 0.0 or !$this->walletReady()) {
            return false;
        }
        $this->ensureRow($userid);
        try {
            return $this->ledger()->atomic(function () use ($userid, $amount, $type, $ref, $note, $adminId) {
                // Khóa dòng của thành viên để hai yêu cầu cùng mã không cùng lọt qua bước kiểm tra
                $this->db->query('SELECT userid FROM ' . $this->table . '_balance WHERE userid=' . $userid . ' FOR UPDATE')->fetch();
                if ($ref !== null) {
                    $sth = $this->db->prepare('SELECT id FROM ' . $this->table . '_transactions WHERE ref=:ref');
                    $sth->bindParam(':ref', $ref, \PDO::PARAM_STR);
                    $sth->execute();
                    if ($sth->fetchColumn()) {
                        return false;
                    }
                }
                if (!$this->ledger()->move($userid, 'VND', $amount > 0 ? 1 : -1, abs($amount), 'AI Gateway: ' . $note, ['adminid' => $adminId])) {
                    return false;
                }
                $this->log($userid, $amount / $this->unit(), $type, $ref, $note, $adminId);

                return true;
            });
        } catch (\Throwable $e) {
            trigger_error($e->getMessage(), E_USER_WARNING);

            return false;
        }
    }

    /**
     * Quản trị đổi số dư tính theo quota. Phần lẻ dưới một đồng nằm ở cột owed vì ví chỉ giữ số tròn
     *
     * @param string $mode add, subtract hoặc override (đặt đúng bằng $value)
     * @param int    $most Số dư không được vượt quá mức này về cả hai phía
     * @return int[]|null Số dư trước và sau, null khi vượt mức hoặc ví chưa sẵn sàng
     */
    public function adjustQuota(int $userid, string $mode, int $value, int $most, string $note, int $adminId): ?array
    {
        if ($this->mode() !== 'wallet' or !$this->walletReady()) {
            return null;
        }
        $this->ensureRow($userid);

        return $this->ledger()->atomic(function () use ($userid, $mode, $value, $most, $note, $adminId) {
            $from = $this->account($userid, true)['quota'];
            $to = match ($mode) {
                'subtract' => $from - $value,
                'override' => $value,
                default => $from + $value
            };
            if ($mode !== 'override' and abs($to) > $most) {
                return null;
            }
            if ($to !== $from) {
                $this->shift($userid, $to - $from, 'admin', null, $note, $adminId);
            }

            return [$from, $to];
        });
    }

    /**
     * Đổi số dư đúng bằng $quota, trong giao dịch đã khóa dòng số dư
     */
    private function shift(int $userid, int $quota, string $type, ?string $ref, string $note, int $adminId): void
    {
        $vnd = $this->quotaVnd($quota);
        $whole = round($vnd);
        if ($whole != 0.0) {
            $this->ledger()->move($userid, 'VND', $whole > 0 ? 1 : -1, abs($whole), 'AI Gateway: ' . $note, ['adminid' => $adminId], true);
        }
        $this->db->exec('UPDATE ' . $this->table . '_balance SET owed=owed-(' . number_format($vnd - $whole, 6, '.', '') . ') WHERE userid=' . $userid);
        $this->log($userid, $vnd / $this->unit(), $type, $ref, $note, $adminId);
    }

    /**
     * Cộng (số dương) hoặc trừ (số âm) một khoản tính theo quota: quà, mã đổi thưởng, đơn nạp, mua gói
     *
     * @param string|null $ref Mã của khoản này, khoản đã ghi rồi thì bỏ qua
     * @return bool false khi không ghi gì: site không tính tiền, chưa có ví, không đủ số dư để trừ hoặc khoản đã ghi rồi
     */
    public function moveQuota(int $userid, int $quota, string $type, ?string $ref, string $note, int $adminId = 0): bool
    {
        if ($quota === 0 or $this->mode() !== 'wallet' or !$this->walletReady()) {
            return false;
        }
        $this->ensureRow($userid);

        return $this->ledger()->atomic(function () use ($userid, $quota, $type, $ref, $note, $adminId) {
            if ($this->account($userid, true)['quota'] < -$quota and $quota < 0) {
                return false;
            }
            if ($ref !== null) {
                $sth = $this->db->prepare('SELECT id FROM ' . $this->table . '_transactions WHERE ref=:ref');
                $sth->bindParam(':ref', $ref, \PDO::PARAM_STR);
                $sth->execute();
                if ($sth->fetchColumn()) {
                    return false;
                }
            }
            $this->shift($userid, $quota, $type, $ref, $note, $adminId);

            return true;
        });
    }

    /**
     * Biểu thức SQL cho số dư của cột $userid, dùng để sắp xếp danh sách
     */
    public function balanceSql(string $userid): string
    {
        $wallet = '0';
        if ($this->mode() === 'wallet' and $this->walletReady()) {
            $wallet = '(SELECT COALESCE(SUM(w.money_total * IF(w.money_unit=\'USD\', ' . number_format($this->usdRate(), 6, '.', '') . ', 1)), 0) FROM ' . $this->walletTable() . '_money w WHERE w.userid=' . $userid . " AND w.money_unit IN ('VND', 'USD'))";
        }

        return '(' . $wallet . ' - COALESCE((SELECT b.owed FROM ' . $this->table . '_balance b WHERE b.userid=' . $userid . '), 0))';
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
