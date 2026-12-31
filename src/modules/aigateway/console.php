<?php

/**
 * NukeViet AI Gateway - giao diện console (/console) và API của nó (/console/api)
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 *
 * Được gọi từ gateway.php ở phạm vi toàn cục, vì functions.php của module users cần các biến toàn cục
 */

if (!defined('NV_MAINFILE') or !defined('NV_AIGW_ENTRY')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Console;
use NukeViet\Module\aigateway\Gateway\Kernel;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Relay;

// Đường dẫn lấy thô từ địa chỉ gọi, để tên model hay mã có ký tự đặc biệt không bị cắt
$aigw_uri = rawurldecode(explode('?', (string) $_SERVER['REQUEST_URI'], 2)[0]);
$aigw_base = NV_BASE_SITEURL . (str_starts_with($aigw_uri, NV_BASE_SITEURL . 'aigw.php/') ? 'aigw.php/console' : 'console');
$aigw_path = str_starts_with($aigw_uri, $aigw_base . '/') ? substr($aigw_uri, strlen($aigw_base)) : '/';

$aigw_method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$aigw_is_api = str_starts_with($aigw_path, '/api/');

// Chỉ vài việc cần phiên PHP: đăng nhập, đăng xuất, captcha. Việc khác nhả khóa phiên để chạy song song
$aigw_uses_session = $aigw_is_api && (
    preg_match('#^/api/(user/(login|register|reset|auth)|verification|reset_password)(/|$)#', $aigw_path)
);
if ($aigw_uses_session) {
    require NV_ROOTDIR . '/includes/core/is_user.php';
} elseif (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$aigw_visitor = null;
if (defined('NV_IS_USER')) {
    $aigw_visitor = [
        'userid' => (int) $user_info['userid'],
        'logtime' => defined('NV_IS_ADMIN') ? 0 : (int) $user_info['current_login'],
        'admin' => defined('NV_IS_ADMIN'),
        'asked' => (int) $user_info['pass_reset_request'],
        'since' => (int) $user_info['pass_creation_time']
    ];
}

require NV_ROOTDIR . '/includes/core/user_functions.php';
if ($aigw_is_api) {
    // Hàm và ngôn ngữ của module users: kiểm tra tên, mật khẩu, ghi nhận đăng nhập
    $module_name = 'users';
    $module_data = $sys_mods['users']['module_data'];
    $module_file = $sys_mods['users']['module_file'];
    $module_info = $sys_mods['users'];
    $op = 'console';
    $array_op = [];
    $nv_Lang->loadModule($module_file);
    require NV_ROOTDIR . '/modules/users/functions.php';
}

$aigw_core = Core::ofSite($aigw_module);
$aigw_app = new Console\App(
    new Console\Req($nv_Request, $aigw_method, $aigw_path),
    $aigw_core,
    $client_info['clid'],
    $aigw_base,
    (float) $aigw_core->options->get('USDExchangeRate'),
    $aigw_visitor
);

if (ob_get_level()) {
    ob_end_clean();
}
if ($aigw_path === Relay::PLAYGROUND and $aigw_method === 'POST') {
    $aigw_player = $aigw_app->player();
    if ($aigw_player instanceof Console\Member) {
        (new Kernel($db, $aigw_core, $nv_Request))->play($aigw_player);
        $aigw_app->tick();
        exit();
    }
    $aigw_reply = $aigw_player;
} elseif ($aigw_is_api) {
    $aigw_reply = $aigw_app->run();
} elseif ($aigw_method !== 'GET' and $aigw_method !== 'HEAD') {
    $aigw_reply = Console\Reply::json(405, ['message' => 'Method not allowed', 'success' => false]);
} else {
    $aigw_reply = Console\Shell::page($aigw_app);
}
$aigw_reply->send();
$aigw_is_api && $aigw_app->tick();
