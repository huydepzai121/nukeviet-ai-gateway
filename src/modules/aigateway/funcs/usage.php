<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

// Lượng dùng nằm trong nhật ký của giao diện console
nv_redirect_location(nv_aigw_console_url('usage-logs/common'));
