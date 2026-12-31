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

/**
 * @param mixed $lang_view
 * @param mixed $lang_back
 * @param mixed $nv_redirect
 * @return
 */
function redict_link($lang_view, $lang_back, $nv_redirect)
{
    $nv_redirect = nv_url_rewrite($nv_redirect, true);
    $contents = '<div class="text-center alert alert-info">';
    $contents .= $lang_view . '<br /><br />';
    $contents .= '<img border="0" src="' . NV_BASE_SITEURL . NV_ASSETS_DIR . '/images/load_bar.gif"><br /><br />';
    $contents .= '<a href="' . $nv_redirect . '">' . $lang_back . '</a>';
    $contents .= '</div>';
    $contents .= '<meta http-equiv="refresh" content="6;url=' . $nv_redirect . '" />';
    include NV_ROOTDIR . '/includes/header.php';
    echo nv_site_theme($contents);
    include NV_ROOTDIR . '/includes/footer.php';
}

/**
 * @param mixed $url_checkout
 * @param mixed $payport_content
 * @return
 */
function nv_theme_wallet_main($url_checkout, $payport_content)
{
    global $global_config, $module_name, $nv_Lang, $module_config, $module_info, $op;

    $xtpl = new XTemplate($op . '.tpl', get_module_tpl_dir($op . '.tpl'));
    $xtpl->assign('LANG', \NukeViet\Core\Language::$lang_module);
    $xtpl->assign('module_file', $module_info['module_theme']);
    $xtpl->assign('NV_BASE_SITEURL', NV_BASE_SITEURL);
    $xtpl->assign('TEMPLATE', $module_info['template']);

    if (!empty($payport_content)) {
        $xtpl->assign('PAYPORT_CONTENT', $payport_content);
        $xtpl->parse('main.payport_content');
    }

    $flag = false;

    if (!empty($url_checkout)) {
        foreach ($url_checkout as $value) {
            $xtpl->assign('DATA_PAYMENT', $value);
            $xtpl->parse('main.payment.paymentloop');

            if (!empty($value['guide'])) {
                $xtpl->parse('main.payment.paymentguideloop.guide');
            }
            $xtpl->parse('main.payment.paymentguideloop');
        }

        $flag = true;
    }
    if ($flag) {
        $xtpl->parse('main.payment');
    }

    $xtpl->parse('main');
    return $xtpl->text('main');
}

/**
 * @param mixed $row_payment
 * @param mixed $post
 * @param mixed $array_money_unit
 * @return
 */
