<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Tasks;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Console\Member;
use NukeViet\Module\aigateway\Console\Page;
use NukeViet\Module\aigateway\Console\Reply;
use NukeViet\Module\aigateway\Console\Req;
use NukeViet\Module\aigateway\Relay\Books;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Field;
use NukeViet\Module\aigateway\Relay\Hold;
use NukeViet\Module\aigateway\Relay\Price;

/**
 * Bảng tác vụ và tiền của tác vụ
 */
final class Shelf
{
    /** Hỏi hỏng liên tiếp chừng này lần thì coi như tác vụ hỏng */
    private const MOST_FAILURES = 20;
    public const OPEN = "status NOT IN ('SUCCESS', 'FAILURE')";

    public string $table;

    public function __construct(private Core $core)
    {
        $this->table = $core->table . '_tasks';
    }

    public function first(string $where, array $args): ?Task
    {
        $row = $this->core->sql->row('SELECT * FROM ' . $this->table . ' WHERE ' . $where . ' LIMIT 1', $args);

        return $row === null ? null : new Task($row);
    }

    public function owned(string $id, int $userid): ?Task
    {
        return $this->first('task_id=? AND userid=?', [$id, $userid]);
    }

    public function named(string $id): ?Task
    {
        return $this->first('task_id=?', [$id]);
    }

    /**
     * Tác vụ chưa xong, cũ trước
     *
     * @return Task[]
     */
    public function open(int $most): array
    {
        return array_map(fn ($r) => new Task($r), $this->core->sql->all('SELECT * FROM ' . $this->table . ' WHERE ' . self::OPEN . ' ORDER BY id LIMIT ' . $most));
    }

    /**
     * GET /api/task của quản trị và GET /api/task/self của mỗi người
     */
    public function list(Req $req, Member $me, bool $all): Reply
    {
        $where = $all ? [] : ['t.userid=?'];
        $args = $all ? [] : [$me->id];
        foreach (['platform', 'task_id', 'status', 'action'] as $name) {
            if ($req->query($name) !== '') {
                $where[] = 't.' . $name . '=?';
                $args[] = $req->query($name);
            }
        }
        foreach (['channel_id' => '=', 'start_timestamp' => '>=', 'end_timestamp' => '<='] as $name => $sign) {
            $n = $req->queryInt($name);
            if ($n !== 0 and ($all or $name !== 'channel_id')) {
                $where[] = 't.' . ($name === 'channel_id' ? $name : 'submit_time') . $sign . '?';
                $args[] = $n;
            }
        }
        $from = ' FROM ' . $this->table . ' t';
        $where = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $page = new Page($req);
        $role = $me->isRoot() ? 100 : ($me->isAdmin() ? 10 : 1);
        $rows = $this->core->sql->all('SELECT t.*, u.username' . $from . ' LEFT JOIN ' . $this->core->users . ' u ON u.userid=t.userid' . $where . ' ORDER BY t.id DESC' . $page->limit(), $args);

        return $page->reply((int) $this->core->sql->val('SELECT COUNT(*)' . $from . $where, $args), array_map(fn ($r) => (new Task($r))->json($role, false), $rows));
    }

    /**
     * USD cho một tác vụ của model: giá mỗi lượt, giá mỗi giây với model video khai theo giây, hoặc nửa tỷ lệ của nó như bản gốc
     */
    public function price(string $model): ?float
    {
        $p = $this->core->prices->find($model);
        if ($p === null) {
            return null;
        }

        return $p->kind !== '' && $p->unit > 0 ? $p->unit : ($p->perCall >= 0 ? $p->perCall : $p->model / 2);
    }

    /**
     * Hệ số giá của nhóm: riêng cho nhóm người dùng nếu có
     *
     * @return array{0: float, 1: float|null}
     */
    public function factor(string $own, string $group): array
    {
        $special = $this->core->groups->special($own, $group);

        return [$special ?? $this->core->groups->factor($group), $special];
    }

    public static function quota(float $usd): int
    {
        return (int) min($usd * Price::QUOTA_PER_UNIT + 0.5, 2000000000);
    }

    /**
     * Trả lại phần giữ của một đơn không thành tác vụ
     */
    public function dropHold(Hold $hold, int $userid, int $tokenId, string $rid): void
    {
        if ($hold->taken > 0) {
            $this->core->sql->atomic(fn () => $this->core->funds->settle($hold, $userid, $tokenId, 0, $rid, 0));
        }
    }

    /**
     * Một dòng nhật ký về thứ không phải chat
     */
    public function log(array $row): void
    {
        $row += [
            'username' => (string) $this->core->sql->val('SELECT username FROM ' . $this->core->users . ' WHERE userid=?', [$row['userid']]),
            'token_name' => (string) $this->core->sql->val('SELECT name FROM ' . $this->core->table . '_tokens WHERE id=?', [$row['token_id']])
        ];
        $this->core->books->write($row);
    }

    /**
     * Cộng một tác vụ đã trả tiền vào số liệu của kênh, số âm khi trả lại tiền
     */
    public function countChannel(int $channel, int $quota): void
    {
        $quota === 0 || $this->core->sql->exec('UPDATE ' . $this->core->table . '_channels SET used_quota=GREATEST(used_quota+(?), 0) WHERE id=?', [$quota, $channel]);
    }

