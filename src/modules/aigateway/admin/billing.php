<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Topup;

$topupSvc = new Topup($db, $aigw_table, $aigw_config, $aigw_billing);

// Mọi POST tới trang này là thao tác AJAX: thiếu "action" vẫn trả JSON lỗi thay vì trang HTML
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' || $nv_Request->isset_request('action', 'post')) {
    nv_aigw_admin_check();
    $action = $nv_Request->get_title('action', 'post', '');

    if ($action === 'adjust') {
        if ($aigw_billing->mode() === 'none') {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('billing_off')]);
        }
        $user = nv_aigw_find_user($nv_Request->get_title('user', 'post', ''));
        if (empty($user)) {
            nv_jsonOutput(['status' => 'error', 'input' => 'user', 'mess' => $nv_Lang->getModule('user_not_found')]);
        }
        $amount = round($nv_Request->get_float('amount', 'post', 0), 4);
        if ($amount == 0.0 or abs($amount) > 1e12) {
            nv_jsonOutput(['status' => 'error', 'input' => 'amount', 'mess' => $nv_Lang->getModule('amount_invalid')]);
        }
        $note = nv_substr($nv_Request->get_title('note', 'post', ''), 0, 250);
        if (!$aigw_billing->credit((int) $user['userid'], $amount, 'admin', null, $note, (int) $admin_info['userid'])) {
            nv_jsonOutput(['status' => 'error', 'input' => 'amount', 'mess' => $nv_Lang->getModule('dep_failed')]);
        }
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Adjust balance', $user['username'] . ' ' . $amount, $admin_info['userid']);
        nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getModule('adjust_done'), 'refresh' => 1]);
    }
    if ($action === 'markpaid') {
        // Xác nhận thủ công khi webhook không về (đã kiểm tra sao kê)
        $id = $nv_Request->get_absint('id', 'post', 0);
        $row = $db->query('SELECT * FROM ' . $aigw_table . '_topups WHERE id=' . $id)->fetch();
        if (empty($row) or (int) $row['status'] === 1) {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('topup_not_pending')]);
        }
        $ok = $topupSvc->markPaid($row['code'], (float) $row['amount'], 'manual:' . $row['code'], 'Admin xác nhận ' . $row['code']);
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Mark topup paid', $row['code'], $admin_info['userid']);
        nv_jsonOutput(['status' => $ok ? 'success' : 'error', 'mess' => $ok ? $nv_Lang->getModule('topup_marked') : $nv_Lang->getModule('topup_not_pending'), 'refresh' => 1]);
    }
    if ($action === 'settle') {
        $userid = $nv_Request->get_absint('id', 'post', 0);
        $money = $aigw_billing->settleWallet($userid);
        nv_jsonOutput(['status' => 'success', 'mess' => nv_aigw_money($money), 'refresh' => 1]);
    }
    nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
}

$page_title = $nv_Lang->getModule('menu_billing');
$topupSvc->expireOld();
$tab = $nv_Request->get_title('tab', 'get', 'balances');
if (!in_array($tab, ['balances', 'transactions', 'topups'], true)) {
    $tab = 'balances';
}
$per_page = 30;
$page = max(1, $nv_Request->get_int('page', 'get', 1));
$q = nv_substr($nv_Request->get_title('q', 'get', ''), 0, 100);
$base_url = nv_aigw_admin_url($op, ['tab' => $tab]) . ($q !== '' ? '&amp;q=' . urlencode($q) : '');
$userWhere = $q !== '' ? ' WHERE u.username LIKE :q' : '';
$params = $q !== '' ? [':q' => '%' . $db->dblikeescape($q) . '%'] : [];

if ($tab === 'balances') {
    $sqlFrom = ' FROM ' . $aigw_table . '_balance b LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' u ON u.userid=b.userid' . $userWhere;
    $order = ' ORDER BY b.used_quota DESC, b.userid';
    $select = 'SELECT b.*, u.username, u.email';
} elseif ($tab === 'transactions') {
    $sqlFrom = ' FROM ' . $aigw_table . '_transactions t LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' u ON u.userid=t.userid LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' a ON a.userid=t.admin_id' . $userWhere;
    $order = ' ORDER BY t.id DESC';
    $select = 'SELECT t.*, u.username, a.username AS admin_name';
} else {
    $sqlFrom = ' FROM ' . $aigw_table . '_topups t LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' u ON u.userid=t.userid' . $userWhere;
    $order = ' ORDER BY t.id DESC';
    $select = 'SELECT t.*, u.username';
}
$sth = $db->prepare('SELECT COUNT(*)' . $sqlFrom);
$sth->execute($params);
$num_items = (int) $sth->fetchColumn();
$sth = $db->prepare($select . $sqlFrom . $order . ' LIMIT ' . $per_page . ' OFFSET ' . (($page - 1) * $per_page));
$sth->execute($params);
$rows = $sth->fetchAll();
if ($tab === 'balances') {
    foreach ($rows as &$row) {
        $info = $aigw_billing->info((int) $row['userid']);
        $row = ['balance' => $info['balance'], 'total_topup' => $info['total_topup'], 'total_spent' => $info['total_spent'], 'wallet_pending' => $info['pending']] + $row;
    }
    unset($row);
}
$sum = $aigw_billing->totals();

$tpl = nv_aigw_admin_tpl('billing.tpl');
$tpl->assign('TAB', $tab);
$tpl->assign('ROWS', $rows);
$tpl->assign('Q', $q);
$tpl->assign('SUM', $sum);
$tpl->assign('NUM_ITEMS', $num_items);
$tpl->assign('TOPUP_ENABLED', $topupSvc->enabled());
$tpl->assign('WEBHOOK_URL', nv_aigw_webhook_url());
$tpl->assign('TAB_URL', nv_aigw_admin_url($op) . '&amp;tab=');
$tpl->assign('CONFIG_URL', nv_aigw_admin_url('config'));
$tpl->assign('DEPOSIT_URL', nv_aigw_admin_url('deposit'));
$tpl->assign('GENERATE_PAGE', nv_generate_page($base_url, $num_items, $per_page, $page));
$contents = $tpl->fetch('billing.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
