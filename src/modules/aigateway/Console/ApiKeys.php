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


use NukeViet\Module\aigateway\Relay\Token;

/**
 * Khóa API của người đang đăng nhập
 */
final class ApiKeys
{
    private const MAX_QUOTA = 500000000000000;

    private string $table;

    public function __construct(private App $app, private Member $me)
    {
        $this->table = $app->table . '_tokens';
    }

    public function list(): Reply
    {
        $req = $this->app->req;
        $page = new Page($req);
        $where = ['userid=?'];
        $args = [$this->me->id];
        if ($req->query('keyword') !== '') {
            $where[] = "name LIKE ? ESCAPE '!'";
            $args[] = Sql::like($req->query('keyword'));
        }
        $key = $req->query('token');
        if ($key !== '') {
            $where[] = 'key_hash=?';
            $args[] = hash('sha256', 'sk-' . (str_starts_with($key, 'sk-') ? substr($key, 3) : $key));
        }
        if ($req->queryInt('status') > 0) {
            $where[] = 'status=?';
            $args[] = $req->queryInt('status');
        }
        $from = ' FROM ' . $this->table . ' WHERE ' . implode(' AND ', $where);
        $rows = $this->app->sql->all('SELECT *' . $from . ' ORDER BY id DESC' . $page->limit(), $args);

        return $page->reply((int) $this->app->sql->val('SELECT COUNT(*)' . $from, $args), array_map(fn ($r) => Token::fromRow($r)->json(), $rows));
    }

    public function show(int $id): Reply
    {
        $t = $this->app->core->tokens->owned($id, $this->me->id);

        return $t === null ? Reply::refuse('Token not found') : Reply::data($t->json());
    }

    /**
     * Các nhóm mà auto thử cho người này, và một khóa được liệt kê bao nhiêu nhóm
     */
    public function autoGroups(): Reply
    {
        return Reply::data(['groups' => $this->app->core->groups->auto($this->me->group), 'max_count' => $this->app->options->int('MaxTokenAutoGroups')]);
    }

    /**
     * Dừng khi phần khai báo sai
     */
    private function check(): void
    {
        $req = $this->app->req;
        $quota = $req->int('remain_quota');
        $why = match (true) {
            trim($req->str('name')) === '' => 'Please enter a name',
            strlen($req->str('name')) > 50 => 'Token name is too long',
            !$req->bool('unlimited_quota') && $quota < 0 => 'Quota value cannot be negative',
            !$req->bool('unlimited_quota') && $quota > self::MAX_QUOTA => 'Quota value exceeds valid range, maximum is $1000000000',
            default => ''
        };
        $why === '' || Stop::refuse($why);
    }

    /**
     * Danh sách nhóm auto gửi lên, đã kiểm tra
     *
     * @return string[]
     */
    private function sentGroups(): array
    {
        $list = $this->app->req->body()['auto_groups'] ?? [];
        if (!is_array($list) or array_filter($list, fn ($g) => !is_string($g))) {
            Stop::refuse('Invalid parameters');
        }
        $most = $this->app->options->int('MaxTokenAutoGroups');
        count($list) > $most && Stop::refuse('A token can select at most ' . $most . ' Auto groups');
        $open = $this->app->core->groups->usable($this->me->group);
        foreach ($list as $i => $g) {
            in_array($g, array_slice($list, 0, $i), true) && Stop::refuse('Auto group ' . $g . ' is duplicated');
            (!isset($open[$g]) or $g === 'auto') && Stop::refuse('Auto group ' . $g . ' is unavailable or unauthorized');
        }

        return $list;
    }

    private function checkGroup(string $group): void
    {
        $this->app->core->groups->may($this->me->group, $group) || Stop::refuse("You can't use the group " . $group);
    }

