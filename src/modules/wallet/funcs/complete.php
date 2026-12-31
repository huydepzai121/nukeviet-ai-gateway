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

use NukeViet\Module\wallet\Shared\Ledger;

$page_title = $nv_Lang->getModule('transaction1');
$nv_redirect = nv_url_rewrite(NV_BASE_SITEURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name . "&" . NV_OP_VARIABLE . "=money");
$nv_redirect_his = nv_url_rewrite(NV_BASE_SITEURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&" . NV_NAME_VARIABLE . "=" . $module_name . "&" . NV_OP_VARIABLE . "=historyexchange");

$payment = $nv_Request->get_title('payment', 'get', '');

// Kiểm tra cổng tồn tại
if (!isset($global_array_payments[$payment])) {
    redict_link($nv_Lang->getModule('pay_error_payport'), $nv_Lang->getModule('cart_back'), $nv_redirect);
}

// Kiểm tra file xử lý của cổng thanh toán
if (!file_exists(NV_ROOTDIR . "/modules/" . $module_file . "/payment/" . $payment . ".complete.php")) {
    redict_link($nv_Lang->getModule('pay_error_completeport'), $nv_Lang->getModule('cart_back'), $nv_redirect);
}

// Biến này đặt cùng tên với phần recharge để dễ quản lý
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
require_once NV_ROOTDIR . "/modules/" . $module_file . "/payment/" . $payment . ".complete.php";

// Nếu có lỗi thì thông báo lỗi
if (!empty($error)) {
    redict_link($error, $nv_Lang->getModule('cart_back'), $nv_redirect);
}

// Hủy bỏ giao dịch
if ($responseData['transaction_status'] < 0) {
    redict_link($nv_Lang->getModule('pay_user_cancel'), $nv_Lang->getModule('cart_back'), $nv_redirect);
}

// Lấy giao dịch đã lưu vào CSDL trước đó
$stmt = $db->prepare("SELECT * FROM " . $db_config['prefix'] . "_" . $module_data . "_transaction WHERE id = :id");
$stmt->bindParam(':id', $responseData['orderid'], PDO::PARAM_STR);
$stmt->execute();
$order_info = $stmt->fetch();
if (empty($order_info)) {
    redict_link($nv_Lang->getModule('transition_no_exists'), $nv_Lang->getModule('cart_back'), $nv_redirect);
}

/**
 * Đối với cổng thanh toán vnpay
 * Chỉ thông báo trạng thái giao dịch và không làm gì
 * Việc cập nhật do IPN đảm nhiệm
 */
if ($payment == 'vnpay') {
    // Thông báo thành công
    // Giao dịch hoàn toàn thành công, IPN đã cập nhật trước
    if ($responseData['transaction_status'] == 4 and $order_info['transaction_status'] == 4) {
        redict_link($nv_Lang->getModule('pay_save_ok_title'), $nv_Lang->getModule('pay_save_ok_body'), $nv_redirect);
    }
    // Giao dịch thành công, chờ IPN
    if ($responseData['transaction_status'] == 4) {
        if ($order_info['transaction_status'] == 0) {
            redict_link($nv_Lang->getModule('pay_save_ok_wait'), $nv_Lang->getModule('cart_back'), $nv_redirect);
        }
        redict_link($nv_Lang->getModule('pay_error_checkhash'), $nv_Lang->getModule('cart_back'), $nv_redirect);
    }
    // Sai checksum
    if ($responseData['transaction_status'] == 5) {
        redict_link($nv_Lang->getModule('pay_error_checkhash'), $nv_Lang->getModule('cart_back'), $nv_redirect);
    }
    // Các trạng thái khác
    $transaction_status = isset($global_array_transaction_status[$responseData['transaction_status']]) ? $global_array_transaction_status[$responseData['transaction_status']] : 'N/A';
    redict_link($nv_Lang->getModule('pay_info_response') . ' ' . $transaction_status, $nv_Lang->getModule('cart_back'), $nv_redirect);
}

// Giao dịch đã được xử lý
if ($order_info['transaction_status'] != 0) {
    redict_link($nv_Lang->getModule('pay_error_tranisprocessed'), $nv_Lang->getModule('cart_back'), $nv_redirect);
}

try {
    $settled = nv_wallet_ledger()->settle((int) $order_info['id'], $payment, (int) $responseData['transaction_status'], $responseData, $responseData['amount'] ?? null);
    $nv_Cache->delMod($module_name);
} catch (Throwable $e) {
    trigger_error($e->getMessage());
    redict_link($nv_Lang->getModule('payclass_error_save_transaction'), $nv_Lang->getModule('cart_back'), $nv_redirect);
}
if ($settled == Ledger::DONE) {
    redict_link($nv_Lang->getModule('pay_error_tranisprocessed'), $nv_Lang->getModule('cart_back'), $nv_redirect);
}
if ($settled == Ledger::NOT_FOUND) {
    redict_link($nv_Lang->getModule('transition_no_exists'), $nv_Lang->getModule('cart_back'), $nv_redirect);
}
if ($settled == Ledger::BAD_AMOUNT) {
    $responseData['transaction_status'] = 6;
}

// Gửi email thông báo trạng thái giao dịch
if (!empty($module_config[$module_name]['accountants_emails']) and (
    (!empty($row_payment['active_completed_email']) and $responseData['transaction_status'] == 4) or (!empty($row_payment['active_incomplete_email']) and $responseData['transaction_status'] != 4)
)) {
    $accountants_emails = array_filter(array_unique(array_map("trim", explode(',', $module_config[$module_name]['accountants_emails']))));

    $email_order_code = empty($order_info['order_id']) ? sprintf('GD%010s', $order_info['id']) : sprintf('WP%010s', $order_info['id']);
    $email_created_time = nv_date('H:i d/m/Y', $order_info['created_time']);
    $email_customer_name = $nv_Lang->getModule('email_notice_visitor');
    if (!empty($order_info['customer_id'])) {
        $customer_db = $db->query("SELECT username, first_name, last_name FROM " . NV_USERS_GLOBALTABLE . " WHERE userid=" . $order_info['customer_id'])->fetch();
        if (!empty($customer_db)) {
            $email_customer_name = nv_show_name_user($customer_db['first_name'], $customer_db['last_name'], $customer_db['username']) . ' (' . $customer_db['username'] . ')';
        }
    }
    $email_money = get_display_money($order_info['money_net']) . ' ' . $order_info['money_unit'];
    $email_status = isset($global_array_transaction_status[$responseData['transaction_status']]) ? $global_array_transaction_status[$responseData['transaction_status']] : 'N/A';
    $email_url_admin = NV_MY_DOMAIN . NV_BASE_ADMINURL . "index.php?" . NV_LANG_VARIABLE . "=" . NV_LANG_DATA . "&amp;" . NV_NAME_VARIABLE . "=" . $module_name . "&amp;" . NV_OP_VARIABLE . "=viewtransaction&amp;id=" . $order_info['id'];

    $messages = sprintf($nv_Lang->getModule('email_notice_transaction1'), $email_order_code, $email_created_time, $email_customer_name, $email_money, $email_status, $order_info['customer_name'], $order_info['customer_email'], $order_info['customer_phone'], $order_info['customer_address'], $order_info['customer_info'], $payment, $email_url_admin, $email_url_admin);
    foreach ($accountants_emails as $email) {
        nv_sendmail([$global_config['site_name'], $global_config['site_email']], $email, $nv_Lang->getModule('email_notice_transaction0'), $messages);
    }
}

// Nếu thanh toán hoàn tất thì cập nhật tài khoản và thông báo
if ($responseData['transaction_status'] == 4) {
    redict_link($nv_Lang->getModule('pay_save_ok_title'), $nv_Lang->getModule('pay_save_ok_body'), $nv_redirect);
}

// Thông báo trạng thái hiện tại
if ($responseData['transaction_status'] != 4) {
    // Giao dịch chưa thành công thì chuyển về trang lịch sử thanh toán để xem
    $nv_redirect = $nv_redirect_his;
}
if ($payment == 'manual' or $payment == 'ATM' or $payment == 'VietQR') {
    $message = $payment_config['completemessage'];
} else {
    $transaction_status = isset($global_array_transaction_status[$responseData['transaction_status']]) ? $global_array_transaction_status[$responseData['transaction_status']] : 'N/A';
    $message = $nv_Lang->getModule('pay_info_response') . ' ' . $transaction_status;
}
redict_link($message, $nv_Lang->getModule('cart_back'), $nv_redirect);
