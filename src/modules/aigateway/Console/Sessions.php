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
 * Phiên của console
 *
 * Phiên thật là phiên đăng nhập NukeViet (cookie). Giao diện giữ thêm một mã truy cập ngắn hạn trong bộ nhớ và gửi ở
 * tiêu đề Authorization, trang khác không đọc được mã này nên không giả yêu cầu được. Đăng xuất hoặc thu hồi phiên ở
 * NukeViet thì mã truy cập cũng hết hiệu lực.
 */
final class Sessions
{
    public const ACCESS_SECONDS = 900;
    private const KEEP_SECONDS = 2592000;

    private string $table;
    /** @var array|null Phiên của yêu cầu đang xử lý */
    public ?array $current = null;
    /** @var array|null Dòng của token truy cập, mảng rỗng là đã tìm mà không có */
    private ?array $token = null;

    public function __construct(private App $app)
    {
        $this->table = $app->table . '_sessions';
    }

    /**
     * Mã truy cập gồm mã phiên, giờ hết hạn và chữ ký. Mỗi thẻ trình duyệt giữ một mã riêng mà không làm hỏng mã của thẻ
     * khác, còn kết thúc phiên thì mọi mã của phiên hết dùng được
     */
    private function sign(string $sid, int $expires): string
    {
        global $global_config;

        return $sid . '.' . $expires . '.' . hash_hmac('sha256', $this->table . '|' . $sid . '|' . $expires, $global_config['sitekey']);
    }

    /**
     * Phiên của một mã truy cập còn hạn
     */
    private function rowOf(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 or !ctype_digit($parts[1]) or (int) $parts[1] <= time() or !hash_equals($this->sign($parts[0], (int) $parts[1]), $token)) {
            return null;
        }

