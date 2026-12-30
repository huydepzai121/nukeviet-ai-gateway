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
 * Cho và bỏ quyền quản trị module này. Quyền nằm ở phần quản trị của NukeViet nên có hiệu lực ở cả hai nơi
 */
final class Staff
{
    private string $prefix;

    public function __construct(private App $app, private string $module)
    {
        global $db_config;

        $this->prefix = $db_config['prefix'];
    }

    /**
     * Ngôn ngữ của site => danh sách quản trị của module này
     *
     * @return array<string, int[]>
     */
    private function lists(): array
    {
        global $global_config;

        $out = [];
        foreach ($global_config['setup_langs'] as $lang) {
            $admins = $this->app->sql->val('SELECT admins FROM ' . $this->prefix . '_' . $lang . '_modules WHERE title=?', [$this->module]);
            if ($admins !== null) {
                $out[$lang] = array_values(array_filter(array_map('intval', explode(',', (string) $admins))));
            }
        }

        return $out;
    }

    private function save(string $lang, string $module, array $admins): void
    {
        $this->app->sql->exec('UPDATE ' . $this->prefix . '_' . $lang . '_modules SET admins=? WHERE title=?', [implode(',', $admins), $module]);
    }

    private function refresh(): void
    {
        global $nv_Cache, $global_config;

        foreach ($global_config['setup_langs'] as $lang) {
            $nv_Cache->delMod('modules', $lang);
        }
        $nv_Cache->delMod('users');
    }

    /**
     * @return string Vì sao không thêm được, trống là đã thêm
     */
    public function add(Member $member, Member $by): string
    {
        global $global_config, $nv_Lang;

        $level = $this->app->members->siteLevel($member->id);
        if ($level === 0) {
            if (!$member->row['active']) {
                return 'User has been banned';
            }
            $most = (int) $global_config['max_user_admin'];
            if ($most > 0 and (int) $this->app->sql->val('SELECT COUNT(*) FROM ' . NV_AUTHORS_GLOBALTABLE . ' WHERE lev>1') >= $most) {
                return Guard::plain($nv_Lang->getGlobal('limit_admin_number', $most));
            }
        } elseif ($this->app->sql->val('SELECT is_suspend FROM ' . NV_AUTHORS_GLOBALTABLE . ' WHERE admin_id=?', [$member->id])) {
            return 'no permission';
        }
        $this->app->sql->atomic(function () use ($member, $level) {
            foreach ($this->lists() as $lang => $admins) {
                $this->save($lang, $this->module, array_unique([...$admins, $member->id]));
            }
            if ($level === 0) {
                $this->app->sql->exec('INSERT INTO ' . NV_AUTHORS_GLOBALTABLE . " (admin_id, editor, lev, lev_expired, after_exp_action, files_level, position, admin_theme, is_suspend, susp_reason, check_num, last_login, last_ip, last_agent) VALUES (?, '', 3, 0, '', '|0|0|0', 'AI Gateway', '', 0, '', '', 0, '', '')", [$member->id]);
                nv_groups_add_user(3, $member->id);
                $this->app->sql->exec('UPDATE ' . $this->app->users . ' SET group_id=3 WHERE userid=?', [$member->id]);
            }
        });
        $this->refresh();
        nv_insert_logs(NV_LANG_DATA, 'authors', 'AI Gateway: add module admin', 'userid: ' . $member->id . ' - username: ' . $member->username, $by->id);

        return '';
    }

    /**
     * Bỏ quyền ở module này. Người không còn quản trị module nào khác thì thôi làm quản trị site
     */
    public function remove(Member $member, Member $by): void
    {
        global $global_config;

        $this->app->sql->atomic(function () use ($member, $global_config) {
            foreach ($this->lists() as $lang => $admins) {
                $this->save($lang, $this->module, array_diff($admins, [$member->id]));
            }
            foreach ($global_config['setup_langs'] as $lang) {
                if ($this->app->sql->val('SELECT title FROM ' . $this->prefix . '_' . $lang . '_modules WHERE FIND_IN_SET(?, admins) LIMIT 1', [$member->id]) !== null) {
                    return;
                }
            }
            $this->app->sql->exec('DELETE FROM ' . NV_AUTHORS_GLOBALTABLE . ' WHERE admin_id=? AND lev=3', [$member->id]);
            $this->app->sql->exec('DELETE FROM ' . NV_AUTHORS_GLOBALTABLE . '_vars WHERE admin_id=?', [$member->id]);
            $this->app->sql->exec('DELETE c FROM ' . $this->prefix . '_api_role_credential c INNER JOIN ' . $this->prefix . "_api_role r ON r.role_id=c.role_id WHERE c.userid=? AND r.role_object='admin'", [$member->id]);
            nv_groups_del_user(3, $member->id);
            $this->app->sql->exec('UPDATE ' . $this->app->users . ' SET group_id=4 WHERE userid=? AND group_id=3', [$member->id]);
        });
        $this->refresh();
        nv_insert_logs(NV_LANG_DATA, 'authors', 'AI Gateway: remove module admin', 'userid: ' . $member->id . ' - username: ' . $member->username, $by->id);
    }
}
