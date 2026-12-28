<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Chart;
use NukeViet\Module\aigateway\Shared\Stats;

$userid = (int) $user_info['userid'];

$page_title = $nv_Lang->getModule('nav_dashboard');
$page_url = nv_aigw_url('dashboard');
$canonicalUrl = getCanonicalUrl($page_url);

$today = mktime(0, 0, 0);
$monthStart = mktime(0, 0, 0, (int) date('n'), 1);
$stat_today = Stats::summary($db, $aigw_table, $today, NV_CURRENTTIME + 1, $userid);
$stat_month = Stats::summary($db, $aigw_table, $monthStart, NV_CURRENTTIME + 1, $userid);
$daily = Stats::daily($db, $aigw_table, 14, $userid);
$top_models = nv_aigw_top_pct(Stats::topModels($db, $aigw_table, $monthStart, $userid, 5));

$keys = [];
$result = $db->query('SELECT * FROM ' . $aigw_table . '_keys WHERE userid=' . $userid . ' ORDER BY last_used DESC, id DESC LIMIT 4');
while ($row = $result->fetch()) {
    $row['status_class'] = nv_aigw_key_status_class((int) $row['status']);
    $row['expired'] = ((int) $row['expire_time'] > 0 && (int) $row['expire_time'] < NV_CURRENTTIME);
    $keys[] = $row;
}
$key_count = (int) $db->query('SELECT COUNT(*) FROM ' . $aigw_table . '_keys WHERE userid=' . $userid)->fetchColumn();

$contents = nv_aigw_page('dashboard.tpl', [
    'BALANCE' => $aigw_billing->info($userid),
    'CAN_SPEND' => $aigw_billing->canSpend($userid),
    'TODAY' => $stat_today,
    'MONTH' => $stat_month,
    'CHART' => Chart::barLine($daily, 'charged', 'requests', 'nv_aigw_money_short', $nv_Lang->getModule('cost'), $nv_Lang->getModule('requests')),
    'TOP_MODELS' => $top_models,
    'KEYS' => $keys,
    'KEY_COUNT' => $key_count,
    'MAX_KEYS' => (int) $aigw_config['max_keys_per_user']
]);

include NV_ROOTDIR . '/includes/header.php';
echo nv_site_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
