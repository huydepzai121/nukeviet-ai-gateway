<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Stats;

$page_title = $nv_Lang->getModule('dashboard');

$today = mktime(0, 0, 0);
$monthStart = mktime(0, 0, 0, (int) date('n'), 1);

$upstreams = $db->query('SELECT id, title, provider, status, cooldown_until, fail_count, last_error, last_error_time, last_used, total_requests, total_errors FROM ' . $aigw_table . '_upstreams ORDER BY priority, id')->fetchAll();
$health = ['ok' => 0, 'cooling' => 0, 'off' => 0];
foreach ($upstreams as &$u) {
    $u['state'] = !$u['status'] ? 'off' : ((int) $u['cooldown_until'] > NV_CURRENTTIME ? 'cooling' : 'ok');
    $health[$u['state']]++;
}
unset($u);

$top_users = $db->query('SELECT l.userid, u.username, COUNT(*) AS requests, SUM(l.charged) AS charged, SUM(l.input_tokens+l.output_tokens+l.cache_read_tokens+l.cache_write_tokens) AS tokens
    FROM ' . $aigw_table . '_logs l LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' u ON u.userid=l.userid
    WHERE l.add_time>=' . $monthStart . ' GROUP BY l.userid ORDER BY charged DESC LIMIT 8')->fetchAll();

$recent_errors = $db->query('SELECT l.add_time, l.model, l.status_code, l.error, l.endpoint, up.title AS upstream FROM ' . $aigw_table . '_logs l
    LEFT JOIN ' . $aigw_table . '_upstreams up ON up.id=l.upstream_id WHERE l.status_code>=400 ORDER BY l.id DESC LIMIT 8')->fetchAll();

$counts = [
    'keys' => (int) $db->query('SELECT COUNT(*) FROM ' . $aigw_table . '_keys WHERE status=1')->fetchColumn(),
    'users' => (int) $db->query('SELECT COUNT(DISTINCT userid) FROM ' . $aigw_table . '_keys')->fetchColumn(),
    'inflight' => (int) $db->query('SELECT COUNT(*) FROM ' . $aigw_table . '_inflight WHERE start_time>' . (NV_CURRENTTIME - 1800))->fetchColumn(),
    'topup_month' => (float) $db->query('SELECT SUM(amount) FROM ' . $aigw_table . "_transactions WHERE type='topup' AND add_time>=" . $monthStart)->fetchColumn()
];

$my_head .= '<script src="' . ASSETS_STATIC_URL . '/js/chart/chart.min.js"></script>' . PHP_EOL;

$tpl = nv_aigw_admin_tpl('main.tpl');
$tpl->assign('TODAY', Stats::summary($db, $aigw_table, $today, NV_CURRENTTIME + 1));
$tpl->assign('MONTH', Stats::summary($db, $aigw_table, $monthStart, NV_CURRENTTIME + 1));
$tpl->assign('CHART', json_encode(Stats::daily($db, $aigw_table, 30)));
$tpl->assign('TOP_MODELS', Stats::topModels($db, $aigw_table, $monthStart));
$tpl->assign('TOP_USERS', $top_users);
$tpl->assign('UPSTREAMS', $upstreams);
$tpl->assign('HEALTH', $health);
$tpl->assign('ERRORS', $recent_errors);
$tpl->assign('COUNTS', $counts);
$tpl->assign('UPSTREAMS_URL', nv_aigw_admin_url('upstreams'));
$tpl->assign('LOGS_URL', nv_aigw_admin_url('logs'));
$tpl->assign('ADD_UPSTREAM_URL', nv_aigw_admin_url('upstreams', ['add' => 1]));
$contents = $tpl->fetch('main.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
