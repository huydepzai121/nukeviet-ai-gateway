<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

if (!defined('NV_SYSTEM')) {
    exit('Stop!!!');
}

require NV_ROOTDIR . '/modules/' . $module_file . '/global.functions.php';

define('NV_IS_MOD_WALLET', true);

$module_config[$module_name]['minimum_amount'] = !empty($module_config[$module_name]['minimum_amount']) ? unserialize($module_config[$module_name]['minimum_amount']) : array();
$module_config[$module_name]['recharge_rate'] = !empty($module_config[$module_name]['recharge_rate']) ? unserialize($module_config[$module_name]['recharge_rate']) : array();

/**
 * @param mixed $userid
 * @param mixed $money_unit
 * @param mixed $money
 * @param string $note_creat
 * @return
 */
function nv_wallet_money_in($userid, $money_unit, $money, $note_creat = '')
{
    global $module_name, $nv_Cache;

    nv_wallet_ledger()->add($userid, $money_unit, (float) $money);
    $nv_Cache->delMod($module_name);

    return true;
}

/**
 * @param mixed $userid -- ID thành viên
 * @param mixed $money_unit -- Loại tiền cộng vào
 * @param mixed $moneyexchange -- Số tiền cộng vào
 * @param mixed $moneysub -- Loại tiền trừ ra
 * @param mixed $totalmoneyexchangebefor -- Số tiền trừ ra
 * @return
 */
function nv_wallet_exchange($userid, $money_unit, $moneyexchange, $moneysub, $totalmoneyexchangebefor)
{
    global $nv_Lang, $module_name;

    try {
        return nv_wallet_ledger()->swap(
            (int) $userid,
            $moneysub,
            (float) $totalmoneyexchangebefor,
            sprintf($nv_Lang->getModule('exchange_transition_mess_sub'), $money_unit),
            $money_unit,
            (float) $moneyexchange,
            sprintf($nv_Lang->getModule('exchange_transition_mess_plus'), $moneysub)
        );
    } catch (Throwable $e) {
        trigger_error($e->getMessage());
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Error exchange', 'UID: ' . $userid . ', AMOUNT: ' . $totalmoneyexchangebefor . ' ' . $moneysub, 0);

        return false;
    }
}

/**
 * @param mixed $money_unit
 * @return
 */
function getInfoMoney($money_unit)
{
    global $db, $db_config, $module_data, $user_info;

    $arr_temp = array();
    if (!defined('NV_IS_USER')) {
        $arr_temp['money_total'] = 0;
        $arr_temp['moneytotalnotformat'] = 0;
        return $arr_temp;
    }
    $sql = "SELECT * FROM " . $db_config['prefix'] . "_" . $module_data . "_money WHERE userid=" . $user_info['userid'] . " AND money_unit=" . $db->quote($money_unit);
    $result = $db->query($sql);

    if ($result->rowCount()) {
        while ($row = $result->fetch()) {
            $arr_temp = array(
                'userid' => $row['userid'],
                'created_time' => date("d/m/Y", $row['created_time']),
                'created_userid' => $row['created_userid'],
                'status' => $row['status'],
                'money_unit' => $row['money_unit'],
                'money_in' => get_display_money($row['money_in']),
                'money_out' => get_display_money($row['money_out']),
                'money_total' => get_display_money($row['money_total']),
                'moneytotalnotformat' => $row['money_total'],
                'note' => $row['note']
            );
        }
    } else {
        $arr_temp['money_total'] = 0;
        $arr_temp['moneytotalnotformat'] = 0;
    }
    return $arr_temp;
}

/**
 * @param mixed $money1
 * @param mixed $money2
 * @return
 */
function nv_wallet_checkRate($money1, $money2)
{
    global $db, $db_config, $global_config, $module_data, $user_info;

    $sql = "SELECT exchange_from, exchange_to FROM " . $db_config['prefix'] . "_" . $module_data . "_exchange WHERE money_unit=" . $db->quote($money1) . " AND than_unit=" . $db->quote($money2);
    $result = $db->query($sql);

    if ($result->rowCount()) {
        $row = $result->fetch();
        $exchange = array($row['exchange_from'], $row['exchange_to']);
    } else {
        $exchange = false;
    }
    return $exchange;
}

/**
 * @param mixed $money1
 * @param mixed $money2
 * @param mixed $totalmoneyexchange
 * @return
 */
function nv_wallet_tinhtoan($money1, $money2, $totalmoneyexchange)
{
    global $db, $db_config, $global_config, $module_data, $user_info;

    $sql = "SELECT exchange_from, exchange_to FROM " . $db_config['prefix'] . "_" . $module_data . "_exchange WHERE money_unit=" . $db->quote($money1) . " AND than_unit=" . $db->quote($money2);
    $result = $db->query($sql);

    if ($result->rowCount()) {
        $row = $result->fetch();
        $totalmoneyexchange = floatval($totalmoneyexchange) * floatval($row['exchange_to'] / $row['exchange_from']);
    } else {
        $totalmoneyexchange = false;
    }
    return $totalmoneyexchange;
}

/**
 * Các ngân hàng nhận chuyển khoản bằng VietQR
 *
 * @return array
 */
function nv_wallet_banks()
{
    return \NukeViet\Module\wallet\Shared\VietQr::banks();
}

/**
 * Các tham số cổng thanh toán gắn vào địa chỉ trả về, giữ nguyên giá trị gốc để tính lại chữ ký.
 * Dữ liệu này chưa lọc, chỉ được dùng sau khi chữ ký đã khớp
 *
 * @return array
 */
function nv_wallet_query()
{
    parse_str($_SERVER['QUERY_STRING'] ?? '', $query);

    return array_filter($query, 'is_string');
}

/**
 * Kiểm tra mã xác nhận của form, trả về thông báo lỗi hoặc rỗng nếu đạt
 *
 * @return string
 */
function nv_wallet_captcha_error()
{
    global $nv_Request, $nv_Lang, $module_captcha;

    if ($module_captcha == 'recaptcha') {
        $code = $nv_Request->get_title('g-recaptcha-response', 'post', '');
        $error = 'securitycodeincorrect1';
    } elseif ($module_captcha == 'turnstile') {
        $code = $nv_Request->get_title('cf-turnstile-response', 'post', '');
        $error = 'securitycodeincorrect2';
    } elseif ($module_captcha == 'captcha') {
        $code = $nv_Request->get_title('fcode', 'post', '');
        $error = 'securitycodeincorrect';
    } else {
        return '';
    }

    return nv_capcha_txt($code, $module_captcha) ? '' : $nv_Lang->getGlobal($error);
}

/**
 * Chuyển sang trang của cổng thanh toán. Chính sách form-action của NukeViet chặn việc gửi biểu mẫu
 * rồi chuyển hướng ra ngoài site, nên đi qua một trang trung gian
 *
 * @param string $url
 */
function nv_wallet_goto($url)
{
    global $nv_Lang;

    $host = parse_url($url, PHP_URL_HOST);
    if (empty($host) or strcasecmp($host, (string) parse_url(NV_MY_DOMAIN, PHP_URL_HOST)) === 0) {
        nv_redirect_location($url);
    }
    $href = nv_htmlspecialchars($url);
    nv_htmlOutput('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta http-equiv="refresh" content="0;url=' . $href . '"><title>' . $nv_Lang->getModule('goto_payport') . '</title></head><body style="font-family:sans-serif;text-align:center;padding:48px 16px"><a href="' . $href . '">' . $nv_Lang->getModule('goto_payport') . '</a></body></html>');
}
