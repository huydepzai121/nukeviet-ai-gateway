<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Keys;
use NukeViet\Module\aigateway\Shared\Stats;

$userid = (int) $user_info['userid'];

// Xử lý AJAX: tạo, khóa/mở, xóa key
if ($nv_Request->isset_request('action', 'post')) {
    if (!csrf_check($nv_Request->get_string('checkss', 'post'), $csrf_key)) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getGlobal('error_checkss')]);
    }
    $action = $nv_Request->get_title('action', 'post', '');

    if ($action === 'create') {
        $title = nv_substr($nv_Request->get_title('title', 'post', ''), 0, 100);
        if ($title === '') {
            nv_jsonOutput(['status' => 'error', 'input' => 'title', 'mess' => $nv_Lang->getModule('key_title_empty')]);
        }
        $count = (int) $db->query('SELECT COUNT(*) FROM ' . $aigw_table . '_keys WHERE userid=' . $userid)->fetchColumn();
        if ($count >= max(1, (int) $aigw_config['max_keys_per_user'])) {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('key_max_reached', (int) $aigw_config['max_keys_per_user'])]);
        }
        $limits = [
            'daily_limit' => max(0, $nv_Request->get_float('daily_limit', 'post', 0)),
            'monthly_limit' => max(0, $nv_Request->get_float('monthly_limit', 'post', 0)),
            'allowed_models' => nv_substr(trim(strip_tags($nv_Request->get_textarea('allowed_models', '', '', false))), 0, 2000)
        ];
        // Thành viên không đặt được hạn mức cao hơn mặc định của admin
        foreach (['daily_limit' => 'default_daily_limit', 'monthly_limit' => 'default_monthly_limit'] as $k => $def) {
            if ((float) $aigw_config[$def] > 0 and ($limits[$k] <= 0 or $limits[$k] > (float) $aigw_config[$def])) {
                $limits[$k] = (float) $aigw_config[$def];
            }
        }
        ['id' => $id, 'key' => $key, 'hint' => $hint] = Keys::create($db, $aigw_table, $userid, $title, $aigw_config, $limits);
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Create API key', $title . ' (' . $hint . ')', $userid);
        // Quà tặng khi tạo khóa đầu tiên, mỗi thành viên một lần (ref không trùng)
        if ($count === 0 and (float) $aigw_config['free_credit'] > 0 and $aigw_billing->mode() === 'balance') {
            $aigw_billing->credit($userid, (float) $aigw_config['free_credit'], 'admin', 'free:' . $userid, $nv_Lang->getModule('free_credit_note'));
        }
        nv_jsonOutput(['status' => 'success', 'key' => $key, 'id' => $id]);
    }

    $id = $nv_Request->get_absint('id', 'post', 0);
    $row = $db->query('SELECT id, status, title FROM ' . $aigw_table . '_keys WHERE id=' . $id . ' AND userid=' . $userid)->fetch();
    if (empty($row)) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('key_not_found')]);
    }
    if ($action === 'toggle') {
        if ((int) $row['status'] === 2) {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('key_locked_by_admin')]);
        }
        $db->exec('UPDATE ' . $aigw_table . '_keys SET status=' . ((int) $row['status'] === 1 ? 0 : 1) . ' WHERE id=' . $id);
        nv_jsonOutput(['status' => 'success', 'refresh' => 1]);
    }
    if ($action === 'delete') {
        $db->exec('DELETE FROM ' . $aigw_table . '_keys WHERE id=' . $id);
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Delete API key', $row['title'], $userid);
        nv_jsonOutput(['status' => 'success', 'refresh' => 1]);
    }
    nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
}

$page_title = $nv_Lang->getModule('nav_dashboard');
$page_url = $aigw_base_url;
$canonicalUrl = getCanonicalUrl($page_url);

$today = mktime(0, 0, 0);
$monthStart = mktime(0, 0, 0, (int) date('n'), 1);
$stat_today = Stats::summary($db, $aigw_table, $today, NV_CURRENTTIME + 1, $userid);
$stat_month = Stats::summary($db, $aigw_table, $monthStart, NV_CURRENTTIME + 1, $userid);
$daily = Stats::daily($db, $aigw_table, 14, $userid);
$top_models = Stats::topModels($db, $aigw_table, $monthStart, $userid, 6);

$keys = [];
$result = $db->query('SELECT * FROM ' . $aigw_table . '_keys WHERE userid=' . $userid . ' ORDER BY id DESC');
while ($row = $result->fetch()) {
    $row['day_cost_now'] = (int) $row['day_key'] === (int) date('Ymd') ? (float) $row['day_cost'] : 0;
    $row['month_cost_now'] = (int) $row['month_key'] === (int) date('Ym') ? (float) $row['month_cost'] : 0;
    $row['status_class'] = nv_aigw_key_status_class((int) $row['status']);
    $row['expired'] = ((int) $row['expire_time'] > 0 && (int) $row['expire_time'] < NV_CURRENTTIME);
    $keys[] = $row;
}

$my_head .= '<script src="' . ASSETS_STATIC_URL . '/js/chart/chart.min.js"></script>' . PHP_EOL;

$contents = nv_aigw_page('main.tpl', [
    'BALANCE' => $aigw_billing->info($userid),
    'CAN_SPEND' => $aigw_billing->canSpend($userid),
    'TODAY' => $stat_today,
    'MONTH' => $stat_month,
    'CHART' => json_encode($daily),
    'TOP_MODELS' => $top_models,
    'KEYS' => $keys,
    'MAX_KEYS' => (int) $aigw_config['max_keys_per_user'],
    'CONFIG' => $aigw_config,
    'CHECKSS' => csrf_create($csrf_key),
    'FORM_ACTION' => $aigw_base_url,
    'USERNAME' => $user_info['username'],
    'TOPUP_URL' => $aigw_base_url . '&amp;' . NV_OP_VARIABLE . '=topup',
    'USAGE_URL' => $aigw_base_url . '&amp;' . NV_OP_VARIABLE . '=usage',
    'MODELS_URL' => $aigw_base_url . '&amp;' . NV_OP_VARIABLE . '=models'
]);

include NV_ROOTDIR . '/includes/header.php';
echo nv_site_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
