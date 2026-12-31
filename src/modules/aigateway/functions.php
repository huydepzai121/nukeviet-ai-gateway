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

// Chỉ trang nạp tiền cần đăng nhập ở đây, các trang khác xem công khai hoặc chuyển sang giao diện console, nơi tự lo đăng nhập
if ($op === 'topup' and !defined('NV_IS_USER')) {
    $aigw_login = NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=users&' . NV_OP_VARIABLE . '=login';
    $aigw_login .= '&nv_redirect=' . nv_redirect_encrypt($client_info['selfurl']);
    nv_redirect_location($aigw_login);
}

/**
 * Đường dẫn tới một trang của module
 */
function nv_aigw_url(string $func = 'main'): string
{
    global $aigw_base_url;

    return $aigw_base_url . ($func === 'main' ? '' : '&amp;' . NV_OP_VARIABLE . '=' . $func);
}

/**
 * Menu khu tài khoản của module
 */
function nv_aigw_nav(): array
{
    global $nv_Lang, $op, $aigw_billing;

    $items = [
        'dashboard' => ['icon' => 'dashboard', 'title' => $nv_Lang->getModule('nav_dashboard'), 'group' => 'app'],
        'keys' => ['icon' => 'key', 'title' => $nv_Lang->getModule('api_keys'), 'group' => 'app'],
        'usage' => ['icon' => 'chart', 'title' => $nv_Lang->getModule('nav_usage'), 'group' => 'app'],
        'topup' => ['icon' => 'wallet', 'title' => $nv_Lang->getModule('nav_topup'), 'group' => 'app'],
        'models' => ['icon' => 'tag', 'title' => $nv_Lang->getModule('nav_models'), 'group' => 'help'],
        'docs' => ['icon' => 'book', 'title' => $nv_Lang->getModule('nav_docs'), 'group' => 'help']
    ];
    if ($aigw_billing->mode() === 'none') {
        unset($items['topup']);
    }
    $console = ['dashboard' => 'dashboard', 'keys' => 'keys', 'usage' => 'usage-logs/common', 'models' => 'pricing'];
    foreach ($items as $k => $v) {
        $items[$k]['url'] = isset($console[$k]) ? nv_aigw_console_url($console[$k]) : nv_aigw_url($k);
        $items[$k]['active'] = $op === $k;
    }

    return $items;
}
