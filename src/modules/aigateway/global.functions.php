<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Billing;
use NukeViet\Module\aigateway\Shared\Money;
use NukeViet\Module\aigateway\Shared\Settings;

// Bảng của module dùng chung mọi ngôn ngữ
$aigw_table = $db_config['prefix'] . '_' . $module_data;
$aigw_config = Settings::load($db, $aigw_table);
$aigw_billing = new Billing($db, $aigw_table, $aigw_config, $db_config['prefix']);

/**
 * Base URL cho client, dạng https://domain/v1, dùng chung cho chuẩn OpenAI và Anthropic
 *
 * Client Anthropic tự thêm /v1/messages vào sau base URL, gateway gộp đoạn /v1/v1 lại nên vẫn chạy đúng.
 * Cần rule rewrite đưa /v1/* về aigw.php (xem trang Cấu hình của module).
 */
function nv_aigw_gateway_url(): string
{
    global $aigw_config;

    $root = !empty($aigw_config['gateway_url']) ? (string) $aigw_config['gateway_url'] : NV_MY_DOMAIN . NV_BASE_SITEURL;
    $root = preg_replace('#/v1/?$#', '', rtrim($root, '/'));

    return $root . '/v1';
}

/**
 * Địa chỉ webhook SePay
 */
function nv_aigw_webhook_url(): string
{
    return nv_aigw_gateway_url() . '/webhook/sepay';
}

/**
 * Định dạng tiền theo đơn vị đang tính phí
 */
function nv_aigw_money($amount): string
{
    global $aigw_billing;

    return Money::format((float) $amount, $aigw_billing->currency());
}

function nv_aigw_money_short($amount): string
{
    global $aigw_billing;

    return Money::short((float) $amount, $aigw_billing->currency());
}

function nv_aigw_tokens($n): string
{
    return Money::tokens((float) $n);
}

function nv_aigw_number($n): string
{
    return number_format((float) $n, 0, ',', '.');
}

/**
 * Số thực gọn, bỏ số 0 thừa (giá theo USD)
 */
function nv_aigw_float($n): string
{
    $s = rtrim(rtrim(number_format((float) $n, 6, '.', ''), '0'), '.');

    return $s === '' ? '0' : $s;
}

/**
 * Định dạng thời gian theo mẫu date() của PHP
 */
function nv_aigw_dtime($time, string $format = 'd/m/Y H:i'): string
{
    return (int) $time > 0 ? date($format, (int) $time) : '';
}

/**
 * Khởi tạo Smarty cho một template của module
 */
function nv_aigw_tpl(string $file): \NukeViet\Template\NVSmarty
{
    global $nv_Lang, $module_name, $module_file, $op;

    $tpl = new \NukeViet\Template\NVSmarty();
    $tpl->setTemplateDir(get_module_tpl_dir($file));
    $tpl->registerPlugin('modifier', 'money', 'nv_aigw_money');
    $tpl->registerPlugin('modifier', 'tokens', 'nv_aigw_tokens');
    $tpl->registerPlugin('modifier', 'dnumber', 'nv_aigw_number');
    $tpl->registerPlugin('modifier', 'ddatetime', 'nv_datetime_format');
    $tpl->registerPlugin('modifier', 'floatval', 'nv_aigw_float');
    $tpl->registerPlugin('modifier', 'dtime', 'nv_aigw_dtime');
    $tpl->registerPlugin('modifier', 'icon', [\NukeViet\Module\aigateway\Shared\Icons::class, 'get']);
    $tpl->assign('LANG', $nv_Lang);
    $tpl->assign('MODULE_NAME', $module_name);
    $tpl->assign('MODULE_FILE', $module_file);
    $tpl->assign('OP', $op);

    return $tpl;
}

/**
 * Lấy chuỗi lựa chọn trạng thái key
 */
function nv_aigw_key_status_class(int $status): string
{
    return match ($status) {
        1 => 'success',
        2 => 'secondary',
        default => 'danger'
    };
}

/**
 * Địa chỉ một trang của giao diện console, ví dụ keys hay usage-logs/common
 */
function nv_aigw_console_url(string $page = ''): string
{
    return NV_BASE_SITEURL . 'console' . ($page !== '' ? '/' . $page : '');
}
