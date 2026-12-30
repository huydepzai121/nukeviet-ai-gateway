<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

if (!defined('NV_ADMIN')) {
    exit('Stop!!!');
}

global $nv_Cache, $global_array_admins, $global_array_admin_groups, $db_config;

$sql = "SELECT * FROM " . $db_config['prefix'] . "_" . $module_data . "_admin_groups ORDER BY group_title ASC";
$global_array_admin_groups = $nv_Cache->db($sql, 'gid', $module_name);

$sql = "SELECT payment, paymentname FROM " . $db_config['prefix'] . "_" . $module_data . "_payment";
$global_array_payports = $nv_Cache->db($sql, 'payment', $module_name);

if (!function_exists('nv_wallet_array_admins')) {
    /**
     * nv_wallet_array_admins()
     *
     * @param mixed $module_data
     * @return
     */
    function nv_wallet_array_admins($module_data)
    {
        global $db, $db_config;

        $array = array();
        $sql = 'SELECT * FROM ' . $db_config['prefix'] . '_' . $module_data . '_admins ORDER BY admin_id ASC';
        $result = $db->query($sql);

        while ($row = $result->fetch()) {
            $array[$row['admin_id']] = $row;
        }

        return $array;
    }
}

$is_refresh = false;
$global_array_admins = nv_wallet_array_admins($module_data);

if (!empty($module_info['admins'])) {
    $module_admin = explode(',', $module_info['admins']);
    foreach ($module_admin as $userid_i) {
        if (!isset($global_array_admins[$userid_i])) {
            $db->query('INSERT INTO ' . $db_config['prefix'] . '_' . $module_data . '_admins (
                admin_id, gid, add_time, update_time
            ) VALUES (
                ' . $userid_i . ', 0, ' . NV_CURRENTTIME . ', 0
            )');
            $is_refresh = true;
        }
    }
}
if ($is_refresh) {
    $global_array_admins = nv_wallet_array_admins($module_data);
}

$IS_FULL_ADMIN = (defined('NV_IS_SPADMIN') or defined('NV_IS_GODADMIN')) ? true : false;
$PERMISSION_ADMIN = [];
if (isset($global_array_admins[$admin_info['admin_id']]) and isset($global_array_admin_groups[$global_array_admins[$admin_info['admin_id']]['gid']])) {
    $PERMISSION_ADMIN = $global_array_admin_groups[$global_array_admins[$admin_info['admin_id']]['gid']];
}

$allow_func = ['main'];

// Quyền xem và cập nhật ví tiền
if ($IS_FULL_ADMIN or !empty($PERMISSION_ADMIN['is_wallet'])) {
    $allow_func[] = 'addacount';
}

// Quyền xem giao dịch. Quản lý giao dịch check riêng trong function
if ($IS_FULL_ADMIN or !empty($PERMISSION_ADMIN['is_vtransaction']) or !empty($PERMISSION_ADMIN['is_mtransaction'])) {
    $allow_func[] = 'transaction';
    $allow_func[] = 'viewtransaction';
    $submenu['transaction'] = $nv_Lang->getModule('transaction');
}

// Quyền tạo giao dịch
if ($IS_FULL_ADMIN or !empty($PERMISSION_ADMIN['is_mtransaction'])) {
    $allow_func[] = 'add_transaction';
    $submenu['add_transaction'] = $nv_Lang->getModule('add_transaction');
}

// Quyền xem đơn hàng. Quản lý đơn hàng check riêng trong function
if ($IS_FULL_ADMIN or !empty($PERMISSION_ADMIN['is_vorder']) or !empty($PERMISSION_ADMIN['is_morder'])) {
    $allow_func[] = 'order-list';
    $submenu['order-list'] = $nv_Lang->getModule('order_manager');
}

// Quyền quản lý tỉ giá
if ($IS_FULL_ADMIN or !empty($PERMISSION_ADMIN['is_exchange'])) {
    $allow_func[] = 'exchange';
    $allow_func[] = 'historyexchange';
    $allow_func[] = 'delrate';
    $submenu['exchange'] = $nv_Lang->getModule('exchange');
    $submenu['historyexchange'] = $nv_Lang->getModule('adm_historyexchange');
}

// Quyền quản lý tiền tệ
if ($IS_FULL_ADMIN or !empty($PERMISSION_ADMIN['is_money'])) {
    $allow_func[] = 'money';
    $allow_func[] = 'delmoney';
    $submenu['money'] = $nv_Lang->getModule('mana_money');
}

// Quyền quản lý các cổng thanh toán
if ($IS_FULL_ADMIN or !empty($PERMISSION_ADMIN['is_payport'])) {
    $allow_func[] = 'payport';
    $allow_func[] = 'changepay';
    $allow_func[] = 'actpay';
    $submenu['payport'] = $nv_Lang->getModule('setup_payment');
}

// Quyền cấu hình module
if ($IS_FULL_ADMIN or !empty($PERMISSION_ADMIN['is_configmod'])) {
    $allow_func[] = 'config';
    $submenu['config'] = $nv_Lang->getModule('config_module');
}

// Quyền xem thống kê
if ($IS_FULL_ADMIN or !empty($PERMISSION_ADMIN['is_configmod'])) {
    $allow_func[] = 'statistics';
    $submenu['statistics'] = $nv_Lang->getModule('statistics');
}

if ($IS_FULL_ADMIN) {
    $allow_func[] = 'permission';
    $allow_func[] = 'permission-groups';

    $submenu['permission'] = $nv_Lang->getModule('permission');

    if (isset($global_array_payports['vnpay'])) {
        $allow_func[] = 'ipn-logs';
        $submenu['ipn-logs'] = $nv_Lang->getModule('ipnlog');
    }
}

// Quyền xem log SePay
if (($IS_FULL_ADMIN or !empty($PERMISSION_ADMIN['is_mtransaction'])) and isset($global_array_payports['sepay'])) {
    $allow_func[] = 'sepay';
    $submenu['sepay'] = $nv_Lang->getModule('sepay');
}