function nv_theme_wallet_recharge($row_payment, $post, $array_money_unit)
{
    global $global_config, $module_name, $nv_Lang, $module_config, $module_info, $op, $module_captcha, $payment_config, $nv_Cache, $array_banks, $is_vietqr;

    $xtpl = new XTemplate($op . '.tpl', get_module_tpl_dir($op . '.tpl'));
    $xtpl->assign('LANG', \NukeViet\Core\Language::$lang_module);
    $xtpl->assign('NV_BASE_SITEURL', NV_BASE_SITEURL);
    $xtpl->assign('NV_LANG_VARIABLE', NV_LANG_VARIABLE);
    $xtpl->assign('NV_BASE_SITEURL', NV_BASE_SITEURL);
    $xtpl->assign('ROW_PAYMENT', $row_payment);
    $xtpl->assign('TOKEND', sha1($row_payment['payment'] . NV_CHECK_SESSION));
    $xtpl->assign('FORM_ACTION', NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=' . $module_name . '&amp;' . NV_OP_VARIABLE . '=' . $op . '/' . $row_payment['payment']);

    $isOnlyOneMoneyUnit = false;
    $sizeMoneyUnit = sizeof($array_money_unit);

    if ($sizeMoneyUnit == 1) {
        $xtpl->assign('MONEY_UNIT', $post['money_unit']);
        $xtpl->parse('main.money_unit_text');
    } else {
        foreach ($array_money_unit as $money_unit) {
            $xtpl->assign('MONEY_UNIT', $money_unit);
            $xtpl->assign('MONEY_UNIT_SELECTED', $money_unit == $post['money_unit'] ? ' selected="selected"' : '');
            $xtpl->parse('main.money_unit_sel.loop');
        }
        $xtpl->parse('main.money_unit_sel');
    }

    // Xuất các mức tiền nạp của loại tiền tệ đang chọn
    $array_amount = $module_config[$module_name]['minimum_amount'][$post['money_unit']] ?? '';
    $array_unit_amount = $array_amount = array_filter(explode(',', $array_amount));
    if (!empty($post['offer'])) {
        // Số tiền đã định sẵn, chỉ hiển thị
        $array_unit_amount = [];
        $xtpl->assign('OFFER_AMOUNT', get_display_money($post['money_amount']));
        $xtpl->assign('DATA', $post);
        $xtpl->parse('main.offer_amount');
    } elseif (!empty($array_amount)) {
        $xtpl->assign('DISPLAY_MINIMUM_AMOUNT', '');
        $xtpl->assign('MINIMUM_AMOUNT', get_display_money($array_amount[0]));
        foreach ($array_amount as $amount) {
            $select_amount = array(
                'key' => $amount,
                'title' => get_display_money($amount),
                'selected' => $post['money_amount'] == $amount ? ' selected="selected"' : ''
            );
            $xtpl->assign('SELECT_AMOUNT', $select_amount);
            $xtpl->parse('main.select_amount.loop');
        }
        if (!empty($row_payment['allowedoptionalmoney'])) {
            if (empty($post['money_amount'])) {
                $xtpl->assign('SELECT_AMOUNT_OTHER', ' selected="selected"');
            } else {
                $xtpl->assign('SELECT_AMOUNT_OTHER', '');
            }
            $xtpl->parse('main.select_amount.other');
        }
        $xtpl->parse('main.select_amount');
    } else {
        $xtpl->assign('DISPLAY_MINIMUM_AMOUNT', ' style="display: none;"');
        $xtpl->assign('MINIMUM_AMOUNT', '');
        // Nếu không cấu hình mức tiền tệ thì xuất input nhập tiền, không cần thêm ô số tiền khác
        if (empty($post['money_amount'])) {
            $post['money_amount'] = $post['money_other'];
        }
        $post['money_other'] = '';
        $xtpl->assign('DATA', $post);
        $xtpl->parse('main.input_amount');
    }

    // Nếu có nhiều hơn một loại tiền thì xuất ra HTML tạm các select mức tiền của cổng đó
    if ($sizeMoneyUnit > 1) {
        foreach ($array_money_unit as $money_unit) {
            $xtpl->assign('TMP_MONEY_UNIT', $money_unit);

            $array_amount = $module_config[$module_name]['minimum_amount'][$money_unit] ?? '';
            $array_amount = array_filter(explode(',', $array_amount));
            if (!empty($array_amount)) {
                $xtpl->assign('TMP_MINIMUM_AMOUNT', get_display_money($array_amount[0]));
                foreach ($array_amount as $amount) {
                    $select_amount = array(
                        'key' => $amount,
                        'title' => get_display_money($amount),
                        'selected' => $post['money_amount'] == $amount ? ' selected="selected"' : ''
                    );
                    $xtpl->assign('SELECT_AMOUNT', $select_amount);
                    $xtpl->parse('main.tmp_area.unit.select.loop');
                }
                if (!empty($row_payment['allowedoptionalmoney'])) {
                    $xtpl->parse('main.tmp_area.unit.select.other');
                }
                $xtpl->parse('main.tmp_area.unit.select');
            } else {
                $xtpl->assign('TMP_MINIMUM_AMOUNT', 'false');
                // Nếu không cấu hình mức tiền tệ thì xuất input nhập tiền
                $xtpl->parse('main.tmp_area.unit.input');
            }

            $xtpl->parse('main.tmp_area.unit');
        }
        $xtpl->parse('main.tmp_area');
    }

    // Hiển thị hoặc ẩn ô nhập số tiền khác
    if (!empty($row_payment['allowedoptionalmoney']) and !empty($array_unit_amount) and empty($post['money_amount'])) {
        $xtpl->assign('SHOWCUSTOMMONEYAMOUNT', '');
    } else {
        $xtpl->assign('SHOWCUSTOMMONEYAMOUNT', ' style="display: none;"');
    }

    $post['check_term'] = empty($post['check_term']) ? '' : ' checked="checked"';

    $xtpl->assign('DATA', $post);

    // Điều khoản thanh toán
    if (!empty($row_payment['term'])) {
        $xtpl->parse('main.term');
    }

    if ($row_payment['payment'] == 'ATM' or $row_payment['payment'] == 'VietQR') {
        if ($row_payment['payment'] == 'ATM') {
            $xtpl->assign('HIDE_ATM', '');
            $xtpl->assign('HIDE_VIETQR', ' d-none');
        } else {
            $xtpl->assign('HIDE_ATM', ' d-none');
            $xtpl->assign('HIDE_VIETQR', '');
        }

        // Xuất riêng đối với cổng ATM
        if (!empty($post['atm_filedepute_key'])) {
            $xtpl->assign('SHOW_ATM_FILEDEPUTE', ' class="d-none"');
            $xtpl->parse('main.atm.atm_filedepute');
        } else {
            $xtpl->assign('SHOW_ATM_FILEDEPUTE', '');
        }

        if (!empty($post['atm_filebill_key'])) {
            $xtpl->assign('SHOW_ATM_FILEBILL', ' class="d-none"');
            $xtpl->parse('main.atm.atm_filebill');
        } else {
            $xtpl->assign('SHOW_ATM_FILEBILL', '');
        }

        if (!empty($post['vietqr_screenshots_key'])) {
            $xtpl->assign('SHOW_SCREENSHOTS', ' class="d-none"');
            $xtpl->parse('main.atm.screenshots');
        } else {
            $xtpl->assign('SHOW_SCREENSHOTS', '');
        }

        if ($is_vietqr) {
            $xtpl->assign('SCAN_MESSAGE', $row_payment['payment'] == 'ATM' ? $nv_Lang->getModule('atm_vietqr_scan') : $nv_Lang->getModule('vietqr_scan'));

            // Xử lý câu thông báo số tiền hợp lệ
            $array_amount = $module_config[$module_name]['minimum_amount'][$post['money_unit']] ?? '';
            $array_amount = array_filter(explode(',', $array_amount));
            if (empty($array_amount)) {
                $xtpl->assign('MONEY_AMOUNT_RULE', $nv_Lang->getModule('atm_money_amount_true1'));
            } else {
                $xtpl->assign('MONEY_AMOUNT_RULE', sprintf($nv_Lang->getModule('atm_money_amount_true2'), get_display_money($array_amount[0])));
            }

            // Xử lý xuất ngân hàng thụ hưởng
            $num_banks = 0;
            foreach ($payment_config['acq_id'] as $acq_key => $acq_id) {
                if (isset($array_banks[$acq_id])) {
                    $num_banks++;
                    $xtpl->assign('ACQ_KEY', $acq_key);
                    $xtpl->assign('BANK', $array_banks[$acq_id]);
                    $xtpl->assign('ACCOUNT_NO', $payment_config['account_no'][$acq_key]);
                    $xtpl->assign('ACCOUNT_NAME', urlencode($payment_config['account_name'][$acq_key]));
                    $xtpl->parse('main.atm.vietqr.acq_id');
                }
            }

            if ($num_banks) {
                $xtpl->parse('main.atm.vietqr');
            }
        }

        $xtpl->parse('main.atm');
        $xtpl->parse('main.atm_form');
    } elseif ($row_payment['payment'] == 'sepay') {
        foreach ($payment_config['acq_id'] as $acq_key => $acq_id) {
            $xtpl->assign('ACCOUNT_NO', $payment_config['account_no'][$acq_key]);

            $account_name = '';
            if (isset($array_banks[$acq_id]) and !empty($array_banks[$acq_id]['shortName'])) {
                $account_name = $array_banks[$acq_id]['shortName'] . ' - ';
            }
            $account_name .= $payment_config['account_no'][$acq_key];
            $xtpl->assign('ACCOUNT_NAME', $account_name);
            $xtpl->assign('ACCOUNT_SELECTED', $payment_config['account_no'][$acq_key] == $post['to_account'] ? ' selected="selected"' : '');

            $xtpl->parse('main.sepay.account');
        }

        $xtpl->parse('main.sepay');
    }

    $xtpl->assign('CAPTCHA_ATTRS', nv_captcha_form_attrs('fcode'));

    if (!empty($post['error'])) {
        $xtpl->parse('main.error');
    }

    $xtpl->parse('main');
    return $xtpl->text('main');
}

/**
 * @param mixed $arr_money_user
 * @return
 */
function nv_wallet_acountuser($arr_money_user)
{
    global $global_config, $module_name, $nv_Lang, $module_config, $module_info, $op;

    $xtpl = new XTemplate($op . '.tpl', get_module_tpl_dir($op . '.tpl'));
    $xtpl->assign('LANG', \NukeViet\Core\Language::$lang_module);

    $xtpl->assign('NV_BASE_SITEURL', NV_BASE_SITEURL);
    $xtpl->assign('NV_LANG_VARIABLE', NV_LANG_VARIABLE);
    $xtpl->assign('NV_LANG_DATA', NV_LANG_DATA);
    $xtpl->assign('NV_NAME_VARIABLE', NV_NAME_VARIABLE);
    $xtpl->assign('MODULE_NAME', $module_name);
    $xtpl->assign('NV_OP_VARIABLE', NV_OP_VARIABLE);

    for ($i = 0; $i < count($arr_money_user); $i++) {
        $arr_money_user_i = $arr_money_user[$i]['detail'];
        $xtpl->assign('ROW', $arr_money_user_i);
        $xtpl->parse('main.loop');
    }
    $xtpl->parse('main');
    return $xtpl->text('main');
}

/**
 * @param mixed $arr_money_sys
 * @return
 */
function nv_wallet_money_sys($arr_money_sys)
{
    global $global_config, $module_name, $nv_Lang, $module_config, $module_info, $op;

    $xtpl = new XTemplate($op . '.tpl', get_module_tpl_dir($op . '.tpl'));
    $xtpl->assign('LANG', \NukeViet\Core\Language::$lang_module);

    $xtpl->assign('NV_BASE_SITEURL', NV_BASE_SITEURL);
    $xtpl->assign('NV_LANG_VARIABLE', NV_LANG_VARIABLE);
    $xtpl->assign('NV_LANG_DATA', NV_LANG_DATA);
    $xtpl->assign('NV_NAME_VARIABLE', NV_NAME_VARIABLE);
    $xtpl->assign('MODULE_NAME', $module_name);
    $xtpl->assign('NV_OP_VARIABLE', NV_OP_VARIABLE);
    $xtpl->assign('URL_EXCHANGE_BACK', nv_url_rewrite(NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=' . $module_name . '&' . NV_OP_VARIABLE . '=money', true));
    $xtpl->assign('CHECKSS', csrf_create('wallet_exchange'));

    foreach ($arr_money_sys as $arr_money_sys_i) {
        $xtpl->assign('money1', $arr_money_sys_i['code']);
        $xtpl->parse('main.loopmoney1');
        $xtpl->assign('money2', $arr_money_sys_i['code']);
        $xtpl->parse('main.loopmoney2');
    }
    $xtpl->parse('main');
    return $xtpl->text('main');
}

/**
 * @param mixed $array
 * @param mixed $generate_page
 * @param mixed $page
 * @return
 */
function nv_wallet_history_exchange($array, $generate_page, $page, $per_page)
{
    global $module_name, $nv_Lang, $module_info, $op, $global_array_transaction_status;

    $xtpl = new XTemplate($op . '.tpl', get_module_tpl_dir($op . '.tpl'));
    $xtpl->assign('LANG', \NukeViet\Core\Language::$lang_module);
    $xtpl->assign('GLANG', \NukeViet\Core\Language::$lang_global);

    $xtpl->assign('NV_BASE_SITEURL', NV_BASE_SITEURL);
    $xtpl->assign('NV_LANG_VARIABLE', NV_LANG_VARIABLE);
    $xtpl->assign('NV_LANG_DATA', NV_LANG_DATA);
    $xtpl->assign('NV_NAME_VARIABLE', NV_NAME_VARIABLE);
    $xtpl->assign('MODULE_NAME', $module_name);
    $xtpl->assign('NV_OP_VARIABLE', NV_OP_VARIABLE);

    $i = ($page - 1) * $per_page;
    foreach ($array as $row) {
        $i++;
        $xtpl->assign('STT', $i);

        $row['created_time'] = date('d/m/Y H:i', $row['created_time']);
        $row['money_total'] = get_display_money($row['money_total']);
        $row['money_net'] = get_display_money($row['money_net']);
        $row['status'] = empty($row['order_id']) ? ($row['status'] == 1 ? '+' : '-') : '';
        $row['transaction_status'] = isset($global_array_transaction_status[$row['transaction_status']]) ? $global_array_transaction_status[$row['transaction_status']] : 'N/A';

        $xtpl->assign('ROW', $row);
        $xtpl->parse('main.loop');

    }

    if (!empty($generate_page)) {
        $xtpl->assign('GENERATE_PAGE', $generate_page);
        $xtpl->parse('main.generate_page');
    }

    $xtpl->parse('main');
    return $xtpl->text('main');
}

/**
 * @param mixed $url_checkout
 * @param mixed $payport_content
 * @return
 */
function nv_theme_wallet_pay($url_checkout, $payport_content, $order_info, $money_info)
{
    global $global_config, $module_name, $nv_Lang, $module_config, $module_info, $op;

    $xtpl = new XTemplate($op . '.tpl', get_module_tpl_dir($op . '.tpl'));
    $xtpl->assign('LANG', \NukeViet\Core\Language::$lang_module);
    $xtpl->assign('module_file', $module_info['module_theme']);
    $xtpl->assign('NV_BASE_SITEURL', NV_BASE_SITEURL);
    $xtpl->assign('TEMPLATE', $module_info['template']);

    if (!empty($payport_content)) {
        $xtpl->assign('PAYPORT_CONTENT', $payport_content);
        $xtpl->parse('main.payport_content');
    }

    $order_info['money_amountdisplay'] = get_display_money($order_info['money_amount']);
    $xtpl->assign('ORDER', $order_info);
    $xtpl->assign('ORDER_OBJ', $order_info['title']);

    if (!empty($url_checkout)) {
        foreach ($url_checkout as $value) {
            $xtpl->assign('DATA_PAYMENT', $value);

            $xtpl->parse('main.payment.paymentloop');

            if (!empty($value['data']['bodytext'])) {
                $xtpl->parse('main.payment.paymentguideloop.guide');
            }
            if ($value['payment_type'] != 'direct') {
                // Thanh toán quy đổi bằng ngoại tệ khác
                $xtpl->assign('EXPAY_MSG', sprintf($nv_Lang->getModule('paygate_exchange_pay_msg'), $order_info['money_unit'], get_display_money($value['exchange_info']['total']) . ' ' . $value['exchange_info']['currency']));
                $xtpl->parse('main.payment.paymentguideloop.exchange');
            }
            $xtpl->parse('main.payment.paymentguideloop');
        }

        $xtpl->parse('main.payment');
    }

    // Xuất thông tin ví tiền
    $xtpl->assign('WALLET', $money_info);
    $xtpl->assign('WPAYMSG', sprintf($nv_Lang->getModule('paygate_wpay_msg'), $order_info['money_amountdisplay'] . ' ' . $order_info['money_unit']));

    if ($money_info['moneytotalnotformat'] < $order_info['money_amount']) {
        $xtpl->assign('LINK_RECHARGE', NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=' . $module_name . '&amp;amount=' . ($order_info['money_amount'] - $money_info['moneytotalnotformat']) . '-' . $order_info['money_unit']);
        $xtpl->parse('main.wpay_cant');
    } else {
        $xtpl->parse('main.wpay_detail');
        $xtpl->parse('main.wpay_submit');
    }

    $xtpl->parse('main');
    return $xtpl->text('main');
}

/**
 * @param array $order_info
 * @param array $row_payment
 * @param array $post
 * @param string $error
 * @return string
 */
function nv_theme_wallet_atm_pay($order_info, $row_payment, $post, $error)
{
    global $global_config, $nv_Lang, $module_info, $module_config, $module_name, $module_captcha, $is_vietqr, $payment_config, $array_banks, $money_net;

    $xtpl = new XTemplate('atm_pay.tpl', get_module_tpl_dir('atm_pay.tpl'));
    $xtpl->assign('LANG', \NukeViet\Core\Language::$lang_module);
    $xtpl->assign('NV_LANG_VARIABLE', NV_LANG_VARIABLE);
    $xtpl->assign('NV_BASE_SITEURL', NV_BASE_SITEURL);
    $xtpl->assign('ROW_PAYMENT', $row_payment);
    $xtpl->assign('FORM_ACTION', $order_info['payurl'] . '&amp;payment=' . $row_payment['payment']);
    $xtpl->assign('AJAX_ACTION', nv_url_rewrite(str_replace('&amp;', '&', $order_info['payurl'] . '&amp;payment=' . $row_payment['payment']), true));
    $xtpl->assign('TOKEND', NV_CHECK_SESSION);

    $xtpl->assign('MONEY_NET', $money_net);
    $xtpl->assign('DATA', $post);

    $order_info['code'] = sprintf('DH%010s', $order_info['id']);
    $order_info['money_amount'] = get_display_money($order_info['money_amount']);
    $xtpl->assign('ORDER', $order_info);

    if ($row_payment['payment'] == 'ATM') {
        $xtpl->assign('HIDE_ATM', '');
        $xtpl->assign('HIDE_VIETQR', ' d-none');
    } else {
        $xtpl->assign('HIDE_ATM', ' d-none');
        $xtpl->assign('HIDE_VIETQR', '');
    }

    if ($is_vietqr) {
        $xtpl->assign('SCAN_MESSAGE', $row_payment['payment'] == 'ATM' ? $nv_Lang->getModule('atm_vietqr_scan') : $nv_Lang->getModule('vietqr_scan'));

        // Xử lý xuất ngân hàng thụ hưởng
        $num_banks = 0;
        foreach ($payment_config['acq_id'] as $acq_key => $acq_id) {
            if (isset($array_banks[$acq_id])) {
                $num_banks++;
                $xtpl->assign('ACQ_KEY', $acq_key);
                $xtpl->assign('BANK', $array_banks[$acq_id]);
                $xtpl->assign('ACCOUNT_NO', $payment_config['account_no'][$acq_key]);
                $xtpl->assign('ACCOUNT_NAME', urlencode($payment_config['account_name'][$acq_key]));
                $xtpl->parse('main.vietqr.acq_id');
            }
        }

        if ($num_banks) {
            $xtpl->parse('main.vietqr');
        }
    }

    if (!empty($post['atm_filedepute_key'])) {
        $xtpl->assign('SHOW_ATM_FILEDEPUTE', ' class="d-none"');
        $xtpl->parse('main.atm_filedepute');
    } else {
        $xtpl->assign('SHOW_ATM_FILEDEPUTE', '');
    }

    if (!empty($post['atm_filebill_key'])) {
        $xtpl->assign('SHOW_ATM_FILEBILL', ' class="d-none"');
        $xtpl->parse('main.atm_filebill');
    } else {
        $xtpl->assign('SHOW_ATM_FILEBILL', '');
    }

    if (!empty($post['vietqr_screenshots_key'])) {
        $xtpl->assign('SHOW_SCREENSHOTS', ' class="d-none"');
        $xtpl->parse('main.screenshots');
    } else {
        $xtpl->assign('SHOW_SCREENSHOTS', '');
    }

    $xtpl->assign('CAPTCHA_ATTRS', nv_captcha_form_attrs('fcode'));

    if (!empty($error)) {
        $xtpl->assign('ERROR', $error);
        $xtpl->parse('main.error');
    }

    $xtpl->parse('main');
    return $xtpl->text('main');
}

/**
 * @param array $order_info
 * @param array $row_payment
 * @param array $post
 * @param string $error
 * @return string
 */
function nv_theme_wallet_sepay_pay($order_info, $row_payment, $post, $error)
{
    global $global_config, $nv_Lang, $module_info, $module_config, $module_name, $module_captcha, $payment_config, $array_banks, $money_net;

    $xtpl = new XTemplate('sepay_pay.tpl', get_module_tpl_dir('sepay_pay.tpl'));
    $xtpl->assign('LANG', \NukeViet\Core\Language::$lang_module);
    $xtpl->assign('ROW_PAYMENT', $row_payment);
    $xtpl->assign('FORM_ACTION', $order_info['payurl'] . '&amp;payment=' . $row_payment['payment']);
    $xtpl->assign('MONEY_NET', $money_net);
    $xtpl->assign('DATA', $post);

    $order_info['code'] = sprintf('DH%010s', $order_info['id']);
    $order_info['money_amount'] = get_display_money($order_info['money_amount']);
    $xtpl->assign('ORDER', $order_info);

    foreach ($payment_config['acq_id'] as $acq_key => $acq_id) {
        $xtpl->assign('ACCOUNT_NO', $payment_config['account_no'][$acq_key]);

        $account_name = '';
        if (isset($array_banks[$acq_id]) and !empty($array_banks[$acq_id]['shortName'])) {
            $account_name = $array_banks[$acq_id]['shortName'] . ' - ';
        }
        $account_name .= $payment_config['account_no'][$acq_key];
        $xtpl->assign('ACCOUNT_NAME', $account_name);
        $xtpl->assign('ACCOUNT_SELECTED', $payment_config['account_no'][$acq_key] == $post['to_account'] ? ' selected="selected"' : '');

        $xtpl->parse('main.account');
    }

    $xtpl->assign('CAPTCHA_ATTRS', nv_captcha_form_attrs('fcode'));

    if (!empty($error)) {
        $xtpl->assign('ERROR', $error);
        $xtpl->parse('main.error');
    }

    $xtpl->parse('main');
    return $xtpl->text('main');
}

/**
 * @param array $transaction
 * @param array $api_banks
 * @return string
 */
function nv_theme_wallet_waitsepay($transaction, $api_banks)
{
    global $module_info, $nv_Lang;

    $xtpl = new XTemplate('waitsepay.tpl', get_module_tpl_dir('waitsepay.tpl'));
    $xtpl->assign('LANG', \NukeViet\Core\Language::$lang_module);
    $xtpl->assign('GLANG', \NukeViet\Core\Language::$lang_global);

    $xtpl->assign('TRANSACTION', $transaction);
    $xtpl->assign('NV_CHECK_SESSION', NV_CHECK_SESSION);
    $xtpl->assign('COL_WIDTH', $transaction['qr_supported'] ? '6' : '12');

    // Hiển thị mã QR
    if ($transaction['qr_supported']) {
        if (empty($transaction['qr_image'])) {
            $xtpl->parse('main.qr.noimg');
        } else {
            $xtpl->parse('main.qr.img');
        }

        $xtpl->parse('main.qr');
    }

    if (isset($transaction['acq_id']) and isset($api_banks[$transaction['acq_id']])) {
        $xtpl->assign('BANK', $api_banks[$transaction['acq_id']]);
        $xtpl->parse('main.logo_bank');
    }
    $xtpl->assign('MESSAGE_NOTE', sprintf($nv_Lang->getModule('atm_mess_note'), $transaction['transaction_code']));

    $xtpl->parse('main');
    return $xtpl->text('main');
}
