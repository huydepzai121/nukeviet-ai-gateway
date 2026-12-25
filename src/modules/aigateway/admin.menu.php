<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_ADMIN')) {
    exit('Stop!!!');
}

$allow_func = ['main', 'upstreams', 'models', 'combos', 'saver', 'keys', 'logs', 'billing', 'deposit'];

$submenu['upstreams'] = $nv_Lang->getModule('menu_upstreams');
$submenu['models'] = $nv_Lang->getModule('menu_models');
$submenu['combos'] = $nv_Lang->getModule('menu_combos');
$submenu['saver'] = $nv_Lang->getModule('menu_saver');
$submenu['keys'] = $nv_Lang->getModule('menu_keys');
$submenu['logs'] = $nv_Lang->getModule('menu_logs');
$submenu['billing'] = $nv_Lang->getModule('menu_billing');
$submenu['deposit'] = $nv_Lang->getModule('menu_deposit');

// Cấu hình chỉ dành cho quản trị tối cao
if (defined('NV_IS_SPADMIN')) {
    $allow_func[] = 'config';
    $submenu['config'] = $nv_Lang->getModule('menu_config');
}
