<?php

/**
 * NukeViet AI Gateway - điểm vào API
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 *
 * Đặt file này ở thư mục gốc của site (cùng chỗ với index.php).
 * Client gọi: https://site/aigw.php/v1/messages hoặc https://site/aigw/v1/messages (khi đã thêm rewrite)
 */

define('NV_SYSTEM', true);
define('NV_REMOTE_API', true);
define('NV_AIGW_ENTRY', true);

define('NV_ROOTDIR', pathinfo(str_replace(DIRECTORY_SEPARATOR, '/', __FILE__), PATHINFO_DIRNAME));

require NV_ROOTDIR . '/includes/mainfile.php';

// Gateway không dùng session, nhả khóa session để các request chạy song song
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

require NV_ROOTDIR . '/modules/aigateway/gateway.php';
