<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

if (!defined('NV_IS_MOD_WALLET') or !defined('NV_IS_SEPAY_FORM')) {
    exit('Stop!!!');
}

$post['to_account'] = nv_substr($nv_Request->get_title('to_account', 'post', ''), 0, 250);
$post['transaction_data'] = '';

if (empty($post['to_account']) or !in_array($post['to_account'], $payment_config['account_no'], true)) {
    $sepay_error = $nv_Lang->getModule('atm_error_toacc1');
}
