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

use NukeViet\Module\wallet\Shared\Offer;
use NukeViet\Module\wallet\Shared\VietQr;

$payment = isset($array_op[1]) ? $array_op[1] : '';

$page_url = NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=' . $module_name . '&amp;' . NV_OP_VARIABLE . '=' . $op . '/' . $payment;

$request_recharge = [];
// Nạp custom từ url dạng amount=100000-VND
$request_recharge['pay_amount'] = nv_substr($nv_Request->get_title('amount', 'get', ''), 0, 100);
// Chọn số tài khoản nhận ATM, SePay
$request_recharge['atm_account_no'] = nv_substr($nv_Request->get_title('no', 'get', ''), 0, 50);
// Message nạp ATM, SePay
$request_recharge['atm_info'] = nv_substr($nv_Request->get_title('i', 'get', ''), 0, 25);
// Message nạp chung
$request_recharge['info'] = nv_substr($nv_Request->get_title('info', 'get', ''), 0, 250);

if (!empty($request_recharge['pay_amount'])) {
    $page_url .= '&amp;amount=' . urlencode($request_recharge['pay_amount']);
}
if (!empty($request_recharge['atm_account_no'])) {
    $page_url .= '&amp;no=' . urlencode($request_recharge['atm_account_no']);
}
if (!empty($request_recharge['atm_info'])) {
    $page_url .= '&amp;i=' . urlencode($request_recharge['atm_info']);
}
if (!empty($request_recharge['info'])) {
    $page_url .= '&amp;info=' . urlencode($request_recharge['info']);
}
// Lời mời nạp của module khác, số tiền đã định sẵn
$offer_text = $nv_Request->get_string('offer', 'post,get', '');
$offer = null;
if (preg_match('/^[A-Za-z0-9_\-]+\.[a-f0-9]{64}$/', $offer_text)) {
    $page_url .= '&amp;offer=' . $offer_text;
    if (defined('NV_IS_USER')) {
        $offer = Offer::read($offer_text, (int) $user_info['userid'], $payment);
    }
}
$canonicalUrl = getCanonicalUrl($page_url);

