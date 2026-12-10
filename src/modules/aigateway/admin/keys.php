<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Keys;

// Mọi POST tới trang này là thao tác AJAX: thiếu "action" vẫn trả JSON lỗi thay vì trang HTML
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' || $nv_Request->isset_request('action', 'post')) {
    nv_aigw_admin_check();
    $action = $nv_Request->get_title('action', 'post', '');
    $id = $nv_Request->get_absint('id', 'post', 0);

    if ($action === 'create') {
        // Admin tạo key cho một thành viên
        $user = nv_aigw_find_user($nv_Request->get_title('user', 'post', ''));
        if (empty($user)) {
            nv_jsonOutput(['status' => 'error', 'input' => 'user', 'mess' => $nv_Lang->getModule('user_not_found')]);
        }
        $title = nv_substr($nv_Request->get_title('title', 'post', ''), 0, 100) ?: 'Admin key';
        $created = Keys::create($db, $aigw_table, (int) $user['userid'], $title, $aigw_config);
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Create API key for user', $user['username'], $admin_info['userid']);
        nv_jsonOutput(['status' => 'success', 'key' => $created['key']]);
    }

    $row = $db->query('SELECT * FROM ' . $aigw_table . '_keys WHERE id=' . $id)->fetch();
    if (empty($row)) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('key_not_found')]);
    }
    if ($action === 'lock') {
        // 2 là khóa bởi admin, thành viên không tự mở được
        $db->exec('UPDATE ' . $aigw_table . '_keys SET status=' . ((int) $row['status'] === 2 ? 1 : 2) . ' WHERE id=' . $id);
        nv_jsonOutput(['status' => 'success', 'refresh' => 1]);
    }
    if ($action === 'delete') {
        $db->exec('DELETE FROM ' . $aigw_table . '_keys WHERE id=' . $id);
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Delete API key', $row['title'], $admin_info['userid']);
        nv_jsonOutput(['status' => 'success', 'refresh' => 1]);
    }
    if ($action === 'save') {
        $expire = $nv_Request->get_title('expire', 'post', '');
        $data = [
            'title' => nv_substr($nv_Request->get_title('title', 'post', ''), 0, 100) ?: $row['title'],
            'rpm_limit' => $nv_Request->get_absint('rpm_limit', 'post', 0),
            'concurrency_limit' => min(1000, $nv_Request->get_absint('concurrency_limit', 'post', 0)),
            'daily_limit' => number_format(max(0, $nv_Request->get_float('daily_limit', 'post', 0)), 4, '.', ''),
            'monthly_limit' => number_format(max(0, $nv_Request->get_float('monthly_limit', 'post', 0)), 4, '.', ''),
            'total_limit' => number_format(max(0, $nv_Request->get_float('total_limit', 'post', 0)), 4, '.', ''),
            'allowed_models' => nv_substr(trim($nv_Request->get_textarea('allowed_models', '', '', false)), 0, 2000),
            'expire_time' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $expire) ? (int) strtotime($expire . ' 23:59:59') : 0
        ];
        $sth = $db->prepare('UPDATE ' . $aigw_table . '_keys SET ' . implode(', ', array_map(fn ($f) => $f . '=:' . $f, array_keys($data))) . ' WHERE id=' . $id);
        foreach ($data as $f => $v) {
            $sth->bindValue(':' . $f, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $sth->execute();
        nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getGlobal('save_success'), 'refresh' => 1]);
    }
    nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
}

$page_title = $nv_Lang->getModule('menu_keys');
$per_page = 30;
$page = max(1, $nv_Request->get_int('page', 'get', 1));
$q = nv_substr($nv_Request->get_title('q', 'get', ''), 0, 100);
$status = $nv_Request->get_int('status', 'get', -1);
$base_url = nv_aigw_admin_url($op);
$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(u.username LIKE :q OR k.title LIKE :q OR k.key_hint LIKE :q)';
    $params[':q'] = '%' . $db->dblikeescape($q) . '%';
    $base_url .= '&amp;q=' . urlencode($q);
}
if ($status >= 0) {
    $where[] = 'k.status=' . $status;
    $base_url .= '&amp;status=' . $status;
}
$sqlWhere = empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);
$sth = $db->prepare('SELECT COUNT(*) FROM ' . $aigw_table . '_keys k LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' u ON u.userid=k.userid' . $sqlWhere);
$sth->execute($params);
$num_items = (int) $sth->fetchColumn();
$sth = $db->prepare('SELECT k.*, u.username FROM ' . $aigw_table . '_keys k LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' u ON u.userid=k.userid' . $sqlWhere . '
    ORDER BY k.id DESC LIMIT ' . $per_page . ' OFFSET ' . (($page - 1) * $per_page));
$sth->execute($params);
$rows = $sth->fetchAll();
foreach ($rows as &$r) {
    $r['status_class'] = nv_aigw_key_status_class((int) $r['status']);
    $r['day_cost_now'] = (int) $r['day_key'] === (int) date('Ymd') ? (float) $r['day_cost'] : 0;
    $r['month_cost_now'] = (int) $r['month_key'] === (int) date('Ym') ? (float) $r['month_cost'] : 0;
    $r['json'] = json_encode([
        'id' => (int) $r['id'],
        'title' => $r['title'],
        'rpm_limit' => (int) $r['rpm_limit'],
        'concurrency_limit' => (int) $r['concurrency_limit'],
        'daily_limit' => (float) $r['daily_limit'],
        'monthly_limit' => (float) $r['monthly_limit'],
        'total_limit' => (float) $r['total_limit'],
        'allowed_models' => $r['allowed_models'],
        'expire' => (int) $r['expire_time'] > 0 ? date('Y-m-d', (int) $r['expire_time']) : ''
    ]);
}
unset($r);

$tpl = nv_aigw_admin_tpl('keys.tpl');
$tpl->assign('ROWS', $rows);
$tpl->assign('Q', $q);
$tpl->assign('STATUS', $status);
$tpl->assign('NUM_ITEMS', $num_items);
$tpl->assign('GENERATE_PAGE', nv_generate_page($base_url, $num_items, $per_page, $page));
$contents = $tpl->fetch('keys.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
