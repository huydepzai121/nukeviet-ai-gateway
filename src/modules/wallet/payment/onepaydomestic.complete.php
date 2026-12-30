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

$request = nv_wallet_query();
$signed = '';
foreach ($request as $key => $value) {
    if ($key != 'vpc_SecureHash' and $value !== '' and (str_starts_with($key, 'vpc_') or str_starts_with($key, 'user_'))) {
        $signed .= ($signed === '' ? '' : '&') . $key . '=' . $value;
    }
}
$code = $request['vpc_TxnResponseCode'] ?? '';
$secret = $payment_config['secure_secret'];
$valid = (ctype_xdigit($secret) and strlen($secret) % 2 == 0);

if (!$valid or $code === '' or $code === '7' or !hash_equals(strtoupper(hash_hmac('SHA256', $signed, pack('H*', $secret))), strtoupper($request['vpc_SecureHash'] ?? ''))) {
    $error = $nv_Lang->getModule('pay_error_checkhash');
} else {
    $order_code = $request['vpc_OrderInfo'] ?? '';

    // Chuẩn hóa dữ liệu trả về để xử lý
    $responseData['ordertype'] = preg_match('/^GD/', $order_code) ? 'recharge' : 'pay';
    $responseData['orderid'] = intval(str_replace(['GD', 'WP'], '', $order_code));
    $responseData['transaction_id'] = (string) intval($request['vpc_TransactionNo'] ?? 0);
    $responseData['transaction_time'] = NV_CURRENTTIME;
    $responseData['amount'] = floatval($request['vpc_Amount'] ?? 0) / 100;
    // Mã giao dịch gửi sang OnePay, dùng để vấn tin QueryDR sau này
    $responseData['transaction_data'] = nv_base64_encode(serialize(['vpc_MerchTxnRef' => nv_htmlspecialchars($request['vpc_MerchTxnRef'] ?? '')]));
    // 0 là thành công, 99 là khách hủy
    $responseData['transaction_status'] = $code === '0' ? 4 : ($code === '99' ? -1 : 3);
}
