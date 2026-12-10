<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_ADMIN') or !defined('NV_MAINFILE') or !defined('NV_IS_MODADMIN')) {
    exit('Stop!!!');
}

define('NV_IS_FILE_ADMIN', true);

require_once NV_ROOTDIR . '/modules/' . $module_file . '/global.functions.php';

$aigw_admin_url = NV_BASE_ADMINURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=' . $module_name;

/**
 * Đường dẫn admin tới một func
 */
function nv_aigw_admin_url(string $func, array $params = [], bool $amp = true): string
{
    global $module_name;

    $sep = $amp ? '&amp;' : '&';
    $url = NV_BASE_ADMINURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . $sep . NV_NAME_VARIABLE . '=' . $module_name . $sep . NV_OP_VARIABLE . '=' . $func;
    foreach ($params as $k => $v) {
        $url .= $sep . $k . '=' . urlencode((string) $v);
    }

    return $url;
}

/**
 * Kiểm tra CSRF cho request AJAX của admin, sai thì trả JSON lỗi
 */
function nv_aigw_admin_check(): void
{
    global $nv_Request, $csrf_key, $nv_Lang;

    if (!csrf_check($nv_Request->get_string('checkss', 'post'), $csrf_key)) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getGlobal('error_checkss')]);
    }
}

/**
 * Smarty cho trang admin, có sẵn biến chung
 */
function nv_aigw_admin_tpl(string $file): \NukeViet\Template\NVSmarty
{
    global $csrf_key, $aigw_config, $aigw_billing;

    $tpl = nv_aigw_tpl($file);
    $tpl->assign('CHECKSS', csrf_create($csrf_key));
    $tpl->assign('CONFIG', $aigw_config);
    $tpl->assign('BILLING_MODE', $aigw_billing->mode());
    $tpl->assign('CURRENCY', $aigw_billing->currency());
    $tpl->assign('GATEWAY_URL', nv_aigw_gateway_url());
    $tpl->assign('FORM_ACTION', nv_aigw_admin_url($GLOBALS['op']));

    return $tpl;
}

/**
 * Tìm thành viên theo tên đăng nhập hoặc email
 */
function nv_aigw_find_user(string $q): array
{
    global $db;

    $sth = $db->prepare('SELECT userid, username, email, first_name, last_name FROM ' . NV_USERS_GLOBALTABLE . ' WHERE username=:q OR email=:q LIMIT 1');
    $sth->bindValue(':q', $q, PDO::PARAM_STR);
    $sth->execute();

    return $sth->fetch() ?: [];
}
