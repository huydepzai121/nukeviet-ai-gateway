<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 *
 * Được gọi từ aigw.php ở thư mục gốc site, sau khi đã nạp includes/mainfile.php
 */

if (!defined('NV_MAINFILE') or !defined('NV_AIGW_ENTRY')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Console\App;
use NukeViet\Module\aigateway\Gateway\Kernel;
use NukeViet\Module\aigateway\Relay\Core;

// Tìm module đã cài từ thư mục aigateway (có thể cài với tên khác)
$aigw_module = '';
foreach ($sys_mods as $_title => $_mod) {
    if ($_mod['module_file'] === 'aigateway') {
        $aigw_module = $_title;
        break;
    }
}

if ($aigw_module === '') {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":{"message":"AI Gateway module is not installed or not active","type":"api_error"}}';
    exit();
}

// Đường dẫn: /aigw.php/v1/messages (PATH_INFO) hoặc /aigw/v1/messages (rewrite thành aigw.php?_p=v1/messages)
$aigw_path = '';
if (!empty($_SERVER['PATH_INFO'])) {
    $aigw_path = (string) $_SERVER['PATH_INFO'];
} elseif (isset($_GET['_p'])) {
    $aigw_path = (string) $_GET['_p'];
}
if (preg_match('#^/?console(/|$)#', $aigw_path)) {
    require NV_ROOTDIR . '/modules/aigateway/console.php';
    exit();
}
$aigw_path = preg_replace('#[^a-zA-Z0-9/_\-.:@()]#', '', $aigw_path);

$aigw_core = Core::ofSite($aigw_module);
$kernel = new Kernel($db, $aigw_core, $nv_Request);
$kernel->run($aigw_path, strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')));
App::background($aigw_core, $nv_Request)->tick();
exit();
