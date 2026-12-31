<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Relay;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}


use NukeViet\Module\aigateway\Console\Member;

/**
 * Tra khóa API và các nhóm nó được gọi
 */
final class Tokens
{
    public function __construct(private Core $core)
    {
    }

    public function owned(int $id, int $userid): ?Token
    {
        $row = $this->core->sql->row('SELECT * FROM ' . $this->core->table . '_tokens WHERE id=? AND userid=?', [$id, $userid]);

        return $row === null ? null : Token::fromRow($row);
    }

    /**
     * Khóa trong header hoặc ?key=, theo thứ tự của New API
     *
     * @param array<string, string> $headers Tên header viết thường
     */
    public static function sent(array $headers, string $query = ''): string
    {
        if (preg_match('/^Bearer\s+(.+)$/i', $headers['authorization'] ?? '', $m)) {
            return trim($m[1]);
        }

        return trim($headers['x-api-key'] ?? $headers['x-goog-api-key'] ?? $query);
    }

    /**
     * Khóa phải có thật, đang bật, còn hạn và còn hạn mức, chủ khóa không bị khóa tài khoản
     *
     * @return array{0: Token, 1: Member}
     * @throws Refused
     */
    public function check(string $sent): array
    {
        $sent = trim($sent);
        $bare = str_starts_with($sent, 'sk-') ? substr($sent, 3) : $sent;
        $row = $bare === '' ? null : $this->core->sql->row('SELECT * FROM ' . $this->core->table . '_tokens WHERE key_hash=?', [hash('sha256', 'sk-' . $bare)]);
        if ($row === null or (int) $row['status'] !== Token::ENABLED) {
            throw new Refused(401, '', 'Invalid token');
        }
        $token = Token::fromRow($row);
        $over = $token->expiredTime !== -1 && $token->expiredTime < time() ? Token::EXPIRED : (!$token->unlimited && $token->remain <= 0 ? Token::EXHAUSTED : 0);
        if ($over) {
            $this->core->sql->exec('UPDATE ' . $this->core->table . '_tokens SET status=? WHERE id=?', [$over, $token->id]);
            throw new Refused(401, '', 'Invalid token');
        }
        $user = $this->core->members->find($token->userid);
        if ($user === null) {
            throw new Refused(401, '', 'Invalid token');
        }
        if ($user->status !== 1) {
            throw new Refused(403, '', 'User has been banned');
        }
        if (!self::ipAllowed($token->allowIps, $this->core->ip)) {
            throw new Refused(403, '', 'Your IP is not in the list of IPs allowed by this token');
        }
        $this->admitUser($user);

        return [$token, $user];
    }

    /**
     * Cấu hình chỉ mở cổng cho một số nhóm thành viên của NukeViet
     *
     * @throws Refused
     */
    public function admitUser(Member $user): void
    {
        $open = array_filter(array_map('intval', explode(',', (string) $this->core->config['allowed_groups'])));
        if ($open and !array_intersect($open, array_map('intval', explode(',', $user->row['in_groups'] . ',' . $user->row['group_id'])))) {
            throw new Refused(403, '', 'Your account group is not allowed to use the gateway');
        }
    }

    /**
     * Mỗi dòng một địa chỉ hoặc một dải như 10.0.0.0/8. Trống là nhận mọi nơi
     */
    public static function ipAllowed(string $list, string $ip): bool
    {
        $any = false;
        $mine = @inet_pton($ip);
        foreach (preg_split('/[\s,]+/', $list, -1, PREG_SPLIT_NO_EMPTY) as $one) {
            $any = true;
            [$net, $bits] = explode('/', $one, 2) + [1 => null];
            $net = @inet_pton($net);
            if ($net === false or $mine === false or strlen($net) !== strlen($mine)) {
                continue;
            }
            $bits = $bits === null ? strlen($net) * 8 : max(0, min((int) $bits, strlen($net) * 8));
            $mask = str_repeat("\xff", intdiv($bits, 8)) . ($bits % 8 ? chr(0xff << (8 - $bits % 8) & 0xff) : '');
            if (($net & str_pad($mask, strlen($net), "\0")) === ($mine & str_pad($mask, strlen($net), "\0"))) {
                return true;
            }
        }

        return !$any;
    }

    /**
     * Các nhóm phục vụ khóa này: một nhóm, hoặc với auto là danh sách của khóa hay của cài đặt, theo thứ tự
     *
     * @return string[]
     */
    public function groupsOf(Token $token, Member $user): array
    {
        if ($token->group !== 'auto') {
            return [$token->group === '' ? $user->group : $token->group];
        }
        $own = $token->ownGroups();
        if (!$own) {
            return $this->core->groups->auto($user->group);
        }
        // Khóa giữ danh sách của nó, nhưng chỉ nhóm mà người này đang được dùng mới tính
        $open = $this->core->groups->usable($user->group);

        return array_slice(array_values(array_filter($own, fn ($g) => isset($open[$g]))), 0, max($this->core->options->int('MaxTokenAutoGroups'), 0));
    }

    /**
     * Đếm một lượt gọi của người dùng, hoặc nói vì sao phải chờ
     */
    public function overLimit(int $userid, string $group): ?string
    {
        $o = $this->core->options;
        if (!$o->on('ModelRequestRateLimitEnabled')) {
            return null;
        }
        $minutes = max($o->int('ModelRequestRateLimitDurationMinutes'), 1);
        $most = $o->int('ModelRequestRateLimitCount');
        $good = $o->int('ModelRequestRateLimitSuccessCount');
        foreach ($o->json('list.rate_limits') as $r) {
            if (($r['group'] ?? '') === $group) {
                [$most, $good] = [(int) ($r['total'] ?? 0), (int) ($r['success'] ?? 0)];
            }
        }
        $hits = $this->core->table . '_relay_hits';
        $this->core->sql->exec('DELETE FROM ' . $hits . ' WHERE at < ?', [time() - $minutes * 60]);
        $n = $this->core->sql->row('SELECT COUNT(*) AS n, COALESCE(SUM(ok), 0) AS good FROM ' . $hits . ' WHERE userid=?', [$userid]);
        if ($most > 0 and $n['n'] >= $most) {
            return 'You have reached the request limit: at most ' . $most . ' requests in ' . $minutes . ' minutes, including failed ones';
        }
        if ($good > 0 and $n['good'] >= $good) {
            return 'You have reached the request limit: at most ' . $good . ' requests in ' . $minutes . ' minutes';
        }
        $this->core->sql->insert($hits, ['userid' => $userid, 'at' => time(), 'ok' => 0]);

        return null;
    }
}
