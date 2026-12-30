<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

/**
 * Giới hạn thêm cho từng khóa: số yêu cầu mỗi phút, số yêu cầu cùng lúc, tiền mỗi ngày và mỗi tháng.
 * Phần còn lại của khóa do chủ khóa sửa trong giao diện console.
 */

// Mọi POST tới trang này là thao tác AJAX: thiếu "action" vẫn trả JSON lỗi thay vì trang HTML
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' || $nv_Request->isset_request('action', 'post')) {
    nv_aigw_admin_check();
    $id = $nv_Request->get_absint('id', 'post', 0);
    $row = $db->query('SELECT id, name, status FROM ' . $aigw_table . '_tokens WHERE id=' . $id)->fetch();
    if (empty($row)) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('key_not_found')]);
    }
    if ($nv_Request->get_title('action', 'post', '') !== 'save') {
        nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
    }
    // Số tiền nhỏ hơn một quota vẫn là có giới hạn, còn 0 là không giới hạn
    $quota = function (string $field) use ($aigw_billing, $nv_Request): int {
        $money = min(1e12, max(0, $nv_Request->get_float($field, 'post', 0)));

        return $money > 0 ? max(1, $aigw_billing->toQuota($money)) : 0;
    };
    $db->exec('UPDATE ' . $aigw_table . '_tokens SET rpm_limit=' . min(1000000, $nv_Request->get_absint('rpm_limit', 'post', 0)) . ',
        concurrency_limit=' . min(1000, $nv_Request->get_absint('concurrency_limit', 'post', 0)) . ',
        day_limit=' . $quota('daily_limit') . ', month_limit=' . $quota('monthly_limit') . ' WHERE id=' . $id);
    nv_insert_logs(NV_LANG_DATA, $module_name, 'Save API key limits', $row['name'], $admin_info['userid']);
    nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getGlobal('save_success'), 'refresh' => 1]);
}

$page_title = $nv_Lang->getModule('menu_keys');
$per_page = 30;
$page = max(1, $nv_Request->get_int('page', 'get', 1));
$q = nv_substr($nv_Request->get_title('q', 'get', ''), 0, 100);
$status = $nv_Request->get_absint('status', 'get', 0);
$base_url = nv_aigw_admin_url($op);
$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(u.username LIKE :q1 OR k.name LIKE :q2)';
    $params = [':q1' => '%' . $db->dblikeescape($q) . '%', ':q2' => '%' . $db->dblikeescape($q) . '%'];
    $base_url .= '&amp;q=' . urlencode($q);
}
if ($status > 0) {
    $where[] = 'k.status=' . $status;
    $base_url .= '&amp;status=' . $status;
}
$sqlFrom = ' FROM ' . $aigw_table . '_tokens k LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' u ON u.userid=k.userid' . (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where));
$sth = $db->prepare('SELECT COUNT(*)' . $sqlFrom);
$sth->execute($params);
$num_items = (int) $sth->fetchColumn();
$sth = $db->prepare('SELECT k.*, u.username' . $sqlFrom . ' ORDER BY k.id DESC LIMIT ' . $per_page . ' OFFSET ' . (($page - 1) * $per_page));
$sth->execute($params);
$rows = [];
while ($k = $sth->fetch()) {
    $money = fn (string $field) => round($aigw_billing->fromQuota((int) $k[$field]), 4);
    $limits = ['id' => (int) $k['id'], 'rpm_limit' => (int) $k['rpm_limit'], 'concurrency_limit' => (int) $k['concurrency_limit'], 'daily_limit' => $money('day_limit'), 'monthly_limit' => $money('month_limit')];
    $rows[] = $limits + [
        'name' => $k['name'],
        'key_hint' => $k['key_hint'],
        'username' => $k['username'] ?? '#' . $k['userid'],
        'status' => (int) $k['status'],
        'status_class' => nv_aigw_key_status_class((int) $k['status']),
        'day' => (int) $k['day_key'] === (int) date('Ymd') ? $money('day_quota') : 0,
        'month' => (int) $k['month_key'] === (int) date('Ym') ? $money('month_quota') : 0,
        'total' => $money('used_quota'),
        'last_used' => (int) $k['accessed_time'],
        'json' => json_encode($limits)
    ];
}

$tpl = nv_aigw_admin_tpl('keys.tpl');
$tpl->assign('ROWS', $rows);
$tpl->assign('Q', $q);
$tpl->assign('STATUS', $status);
$tpl->assign('NUM_ITEMS', $num_items);
$tpl->assign('CONSOLE_URL', nv_aigw_console_url('keys'));
$tpl->assign('GENERATE_PAGE', nv_generate_page($base_url, $num_items, $per_page, $page));
$contents = $tpl->fetch('keys.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
