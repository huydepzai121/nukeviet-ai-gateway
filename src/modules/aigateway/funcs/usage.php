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
$page_title = $nv_Lang->getModule('nav_usage');
$base_url = $aigw_base_url . '&amp;' . NV_OP_VARIABLE . '=' . $op;
$page_url = $base_url;

// Bộ lọc
$filter = [
    'key' => $nv_Request->get_absint('key', 'get', 0),
    'model' => nv_substr($nv_Request->get_title('model', 'get', ''), 0, 150),
    'status' => $nv_Request->get_title('status', 'get', ''),
    'from' => $nv_Request->get_title('from', 'get', ''),
    'to' => $nv_Request->get_title('to', 'get', '')
];
$where = ['userid=' . $userid];
$params = [];
if ($filter['key'] > 0) {
    $where[] = 'key_id=' . $filter['key'];
    $base_url .= '&amp;key=' . $filter['key'];
}
if ($filter['model'] !== '') {
    $where[] = 'model=:model';
    $params[':model'] = $filter['model'];
    $base_url .= '&amp;model=' . urlencode($filter['model']);
}
if ($filter['status'] === 'ok' or $filter['status'] === 'error') {
    $where[] = $filter['status'] === 'ok' ? 'status_code<400' : 'status_code>=400';
    $base_url .= '&amp;status=' . $filter['status'];
}
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter['from']) ? strtotime($filter['from'] . ' 00:00:00') : mktime(0, 0, 0, (int) date('n'), (int) date('j') - 29);
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter['to']) ? strtotime($filter['to'] . ' 23:59:59') + 1 : NV_CURRENTTIME + 1;
$filter['from'] = date('Y-m-d', $from);
$filter['to'] = date('Y-m-d', $to - 1);
$where[] = 'add_time>=' . (int) $from . ' AND add_time<' . (int) $to;
$base_url .= '&amp;from=' . $filter['from'] . '&amp;to=' . $filter['to'];

$per_page = 30;
$page = max(1, $nv_Request->get_int('page', 'get', 1));
$sqlWhere = implode(' AND ', $where);
// Khoảng ngày khác 30 ngày mặc định cũng là đang lọc
$default_from = date('Y-m-d', mktime(0, 0, 0, (int) date('n'), (int) date('j') - 29));
$is_filtered = ($filter['key'] > 0 or $filter['model'] !== '' or $filter['status'] === 'ok' or $filter['status'] === 'error'
    or $filter['from'] !== $default_from or $filter['to'] !== date('Y-m-d', NV_CURRENTTIME));

$sth = $db->prepare('SELECT COUNT(*) AS num, SUM(input_tokens) AS inp, SUM(output_tokens) AS outp, SUM(cache_read_tokens) AS cr, SUM(cache_write_tokens) AS cw, SUM(charged) AS charged
    FROM ' . $aigw_table . '_logs WHERE ' . $sqlWhere);
$sth->execute($params);
$totals = $sth->fetch();
$num_items = (int) $totals['num'];

$sth = $db->prepare('SELECT l.*, k.title AS key_title, k.key_hint FROM ' . $aigw_table . '_logs l LEFT JOIN ' . $aigw_table . '_keys k ON k.id=l.key_id
    WHERE ' . str_replace(['userid=', 'key_id=', 'model=', 'status_code', 'add_time'], ['l.userid=', 'l.key_id=', 'l.model=', 'l.status_code', 'l.add_time'], $sqlWhere) . '
    ORDER BY l.id DESC LIMIT ' . $per_page . ' OFFSET ' . (($page - 1) * $per_page));
$sth->execute($params);
$logs = $sth->fetchAll();

$keys = $db->query('SELECT id, title, key_hint FROM ' . $aigw_table . '_keys WHERE userid=' . $userid . ' ORDER BY id DESC')->fetchAll();
$models = $db->query('SELECT DISTINCT model FROM ' . $aigw_table . '_logs WHERE userid=' . $userid . ' AND add_time>' . (NV_CURRENTTIME - 90 * 86400) . ' ORDER BY model')->fetchAll(PDO::FETCH_COLUMN);

if ($page > 1) {
    $page_url .= '&amp;page=' . $page;
}
$canonicalUrl = getCanonicalUrl($page_url);

// Form lọc gửi thẳng tới địa chỉ đã rewrite: đi qua index.php sẽ bị chuyển hướng và mất điều kiện lọc.
// Khi site tắt rewrite thì địa chỉ còn tham số, form phải gửi kèm chúng.
$form_action = nv_url_rewrite(nv_aigw_url('usage'), true);

$contents = nv_aigw_page('usage.tpl', [
    'FILTER' => $filter,
    'IS_FILTERED' => $is_filtered,
    'PAGE' => $page,
    'NUM_PAGES' => (int) ceil($num_items / $per_page),
    'PERIOD_LABEL' => date('d/m', $from) . ' - ' . date('d/m/Y', $to - 1),
    'TOTALS' => $totals,
    'NUM_ITEMS' => $num_items,
    'LOGS' => $logs,
    'KEYS' => $keys,
    'MODELS' => $models,
    'TOP_MODELS' => nv_aigw_top_pct(Stats::topModels($db, $aigw_table, $from, $userid, 6)),
    'CHART' => Chart::barLine(Stats::daily($db, $aigw_table, 30, $userid), 'charged', 'requests', 'nv_aigw_money_short', $nv_Lang->getModule('cost'), $nv_Lang->getModule('requests')),
    'FORM_ACTION' => $form_action,
    'FORM_HIDDEN' => str_contains($form_action, '?'),
    'GENERATE_PAGE' => nv_generate_page($base_url, $num_items, $per_page, $page)
]);

include NV_ROOTDIR . '/includes/header.php';
echo nv_site_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
