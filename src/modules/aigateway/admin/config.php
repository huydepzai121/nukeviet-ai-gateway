<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Settings;

// Ngân hàng phổ biến (mã VietQR)
$banks = [
    'VCB' => 'Vietcombank', 'TCB' => 'Techcombank', 'MB' => 'MB Bank', 'ACB' => 'ACB', 'BIDV' => 'BIDV',
    'ICB' => 'VietinBank', 'VBA' => 'Agribank', 'TPB' => 'TPBank', 'VPB' => 'VPBank', 'STB' => 'Sacombank',
    'VIB' => 'VIB', 'SHB' => 'SHB', 'HDB' => 'HDBank', 'OCB' => 'OCB', 'MSB' => 'MSB', 'SEAB' => 'SeABank',
    'EIB' => 'Eximbank', 'LPB' => 'LPBank', 'NAB' => 'Nam A Bank', 'BAB' => 'Bac A Bank', 'KLB' => 'KienlongBank', 'CAKE' => 'CAKE'
];

// Ghi rule rewrite cho base URL https://domain/v1 (chỉ với Apache)
if ($nv_Request->get_title('action', 'post', '') === 'rewrite') {
    nv_aigw_admin_check();
    if (nv_aigw_apache_rule_exists() === null) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('rewrite_not_apache')]);
    }
    if (!nv_aigw_apache_rule_write()) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('rewrite_write_error')]);
    }
    nv_insert_logs(NV_LANG_DATA, $module_name, 'Write rewrite rule', '.htaccess', $admin_info['userid']);
    nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getModule('rewrite_written'), 'refresh' => 1]);
}

