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
use NukeViet\Module\aigateway\Shared\Billing;
use NukeViet\Module\aigateway\Shared\Settings;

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

$aigw_table = $db_config['prefix'] . '_' . $sys_mods[$aigw_module]['module_data'];
$aigw_config = Settings::load($db, $aigw_table);
$aigw_rate = max((float) $aigw_config['usd_rate'], 0.000001);
$aigw_sql = new Console\Sql($db);
$aigw_app = new Console\App(
    new Console\Req($nv_Request, $aigw_method, $aigw_path),
    $aigw_sql,
    new Console\Options($aigw_sql, $aigw_table, $crypt, (string) $global_config['site_name'], rtrim(NV_MY_DOMAIN . NV_BASE_SITEURL, '/'), $aigw_rate),
    new Billing($db, $aigw_table, $aigw_config, $db_config['prefix']),
    $aigw_table,
    NV_USERS_GLOBALTABLE,
    $client_info['clid'],
    (string) $sys_mods[$aigw_module]['admins'],
    $aigw_base,
    $aigw_rate,
    $aigw_visitor
);

if (ob_get_level()) {
    ob_end_clean();
}
if ($aigw_is_api) {
    $aigw_reply = $aigw_app->run();
} elseif ($aigw_method !== 'GET' and $aigw_method !== 'HEAD') {
    $aigw_reply = Console\Reply::json(405, ['message' => 'Method not allowed', 'success' => false]);
} else {
    $aigw_reply = Console\Shell::page($aigw_app);
}
$aigw_reply->send();
