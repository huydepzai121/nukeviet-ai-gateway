<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

$module_version = [
    'name' => 'Wallet',
    'modfuncs' => 'main,pay,complete,money,exchange,historyexchange,recharge',
    'submenu' => 'main,money,exchange,historyexchange',
    'is_sysmod' => 1,
    'virtual' => 1,
    'version' => '5.0.00',
    'date' => 'Thursday, December 31, 2026 12:00:00 AM GMT+07:00',
    'author' => 'VINADES.,JSC <contact@vinades.vn>',
    'uploads_dir' => [$module_name],
    'note' => 'Quản lý tiền, thanh toán đơn hàng'
];