    /**
     * Các cột chung của tạo và sửa
     */
    private function columns(): array
    {
        $req = $this->app->req;

        return [
            'name' => $req->str('name'), 'expired_time' => $req->int('expired_time', -1), 'remain_quota' => $req->int('remain_quota'), 'unlimited_quota' => $req->bool('unlimited_quota'),
            'model_limits_enabled' => $req->bool('model_limits_enabled'), 'model_limits' => $req->str('model_limits'), 'grp' => $req->str('group')
        ];
    }

    public function add(): Reply
    {
        $req = $this->app->req;
        $this->check();
        $most = $this->app->options->int('token_setting.max_user_tokens');
        if ((int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->table . ' WHERE userid=?', [$this->me->id]) >= $most) {
            return Reply::refuse('Maximum number of tokens reached (' . $most . ')');
        }
        $group = $req->str('group');
        $this->checkGroup($group);
        $own = $group === 'auto' ? $this->sentGroups() : [];
        $key = Text::random(48);
        $this->app->sql->insert($this->table, $this->columns() + [
            'userid' => $this->me->id, 'key_hash' => hash('sha256', 'sk-' . $key), 'key_enc' => $this->app->core->crypt->encrypt($key), 'key_hint' => Token::mask($key),
            'created_time' => time(), 'accessed_time' => time(), 'allow_ips' => $req->str('allow_ips'), 'auto_groups' => implode(',', $own), 'cross_group_retry' => $group === 'auto' && $req->bool('cross_group_retry')
        ]);

        return Reply::ok();
    }

    public function update(): Reply
    {
        $req = $this->app->req;
        $onlyStatus = $req->query('status_only') !== '';
        $old = $this->app->core->tokens->owned($req->int('id'), $this->me->id);
        if ($old === null) {
            return Reply::refuse('Token not found');
        }
        $status = $req->int('status', Token::ENABLED);
        in_array($status, [Token::ENABLED, Token::DISABLED, Token::EXPIRED, Token::EXHAUSTED], true) || Stop::refuse('Invalid parameters');
        $expires = $onlyStatus ? $old->expiredTime : $req->int('expired_time', -1);
        if ($status === Token::ENABLED) {
            if ($expires !== -1 and $expires <= time()) {
                return Reply::refuse('Token has expired and cannot be enabled. Please modify the expiration time or set it to never expire');
            }
            if (!($onlyStatus ? $old->unlimited : $req->bool('unlimited_quota')) and ($onlyStatus ? $old->remain : $req->int('remain_quota')) <= 0) {
                return Reply::refuse('Token quota is exhausted and cannot be enabled. Please modify the remaining quota or set it to unlimited');
            }
        }
        $set = ['status' => $status];
        if (!$onlyStatus) {
            $this->check();
            $group = $req->str('group');
            $group === $old->group || $this->checkGroup($group);
            $own = $group !== 'auto' ? [] : ($req->has('auto_groups') ? $this->sentGroups() : $old->ownGroups());
            $set += $this->columns() + ['allow_ips' => $req->str('allow_ips', $old->allowIps), 'auto_groups' => implode(',', $own), 'cross_group_retry' => $group === 'auto' && $req->bool('cross_group_retry')];
        }
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET `' . implode('`=?, `', array_keys($set)) . '`=? WHERE id=?', [...array_values($set), $old->id]);

        return $this->show($old->id);
    }

    public function delete(int $id): Reply
    {
        return $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE id=? AND userid=?', [$id, $this->me->id]) ? Reply::ok() : Reply::refuse('Token not found');
    }

    /**
     * Nơi duy nhất trả lại khóa đầy đủ, chỉ cho chủ của nó
     */
    public function reveal(int $id): Reply
    {
        $t = $this->app->core->tokens->owned($id, $this->me->id);
        if ($t === null) {
            return Reply::refuse('Token not found');
        }
        if ($t->sealed === '') {
            return Reply::refuse('This key was made before the gateway kept readable keys. It still works, but it cannot be shown again');
        }

        return Reply::data(['key' => (string) $this->app->core->crypt->decrypt($t->sealed)]);
    }
}
