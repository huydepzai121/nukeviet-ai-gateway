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
 * Nạp tiền bằng chuyển khoản: tạo mã nạp, ảnh VietQR, nhận webhook SePay
 */
class Topup
{
    private $db;
    private string $table;
    private array $config;
    private Billing $billing;

    public function __construct($db, string $table, array $config, Billing $billing)
    {
        $this->db = $db;
        $this->table = $table;
        $this->config = $config;
        $this->billing = $billing;
    }

    public function enabled(): bool
    {
        return !empty($this->config['topup_enabled']) and $this->billing->mode() === 'wallet' and $this->billing->walletReady()
            and $this->config['bank_code'] !== '' and $this->config['bank_account'] !== '';
    }

    /**
     * Tạo yêu cầu nạp, trả về dòng vừa tạo
     */
    public function create(int $userid, float $amount): array
    {
        $this->expireOld();
        $code = '';
        for ($i = 0; $i < 5; $i++) {
            $code = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $this->config['topup_prefix'])) . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
            $sth = $this->db->prepare('INSERT IGNORE INTO ' . $this->table . '_topups (userid, code, amount, status, add_time) VALUES (:u, :c, :a, 0, :t)');
            $sth->bindValue(':u', $userid, \PDO::PARAM_INT);
            $sth->bindValue(':c', $code, \PDO::PARAM_STR);
            $sth->bindValue(':a', number_format($amount, 4, '.', ''), \PDO::PARAM_STR);
            $sth->bindValue(':t', time(), \PDO::PARAM_INT);
            $sth->execute();
            if ($sth->rowCount()) {
                break;
            }
        }

        return $this->get($userid, $code);
    }

    public function get(int $userid, string $code): array
    {
        $sth = $this->db->prepare('SELECT * FROM ' . $this->table . '_topups WHERE code=:c' . ($userid > 0 ? ' AND userid=' . $userid : ''));
        $sth->bindValue(':c', $code, \PDO::PARAM_STR);
        $sth->execute();

        return $sth->fetch() ?: [];
    }

    /**
     * Ảnh QR theo chuẩn VietQR (dịch vụ img.vietqr.io)
     */
    public function qrUrl(array $topup): string
    {
        return 'https://img.vietqr.io/image/' . rawurlencode($this->config['bank_code']) . '-' . rawurlencode($this->config['bank_account']) . '-compact2.png?' . http_build_query([
            'amount' => (int) round((float) $topup['amount']),
            'addInfo' => $topup['code'],
            'accountName' => $this->config['bank_account_name']
        ]);
    }

    public function expireOld(): void
    {
        $before = time() - max(5, (int) $this->config['topup_expire_minutes']) * 60;
        $this->db->exec('UPDATE ' . $this->table . '_topups SET status=2 WHERE status=0 AND add_time<' . $before);
    }

    /**
     * Ghi nhận một khoản tiền vào cho mã nạp. Idempotent theo $ref
     */
    public function markPaid(string $code, float $paid, string $ref, string $note): bool
    {
        $topup = $this->get(0, $code);
        if (empty($topup) or (int) $topup['status'] === 1 or (int) $topup['status'] === 3) {
            return false;
        }
        if (!$this->billing->creditVnd((int) $topup['userid'], $paid, 'topup', $ref, $note)) {
            return false;
        }
        $sth = $this->db->prepare('UPDATE ' . $this->table . '_topups SET status=1, paid_amount=:p, gateway_ref=:r, paid_time=:t WHERE id=:id');
        $sth->bindValue(':p', number_format($paid, 4, '.', ''), \PDO::PARAM_STR);
        $sth->bindValue(':r', mb_substr($ref, 0, 100), \PDO::PARAM_STR);
        $sth->bindValue(':t', time(), \PDO::PARAM_INT);
        $sth->bindValue(':id', (int) $topup['id'], \PDO::PARAM_INT);
        $sth->execute();

        return true;
    }

    /**
     * Webhook SePay. Trả về [mã HTTP, body]
     *
     * SePay gửi header "Authorization: Apikey <key>" và JSON có id, content, transferType, transferAmount
     */
    public function sepayWebhook(array $headers, string $raw): array
    {
        $secret = (string) $this->config['sepay_api_key'];
        $auth = (string) ($headers['authorization'] ?? '');
        if ($secret === '' or !preg_match('/^Apikey\s+(.+)$/i', $auth, $m) or !hash_equals($secret, trim($m[1]))) {
            return [401, ['success' => false, 'message' => 'Unauthorized']];
        }
        $data = json_decode($raw, true);
        if (!is_array($data) or empty($data['id'])) {
            return [400, ['success' => false, 'message' => 'Bad payload']];
        }
        if (($data['transferType'] ?? '') !== 'in') {
            return [200, ['success' => true, 'message' => 'Ignored']];
        }
        $prefix = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $this->config['topup_prefix']));
        $content = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) ($data['content'] ?? '') . ' ' . (string) ($data['code'] ?? '')));
        if ($prefix === '' or !preg_match('/' . preg_quote($prefix, '/') . '([A-F0-9]{8})/', $content, $m)) {
            return [200, ['success' => true, 'message' => 'No topup code']];
        }
        $amount = (float) ($data['transferAmount'] ?? 0);
        if ($amount <= 0) {
            return [200, ['success' => true, 'message' => 'No amount']];
        }
        $ok = $this->markPaid($prefix . $m[1], $amount, 'sepay:' . $data['id'], 'SePay ' . mb_substr((string) ($data['referenceCode'] ?? ''), 0, 60));

        return [200, ['success' => true, 'message' => $ok ? 'Credited' : 'Already processed or unknown code']];
    }
}