// Form cấu hình gửi bằng AJAX POST; thao tác ghi rewrite (action=rewrite) đã xử lý ở trên.
// Mọi POST còn lại là lưu cấu hình, không phụ thuộc cờ ẩn "saveconfig" để luôn trả JSON.
$is_post = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
if ($is_post || $nv_Request->isset_request('saveconfig', 'post')) {
    nv_aigw_admin_check();
    $groups = array_map('intval', $nv_Request->get_typed_array('allowed_groups', 'post', 'int', []));
    $mode = $nv_Request->get_title('billing_mode', 'post', 'balance');
    $gatewayUrl = trim($nv_Request->get_title('gateway_url', 'post', ''));
    if ($gatewayUrl !== '' and !preg_match('#^https?://[^\s]+$#i', $gatewayUrl)) {
        nv_jsonOutput(['status' => 'error', 'input' => 'gateway_url', 'mess' => $nv_Lang->getModule('url_invalid')]);
    }
    $bank = strtoupper($nv_Request->get_title('bank_code', 'post', ''));
    $new = [
        'gateway_enabled' => (int) $nv_Request->get_bool('gateway_enabled', 'post', false),
        'gateway_url' => rtrim($gatewayUrl, '/'),
        'billing_mode' => in_array($mode, ['balance', 'wallet', 'none'], true) ? $mode : 'balance',
        'currency' => in_array($cur = strtoupper($nv_Request->get_title('currency', 'post', 'VND')), ['VND', 'USD'], true) ? $cur : 'VND',
        'usd_rate' => max(0.0001, $nv_Request->get_float('usd_rate', 'post', 26000)),
        'price_markup' => max(0, $nv_Request->get_float('price_markup', 'post', 1)),
        'min_balance' => $nv_Request->get_float('min_balance', 'post', 0),
        'free_credit' => max(0, $nv_Request->get_float('free_credit', 'post', 0)),
        'allow_unknown_models' => (int) $nv_Request->get_bool('allow_unknown_models', 'post', false),
        'allowed_groups' => implode(',', array_filter($groups)),
        'max_keys_per_user' => min(1000, $nv_Request->get_absint('max_keys_per_user', 'post', 10)),
        'default_rpm' => $nv_Request->get_absint('default_rpm', 'post', 60),
        'default_concurrency' => min(1000, $nv_Request->get_absint('default_concurrency', 'post', 5)),
        'default_daily_limit' => max(0, $nv_Request->get_float('default_daily_limit', 'post', 0)),
        'default_monthly_limit' => max(0, $nv_Request->get_float('default_monthly_limit', 'post', 0)),
        'default_max_tokens' => max(1, $nv_Request->get_absint('default_max_tokens', 'post', 8192)),
        'max_attempts' => max(1, min(10, $nv_Request->get_absint('max_attempts', 'post', 3))),
        'upstream_retry' => (int) $nv_Request->get_bool('upstream_retry', 'post', false),
        'cooldown_seconds' => max(5, $nv_Request->get_absint('cooldown_seconds', 'post', 60)),
        'combo_sticky_limit' => max(1, min(1000, $nv_Request->get_absint('combo_sticky_limit', 'post', 1))),
        'sticky_ttl' => $nv_Request->get_absint('sticky_ttl', 'post', 3600),
        'log_retention_days' => max(1, $nv_Request->get_absint('log_retention_days', 'post', 90)),
        'topup_enabled' => (int) $nv_Request->get_bool('topup_enabled', 'post', false),
        'topup_min' => max(1000, $nv_Request->get_float('topup_min', 'post', 20000)),
        'topup_max' => max(1000, $nv_Request->get_float('topup_max', 'post', 50000000)),
        'topup_prefix' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $nv_Request->get_title('topup_prefix', 'post', 'AIGW')), 0, 10)) ?: 'AIGW',
        'topup_expire_minutes' => max(5, $nv_Request->get_absint('topup_expire_minutes', 'post', 60)),
        'bank_code' => preg_replace('/[^A-Z0-9]/', '', $bank),
        'bank_account' => preg_replace('/[^0-9A-Za-z]/', '', $nv_Request->get_title('bank_account', 'post', '')),
        'bank_account_name' => nv_substr($nv_Request->get_title('bank_account_name', 'post', ''), 0, 100),
        'wallet_module' => preg_replace('/[^a-z0-9_]/', '', strtolower($nv_Request->get_title('wallet_module', 'post', 'wallet'))) ?: 'wallet',
        'wallet_settle_amount' => max(1, $nv_Request->get_float('wallet_settle_amount', 'post', 10000))
    ];
    if ($new['topup_max'] < $new['topup_min']) {
        nv_jsonOutput(['status' => 'error', 'input' => 'topup_max', 'mess' => $nv_Lang->getModule('topup_range_invalid')]);
    }
    // Để trống thì giữ khóa SePay cũ
    $sepay = trim($nv_Request->get_title('sepay_api_key', 'post', ''));
    if ($sepay !== '') {
        $new['sepay_api_key'] = $sepay;
    }
    if ($nv_Request->get_bool('sepay_clear', 'post', false)) {
        $new['sepay_api_key'] = '';
    }

    $sth = $db->prepare('UPDATE ' . $aigw_table . '_config SET config_value=:v WHERE config_name=:n');
    foreach ($new as $name => $value) {
        $sth->bindValue(':n', $name, PDO::PARAM_STR);
        $sth->bindValue(':v', (string) $value, PDO::PARAM_STR);
        $sth->execute();
    }
    Settings::reset();
    nv_insert_logs(NV_LANG_DATA, $module_name, 'Save config', '', $admin_info['userid']);
    nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getGlobal('save_success'), 'refresh' => 1]);
}

$page_title = $nv_Lang->getModule('menu_config');
$selected = array_map('intval', array_filter(explode(',', $aigw_config['allowed_groups'])));
$groups = [];
foreach (nv_groups_list() as $gid => $gtitle) {
    if ($gid == 5 or $gid == 6) {
        continue;
    }
    $groups[] = ['id' => (int) $gid, 'title' => $gtitle, 'checked' => in_array((int) $gid, $selected, true)];
}

$tpl = nv_aigw_admin_tpl('config.tpl');
$tpl->assign('GROUPS', $groups);
$tpl->assign('BANKS', $banks);
$tpl->assign('HAS_SEPAY', $aigw_config['sepay_api_key'] !== '');
$tpl->assign('WALLET_READY', $aigw_billing->walletReady());
$tpl->assign('WEBHOOK_URL', nv_aigw_webhook_url());
$tpl->assign('REWRITE_APACHE', nv_aigw_apache_rule_exists());
$tpl->assign('REWRITE_WORKS', nv_aigw_base_url_works());
$tpl->assign('REWRITE_BETA', nv_aigw_base_url_works('beta'));
$tpl->assign('NGINX_RULE', nv_aigw_nginx_rule());
$tpl->assign('APACHE_RULE', nv_aigw_apache_rule());
$contents = $tpl->fetch('config.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
