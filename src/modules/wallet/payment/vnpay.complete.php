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

$request = array_filter(nv_wallet_query(), function ($key) {
    return str_starts_with($key, 'vnp_');
}, ARRAY_FILTER_USE_KEY);
$vnp_SecureHash = $request['vnp_SecureHash'] ?? '';
$signed = array_diff_key($request, ['vnp_SecureHashType' => 1, 'vnp_SecureHash' => 1]);
ksort($signed);
$secureHash = hash_hmac('sha512', http_build_query($signed), $payment_config['vnp_HashSecret']);

$vnp_TxnRef = $request['vnp_TxnRef'] ?? '';

// Loại giao dịch
$responseData['ordertype'] = (preg_match('/^GD/', $vnp_TxnRef) ? 'recharge' : 'pay');

// ID giao dịch nếu nạp tiền hoặc là ID đơn hàng nếu thanh toán cho các module khác
$responseData['orderid'] = intval(str_replace(['GD', 'WP'], '', $vnp_TxnRef));

// Mã giao dịch trên cổng thanh toán
$responseData['transaction_id'] = nv_htmlspecialchars($request['vnp_TransactionNo'] ?? '');

// Thời gian giao dịch trên hệ thống, VNPAY luôn dùng giờ Việt Nam
$payDate = DateTime::createFromFormat('YmdHis', $request['vnp_PayDate'] ?? '', new DateTimeZone('Asia/Ho_Chi_Minh'));
$responseData['transaction_time'] = $payDate ? $payDate->getTimestamp() : NV_CURRENTTIME;

// Số tiền giao dịch
$responseData['amount'] = floatval($request['vnp_Amount'] ?? 0) / 100;

// Lưu lại một số thông tin giao dịch khác
$responseData['transaction_data'] = serialize([
    'code' => nv_htmlspecialchars($request['vnp_ResponseCode'] ?? ''),
    'bankcode' => nv_htmlspecialchars($request['vnp_BankCode'] ?? ''),
    'bankcodeTranNo' => nv_htmlspecialchars($request['vnp_BankTranNo'] ?? '')
]);

if (empty($payment_config['vnp_HashSecret']) or !hash_equals($secureHash, strtolower($vnp_SecureHash))) {
    // Sai HASH
    $responseData['transaction_status'] = 5;
} elseif (($request['vnp_ResponseCode'] ?? '') === '00' and ($request['vnp_TransactionStatus'] ?? '00') === '00') {
    // Thành công
    $responseData['transaction_status'] = 4;
} else {
    $responseData['transaction_status'] = 3;
}
