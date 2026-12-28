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

// Trang chủ, bảng giá và tài liệu xem công khai, các trang còn lại cần đăng nhập
$aigw_public_ops = ['main', 'models', 'docs'];
if (!in_array($op, $aigw_public_ops, true) and !defined('NV_IS_USER')) {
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
    foreach ($items as $k => $v) {
        $items[$k]['url'] = nv_aigw_url($k);
        $items[$k]['active'] = $op === $k;
    }

    return $items;
}

/**
 * Thêm độ dài thanh tỷ lệ (pct) cho danh sách model dùng nhiều:
 * theo chi phí, nếu chưa phát sinh chi phí thì theo số request
 */
function nv_aigw_top_pct(array $models): array
{
    $field = max([0, ...array_map('floatval', array_column($models, 'charged'))]) > 0 ? 'charged' : 'requests';
    $max = max([0, ...array_map('floatval', array_column($models, $field))]);
    foreach ($models as $i => $m) {
        $models[$i]['pct'] = $max > 0 ? round(max(2, (float) $m[$field] / $max * 100), 1) : 0;
    }

    return $models;
}
