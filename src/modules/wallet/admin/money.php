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

$page_title = $nv_Lang->getModule('mana_money');

$currencies_array = nv_parse_ini_file(NV_ROOTDIR . '/includes/ini/currencies.ini', true);

if (!empty($pro_config['money_unit']) != "" and isset($currencies_array[$pro_config['money_unit']])) {
    $page_title .= "  " . $nv_Lang->getModule('money_compare') . "  " . $currencies_array[$pro_config['money_unit']]['currency'];
}

$error = "";
$savecat = 0;
$data = array();
$table_name = $db_config['prefix'] . "_" . $module_data . "_money_sys";
$savecat = $nv_Request->get_int('savecat', 'post', 0);
$id = $nv_Request->get_int('id', 'get', 0);
if (!empty($savecat)) {
    $data['code'] = $nv_Request->get_title('code', 'post');
    $data['currency'] = $nv_Request->get_title('currency', 'post', '', 1);
    $data['exchange'] = $nv_Request->get_float('exchange', 'post', 0);
    if (isset($currencies_array[$data['code']])) {
        $numeric = intval($currencies_array[$data['code']]['numeric']);
        if (!empty($pro_config['money_unit']) and $pro_config['money_unit'] == $data['code']) {
            $data['exchange'] = 1;
        }
        $data['currency'] = (empty($data['currency'])) ? $currencies_array[$data['code']]['currency'] : $data['currency'];
        $query = "REPLACE INTO " . $table_name . " (id, code, currency) VALUES (" . $numeric . ", " . $db->quote($data['code']) . ", " . $db->quote($data['currency']) . ")";
        $stmt = $db->prepare($query);
        $exc = $stmt->execute();
        if ($exc) {
            $error = $nv_Lang->getModule('saveok');
            $nv_Cache->delMod($module_name);
            Header("Location: " . NV_BASE_ADMINURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name . "&" . NV_OP_VARIABLE . "=" . $op . "");
            exit();
        } else {
            $error = $nv_Lang->getModule('errorsave');
        }
    }
} elseif (!empty($id)) {
    $data = $db->query("SELECT * FROM " . $table_name . " WHERE id=" . $id)->fetch();
    $data['caption'] = $nv_Lang->getModule('money_edit');
}

if (empty($data)) {
    $data = array();
    $data['id'] = "";
    $data['code'] = "";
    $data['currency'] = "";
    $data['caption'] = $nv_Lang->getModule('money_add');

}

$xtpl = new XTemplate("money.tpl", get_module_tpl_dir("money.tpl"));
$xtpl->assign('LANG', \NukeViet\Core\Language::$lang_module);
$count = 0;
$array_code_exit = array();
$re = $db->query("SELECT id, code, currency FROM " . $table_name . " ORDER BY code DESC");

while ($row = $re->fetch()) {
    $array_code_exit[] = $row['code'];
    $row['link_edit'] = NV_BASE_ADMINURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name . "&" . NV_OP_VARIABLE . "=" . $op . "&id=" . $row['id'];
    $row['link_del'] = NV_BASE_ADMINURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name . "&" . NV_OP_VARIABLE . "=delmoney&id=" . $row['id'];

    $xtpl->assign('ROW', $row);
    $xtpl->parse('main.data.row');
    $count++;
}

$xtpl->assign('URL_DEL', NV_BASE_ADMINURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name . "&" . NV_OP_VARIABLE . "=delmoney");
$xtpl->assign('URL_DEL_BACK', NV_BASE_ADMINURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name . "&" . NV_OP_VARIABLE . "=" . $op);

if ($count > 0) {
    $xtpl->parse('main.data');
}

$numeric = 0;
ksort($currencies_array);
foreach ($currencies_array as $code => $value) {
    if (!in_array($code, $array_code_exit) or $code == $data['code']) {
        $array_temp = array();
        $array_temp['value'] = $code;
        $array_temp['title'] = $code . " - " . $value['currency'];
        $array_temp['selected'] = ($value['numeric'] == $data['id']) ? " selected=\"selected\"" : "";
        $xtpl->assign('DATAMONEY', $array_temp);
        $xtpl->parse('main.money');
    }
}

$xtpl->assign('DATA', $data);
$xtpl->parse('main');
$contents .= $xtpl->text('main');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
