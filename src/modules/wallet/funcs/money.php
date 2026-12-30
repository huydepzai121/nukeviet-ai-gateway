<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

if (!defined('NV_IS_MOD_WALLET')) {
    exit('Stop!!!');
}

if (!defined('NV_IS_USER')) {
    $redirect = nv_url_rewrite(NV_BASE_SITEURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name . "&" . NV_OP_VARIABLE . "=" . $op, true);
    nv_redirect_location(NV_BASE_SITEURL . "index.php?" . NV_NAME_VARIABLE . "=users&" . NV_OP_VARIABLE . "=login&nv_redirect=" . nv_redirect_encrypt($redirect));
}
$page_url = NV_BASE_SITEURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&amp;" . NV_NAME_VARIABLE . "=" . $module_name . "&amp;" . NV_OP_VARIABLE . "=" . $op;
$canonicalUrl = getCanonicalUrl($page_url);

$page_title = $nv_Lang->getModule('money');

$array = array();
$sql = "SELECT * FROM " . $db_config['prefix'] . "_" . $module_data . "_money WHERE userid=" . $user_info['userid'];
$result = $db->query($sql);
if ($result->rowCount()) {
    while ($row = $result->fetch()) {
        $arr_temp = array(
            'userid' => $row['userid'],
            'created_time' => date("d/m/Y", $row['created_time']),
            'created_userid' => $row['created_userid'],
            'status' => $row['status'],
            'money_unit' => $row['money_unit'],
            'money_in' => get_display_money($row['money_in']),
            'money_out' => get_display_money($row['money_out']),
            'money_total' => get_display_money($row['money_total']),
            'note' => $row['note']
        );
        $array[] = array("money_unit" => $row['money_unit'], "detail" => $arr_temp);
    }

    $contents = nv_wallet_acountuser($array);
} else {
    $redirect = nv_url_rewrite(NV_BASE_SITEURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name, true);
    $contents = nv_theme_alert($nv_Lang->getModule('no_account'), $nv_Lang->getModule('no_account1'), 'info', $redirect);
}

include NV_ROOTDIR . '/includes/header.php';
echo nv_site_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
