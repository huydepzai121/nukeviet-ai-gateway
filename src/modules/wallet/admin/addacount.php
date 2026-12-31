<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

// Kiểm tra số tiền
$money = $nv_Request->get_title('money', 'post', 0);
$money = floatval(str_replace(',', '', $money));
if ($money <= 0) {
    nv_htmlOutput($nv_Lang->getModule('addacc_error_money'));
}

// Kiểm tra thành viên
$userid = $nv_Request->get_int('userid', 'post', 0);
if (empty($userid)) {
    nv_htmlOutput($nv_Lang->getModule('addacc_error_user'));
}
$sql = "SELECT * FROM " . NV_USERS_GLOBALTABLE . " WHERE userid =" . $userid;
$result = $db->query($sql);
$customer_info = $result->fetch();
if (empty($customer_info)) {
    nv_htmlOutput($nv_Lang->getModule('addacc_error_userexists'));
}

$typemoney = $nv_Request->get_title('typemoney', 'post', 'VND');
if (!isset($global_array_money_sys[$typemoney])) {
    nv_htmlOutput($nv_Lang->getModule('addacc_error_typymoney'));
}

$notice = $nv_Request->get_title('notice', 'post', '');

$typeadd = $nv_Request->get_title('typeadd', 'post', '+');
$typeadd = ($typeadd == '-') ? $typeadd : "+";
$loaigiaodich = ($typeadd == '-') ? -1 : 1;
$transaction_status = 4;

$transaction_type = $nv_Request->get_int('trantype', 'post', -1);
if (!isset($global_array_transaction_type[$transaction_type])) {
    $transaction_type = -1;
}

// Giao dịch do admin khởi tạo thì không có tính phí vào mà cộng trực tiếp vào tiền luôn
$contents = $nv_Lang->getModule('addacc_error_update_money');
try {
    if (nv_wallet_ledger()->move($userid, $typemoney, $loaigiaodich, $money, $notice, [
        'adminid' => $admin_info['admin_id'],
        'customer_id' => 0,
        'transaction_type' => $transaction_type
    ])) {
        $contents = 'OK';
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Update wallet', 'UID: ' . $userid . ', ' . $typeadd . $money . ' ' . $typemoney, $admin_info['userid']);
    }
} catch (Throwable $e) {
    trigger_error($e->getMessage());
}
$nv_Cache->delMod($module_name);

include NV_ROOTDIR . '/includes/header.php';
echo ($contents);
include NV_ROOTDIR . '/includes/footer.php';
