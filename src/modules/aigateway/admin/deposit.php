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
 * Nạp tiền thủ công cho từng thành viên.
 * Chọn thành viên bằng popup danh sách thành viên của NukeViet (users&op=getuserid), giống cách module News chọn người đăng.
 */

$userInfo = function (array $user) use ($aigw_billing): array {
    $info = $aigw_billing->info((int) $user['userid']);
    $full = trim(nv_show_name_user($user['first_name'], $user['last_name'], $user['username']));

    return [
        'userid' => (int) $user['userid'],
        'initial' => mb_strtoupper(nv_substr($user['username'], 0, 1)),
        'username' => $user['username'],
        'full_name' => $full,
        'email' => $user['email'],
        'balance' => nv_aigw_money($info['balance']),
        'total_topup' => nv_aigw_money($info['total_topup']),
        'total_spent' => nv_aigw_money($info['total_spent']),
        'negative' => $info['balance'] < 0 ? 1 : 0
    ];
};

if ($nv_Request->isset_request('action', 'post')) {
    nv_aigw_admin_check();
    $action = $nv_Request->get_title('action', 'post', '');

    if ($action === 'lookup') {
        $user = nv_aigw_find_user($nv_Request->get_title('user', 'post', ''));
        if (empty($user)) {
            nv_jsonOutput(['status' => 'error', 'input' => 'user', 'mess' => $nv_Lang->getModule('user_not_found')]);
        }
        nv_jsonOutput(['status' => 'success', 'user' => $userInfo($user)]);
    }

    if ($action === 'deposit') {
        if ($aigw_billing->mode() === 'none') {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('billing_off')]);
        }
        $user = nv_aigw_find_user($nv_Request->get_title('user', 'post', ''));
        if (empty($user)) {
            nv_jsonOutput(['status' => 'error', 'input' => 'user', 'mess' => $nv_Lang->getModule('user_not_found')]);
        }
        $amount = round(abs($nv_Request->get_float('amount', 'post', 0)), 4);
        if ($amount <= 0 or $amount > 1e12) {
            nv_jsonOutput(['status' => 'error', 'input' => 'amount', 'mess' => $nv_Lang->getModule('amount_invalid')]);
        }
        $kind = $nv_Request->get_title('kind', 'post', 'add') === 'sub' ? 'sub' : 'add';
        if ($kind === 'sub') {
            $amount = -$amount;
        }
        $note = nv_substr($nv_Request->get_title('note', 'post', ''), 0, 250);
        if ($note === '') {
            $note = $nv_Lang->getModule($kind === 'sub' ? 'dep_note_sub' : 'dep_note_add');
        }
        $ok = $aigw_billing->credit((int) $user['userid'], $amount, 'admin', null, $note, (int) $admin_info['userid']);
        if (!$ok) {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('dep_failed')]);
        }
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Manual deposit', $user['username'] . ' ' . $amount, $admin_info['userid']);
        nv_jsonOutput([
            'status' => 'success',
            'mess' => $nv_Lang->getModule('dep_done', $user['username'], nv_aigw_money($amount)),
            'user' => $userInfo($user),
            'refresh' => 1
        ]);
    }
    nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
}

$page_title = $nv_Lang->getModule('menu_deposit');

// Chọn sẵn thành viên qua ?user=
$preset = [];
$presetQ = nv_substr($nv_Request->get_title('user', 'get', ''), 0, 100);
if ($presetQ !== '') {
    $u = nv_aigw_find_user($presetQ);
    if (!empty($u)) {
        $preset = $userInfo($u);
    }
}

// Lịch sử nạp tay gần đây
$per_page = 20;
$page = max(1, $nv_Request->get_int('page', 'get', 1));
$sqlFrom = ' FROM ' . $aigw_table . '_transactions t LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' u ON u.userid=t.userid LEFT JOIN ' . NV_USERS_GLOBALTABLE . " a ON a.userid=t.admin_id WHERE t.type='admin'";
$params = [];
if (!empty($preset)) {
    $sqlFrom .= ' AND t.userid=' . $preset['userid'];
}
$num_items = (int) $db->query('SELECT COUNT(*)' . $sqlFrom)->fetchColumn();
$rows = $db->query('SELECT t.*, u.username, a.username AS admin_name' . $sqlFrom . ' ORDER BY t.id DESC LIMIT ' . $per_page . ' OFFSET ' . (($page - 1) * $per_page))->fetchAll();
$base_url = nv_aigw_admin_url($op) . (!empty($preset) ? '&amp;user=' . urlencode($preset['username']) : '');

$tpl = nv_aigw_admin_tpl('deposit.tpl');
$tpl->assign('PRESET', $preset);
$tpl->assign('ROWS', $rows);
$tpl->assign('NUM_ITEMS', $num_items);
$tpl->assign('QUICK', [50000, 100000, 200000, 500000, 1000000]);
$tpl->assign('PICK_URL', NV_BASE_ADMINURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=users&' . NV_OP_VARIABLE . '=getuserid&area=aigw-dep-user&return=username');
$tpl->assign('BILLING_URL', nv_aigw_admin_url('billing'));
$tpl->assign('CONFIG_URL', nv_aigw_admin_url('config'));
$tpl->assign('GENERATE_PAGE', nv_generate_page($base_url, $num_items, $per_page, $page));
$contents = $tpl->fetch('deposit.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
