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

// Chỉ xóa khi gửi POST, mã chống giả mạo đã kiểm tra ở admin.functions.php
if (!$nv_Request->isset_request('checkss', 'post')) {
    nv_htmlOutput($nv_Lang->getGlobal('error_checkss'));
}

$ids = array_filter(array_map('intval', explode(',', $nv_Request->get_title('listall', 'post', '') . ',' . $nv_Request->get_int('id', 'get', 0))));
if (!empty($ids)) {
    $db->query('DELETE FROM ' . $db_config['prefix'] . '_' . $module_data . '_exchange WHERE id IN (' . implode(',', $ids) . ')');
    nv_insert_logs(NV_LANG_DATA, $module_name, 'Delete Exchange', implode(',', $ids), $admin_info['userid']);
    $nv_Cache->delMod($module_name);
}
nv_htmlOutput('OK');
