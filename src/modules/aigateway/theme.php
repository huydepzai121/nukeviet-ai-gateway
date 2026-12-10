<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

/**
 * Bọc nội dung trang bằng khung chung của module (thanh điều hướng, CSS, JS)
 */
function nv_aigw_page(string $file, array $vars): string
{
    global $global_config, $module_file, $aigw_billing;

    $tpl = nv_aigw_tpl($file);
    foreach ($vars as $k => $v) {
        $tpl->assign($k, $v);
    }
    $tpl->assign('NAV', nv_aigw_nav());
    $tpl->assign('BILLING_MODE', $aigw_billing->mode());
    $tpl->assign('ASSETS_URL', NV_STATIC_URL . 'themes/' . $global_config['module_theme'] . '/');
    $tpl->assign('GATEWAY_URL', nv_aigw_gateway_url());

    return $tpl->fetch($file);
}
