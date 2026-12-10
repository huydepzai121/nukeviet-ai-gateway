<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

// Mọi POST tới trang này là thao tác AJAX: thiếu "action" vẫn trả JSON lỗi thay vì trang HTML
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' || $nv_Request->isset_request('action', 'post')) {
    nv_aigw_admin_check();
    if ($nv_Request->get_title('action', 'post', '') === 'purge') {
        $days = max(1, (int) $aigw_config['log_retention_days']);
        $n = $db->exec('DELETE FROM ' . $aigw_table . '_logs WHERE add_time<' . (NV_CURRENTTIME - $days * 86400));
        nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getModule('logs_purged', (int) $n), 'refresh' => 1]);
    }
    nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
}

$page_title = $nv_Lang->getModule('menu_logs');
$per_page = 50;
$page = max(1, $nv_Request->get_int('page', 'get', 1));
$f = [
    'user' => nv_substr($nv_Request->get_title('user', 'get', ''), 0, 100),
    'model' => nv_substr($nv_Request->get_title('model', 'get', ''), 0, 150),
    'upstream' => $nv_Request->get_absint('upstream', 'get', 0),
    'status' => $nv_Request->get_title('status', 'get', ''),
    'from' => $nv_Request->get_title('from', 'get', ''),
    'to' => $nv_Request->get_title('to', 'get', '')
];
$where = [];
$params = [];
$base_url = nv_aigw_admin_url($op);
if ($f['user'] !== '') {
    $where[] = 'u.username=:user';
    $params[':user'] = $f['user'];
}
if ($f['model'] !== '') {
    $where[] = 'l.model=:model';
    $params[':model'] = $f['model'];
}
if ($f['upstream']) {
    $where[] = 'l.upstream_id=' . $f['upstream'];
}
if ($f['status'] === 'ok') {
    $where[] = 'l.status_code<400';
} elseif ($f['status'] === 'error') {
    $where[] = 'l.status_code>=400';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) {
    $where[] = 'l.add_time>=' . (int) strtotime($f['from']);
} else {
    $f['from'] = '';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) {
    $where[] = 'l.add_time<=' . (int) strtotime($f['to'] . ' 23:59:59');
} else {
    $f['to'] = '';
}
foreach ($f as $k => $v) {
    if ($v !== '' and $v !== 0) {
        $base_url .= '&amp;' . $k . '=' . urlencode((string) $v);
    }
}
$from = ' FROM ' . $aigw_table . '_logs l LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' u ON u.userid=l.userid
    LEFT JOIN ' . $aigw_table . '_keys k ON k.id=l.key_id LEFT JOIN ' . $aigw_table . '_upstreams up ON up.id=l.upstream_id'
    . (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where));

$sth = $db->prepare('SELECT COUNT(*) AS n, SUM(l.input_tokens) AS input, SUM(l.output_tokens) AS output, SUM(l.cache_read_tokens+l.cache_write_tokens) AS cache, SUM(l.cost_usd) AS cost, SUM(l.charged) AS charged' . $from);
$sth->execute($params);
$totals = $sth->fetch();
$num_items = (int) $totals['n'];

$sth = $db->prepare('SELECT l.*, u.username, k.title AS key_title, k.key_hint, up.title AS upstream_title' . $from . ' ORDER BY l.id DESC LIMIT ' . $per_page . ' OFFSET ' . (($page - 1) * $per_page));
$sth->execute($params);
$rows = $sth->fetchAll();

$tpl = nv_aigw_admin_tpl('logs.tpl');
$tpl->assign('ROWS', $rows);
$tpl->assign('F', $f);
$tpl->assign('TOTALS', $totals);
$tpl->assign('NUM_ITEMS', $num_items);
$tpl->assign('UPSTREAMS', $db->query('SELECT id, title FROM ' . $aigw_table . '_upstreams ORDER BY title')->fetchAll(PDO::FETCH_KEY_PAIR));
$tpl->assign('MODELS', $db->query('SELECT DISTINCT model FROM ' . $aigw_table . '_logs ORDER BY model LIMIT 300')->fetchAll(PDO::FETCH_COLUMN));
$tpl->assign('GENERATE_PAGE', nv_generate_page($base_url, $num_items, $per_page, $page));
$contents = $tpl->fetch('logs.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
