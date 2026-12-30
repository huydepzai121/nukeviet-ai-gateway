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

/*
 * Ghi log request
 */
try {
    $array_insert = [
        'userid' => defined('NV_IS_USER') ? $user_info['userid'] : 0,
        'log_ip' => NV_CLIENT_IP,
        'log_data' => [],
        'request_method' => isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '',
        'user_agent' => NV_USER_AGENT
    ];
    if ($query = nv_wallet_query()) {
        $array_insert['log_data']['get'] = $query;
    }
    if (($body = (string) file_get_contents('php://input')) !== '') {
        $array_insert['log_data']['post'] = nv_substr($body, 0, 60000);
    }
    $array_insert['log_data'] = json_encode($array_insert['log_data']);
    $sql = "INSERT INTO " . $db_config['prefix'] . "_" . $module_data . "_ipn_logs (
        userid, log_ip, log_data, request_method, request_time, user_agent
    ) VALUES (
        :userid, :log_ip, :log_data, :request_method, " . NV_CURRENTTIME . ", :user_agent
    )";
    $sth = $db->prepare($sql);
    $sth->bindParam(':userid', $array_insert['userid'], PDO::PARAM_INT);
    $sth->bindParam(':log_ip', $array_insert['log_ip'], PDO::PARAM_STR);
    $sth->bindParam(':log_data', $array_insert['log_data'], PDO::PARAM_STR, strlen($array_insert['log_data']));
    $sth->bindParam(':request_method', $array_insert['request_method'], PDO::PARAM_STR);
    $sth->bindParam(':user_agent', $array_insert['user_agent'], PDO::PARAM_STR, strlen($array_insert['user_agent']));
    $sth->execute();
    unset($array_insert, $sth);
} catch (Exception $exception) {
    trigger_error(print_r($exception, true));
}

$payment = $nv_Request->get_title('payment', 'get', '');
if (!isset($global_array_payments[$payment]) or !file_exists(NV_ROOTDIR . '/modules/' . $module_file . '/payment/' . $payment . '.ipn_get.php')) {
    nv_redirect_location(NV_BASE_SITEURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name);
}

// Các biến dùng cho cổng thanh toán
$row_payment = $global_array_payments[$payment];
$payment_config = unserialize(nv_base64_decode($row_payment['config']));
$payment_config['paymentname'] = $row_payment['paymentname'];
$payment_config['domain'] = $row_payment['domain'];

// Nếu có lỗi thì đặt vào biến này
$error = '';

// Dữ liệu trả về đặt vào biến này
$responseData = [
    'ordertype' => '', // Kiểu giao dịch: pay là thanh toán các đơn hàng khác, recharge là nạp tiền vào ví
    'orderid' => '', // Kiểu text, ID của giao dịch được lưu trước vào CSDL dùng để cập nhật thanh toán
    'transaction_id' => '', // Kiểu text, ID giao dịch trên cổng thanh toán
    'transaction_status' => 0, // Kiểu số, trạng thái giao dịch quy chuẩn
    'transaction_time' => 0, // Kiểu số, thời gian giao dịch
    'transaction_data' => '' // Kiểu text, có thể là serialize array
];

// Gọi file xử lý dữ liệu trả về
require NV_ROOTDIR . "/modules/" . $module_file . "/payment/" . $payment . ".ipn_get.php";

// Thông tin trả về để cổng thanh toán xử lý tiếp (Xuất thông tin cho bên cổng thanh toán)
/**
 * Quy chuẩn:
 * 99 -> Lỗi không xác định
 * 0 => Không tìm thấy giao dịch trong CSDL
 * 1 => Giao dịch đã được xử lý trước đó
 * 2 => Không thể cập nhật trạng thái giao dịch
 * 4 => Cập nhật trạng thái giao dịch thành công
 * 5 => Số tiền Không hợp lệ
 */
$walletReturnCode = 99;

// Nạp ví hay thanh toán đơn hàng đều ghi nhận qua sổ của module, gọi lặp lại không cộng tiền hai lần
try {
    $walletReturnCode = nv_wallet_ledger()->settle((int) $responseData['orderid'], $payment, (int) $responseData['transaction_status'], $responseData, $responseData['amount'] ?? null);
    $nv_Cache->delMod($module_name);
} catch (Throwable $exception) {
    trigger_error($exception->getMessage());
    $walletReturnCode = 2;
}

// Gọi file trả kết quả cho cổng thanh toán
if (file_exists(NV_ROOTDIR . '/modules/' . $module_file . '/payment/' . $payment . '.ipn_res.php')) {
    require NV_ROOTDIR . "/modules/" . $module_file . "/payment/" . $payment . ".ipn_res.php";
}

nv_redirect_location(NV_BASE_SITEURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name);
