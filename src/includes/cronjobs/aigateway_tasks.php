<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_MAINFILE') or !defined('NV_IS_CRON')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Console\App;
use NukeViet\Module\aigateway\Relay\Core;

/**
 * Việc nền của module AI Gateway: theo dõi tác vụ video, thử kênh theo lịch, dọn dữ liệu cũ, gửi thông báo.
 * Không có cron thì các việc này chỉ chạy khi có người gọi API hoặc mở console
 *
 * @return bool
 */
function cron_aigateway_tasks()
{
    global $sys_mods, $nv_Request;

    foreach ($sys_mods as $title => $mod) {
        if ($mod['module_file'] === 'aigateway') {
            App::background(Core::ofSite($title), $nv_Request)->tick();
            break;
        }
    }

    return true;
}
