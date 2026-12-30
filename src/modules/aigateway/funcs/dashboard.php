<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

// Tổng quan nằm trong giao diện console
nv_redirect_location(nv_aigw_console_url('dashboard'));
