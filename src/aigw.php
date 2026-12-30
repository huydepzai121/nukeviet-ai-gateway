<?php

/**
 * NukeViet AI Gateway - điểm vào API
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 *
 * Đặt file này ở thư mục gốc của site (cùng chỗ với index.php).
 * Client gọi: https://site/aigw.php/v1/messages hoặc https://site/aigw/v1/messages (khi đã thêm rewrite)
 * Trình duyệt mở: https://site/console hoặc https://site/aigw.php/console
 */

define('NV_SYSTEM', true);
define('NV_REMOTE_API', true);
define('NV_AIGW_ENTRY', true);

define('NV_ROOTDIR', pathinfo(str_replace(DIRECTORY_SEPARATOR, '/', __FILE__), PATHINFO_DIRNAME));

// NukeViet tính đường dẫn gốc của site từ PHP_SELF, phần sau aigw.php làm sai kết quả
if (!empty($_SERVER['PATH_INFO'])) {
    $_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
}

require NV_ROOTDIR . '/includes/mainfile.php';

// Gateway không dùng session, nhả khóa session để các request chạy song song. Riêng /console tự nhả vì còn đăng nhập
if (!preg_match('#^/?console(/|$)#', (string) ($_SERVER['PATH_INFO'] ?? '') ?: (string) ($_GET['_p'] ?? '')) and session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

require NV_ROOTDIR . '/modules/aigateway/gateway.php';
