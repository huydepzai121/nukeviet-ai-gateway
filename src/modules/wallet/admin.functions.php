<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

if (!defined('NV_ADMIN') or !defined('NV_MAINFILE') or !defined('NV_IS_MODADMIN')) {
    exit('Stop!!!');
}

require NV_ROOTDIR . '/modules/' . $module_file . '/global.functions.php';

/**
 * getInfoUser()
 *
 * @param mixed $userid
 * @return
 */
function getInfoUser($userid)
{
    global $db_config, $db, $module_data;

    $sql = "SELECT * FROM " . $db_config['prefix'] . "_" . $module_data . "_money WHERE userid = " . $userid;
    $query = $db->query($sql);
    $arr_infoacount = array();
    while ($row = $query->fetch()) {
        $arr_infoacount['userid'] = $row['userid'];
        $arr_infoacount['money_total'] = $row['money_total'];
        $arr_infoacount['note'] = $row['note'];
        $arr_infoacount['money_unit'] = $row['money_unit'];
    }
    return $arr_infoacount;
}

/**
 * update_money()
 *
 * @param mixed $userid tài khoản tác động
 * @param mixed $money số tiền tác động
 * @param string $money_unit loại tiền
 * @param mixed $currTranStatus trạng thái giao dịch hiện tại
 * @param mixed $oldTranStatus trạng thái giao dịch trước đó nếu có
 * @param mixed $status cộng hay trừ tiền
 * @return
 */
function update_money($userid, $money, $money_unit, $currTranStatus, $oldTranStatus, $status)
{
    global $db, $db_config, $module_data;

    // Chỉ khi chuyển vào hoặc ra khỏi trạng thái thành công thì số dư mới đổi
    if (($currTranStatus == 4) === ($oldTranStatus == 4)) {
        return true;
    }
    $plus = ($status == 1) === ($currTranStatus == 4);
    $ledger = nv_wallet_ledger();
    if ($plus) {
        $ledger->add((int) $userid, $money_unit, (float) $money);

        return true;
    }

    return $ledger->take((int) $userid, $money_unit, (float) $money, true);
}

/**
 * Đọc dữ liệu kèm giao dịch, cổng OnePay lưu dạng base64
 *
 * @param string $data
 * @return array
 */
function nv_wallet_unpack($data)
{
    $array = @unserialize($data, ['allowed_classes' => false]);
    if (!is_array($array)) {
        $array = @unserialize(nv_base64_decode($data), ['allowed_classes' => false]);
    }

    return is_array($array) ? $array : [];
}

// Mọi thao tác ghi trong khu quản trị đều gửi POST kèm checkss, wallet.js tự gắn vào form và ajax
$_csrf_key = $admin_info['admin_id'] . '_' . $module_name;
if ($nv_Request->isset_request('checkss', 'post') ? !csrf_check($nv_Request->get_title('checkss', 'post', ''), $_csrf_key, NV_CHECK_SESSION, 14400) : !in_array(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD'], true)) {
    nv_htmlOutput($nv_Lang->getGlobal('error_checkss'));
}
$my_head .= '<script>var wallet_checkss = "' . csrf_create($_csrf_key) . '";</script>' . PHP_EOL;

define('NV_IS_FILE_ADMIN', true);
