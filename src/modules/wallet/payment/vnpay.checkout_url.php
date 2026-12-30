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

// VNPAY phiên bản 2.1.0: ký HMAC-SHA512 trên chuỗi tham số đã mã hóa URL và xếp theo tên
$inputData = [
    'vnp_Version' => '2.1.0',
    'vnp_TmnCode' => $payment_config['vnp_TmnCode'],
    'vnp_Amount' => (string) round($post['money_net'] * 100), // Số tiền thực nhân với 100
    'vnp_Command' => 'pay',
    'vnp_CreateDate' => (new DateTime('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('YmdHis'),
    'vnp_CurrCode' => 'VND',
    'vnp_IpAddr' => $client_info['ip'],
    'vnp_Locale' => NV_LANG_INTERFACE == 'vi' ? 'vn' : 'en',
    'vnp_OrderInfo' => trim(preg_replace('/[^a-zA-Z0-9]+/', ' ', nv_substr(nv_EncString($post['transaction_info']), 0, 255))), // Không dấu, không ký tự đặc biệt
    'vnp_OrderType' => 'other',
    'vnp_ReturnUrl' => $post['ReturnURL'],
    'vnp_TxnRef' => $post['transaction_code'] // Mã đơn hàng
];
ksort($inputData);
$query = http_build_query($inputData);
$url = $payment_config['vnp_Url'] . '?' . $query . '&vnp_SecureHash=' . hash_hmac('sha512', $query, $payment_config['vnp_HashSecret']);