    /**
     * Lưu một tác vụ mà nhà cung cấp đã nhận và tính tiền, tất cả trong một giao dịch
     */
    public function keep(Task $t, Hold $hold, string $content, ?float $special): void
    {
        $sql = $this->core->sql;
        $moved = 0;
        $sql->atomic(function () use ($t, $hold, $content, $special, $sql, &$moved) {
            $moved = $this->core->funds->settle($hold, $t->userid, $t->token_id, $t->quota, $t->request_id, 1);
            $row = $t->row;
            unset($row['id'], $row['username']);
            $sql->insert($this->table, $row);
            if ($this->core->options->on('LogConsumeEnabled')) {
                $this->log([
                    'userid' => $t->userid, 'token_id' => $t->token_id, 'channel_id' => $t->channel_id, 'model_name' => $t->origin_model, 'quota' => $t->quota, 'grp' => $t->grp,
                    'request_id' => $t->request_id, 'ip' => $this->core->ip, 'content' => $content, 'other' => $t->bill($special) + $hold->about($moved) + ['group' => $t->grp]
                ]);
            }
            $this->countChannel($t->channel_id, $t->quota);
            $sql->exec('UPDATE ' . $this->core->table . '_relay_hits SET ok=1 WHERE userid=? AND ok=0 ORDER BY id DESC LIMIT 1', [$t->userid]);
        });
        $this->core->billing->settleIfDue($t->userid);
        $this->core->notices->low($t->userid, $hold, $moved, $t->quota);
    }

    /**
     * Sửa một tác vụ còn chạy
     *
     * @return bool false khi nơi khác vừa kết thúc nó
     */
    public function change(Task $t, array $values): bool
    {
        $set = implode(', ', array_map(fn ($k) => $k . '=?', array_keys($values)));

        return $this->core->sql->exec('UPDATE ' . $this->table . ' SET ' . $set . ', updated_at=? WHERE id=? AND ' . self::OPEN, [...array_values($values), time(), $t->id]) === 1;
    }

    /**
     * Kết thúc một tác vụ hỏng và trả lại tiền, chỉ một lần
     */
    public function fail(Task $t, string $reason, ?string $data = null): void
    {
        $ended = $this->core->sql->atomic(function () use ($t, $reason, $data) {
            if (!$this->change($t, ['status' => 'FAILURE', 'progress' => '100%', 'fail_reason' => $reason, 'quota' => 0, 'finish_time' => $t->finish_time ?: time()] + ($data === null ? [] : ['data' => $data]))) {
                return false;
            }
            if ($t->quota > 0) {
                $this->core->funds->amend($t->userid, $t->token_id, $t->sub_id, -$t->quota);
                $this->countChannel($t->channel_id, -$t->quota);
                $this->log(['type' => Books::REFUND, 'userid' => $t->userid, 'token_id' => $t->token_id, 'channel_id' => $t->channel_id, 'model_name' => $t->origin_model, 'quota' => $t->quota, 'grp' => $t->grp, 'other' => $t->bill(null) + ['reason' => $reason]]);
            }

            return true;
        });
        $ended && $this->core->billing->returnDue($t->userid);
    }

    /**
     * Kết thúc một tác vụ thành công, kèm giá đúng khi giờ mới biết
     */
    public function finish(Task $t, array $values, int $quota, string $why): void
    {
        $this->core->sql->atomic(function () use ($t, $values, $quota, $why) {
            if (!$this->change($t, ['status' => 'SUCCESS', 'progress' => '100%', 'quota' => $quota, 'finish_time' => $t->finish_time ?: time()] + $values) or $quota === $t->quota) {
                return;
            }
            $more = $quota - $t->quota;
            $this->core->funds->amend($t->userid, $t->token_id, $t->sub_id, $more);
            $this->countChannel($t->channel_id, $more);
            $this->log([
                'type' => $more > 0 ? Books::CONSUME : Books::REFUND, 'userid' => $t->userid, 'token_id' => $t->token_id, 'channel_id' => $t->channel_id, 'model_name' => $t->origin_model,
                'quota' => abs($more), 'grp' => $t->grp, 'content' => $why, 'other' => $t->bill(null) + ['pre_consumed_quota' => $t->quota, 'actual_quota' => $quota]
            ]);
        });
        $quota < $t->quota ? $this->core->billing->returnDue($t->userid) : $this->core->billing->settleIfDue($t->userid);
    }

    /**
     * Một lần hỏi không ra câu trả lời dùng được
     */
    public function countFailure(Task $t): void
    {
        if ($t->failures + 1 >= self::MOST_FAILURES) {
            $this->fail($t, 'Failed to query the upstream task status');
        } else {
            $this->core->sql->exec('UPDATE ' . $this->table . ' SET failures=failures+1 WHERE id=?', [$t->id]);
        }
    }

    // Địa chỉ của kết quả

    public function home(): string
    {
        $own = trim($this->core->options->get('TaskPublicAddress')) ?: trim($this->core->options->get('ServerAddress')) ?: trim((string) ($this->core->config['gateway_url'] ?? ''));

        return rtrim($own === '' ? NV_MY_DOMAIN . NV_BASE_SITEURL : $own, '/');
    }

    /**
     * Chữ ký của địa chỉ kết quả, để trình duyệt mở được mà không cần khóa
     */
    public function seal(string $id, string $key): string
    {
        $secret = $this->core->options->get('kept.result_key');
        if ($secret === '') {
            $secret = bin2hex(random_bytes(24));
            $this->core->options->save(['kept.result_key' => $secret]);
        }

        return rtrim(strtr(base64_encode(hash_hmac('sha256', "v1\0" . $id . "\0" . $key, $secret, true)), '+/', '-_'), '=');
    }

    public function resultUrl(string $id, string $key): string
    {
        return $this->home() . '/v1/tasks/' . rawurlencode($id) . '/artifacts/' . rawurlencode($key) . '/content?access=' . $this->seal($id, $key);
    }

    public function videoUrl(string $id): string
    {
        return $this->home() . '/v1/videos/' . $id . '/content';
    }

    public static function encode(mixed $v): string
    {
        return $v === null ? '' : Field::encode($v);
    }
}
