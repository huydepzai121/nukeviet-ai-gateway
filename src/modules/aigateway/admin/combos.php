<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Gateway\CapacityAdapter;
use NukeViet\Module\aigateway\Gateway\Router;
use NukeViet\Module\aigateway\Shared\Combos;
use NukeViet\Module\aigateway\Shared\ModelCaps;
use NukeViet\Module\aigateway\Shared\Pricing;
use NukeViet\Module\aigateway\Shared\Settings;

// Mọi POST tới trang này là thao tác AJAX: thiếu "action" vẫn trả JSON lỗi thay vì trang HTML
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' || $nv_Request->isset_request('action', 'post')) {
    nv_aigw_admin_check();
    $action = $nv_Request->get_title('action', 'post', '');
    $id = $nv_Request->get_absint('id', 'post', 0);

    if ($action === 'save') {
        $models = Combos::parseModels(strip_tags($nv_Request->get_textarea('models', '', '', false)));
        $strategy = $nv_Request->get_title('strategy', 'post', 'fallback');
        $data = [
            'name' => nv_substr($nv_Request->get_title('name', 'post', ''), 0, 150),
            'title' => nv_substr($nv_Request->get_title('title', 'post', ''), 0, 190),
            'strategy' => in_array($strategy, Combos::STRATEGIES, true) ? $strategy : 'fallback',
            'models' => implode("\n", $models),
            'judge_model' => nv_substr($nv_Request->get_title('judge_model', 'post', ''), 0, 150),
            'router_model' => nv_substr($nv_Request->get_title('router_model', 'post', ''), 0, 150),
            'smart_policy' => $nv_Request->get_title('smart_policy', 'post', 'smart'),
            'smart_threshold' => max(1, min(100, $nv_Request->get_absint('smart_threshold', 'post', 80))),
            'is_public' => $nv_Request->get_bool('is_public', 'post', false) ? 1 : 0,
            'status' => $nv_Request->get_bool('status', 'post', false) ? 1 : 0,
            'weight' => $nv_Request->get_absint('weight', 'post', 0)
        ];
        if (!in_array($data['smart_policy'], Combos::POLICIES, true)) {
            $data['smart_policy'] = 'smart';
        }
        if (!preg_match(Combos::NAME_REGEX, $data['name'])) {
            nv_jsonOutput(['status' => 'error', 'input' => 'name', 'mess' => $nv_Lang->getModule('combo_name_invalid')]);
        }
        $sth = $db->prepare('SELECT id FROM ' . $aigw_table . '_combos WHERE name=:n AND id!=' . $id);
        $sth->bindValue(':n', $data['name'], PDO::PARAM_STR);
        $sth->execute();
        if ($sth->fetchColumn()) {
            nv_jsonOutput(['status' => 'error', 'input' => 'name', 'mess' => $nv_Lang->getModule('combo_name_exists')]);
        }
        $sth = $db->prepare('SELECT id FROM ' . $aigw_table . '_models WHERE model=:n');
        $sth->bindValue(':n', $data['name'], PDO::PARAM_STR);
        $sth->execute();
        if ($sth->fetchColumn()) {
            nv_jsonOutput(['status' => 'error', 'input' => 'name', 'mess' => $nv_Lang->getModule('combo_name_is_model')]);
        }
        if (empty($models)) {
            nv_jsonOutput(['status' => 'error', 'input' => 'models', 'mess' => $nv_Lang->getModule('combo_models_empty')]);
        }
        if ($data['strategy'] === 'smart') {
            $served = array_filter($db->query('SELECT models FROM ' . $aigw_table . "_upstreams WHERE status=1 AND api_format='openai'")->fetchAll(PDO::FETCH_COLUMN), fn ($m) => Router::mapModel((string) $m, $data['router_model']) !== null);
            if ($data['router_model'] === '' or empty($served)) {
                nv_jsonOutput(['status' => 'error', 'input' => 'router_model', 'mess' => $nv_Lang->getModule('combo_router_invalid')]);
            }
        }
        // Model phải có giá hoặc là combo khác, nếu không khách gọi sẽ luôn bị từ chối
        if (empty($aigw_config['allow_unknown_models'])) {
            $names = $db->query('SELECT name FROM ' . $aigw_table . '_combos')->fetchAll(PDO::FETCH_COLUMN);
            foreach (['models' => $models, 'judge_model' => array_filter([$data['judge_model']])] as $input => $list) {
                foreach ($list as $m) {
                    if (!in_array($m, $names, true) and Pricing::find($db, $aigw_table, $m, null) === null) {
                        nv_jsonOutput(['status' => 'error', 'input' => $input, 'mess' => $nv_Lang->getModule('combo_model_unknown', nv_htmlspecialchars($m))]);
                    }
                }
            }
        }
        // Đổi danh sách model thì vòng xoay bắt đầu lại từ đầu
        $data['rr_seq'] = 0;
        if ($id > 0) {
            $sql = 'UPDATE ' . $aigw_table . '_combos SET ' . implode(', ', array_map(fn ($f) => $f . '=:' . $f, array_keys($data))) . ' WHERE id=' . $id;
        } else {
            $data['add_time'] = NV_CURRENTTIME;
            $sql = 'INSERT INTO ' . $aigw_table . '_combos (' . implode(', ', array_keys($data)) . ') VALUES (:' . implode(', :', array_keys($data)) . ')';
        }
        $sth = $db->prepare($sql);
        foreach ($data as $f => $v) {
            $sth->bindValue(':' . $f, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $sth->execute();
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Save combo', $data['name'], $admin_info['userid']);
        nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getGlobal('save_success'), 'refresh' => 1]);
    }
    if ($action === 'adapter') {
        // Model dự phòng cho ảnh, PDF, âm thanh, video
        $names = $db->query('SELECT name FROM ' . $aigw_table . '_combos')->fetchAll(PDO::FETCH_COLUMN);
        $pools = [];
        foreach (CapacityAdapter::CAPS as $cap) {
            $input = 'models_' . $cap;
            $models = Combos::parseModels(strip_tags($nv_Request->get_textarea($input, '', '', false)));
            foreach ($models as $m) {
                if (in_array($m, $names, true)) {
                    continue;
                }
                if (empty($aigw_config['allow_unknown_models']) and Pricing::find($db, $aigw_table, $m, null) === null) {
                    nv_jsonOutput(['status' => 'error', 'input' => $input, 'mess' => $nv_Lang->getModule('combo_model_unknown', nv_htmlspecialchars($m))]);
                }
                if (!ModelCaps::supports($m, [$cap])) {
                    nv_jsonOutput(['status' => 'error', 'input' => $input, 'mess' => $nv_Lang->getModule('adapter_model_unfit', nv_htmlspecialchars($m))]);
                }
            }
            $enabled = $nv_Request->get_bool('enabled_' . $cap, 'post', false);
            if ($enabled and empty($models)) {
                nv_jsonOutput(['status' => 'error', 'input' => $input, 'mess' => $nv_Lang->getModule('adapter_models_empty')]);
            }
            $pools[$cap] = ['enabled' => $enabled, 'round_robin' => $nv_Request->get_bool('rotate_' . $cap, 'post', false), 'models' => $models];
        }
        $sth = $db->prepare('UPDATE ' . $aigw_table . "_config SET config_value=:v WHERE config_name='capacity_adapter'");
        $sth->bindValue(':v', json_encode($pools, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PDO::PARAM_STR);
        $sth->execute();
        Settings::reset();
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Save capacity adapter', '', $admin_info['userid']);
        nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getGlobal('save_success'), 'refresh' => 1]);
    }
    if ($action === 'delete') {
        $db->exec('DELETE FROM ' . $aigw_table . '_combos WHERE id=' . $id);
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Delete combo', 'ID ' . $id, $admin_info['userid']);
        nv_jsonOutput(['status' => 'success', 'refresh' => 1]);
    }
    if ($action === 'toggle') {
        $db->exec('UPDATE ' . $aigw_table . '_combos SET status=1-status WHERE id=' . $id);
        nv_jsonOutput(['status' => 'success']);
    }
    nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
}

$page_title = $nv_Lang->getModule('menu_combos');
$rows = $db->query('SELECT * FROM ' . $aigw_table . '_combos ORDER BY weight ASC, id ASC')->fetchAll();
foreach ($rows as &$r) {
    $r['list'] = Combos::parseModels((string) $r['models']);
    $r['json'] = json_encode($r);
}
unset($r);

$tpl = nv_aigw_admin_tpl('combos.tpl');
$tpl->assign('ROWS', $rows);
$tpl->assign('STRATEGIES', Combos::STRATEGIES);
$tpl->assign('POLICIES', Combos::POLICIES);
$tpl->assign('MODELS', array_merge(array_column($rows, 'name'), array_map('strval', array_keys(Pricing::all($db, $aigw_table)))));
$tpl->assign('POOLS', CapacityAdapter::pools((string) $aigw_config['capacity_adapter']));
$contents = $tpl->fetch('combos.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
