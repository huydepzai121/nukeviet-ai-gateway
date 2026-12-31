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

if ($nv_Request->get_int('ucancel', 'get', 0)) {
    // Khách bấm hủy bên PayPal
    $responseData['transaction_status'] = -1;
} else {
    try {
        // Orders v2 trả về ID đơn hàng qua tham số token, lúc này mới thật sự thu tiền
        $order = (new Paypal($payment_config['clientid'], $payment_config['secret'], $payment_config['mode']))->capture($nv_Request->get_title('token', 'get', ''));
        $unit = $order['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? [];
        $code = (string) ($capture['custom_id'] ?? $unit['custom_id'] ?? '');

        if (empty($capture) or !preg_match('/^(GD|WP)([0-9]{10})\-/', $code, $m)) {
            $error = 'PayPal: Capture info is null';
        } else {
            $responseData['ordertype'] = $m[1] == 'GD' ? 'recharge' : 'pay';
            $responseData['orderid'] = intval($m[2]);
            $responseData['transaction_id'] = (string) $capture['id'];
            $responseData['transaction_time'] = strtotime((string) ($capture['create_time'] ?? '')) ?: NV_CURRENTTIME;
            $responseData['amount'] = ($capture['amount']['currency_code'] ?? '') == 'USD' ? (float) $capture['amount']['value'] : 0.0;

            $fee = $capture['seller_receivable_breakdown']['paypal_fee'] ?? [];
            $payer = $order['payer'] ?? $order['payment_source']['paypal'] ?? [];
            $responseData['transaction_data'] = serialize([
                'paymentId' => (string) ($order['id'] ?? ''),
                'paymentCreateTime' => (string) ($order['create_time'] ?? ''),
                'paymentUpdateTime' => (string) ($order['update_time'] ?? ''),
                'transactionFee' => trim(($fee['value'] ?? '') . ' ' . ($fee['currency_code'] ?? '')),
                'payerEmail' => (string) ($payer['email_address'] ?? ''),
                'payerFirstName' => (string) ($payer['name']['given_name'] ?? ''),
                'payerLastName' => (string) ($payer['name']['surname'] ?? ''),
                'payerCountryCode' => (string) ($payer['address']['country_code'] ?? '')
            ]);

            $status = strtoupper((string) ($capture['status'] ?? ''));
            if ($status == 'COMPLETED') {
                $responseData['transaction_status'] = 4;
            } elseif ($status == 'PENDING') {
                // PayPal tạm giữ
                $responseData['transaction_status'] = 2;
            } else {
                $responseData['transaction_status'] = 3;
            }
        }
    } catch (RuntimeException $e) {
        $error = nv_htmlspecialchars($e->getMessage());
    }
}
