<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Topup;

$userid = (int) $user_info['userid'];
$topup = new Topup($db, $aigw_table, $aigw_config, $aigw_billing);
$mode = $aigw_billing->mode();

if ($mode === 'none') {
    nv_redirect_location(str_replace('&amp;', '&', nv_aigw_url('dashboard')));
}

// AJAX: tạo yêu cầu nạp và hỏi trạng thái
if ($nv_Request->isset_request('action', 'post')) {
    if (!csrf_check($nv_Request->get_string('checkss', 'post'), $csrf_key)) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getGlobal('error_checkss')]);
    }
    $action = $nv_Request->get_title('action', 'post', '');
    if ($action === 'create') {
        if (!$topup->enabled()) {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('topup_disabled')]);
        }
        $amount = (float) $nv_Request->get_absint('amount', 'post', 0);
        $min = (float) $aigw_config['topup_min'];
        $max = (float) $aigw_config['topup_max'];
        if ($amount < $min or ($max > 0 and $amount > $max)) {
            nv_jsonOutput(['status' => 'error', 'input' => 'amount', 'mess' => $nv_Lang->getModule('topup_amount_range', nv_aigw_money($min), nv_aigw_money($max))]);
        }
        // Không cho tạo quá nhiều mã chờ
        $pending = (int) $db->query('SELECT COUNT(*) FROM ' . $aigw_table . '_topups WHERE userid=' . $userid . ' AND status=0 AND add_time>' . (NV_CURRENTTIME - 3600))->fetchColumn();
        if ($pending >= 5) {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('topup_too_many')]);
        }
        $row = $topup->create($userid, $amount);
        nv_jsonOutput([
            'status' => 'success',
            'code' => $row['code'],
            'amount' => nv_aigw_money((float) $row['amount']),
            'amount_raw' => (int) round((float) $row['amount']),
            'qr' => $topup->qrUrl($row),
            'expire' => (int) $row['add_time'] + (int) $aigw_config['topup_expire_minutes'] * 60
        ]);
    }
    if ($action === 'check') {
        $row = $topup->get($userid, $nv_Request->get_title('code', 'post', '', 40));
        if (empty($row)) {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('topup_not_found')]);
        }
        $topup->expireOld();
        $row = $topup->get($userid, $row['code']);
        nv_jsonOutput([
            'status' => 'success',
            'state' => (int) $row['status'],
            'balance' => nv_aigw_money($aigw_billing->available($userid))
        ]);
    }
    if ($action === 'cancel') {
        $sth = $db->prepare('UPDATE ' . $aigw_table . '_topups SET status=3 WHERE userid=' . $userid . ' AND status=0 AND code=:c');
        $sth->bindValue(':c', $nv_Request->get_title('code', 'post', '', 40), PDO::PARAM_STR);
        $sth->execute();
        nv_jsonOutput(['status' => 'success', 'refresh' => 1]);
    }
    nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
}

$page_title = $nv_Lang->getModule('nav_topup');
$page_url = $aigw_base_url . '&amp;' . NV_OP_VARIABLE . '=' . $op;
$canonicalUrl = getCanonicalUrl($page_url);

$topup->expireOld();
$history = $db->query('SELECT * FROM ' . $aigw_table . '_topups WHERE userid=' . $userid . ' ORDER BY id DESC LIMIT 10')->fetchAll();
$transactions = $db->query('SELECT * FROM ' . $aigw_table . '_transactions WHERE userid=' . $userid . ' ORDER BY id DESC LIMIT 15')->fetchAll();

// Chế độ ví: dẫn sang module wallet của site
$wallet_url = '';
if ($mode === 'wallet' and isset($site_mods[$aigw_config['wallet_module']])) {
    $wallet_url = NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=' . $aigw_config['wallet_module'];
}

$presets = [];
foreach ([1, 2.5, 5, 10, 25, 50] as $m) {
    $v = (int) ((float) $aigw_config['topup_min'] * $m);
    if ((float) $aigw_config['topup_max'] <= 0 or $v <= (float) $aigw_config['topup_max']) {
        $presets[] = $v;
    }
}

$contents = nv_aigw_page('topup.tpl', [
    'BALANCE' => $aigw_billing->info($userid),
    'MODE' => $mode,
    'ENABLED' => $topup->enabled(),
    'PRESETS' => $presets,
    'CONFIG' => $aigw_config,
    'HISTORY' => $history,
    'TRANSACTIONS' => $transactions,
    'WALLET_URL' => $wallet_url,
    'CHECKSS' => csrf_create($csrf_key),
    'FORM_ACTION' => $page_url
]);

include NV_ROOTDIR . '/includes/header.php';
echo nv_site_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
