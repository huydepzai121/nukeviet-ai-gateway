<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

if (!defined('NV_IS_MOD_WALLET')) {
    exit('Stop!!!');
}

use NukeViet\Module\wallet\Shared\Paypal;

try {
    // Mã giao dịch của mỗi site khác nhau nên ghép thêm tokenkey để PayPal không báo trùng hóa đơn
    $url = (new Paypal($payment_config['clientid'], $payment_config['secret'], $payment_config['mode']))->create(
        $post['transaction_code'] . '-' . substr($post['tokenkey'], 0, 8),
        number_format((float) $post['money_net'], 2, '.', ''),
        $post['transaction_info'],
        NV_SERVER_NAME,
        $post['ReturnURL'],
        $post['ReturnURL'] . '&ucancel=1'
    );
} catch (RuntimeException $e) {
    $error = nv_htmlspecialchars($e->getMessage());
}
