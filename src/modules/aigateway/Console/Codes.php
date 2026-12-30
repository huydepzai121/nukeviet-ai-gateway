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

use NukeViet\Module\aigateway\Relay\Books;

/**
 * Mã đổi thưởng: quản trị tạo, người dùng đổi thành số dư
 */
final class Codes
{
    private const UNUSED = 1;
    private const DISABLED = 2;
    private const USED = 3;

    private string $table;

    public function __construct(private App $app)
    {
        $this->table = $app->table . '_redemptions';
    }

    private static function json(array $c): array
    {
        return [
            'id' => (int) $c['id'], 'user_id' => (int) $c['userid'], 'key' => $c['code'], 'status' => (int) $c['status'], 'name' => $c['name'], 'quota' => (int) $c['quota'],
            'created_time' => (int) $c['created_time'], 'redeemed_time' => (int) $c['redeemed_time'], 'count' => 0, 'used_user_id' => (int) $c['used_userid'],
            'DeletedAt' => null, 'expired_time' => (int) $c['expired_time']
        ];
    }

    private function find(int $id): ?array
    {
        return $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE id=?', [$id]);
    }

    public function list(): Reply
    {
        $page = new Page($this->app->req);
        $word = $this->app->req->query('keyword');
        $where = $args = [];
        if ($word !== '') {
            $where[] = "(id=? OR name LIKE ? ESCAPE '!')";
            $args = [preg_match('/^\d{1,9}$/', $word) ? (int) $word : -1, Sql::like($word)];
        }
        $now = time();
        $state = match ($this->app->req->query('status')) {
            'expired' => 'status=1 AND expired_time<>0 AND expired_time<' . $now,
            '1' => 'status=1 AND (expired_time=0 OR expired_time>=' . $now . ')',
            '2' => 'status=2',
            '3' => 'status=3',
            default => ''
        };
        if ($state !== '') {
            $where[] = $state;
        }
        $from = ' FROM ' . $this->table . ($where ? ' WHERE ' . implode(' AND ', $where) : '');

        return $page->reply((int) $this->app->sql->val('SELECT COUNT(*)' . $from, $args), array_map([self::class, 'json'], $this->app->sql->all('SELECT *' . $from . ' ORDER BY id DESC' . $page->limit(), $args)));
    }

    public function show(int $id): Reply
    {
        $c = $this->find($id);

        return $c === null ? Reply::refuse('Redemption code not found') : Reply::data(self::json($c));
    }

    /**
     * Tên, giá trị và hạn dùng trong thân yêu cầu, sai thì từ chối
     */
    private function form(): array
    {
        $req = $this->app->req;
        [$name, $quota, $until] = [$req->str('name'), $req->int('quota'), $req->int('expired_time')];
        $n = mb_strlen($name);
        $why = match (true) {
            $n === 0 || $n > 20 => 'Redemption code name length must be between 1-20',
            $quota <= 0 => 'Redemption quota must be positive',
            $quota > Funds::MOST => 'Quota value exceeds valid range',
            $until !== 0 && $until < time() => 'Expiration time cannot be earlier than current time',
            default => ''
        };
        $why === '' || Stop::refuse($why);

        return ['name' => $name, 'quota' => $quota, 'expired_time' => $until];
    }

    public function add(Member $me): Reply
    {
        (new Funds($this->app))->needAgreed();
        $form = $this->form();
        $count = $this->app->req->int('count');
        if ($count <= 0) {
            return Reply::refuse('Redemption code count must be greater than 0');
        }
        if ($count > 100) {
            return Reply::refuse('Maximum 100 redemption codes can be generated at once');
        }
        $keys = array_map(fn () => bin2hex(random_bytes(16)), range(1, $count));
        $this->app->sql->atomic(function () use ($keys, $form, $me) {
            foreach ($keys as $key) {
                $this->app->sql->insert($this->table, $form + ['userid' => $me->id, 'code' => $key, 'created_time' => time()]);
            }
        });

        return Reply::data($keys);
    }

    public function update(): Reply
    {
        $id = $this->app->req->int('id');
        $old = $this->find($id);
        if ($old === null) {
            return Reply::refuse('Redemption code not found');
        }
        // Mã đã dùng thì giữ nguyên, cho sống lại là cộng tiền hai lần
        if ((int) $old['status'] === self::USED) {
            return Reply::refuse('Redemption code already used');
        }
        if ($this->app->req->query('status_only') !== '') {
            $status = $this->app->req->int('status');
            if (!in_array($status, [self::UNUSED, self::DISABLED], true)) {
                return Reply::refuse('Invalid parameters');
            }
            $this->app->sql->exec('UPDATE ' . $this->table . ' SET status=? WHERE id=? AND status<>3', [$status, $id]);
        } else {
            $form = $this->form();
            $this->app->sql->exec('UPDATE ' . $this->table . ' SET name=?, quota=?, expired_time=? WHERE id=? AND status<>3', [...array_values($form), $id]);
        }

        return $this->show($id);
    }

    public function delete(int $id): Reply
    {
        $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE id=?', [$id]);

        return Reply::ok();
    }

    /**
     * Xóa mã đã dùng, đã tắt và đã hết hạn
     */
    public function deleteDead(): Reply
    {
        return Reply::data($this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE status IN (2, 3) OR (status=1 AND expired_time<>0 AND expired_time<?)', [time()]));
    }

    public function deleteMany(): Reply
    {
        $ids = $this->app->req->body()['ids'] ?? [];
        if (!is_array($ids) or !$ids or count($ids) > 1000 or array_filter($ids, fn ($id) => !is_int($id))) {
            return Reply::refuse('Invalid parameters');
        }

        return Reply::data($this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', array_values($ids)));
    }

    /**
     * POST /api/user/topup: đổi mã thành số dư. Mọi lý do hỏng đều trả lời như nhau để không ai dò được mã
     */
    public function redeem(Member $me): Reply
    {
        (new Funds($this->app))->needAgreed();
        $key = trim($this->app->req->str('key'));
        $code = $this->app->sql->atomic(function () use ($key, $me) {
            // Chỉ yêu cầu đổi được mã từ chưa dùng sang đã dùng mới cộng tiền
            $now = time();
            if ($key === '' or $this->app->sql->exec('UPDATE ' . $this->table . ' SET status=3, redeemed_time=?, used_userid=? WHERE code=? AND status=1 AND (expired_time=0 OR expired_time>=?)', [$now, $me->id, $key, $now]) !== 1) {
                return null;
            }
            $c = $this->app->sql->row('SELECT id, quota FROM ' . $this->table . ' WHERE code=?', [$key]);
            if (!$this->app->billing->moveQuota($me->id, (int) $c['quota'], 'redeem', 'code:' . $c['id'] . ':' . $now, 'Mã đổi thưởng số ' . $c['id'])) {
                throw new \RuntimeException('Can not write to the wallet');
            }

            return $c;
        });
        if ($code === null) {
            return Reply::refuse('Redemption failed, please try again later');
        }
        (new Orders($this->app))->note($me->id, Books::TOPUP, 'Topped up ' . $this->app->core->shownQuota((int) $code['quota']) . ' with a redemption code, code ID ' . $code['id']);

        return Reply::data((int) $code['quota']);
    }
}
