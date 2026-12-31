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

$payment = $nv_Request->get_string('id', 'post', '');
$value = $nv_Request->get_int('value', 'post', 0);
$table = $db_config['prefix'] . "_" . $module_data . "_payment";
$contents = $nv_Lang->getModule('active_change_not_complete');
if (!empty($payment)) {
    $value = $db->query("SELECT active FROM " . $table . " WHERE payment=" . $db->quote($payment))->fetchColumn();
    $value = ($value == '1') ? '0' : '1';
    $query = "UPDATE " . $table . " SET active=" . $value . " WHERE payment=" . $db->quote($payment);
    if ($db->query($query)) {
        //$xxx->closeCursor();
        $contents = $nv_Lang->getModule('active_change_complete');
    }
}
$nv_Cache->delMod($module_name);
echo $contents;
