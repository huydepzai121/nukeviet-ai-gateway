<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Shared\ProviderCatalog;

/*
 * Giá của ảnh, giọng nói, video và tìm kiếm, tính theo ảnh, phút, giây hoặc lượt.
 * Model chat và embeddings đặt giá trong giao diện console.
 */

$core = Core::ofSite($module_name);

// Mọi POST tới trang này là thao tác AJAX: thiếu "action" vẫn trả JSON lỗi thay vì trang HTML
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' || $nv_Request->isset_request('action', 'post')) {
    nv_aigw_admin_check();
    $action = $nv_Request->get_title('action', 'post', '');
    $model = preg_replace('/[^A-Za-z0-9._:\/@-]/', '', $nv_Request->get_title($action === 'delete' ? 'id' : 'model', 'post', ''));
    if ($action === 'delete') {
        $core->sql->exec('DELETE FROM ' . $aigw_table . "_model_prices WHERE model_name=? AND kind<>''", [$model]);
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Delete media price', $model, $admin_info['userid']);
        nv_jsonOutput(['status' => 'success', 'refresh' => 1]);
    }
    if ($action === 'save') {
        $kind = $nv_Request->get_title('kind', 'post', '');
        if ($model === '' or strlen($model) > 190) {
            nv_jsonOutput(['status' => 'error', 'input' => 'model', 'mess' => $nv_Lang->getModule('model_empty')]);
        }
        if (!in_array($kind, ProviderCatalog::KINDS, true)) {
            nv_jsonOutput(['status' => 'error', 'input' => 'kind', 'mess' => $nv_Lang->getModule('kind_empty')]);
        }
        $number = fn (string $field) => min(1000000, max(0, $nv_Request->get_float($field, 'post', 0)));
        [$unit, $input, $output] = array_map($number, ['price_unit', 'price_input', 'price_output']);
        // Tỷ lệ 1 là 2 USD cho 1 triệu token đầu vào, giá đầu ra lưu theo giá đầu vào
        $base = $input > 0 ? $input : ($output > 0 ? 0.0001 : 0);
        $row = [-1, $base / 2, $base > 0 ? $output / $base : 0, $kind, $unit];
        // Tìm kiếm web gọi theo tên nhà cung cấp nên không áp cho tên có thêm đuôi
        $core->sql->exec('INSERT INTO ' . $aigw_table . '_model_prices (model_name, per_call, input, completion, kind, unit_price, cache, cache_write, by_prefix) VALUES (?, ?, ?, ?, ?, ?, 1, 1, ?)
            ON DUPLICATE KEY UPDATE per_call=VALUES(per_call), input=VALUES(input), completion=VALUES(completion), kind=VALUES(kind), unit_price=VALUES(unit_price)', [$model, ...$row, (int) ($kind !== 'web')]);
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Save media price', $model, $admin_info['userid']);
        nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getGlobal('save_success'), 'refresh' => 1]);
    }
    nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
}

$page_title = $nv_Lang->getModule('menu_models');
$rows = [];
foreach ($core->prices->own() as $name => $r) {
    if ($r['kind'] === '') {
        continue;
    }
    $row = ['model' => (string) $name, 'kind' => $r['kind'], 'price_unit' => (float) $r['unit_price'], 'price_input' => round($r['input'] * 2, 6), 'price_output' => round($r['input'] * 2 * $r['completion'], 6)];
    $rows[] = $row + ['json' => json_encode($row)];
}

$tpl = nv_aigw_admin_tpl('models.tpl');
$tpl->assign('ROWS', $rows);
$tpl->assign('KINDS', ProviderCatalog::KINDS);
$tpl->assign('CONSOLE_URL', nv_aigw_console_url('models/metadata'));
$contents = $tpl->fetch('models.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
