<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_SYSTEM')) {
    exit('Stop!!!');
}

define('NV_IS_MOD_AIGATEWAY', true);

require_once NV_ROOTDIR . '/modules/' . $module_file . '/global.functions.php';

$aigw_base_url = NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=' . $module_name;

// Bảng giá xem công khai, các trang còn lại cần đăng nhập
if ($op !== 'models' and !defined('NV_IS_USER')) {
    $aigw_login = NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=users&' . NV_OP_VARIABLE . '=login';
    $aigw_login .= '&nv_redirect=' . nv_redirect_encrypt($client_info['selfurl']);
    nv_redirect_location($aigw_login);
}

/**
 * Thanh điều hướng của module
 */
function nv_aigw_nav(): array
{
    global $nv_Lang, $aigw_base_url, $op, $aigw_billing;

    $items = [
        'main' => ['icon' => 'fa-gauge-high', 'title' => $nv_Lang->getModule('nav_dashboard')],
        'usage' => ['icon' => 'fa-chart-column', 'title' => $nv_Lang->getModule('nav_usage')],
        'topup' => ['icon' => 'fa-wallet', 'title' => $nv_Lang->getModule('nav_topup')],
        'models' => ['icon' => 'fa-tags', 'title' => $nv_Lang->getModule('nav_models')]
    ];
    if ($aigw_billing->mode() === 'none') {
        unset($items['topup']);
    }
    foreach ($items as $k => $v) {
        $items[$k]['url'] = $aigw_base_url . ($k === 'main' ? '' : '&amp;' . NV_OP_VARIABLE . '=' . $k);
        $items[$k]['active'] = $op === $k;
    }

    return $items;
}