        return $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE sid=?', [$parts[0]]);
    }

    /**
     * Người dùng đứng sau mã truy cập của yêu cầu
     */
    public function member(): ?Member
    {
        if ($this->app->req->accessToken() !== '') {
            return $this->byToken();
        }
        $row = $this->rowOf($this->app->req->bearer());
        if ($row === null or !$this->alive($row)) {
            return null;
        }
        $member = $this->app->members->find((int) $row['userid']);
        if ($member === null or $member->status !== 1) {
            return null;
        }
        $this->current = $row;
        $member->role = $row['is_admin'] ? $this->app->members->adminRole($member->id) : Member::ROLE_USER;

        return $member;
    }

    /**
     * Người dùng của token truy cập. Quyền của token do App::route() xét, ở đây chỉ biết token là của ai
     */
    private function byToken(): ?Member
    {
        $tokens = new AccessTokens($this->app);
        $this->token ??= $tokens->find($this->app->req->accessToken()) ?? [];
        $member = $this->token && !AccessTokens::expired($this->token) ? $this->app->members->find((int) $this->token['userid']) : null;
        if ($member === null or $member->status !== 1) {
            return null;
        }
        $tokens->touch($this->token);
        $this->current = ['sid' => 'pat:' . $this->token['id']];
        $member->role = $this->app->members->adminRole($member->id);

        return $member;
    }

    /**
     * Dòng của token truy cập trong yêu cầu, null khi yêu cầu không dùng token có thật
     */
    public function token(): ?array
    {
        return $this->token ?: null;
    }

    /**
     * Định danh phiên của yêu cầu, giữ nguyên qua các lần cấp lại mã truy cập
     */
    public function sid(): string
    {
        return (string) ($this->current['sid'] ?? '');
    }

    /**
     * Lần đăng nhập NukeViet của phiên này còn hiệu lực không. logtime=0 là phiên mở từ đăng nhập quản trị
     */
    private function alive(array $row): bool
    {
        if (!(int) $row['logtime']) {
            return (int) $row['expires_at'] > time();
        }

        return $this->app->sql->val('SELECT 1 FROM ' . $this->app->users . '_login WHERE userid=? AND clid=? AND logtime=?', [(int) $row['userid'], $row['clid'], (int) $row['logtime']]) !== null;
    }

    /**
     * Mở phiên console cho người vừa đăng nhập NukeViet và cấp mã truy cập
     *
     * @param int $logtime Thời điểm đăng nhập trong bảng users_login, 0 với phiên quản trị
     */
    public function open(Member $member, int $logtime, bool $isAdmin, string $method): Reply
    {
        $now = time();
        $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE expires_at <= ' . $now);
        $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE userid=? AND clid=?', [$member->id, $this->app->clid]);
        $row = [
            'sid' => Text::random(32),
            'userid' => $member->id,
            'clid' => $this->app->clid,
            'logtime' => $logtime,
            'is_admin' => (int) $isAdmin,
            'expires_at' => $now + self::KEEP_SECONDS,
            'login_method' => $method,
            'ip' => NV_CLIENT_IP,
            'user_agent' => mb_substr(NV_USER_AGENT, 0, 255),
            'created_at' => $now,
            'last_active_at' => $now
        ];
        $this->app->sql->insert($this->table, $row);

        return $this->grant($member, $row);
    }

    /**
     * Đổi phiên NukeViet của cookie lấy mã truy cập mới
     *
     * @param int $logtime 0 khi đang đăng nhập quản trị
     */
    public function refresh(int $userid, int $logtime, bool $siteAdmin): Reply
    {
        $member = $this->app->members->find($userid);
        if ($member === null or $member->status !== 1) {
            return Reply::unauthorized('Unauthorized');
        }
        $find = fn () => $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE userid=? AND clid=? AND logtime=? AND expires_at > ' . time(), [$userid, $this->app->clid, $logtime]);
        $row = $find();
        if ($row === null) {
            // Vài thẻ trình duyệt cùng mở lần đầu thì dùng chung một phiên
            $lock = 'aigw_open_' . md5($this->table . '|' . $userid . '|' . $this->app->clid);
            $this->app->sql->val('SELECT GET_LOCK(?, 5)', [$lock]);
            try {
                $row = $find();
                if ($row === null) {
                    return $this->open($member, $logtime, $siteAdmin, 'password');
                }
            } finally {
                $this->app->sql->val('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
        // Phiên quản trị mở từ trang đăng nhập của console bỏ không quá lâu thì về quyền thành viên, đúng thời gian NukeViet đặt cho quản trị
        if ($logtime and $row['is_admin'] and (int) $row['last_active_at'] < time() - $this->app->adminIdleSeconds()) {
            $row['is_admin'] = 0;
        }

        return $this->grant($member, $row);
    }

    private function grant(Member $member, array $row): Reply
    {
        $now = time();
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET last_active_at=?, is_admin=? WHERE sid=?', [$now, (int) $row['is_admin'], $row['sid']]);
        $member->role = $row['is_admin'] ? $this->app->members->adminRole($member->id) : Member::ROLE_USER;

        return Reply::data([
            'access_token' => $this->sign($row['sid'], $now + self::ACCESS_SECONDS),
            'access_expires_at' => $now + self::ACCESS_SECONDS,
            'token_type' => 'Bearer',
            'session' => self::shown($row, true, $now),
            'user' => $member->profile()
        ]);
    }

    private static function shown(array $row, bool $current, int $active): array
    {
        return [
            'sid' => $row['sid'],
            'current' => $current,
            'login_method' => $row['login_method'],
            'ip' => $row['ip'],
            'user_agent' => $row['user_agent'],
            'created_at' => (int) $row['created_at'],
            'last_active_at' => $active,
            'expires_at' => (int) $row['expires_at']
        ];
    }

    /**
     * Mọi lần đăng nhập còn hiệu lực của tài khoản, kể cả đăng nhập ngoài console
     */
    public function list(Member $me): array
    {
        $mine = $this->sid();
        $own = [];
        foreach ($this->app->sql->all('SELECT * FROM ' . $this->table . ' WHERE userid=? AND expires_at > ' . time(), [$me->id]) as $row) {
            $own[$row['clid'] . ':' . $row['logtime']] = $row;
        }
        $out = [];
        foreach ($this->app->sql->all('SELECT id, clid, logtime, mode, agent, ip FROM ' . $this->app->users . '_login WHERE userid=?', [$me->id]) as $login) {
            $key = $login['clid'] . ':' . $login['logtime'];
            $row = $own[$key] ?? [
                'sid' => 'nv' . $login['id'],
                'login_method' => self::methodOf((int) $login['mode']),
                'ip' => $login['ip'],
                'user_agent' => $login['agent'],
                'created_at' => $login['logtime'],
                'last_active_at' => $login['logtime'],
                'expires_at' => (int) $login['logtime'] + NV_LIVE_COOKIE_TIME
            ];
            unset($own[$key]);
            $out[] = self::shown($row, $row['sid'] === $mine, (int) $row['last_active_at']);
        }
        foreach ($own as $row) {
            if (!(int) $row['logtime']) {
                $out[] = self::shown($row, $row['sid'] === $mine, (int) $row['last_active_at']);
            }
        }
        usort($out, fn ($a, $b) => [$b['current'], $b['last_active_at']] <=> [$a['current'], $a['last_active_at']]);

        return $out;
    }

    private static function methodOf(int $mode): string
    {
        return [2 => 'oauth', 3 => 'oauth', 4 => 'oauth', 6 => 'passkey'][$mode] ?? 'password';
    }

    /**
     * Kết thúc một phiên của $me, cả ở NukeViet
     */
    public function end(Member $me, string $sid): bool
    {
        if (preg_match('/^nv(\d+)$/', $sid, $m)) {
            return $this->app->sql->exec('DELETE FROM ' . $this->app->users . '_login WHERE id=? AND userid=?', [(int) $m[1], $me->id]) > 0;
        }
        $row = $this->app->sql->row('SELECT clid, logtime FROM ' . $this->table . ' WHERE sid=? AND userid=?', [$sid, $me->id]);
        if ($row === null) {
            return false;
        }
        $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE sid=?', [$sid]);
        if ((int) $row['logtime']) {
            $this->app->sql->exec('DELETE FROM ' . $this->app->users . '_login WHERE userid=? AND clid=? AND logtime=?', [$me->id, $row['clid'], (int) $row['logtime']]);
        }

        return true;
    }

    /**
     * Kết thúc mọi phiên của tài khoản, trừ phiên $sid
     */
    public function endOthers(int $userid, string $sid = ''): int
    {
        $keep = $sid === '' ? null : $this->app->sql->row('SELECT clid, logtime FROM ' . $this->table . ' WHERE sid=? AND userid=?', [$sid, $userid]);
        $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE userid=? AND sid!=?', [$userid, $sid]);

        return $this->app->sql->exec('DELETE FROM ' . $this->app->users . '_login WHERE userid=? AND NOT (clid=? AND logtime=?)', [$userid, (string) ($keep['clid'] ?? ''), (int) ($keep['logtime'] ?? 0)]);
    }

    /**
     * Đăng xuất phiên của cookie
     */
    public function endHere(int $userid): void
    {
        $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE userid=? AND clid=?', [$userid, $this->app->clid]);
        $this->app->sql->exec('DELETE FROM ' . $this->app->users . '_login WHERE userid=? AND clid=?', [$userid, $this->app->clid]);
    }

    /**
     * Kết thúc phiên của mã truy cập, dùng khi yêu cầu không kèm cookie
     */
    public function endToken(): void
    {
        $row = $this->rowOf($this->app->req->bearer());
        if ($row !== null and ($member = $this->app->members->find((int) $row['userid'])) !== null) {
            $this->end($member, $row['sid']);
        }
    }
}