if (!isset($global_array_payments[$payment])) {
    nv_redirect_location(NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=' . $module_name);
}

// Nạp qua các cổng thanh toán, cần yêu cầu đăng nhập thành viên
$row_payment = $global_array_payments[$payment];
$row_payment['currency_support'] = explode(',', $row_payment['currency_support']);
$payment_config = unserialize(nv_base64_decode($row_payment['config']));
$payment_config['paymentname'] = $row_payment['paymentname'];
$payment_config['domain'] = $row_payment['domain'];

if (in_array($payment, ['ATM', 'VietQR', 'sepay'])) {
    $payment_config['account_no'] = empty($payment_config['account_no']) ? [] : array_map('trim', explode(',', $payment_config['account_no']));
    $payment_config['account_name'] = empty($payment_config['account_no']) ? [] : array_map('trim', explode(',', $payment_config['account_name']));
    $payment_config['acq_id'] = empty($payment_config['account_no']) ? [] : array_map('trim', explode(',', $payment_config['acq_id']));
}
if ($payment == 'sepay') {
    $payment_config['bank_branch'] = empty($payment_config['account_no']) ? [] : array_map('trim', explode(';', $payment_config['bank_branch']));
}

$post = [];

if (!defined('NV_IS_USER')) {
    $linkdirect = NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=users&amp;' . NV_OP_VARIABLE . '=login&nv_redirect=' . nv_redirect_encrypt(str_replace('&amp;', '&', nv_url_rewrite($page_url, true)));
    $contents = nv_theme_alert($nv_Lang->getModule('no_account'), $nv_Lang->getModule('payment_login'), 'info', $linkdirect, $nv_Lang->getModule('payment_login_wait'));
    include NV_ROOTDIR . '/includes/header.php';
    echo nv_site_theme($contents);
    include NV_ROOTDIR . '/includes/footer.php';
}

/**
 * Xác định loại tiền mà cổng này hỗ trợ nạp
 * Nếu cổng này không cho nạp tùy ý thì chỉ lấy ra những loại tiền có cấu hình mốc nạp
 */
$array_money_unit = [];
foreach ($row_payment['currency_support'] as $currency) {
    if (isset($global_array_money_sys[$currency]) and (!empty($row_payment['allowedoptionalmoney']) or !empty($module_config[$module_name]['minimum_amount'][$currency]))) {
        $array_money_unit[$currency] = $currency;
    }
}
if (!empty($offer)) {
    $array_money_unit = in_array($offer['unit'], $row_payment['currency_support'], true) ? [$offer['unit'] => $offer['unit']] : [];
}
if (empty($array_money_unit)) {
    $redict_link = nv_url_rewrite(NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=' . $module_name, true);
    redict_link($nv_Lang->getModule('recharge_error_message'), $nv_Lang->getModule('recharge_error_message_back'), $redict_link);
}

$error = '';
$checkss = $nv_Request->get_title('checkss', 'post', '');

// Lấy một số thông tin ngân hàng khi nạp API
$array_banks = [];
$is_vietqr = false;
if (in_array($payment, ['ATM', 'VietQR', 'sepay']) and !empty($payment_config['acq_id']) and !empty($payment_config['account_no']) and !empty($payment_config['account_name'])) {
    $is_vietqr = true;
    $array_banks = nv_wallet_banks();
}

// Submit form nạp
if (csrf_check($checkss, 'wallet_recharge_' . $payment)) {
    $post['customer_name'] = $nv_Request->get_title('customer_name', 'post', '');
    $post['customer_email'] = $nv_Request->get_title('customer_email', 'post', '');
    $post['customer_phone'] = $nv_Request->get_title('customer_phone', 'post', '');
    $post['customer_address'] = $nv_Request->get_title('customer_address', 'post', '');
    $post['customer_info'] = '';

    $post['transaction_info'] = $nv_Request->get_title('transaction_info', 'post', '');
    $post['check_term'] = $nv_Request->get_int('check_term', 'post, get', 0);

    $captcha_error = nv_wallet_captcha_error();

    $post['money_amount'] = $nv_Request->get_title('money_amount', 'post', '');
    $post['money_other'] = $nv_Request->get_title('money_other', 'post', '');

    if (sizeof($array_money_unit) == 1) {
        $post['money_unit'] = current($array_money_unit);
    } else {
        $post['money_unit'] = $nv_Request->get_title('money_unit', 'post', '');
        if (!isset($array_money_unit[$post['money_unit']])) {
            $post['money_unit'] = '';
        }
    }

    $money_amount = floatval(str_replace(array(' ', ','), '', $post['money_amount']));
    if ($post['money_unit'] == 'VND') {
        $money_amount = intval($money_amount);
    }
    $money_other = floatval(str_replace(array(' ', ','), '', $post['money_other']));
    if ($post['money_unit'] == 'VND') {
        $money_other = intval($money_other);
    }
    if (!empty($offer)) {
        $money_amount = $offer['pay'];
        $money_other = 0;
    }
    $post['money_amount'] = $money_amount;
    $post['money_other'] = $money_other;

    $money = empty($post['money_amount']) ? $post['money_other'] : $post['money_amount'];

    $check_valid_email = nv_check_valid_email($post['customer_email']);

    if (empty($post['customer_name'])) {
        $post['customer_name'] = $user_info['username'];
    }

    // Kiểm tra mức tiền nhỏ nhất
    $minimum_amount = !empty($module_config[$module_name]['minimum_amount'][$post['money_unit']]) ? explode(',', $module_config[$module_name]['minimum_amount'][$post['money_unit']] ?? '') : array();
    $minimum_amount = (empty($minimum_amount) or !empty($offer)) ? 0 : $minimum_amount[0];

    // Xử lý form và lỗi đối với cổng thanh toán ATM, VietQR
    $atm_error = $vietrq_error = $sepay_error = '';
    if ($payment == 'ATM') {
        define('NV_IS_ATM_FORM', true);
        require NV_ROOTDIR . '/modules/' . $module_file . '/payment/' . $payment . '.form.php';
    } elseif ($payment == 'VietQR') {
        define('NV_IS_VIETQR_FORM', true);
        require NV_ROOTDIR . '/modules/' . $module_file . '/payment/' . $payment . '.form.php';
    } elseif ($payment == 'sepay') {
        define('NV_IS_SEPAY_FORM', true);
        require NV_ROOTDIR . '/modules/' . $module_file . '/payment/' . $payment . '.form.php';
    } else {
        $post['transaction_data'] = '';
    }

    // Gọi API lấy mã VietQR
    if ($is_vietqr and $nv_Request->get_title('getvietqrcode', 'post', '') === sha1($row_payment['payment'] . NV_CHECK_SESSION)) {
        $respon = [
            'message' => 'error!',
            'success' => 0,
            'img' => []
        ];

        // Kiểm tra ngân hàng
        if (!empty($vietrq_error)) {
            $respon['message'] = $vietrq_error;
        } elseif ($money <= 0 or ($minimum_amount > 0 and $money < $minimum_amount)) {
            if ($minimum_amount > 0) {
                $respon['message'] = sprintf($nv_Lang->getModule('error_money_recharge1'), get_display_money($minimum_amount) . ' ' . $post['money_unit']);
            } else {
                $respon['message'] = $nv_Lang->getModule('error_money_recharge');
            }
        } elseif (strlen(strval($money)) > 13) {
            $respon['message'] = $nv_Lang->getModule('atm_money_amount_true3');
        } else {
            $respon['success'] = 1;
            $respon['img'] = VietQr::image(VietQr::payload($payment_config['acq_id'][$post['atm_acq']], $payment_config['account_no'][$post['atm_acq']], (int) $money, nv_ucfirst(substr(str_replace('-', ' ', change_alias($post['transaction_info'])), 0, 25))));
        }

        nv_jsonOutput($respon);
    }

    if (!empty($post['customer_email']) and !empty($check_valid_email)) {
        $error = $check_valid_email;
    } elseif (empty($post['money_unit'])) {
        $error = $nv_Lang->getModule('payclass_error_money_unit');
    } elseif ($money <= 0 or ($minimum_amount > 0 and $money < $minimum_amount)) {
        if ($minimum_amount > 0) {
            $error = sprintf($nv_Lang->getModule('error_money_recharge1'), get_display_money($minimum_amount) . ' ' . $post['money_unit']);
        } else {
            $error = $nv_Lang->getModule('error_money_recharge');
        }
    } elseif (!empty($atm_error)) {
        $error = $atm_error;
    } elseif (!empty($sepay_error)) {
        $error = $sepay_error;
    } elseif ($post['check_term'] != 1 and !empty($row_payment['term'])) {
        $error = $nv_Lang->getModule('error_check_term');
    } elseif (!empty($captcha_error)) {
        $error = $captcha_error;
    } else {
        $money = get_db_money($money, $post['money_unit']);
        $post['customer_id'] = $post['userid'] = $user_info['userid'];
        $post['money_total'] = empty($offer) ? $money : $offer['get']; // Số tiền sẽ cộng vào tài khoản thành viên
        $post['money_net'] = $money; // Số tiền thành viên thực hiện nạp
        $post['money_discount'] = 0; // Phí chi trả cho cổng thanh toán, dịch vụ....
        $post['money_revenue'] = $money; // Lợi nhuận thu được

        /**
         * Phí giao dịch
         */
        $post['money_discount'] = get_db_money($row_payment['discount_transaction'] + (($row_payment['discount'] * $post['money_net']) / 100), $post['money_unit']);
        $post['money_revenue'] = get_db_money($post['money_net'] - $post['money_discount'], $post['money_unit']);
        if (isset($module_config[$module_name]['recharge_rate'][$post['money_unit']])) {
            $post['money_total'] = $post['money_total'] * $module_config[$module_name]['recharge_rate'][$post['money_unit']]['r'] / $module_config[$module_name]['recharge_rate'][$post['money_unit']]['s'];
            $post['money_total'] = get_db_money($post['money_total'], $post['money_unit']);
        }

        // Tạo ngẫu nhiên một khóa xem như là Private key để tính checksum
        $post['tokenkey'] = md5($global_config['sitekey'] . $post['userid'] . NV_CURRENTTIME . $post['customer_id'] . $post['money_net'] . $post['money_unit'] . $payment . nv_genpass());

        // Thông tin giao dịch mặc định nếu khách không nhập
        if (empty($post['transaction_info'])) {
            $post['transaction_info'] = sprintf($nv_Lang->getModule('note_pay_gate'), $payment);
        }

        // Xử lý trước khi lưu CSDL
        if ($payment == 'ATM') {
            require NV_ROOTDIR . '/modules/' . $module_file . '/payment/' . $payment . '.presave.php';
        } elseif ($payment == 'VietQR') {
            require NV_ROOTDIR . '/modules/' . $module_file . '/payment/' . $payment . '.presave.php';
        } elseif ($payment == 'sepay') {
            require NV_ROOTDIR . '/modules/' . $module_file . '/payment/' . $payment . '.presave.php';
        }

        // Lưu vào giao dịch (Giao dịch này là chưa thanh toán, sau này thanh toán nếu thành công hay thất bại sẽ cập nhật lại chỗ này)
        $post['id'] = $db->insert_id("INSERT INTO " . $db_config['prefix'] . "_" . $module_data . "_transaction (
            created_time, status, money_unit, money_total, money_net, money_discount, money_revenue, userid, adminid, customer_id, customer_name,
            customer_email, customer_phone, customer_address, customer_info, transaction_id, transaction_type, transaction_status, transaction_time,
            transaction_info, transaction_data, payment, provider, tokenkey
        ) VALUES (
            " . NV_CURRENTTIME . ", 1, " . $db->quote($post['money_unit']) . ", " . $post['money_total'] . ", " . $post['money_net'] . ", " . $post['money_discount'] . ",
            " . $post['money_revenue'] . ", " . $post['userid'] . ", 0, " . $post['customer_id'] . ", " . $db->quote($post['customer_name']) . ",
            " . $db->quote($post['customer_email']) . ", " . $db->quote($post['customer_phone']) . ", " . $db->quote($post['customer_address']) . ",
            " . $db->quote($post['customer_info']) . ", '', -1, 0, 0, " . $db->quote($post['transaction_info']) . ", " . $db->quote($post['transaction_data']) . ",
            " . $db->quote($payment) . ", '', " . $db->quote($post['tokenkey']) . "
        )", 'id');

        if (empty($post['id'])) {
            $error = $nv_Lang->getModule('payclass_error_save_transaction');
        } else {
            // Noi dung gui cho cong thanh toan
            $post['transaction_code'] = sprintf('GD%010s', $post['id']);
            $post['transaction_info'] = sprintf($nv_Lang->getModule('transaction_info'), $post['transaction_code'], NV_SERVER_NAME);
            $post['ReturnURL'] = NV_MY_DOMAIN . nv_url_rewrite(NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=' . $module_name . '&' . NV_OP_VARIABLE . '=complete&payment=' . $payment, true);

            $url = '';
            $error = '';
            require_once NV_ROOTDIR . '/modules/' . $module_file . '/payment/' . $payment . '.checkout_url.php';

            // Nếu có lỗi thì thông báo lỗi
            if (!empty($error)) {
                redict_link($error, $nv_Lang->getModule('cart_back'), NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=' . $module_name);
            }

            if (empty($url)) {
                $url = NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=' . $module_name;
            }
            nv_wallet_goto($url);
        }
    }
} else {
    $post['customer_name'] = $user_info['full_name'];
    $post['customer_email'] = $user_info['email'];
    $post['customer_phone'] = '';
    $post['customer_address'] = '';
    $post['money_amount'] = 0;
    $post['money_other'] = 0;
    $post['money_unit'] = '';
    $post['check_term'] = 0;
    $post['transaction_info'] = $request_recharge['info'];

    /*
     * Xử lý khi có số tiền nạp vào từ URL dạng ?amount=100000-VND
     * Check xem cổng thanh toán nạp được loại tiền đó không
     * Check xem có cấu hình giá trị nhỏ nhất nạp không
     */
    $pay_money = '';
    if (preg_match('/^([0-9\.]+)\-([A-Z]{3})$/', $request_recharge['pay_amount'], $m)) {
        if (!isset($global_array_money_sys[$m[2]])) {
            $request_recharge['pay_amount'] = 0;
        } else {
            $pay_money = $m[2];
            $request_recharge['pay_amount'] = $m[1];
        }
    } else {
        $request_recharge['pay_amount'] = 0;
    }
    if (!empty($request_recharge['pay_amount']) and in_array($pay_money, $row_payment['currency_support'])) {
        $post['money_unit'] = $pay_money;
        $list_money = array_filter(explode(',', $module_config[$module_name]['minimum_amount'][$post['money_unit']] ?? ''));
        if (in_array($request_recharge['pay_amount'], $list_money)) {
            $post['money_amount'] = $request_recharge['pay_amount'];
        } elseif (empty($list_money) or min($list_money) <= $request_recharge['pay_amount']) {
            $post['money_other'] = $request_recharge['pay_amount'];
        }
    }

    if (!empty($offer)) {
        $post['money_unit'] = $offer['unit'];
        $post['money_amount'] = $offer['pay'];
        $post['money_other'] = 0;
    }

    if (empty($post['money_amount']) and empty($post['money_other'])) {
        reset($array_money_unit);
        $post['money_unit'] = current($array_money_unit);
        if (!empty($module_config[$module_name]['minimum_amount'][$post['money_unit']])) {
            $list_money = explode(',', $module_config[$module_name]['minimum_amount'][$post['money_unit']] ?? '');
            $post['money_amount'] = $list_money[0];
        }
    }

    if ($payment == 'ATM' or $payment == 'VietQR') {
        // Thêm một số dữ liệu của kiểu thanh toán ATM
        $post['atm_sendbank'] = '';
        $post['atm_fracc'] = '';
        $post['atm_time'] = '';
        $post['atm_toacc'] = '';
        $post['atm_heading'] = '';
        $post['atm_recvbank'] = '';
        $post['atm_filedepute'] = ''; // Tên file hiện tại
        $post['atm_filedepute_key'] = ''; // Khóa file hiện tại
        $post['atm_filebill'] = ''; // Tên file hiện tại
        $post['atm_filebill_key'] = ''; // Khóa file hiện tại
        $post['atm_acq'] = -1; // Offset key của ngân hàng nhận
        $post['vietqr_screenshots'] = ''; // Tên ảnh chụp màn hình hiện tại
        $post['vietqr_screenshots_key'] = ''; // Khóa ảnh chụp màn hình hiện tại

        // Truyền mặc định STK nhận
        if (!empty($request_recharge['atm_account_no'])) {
            foreach ($payment_config['account_no'] as $key => $account_no) {
                if ($account_no === $request_recharge['atm_account_no']) {
                    $post['atm_acq'] = $key;
                    break;
                }
            }
        }
    }
    if (in_array($payment, ['ATM', 'VietQR', 'sepay'])) {
        // Truyền mặc định nội dung thanh toán
        $post['transaction_info'] = $request_recharge['atm_info'];
    }
    if ($payment == 'sepay') {
        $post['to_account'] = '';

        // Truyền mặc định STK nhận
        if (!empty($request_recharge['atm_account_no'])) {
            foreach ($payment_config['account_no'] as $key => $account_no) {
                if ($account_no === $request_recharge['atm_account_no']) {
                    $post['to_account'] = $account_no;
                    break;
                }
            }
        }
    }
}

$post['checkss'] = csrf_create('wallet_recharge_' . $payment);
$post['offer'] = empty($offer) ? '' : $offer_text;
$post['error'] = $error;

if ($post['money_amount'] <= 0) {
    $post['money_amount'] = '';
}
if ($post['money_other'] <= 0) {
    $post['money_other'] = '';
}

$page_title = $module_info['site_title'];
$key_words = $module_info['keywords'];

$contents = nv_theme_wallet_recharge($row_payment, $post, $array_money_unit);

include NV_ROOTDIR . '/includes/header.php';
echo nv_site_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
