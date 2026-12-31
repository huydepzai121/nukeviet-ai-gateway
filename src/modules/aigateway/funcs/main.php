<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

// Trang chủ của cổng là giao diện console. Module wallet đưa người vừa trả tiền mua gói về đây với page=wallet
nv_redirect_location(nv_aigw_console_url($nv_Request->get_title('page', 'get', '') === 'wallet' ? 'wallet' : ''));
