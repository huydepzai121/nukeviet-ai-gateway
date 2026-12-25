<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Pricing;
use NukeViet\Module\aigateway\Shared\ProviderCatalog;

// Mọi POST tới trang này là thao tác AJAX: thiếu "action" vẫn trả JSON lỗi thay vì trang HTML
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' || $nv_Request->isset_request('action', 'post')) {
    nv_aigw_admin_check();
    $action = $nv_Request->get_title('action', 'post', '');
    $id = $nv_Request->get_absint('id', 'post', 0);

    if ($action === 'save') {
        $data = [
            'model' => preg_replace('/[^A-Za-z0-9._:\/@-]/', '', $nv_Request->get_title('model', 'post', '')),
            'title' => nv_substr($nv_Request->get_title('title', 'post', ''), 0, 190),
            'vendor' => preg_replace('/[^a-z0-9_-]/', '', strtolower($nv_Request->get_title('vendor', 'post', ''))),
            'price_input' => max(0, $nv_Request->get_float('price_input', 'post', 0)),
            'price_output' => max(0, $nv_Request->get_float('price_output', 'post', 0)),
            'price_cache_write' => max(0, $nv_Request->get_float('price_cache_write', 'post', 0)),
            'price_cache_read' => max(0, $nv_Request->get_float('price_cache_read', 'post', 0)),
            'price_unit' => max(0, $nv_Request->get_float('price_unit', 'post', 0)),
            'kind' => $nv_Request->get_title('kind', 'post', ''),
            'context_window' => $nv_Request->get_absint('context_window', 'post', 0),
            'is_public' => $nv_Request->get_bool('is_public', 'post', false) ? 1 : 0,
            'status' => $nv_Request->get_bool('status', 'post', false) ? 1 : 0,
            'weight' => $nv_Request->get_absint('weight', 'post', 0)
        ];
        if ($data['model'] === '') {
            nv_jsonOutput(['status' => 'error', 'input' => 'model', 'mess' => $nv_Lang->getModule('model_empty')]);
        }
        if (!in_array($data['kind'], ProviderCatalog::KINDS, true)) {
            $data['kind'] = '';
        }
        $sth = $db->prepare('SELECT id FROM ' . $aigw_table . '_models WHERE model=:m AND id!=' . $id);
        $sth->bindValue(':m', $data['model'], PDO::PARAM_STR);
        $sth->execute();
        if ($sth->fetchColumn()) {
            nv_jsonOutput(['status' => 'error', 'input' => 'model', 'mess' => $nv_Lang->getModule('model_exists')]);
        }
        if ($id > 0) {
            $sql = 'UPDATE ' . $aigw_table . '_models SET ' . implode(', ', array_map(fn ($f) => $f . '=:' . $f, array_keys($data))) . ' WHERE id=' . $id;
        } else {
            $data['add_time'] = NV_CURRENTTIME;
            $sql = 'INSERT INTO ' . $aigw_table . '_models (' . implode(', ', array_keys($data)) . ') VALUES (:' . implode(', :', array_keys($data)) . ')';
        }
        $sth = $db->prepare($sql);
        foreach ($data as $f => $v) {
            $sth->bindValue(':' . $f, is_float($v) ? number_format($v, 6, '.', '') : $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $sth->execute();
        nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getGlobal('save_success'), 'refresh' => 1]);
    }
    if ($action === 'delete') {
        $db->exec('DELETE FROM ' . $aigw_table . '_models WHERE id=' . $id);
        nv_jsonOutput(['status' => 'success', 'refresh' => 1]);
    }
    if ($action === 'toggle') {
        $db->exec('UPDATE ' . $aigw_table . '_models SET status=1-status WHERE id=' . $id);
        nv_jsonOutput(['status' => 'success']);
    }
    nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
}

$page_title = $nv_Lang->getModule('menu_models');
$rows = $db->query('SELECT * FROM ' . $aigw_table . '_models ORDER BY weight ASC, model ASC')->fetchAll();
foreach ($rows as &$r) {
    $r['sell_input'] = Pricing::displayPrice((float) $r['price_input'], $aigw_config);
    $r['sell_output'] = Pricing::displayPrice((float) $r['price_output'], $aigw_config);
    $r['sell_unit'] = Pricing::displayPrice((float) $r['price_unit'], $aigw_config);
    $r['json'] = json_encode($r);
}
unset($r);

$tpl = nv_aigw_admin_tpl('models.tpl');
$tpl->assign('ROWS', $rows);
$tpl->assign('KINDS', ProviderCatalog::KINDS);
$contents = $tpl->fetch('models.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
