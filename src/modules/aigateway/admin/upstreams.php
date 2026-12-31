<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Gateway\GoogleAuth;
use NukeViet\Module\aigateway\Gateway\Kernel;
use NukeViet\Module\aigateway\Gateway\UpstreamClient;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Declared;
use NukeViet\Module\aigateway\Shared\ProviderCatalog;

$core = Core::ofSite($module_name);

$providers = [
    'anthropic' => ['format' => 'anthropic', 'base' => Kernel::DEFAULT_BASE['anthropic']],
    'openai' => ['format' => 'openai', 'base' => Kernel::DEFAULT_BASE['openai']],
    'gemini' => ['format' => 'openai', 'base' => Kernel::DEFAULT_BASE['gemini']],
    'bedrock' => ['format' => 'anthropic', 'base' => ''],
    'openai_compat' => ['format' => 'openai', 'base' => ''],
    'responses_compat' => ['format' => 'responses', 'base' => ''],
    'anthropic_compat' => ['format' => 'anthropic', 'base' => '']
];

/**
 * Kênh khai báo ở trang này, viết lại theo các ô của biểu mẫu
 */
function nv_aigw_declared(?Channel $c): ?array
{
    if ($c === null or !isset($c->legacy['provider'])) {
        return null;
    }
    $old = $c->legacy + ['catalog' => '', 'api_format' => 'openai', 'aws_region' => '', 'aws_access_key' => '', 'aws_secret_key' => '', 'extra_headers' => '', 'max_concurrency' => 0, 'timeout' => 600, 'tail' => ''];

    return [
        'id' => $c->id, 'title' => $c->name, 'base_url' => $c->baseUrl === '' ? '' : $c->baseUrl . $old['tail'], 'models' => Declared::text($c), 'priority' => $c->priority, 'weight' => $c->weight,
        'status' => (int) ($c->status === Channel::ENABLED), 'api_key' => $c->sealedKey, 'plain_key' => $c->key, 'cooldown_until' => $c->cooldownUntil
    ] + $old;
}

/**
 * Gọi endpoint danh sách model của upstream, null nếu upstream không có endpoint này
 */
function nv_aigw_fetch_models(array $row, string $key): ?array
{
    global $providers;

    $entry = ProviderCatalog::get((string) $row['catalog']);
    $base = rtrim($row['base_url'] ?: ($entry['bases'][$entry['default'] ?? ''] ?? ($providers[$row['provider']]['base'] ?? '')), '/');
    if ($row['provider'] === 'bedrock' or $row['catalog'] === 'azure' or !empty($entry['google']) or $base === '' or str_contains($base, '{')) {
        return null;
    }
    $anthropic = $row['api_format'] === 'anthropic';
    if (!empty($entry['models_url']) and in_array($base, $entry['bases'], true)) {
        $url = $entry['models_url'];
    } else {
        $url = ($anthropic && !str_ends_with($base, '/v1') ? $base . '/v1' : $base) . '/models';
    }
    $headers = [];
    if ($key !== '' and $anthropic) {
        $headers['x-api-key'] = $key;
    }
    if ($key !== '' and (!$anthropic or $entry !== null)) {
        $headers['Authorization'] = 'Bearer ' . $key;
    }
    $anthropic && $headers['anthropic-version'] = '2023-06-01';

    return UpstreamClient::get($url, $headers);
}

// Lấy danh sách model ngay trên biểu mẫu, dùng khóa vừa nhập hoặc khóa đã lưu
if ($nv_Request->get_title('action', 'post', '') === 'fetch_models') {
    nv_aigw_admin_check();
    $id = $nv_Request->get_absint('id', 'post', 0);
    $provider = $nv_Request->get_title('provider', 'post', '');
    $base_url = trim($nv_Request->get_title('base_url', 'post', ''));
    $key = trim($nv_Request->get_string('api_key', 'post', ''));
    if (!isset($providers[$provider]) or ($base_url !== '' and !preg_match('#^https?://[^\s/$.?\#].[^\s]*$#i', $base_url))) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('upstream_base_invalid')]);
    }
    if ($key === '' and $id > 0) {
        // Khóa đã lưu chỉ gửi tới đúng địa chỉ đã lưu
        $saved = nv_aigw_declared($core->channels->find($id));
        if ($saved !== null and $saved['base_url'] === $base_url) {
            $key = $saved['plain_key'];
        }
    }
    $res = nv_aigw_fetch_models(['catalog' => $nv_Request->get_title('catalog', 'post', ''), 'provider' => $provider, 'base_url' => $base_url, 'api_format' => $providers[$provider]['format']], $key);
    if ($res === null) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('upstream_test_unsupported')]);
    }
    $json = json_decode($res['body'], true);
    $list = is_array($json['data'] ?? null) ? $json['data'] : (is_array($json['models'] ?? null) ? $json['models'] : (is_array($json) && array_is_list($json) ? $json : []));
    $names = [];
    foreach ($list as $m) {
        $name = is_string($m) ? $m : ($m['id'] ?? ($m['name'] ?? ''));
        if (is_string($name) and preg_match('/^[A-Za-z0-9._:\/@-]{1,150}$/', $name)) {
            $names[] = $name;
        }
    }
    if ($res['errno'] !== 0 or $res['status'] !== 200 or empty($names)) {
        $error = $res['errno'] !== 0 ? $res['error'] : 'HTTP ' . $res['status'] . ': ' . UpstreamClient::errorMessage($res['body'], $res['status']);
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('upstream_test_fail', nv_htmlspecialchars($error))]);
    }
    nv_jsonOutput(['status' => 'success', 'models' => array_values(array_unique($names)), 'mess' => $nv_Lang->getModule('upstream_test_ok', $res['status'], count($names))]);
}

// Các thao tác AJAX trên danh sách
if ($nv_Request->isset_request('action', 'post')) {
    nv_aigw_admin_check();
    $id = $nv_Request->get_absint('id', 'post', 0);
    $row = nv_aigw_declared($core->channels->find($id));
    if ($row === null) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('upstream_not_found')]);
    }
    $action = $nv_Request->get_title('action', 'post', '');
    if ($action === 'toggle') {
        $db->exec('UPDATE ' . $aigw_table . '_channels SET status=' . ($row['status'] ? Channel::DISABLED : Channel::ENABLED) . ' WHERE id=' . $id);
        nv_jsonOutput(['status' => 'success']);
    }
    if ($action === 'reset') {
        $db->exec('UPDATE ' . $aigw_table . '_channels SET cooldown_until=0, backoff_level=0 WHERE id=' . $id);
        nv_jsonOutput(['status' => 'success', 'refresh' => 1]);
    }
    if ($action === 'delete') {
        $db->exec('DELETE FROM ' . $aigw_table . '_channels WHERE id=' . $id);
        $db->exec('DELETE FROM ' . $aigw_table . '_sticky WHERE upstream_id=' . $id);
        nv_insert_logs(NV_LANG_DATA, $module_name, 'Delete upstream', $row['title'], $admin_info['userid']);
        nv_jsonOutput(['status' => 'success', 'refresh' => 1]);
    }
    if ($action === 'test') {
        // Gọi endpoint danh sách model của upstream để kiểm tra khóa
        $key = $row['plain_key'];
        if (GoogleAuth::uses($row)) {
            // Vertex AI không có danh sách model: thử lấy token để kiểm tra khóa
            try {
                $json = GoogleAuth::parse($key);
                if ($json === null) {
                    throw new RuntimeException($nv_Lang->getModule('vertex_key_invalid'));
                }
                GoogleAuth::fetch($json);
                nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getModule('vertex_test_ok', nv_htmlspecialchars($json['project']))]);
            } catch (Exception $e) {
                nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('upstream_test_fail', nv_htmlspecialchars($e->getMessage()))]);
            }
        }
        $res = nv_aigw_fetch_models($row, $key);
        if ($res === null) {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('upstream_test_unsupported')]);
        }
        if ($res['errno'] !== 0) {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('upstream_test_fail', nv_htmlspecialchars($res['error']))]);
        }
        if ($res['status'] >= 200 and $res['status'] < 300) {
            $json = json_decode($res['body'], true);
            $count = is_array($json['data'] ?? null) ? count($json['data']) : 0;
            nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getModule('upstream_test_ok', $res['status'], $count)]);
        }
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('upstream_test_fail', 'HTTP ' . $res['status'] . ': ' . nv_htmlspecialchars(UpstreamClient::errorMessage($res['body'], $res['status'])))]);
    }
    nv_jsonOutput(['status' => 'error', 'mess' => 'Unknown action']);
}

// Form lưu qua AJAX (POST). Các thao tác trên danh sách (toggle/test/reset/delete) đã xử lý ở trên theo "action",
// nên mọi POST còn lại tới trang này là lưu form: không phụ thuộc cờ ẩn "save" hay ?add=1 trên URL,
// tránh trả về trang HTML danh sách khiến JS báo lỗi không phải JSON.
$is_post = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';

$id = $nv_Request->get_absint('id', 'get,post', 0);
$is_form = ($id > 0 || $nv_Request->isset_request('add', 'get') || $nv_Request->isset_request('save', 'post') || $is_post);

if ($is_form) {
    $row = [];
    if ($id > 0) {
        $row = nv_aigw_declared($core->channels->find($id));
        if ($row === null) {
            nv_redirect_location(nv_aigw_admin_url($op, [], false));
        }
    }

    if ($is_post || $nv_Request->isset_request('save', 'post')) {
        nv_aigw_admin_check();
        $data = [
            'title' => nv_substr($nv_Request->get_title('title', 'post', ''), 0, 190),
            'provider' => $nv_Request->get_title('provider', 'post', 'openai'),
            'catalog' => $nv_Request->get_title('catalog', 'post', ''),
            'base_url' => trim($nv_Request->get_title('base_url', 'post', '')),
            'aws_region' => preg_replace('/[^a-z0-9-]/', '', strtolower($nv_Request->get_title('aws_region', 'post', ''))),
            'aws_access_key' => preg_replace('/[^A-Za-z0-9]/', '', $nv_Request->get_title('aws_access_key', 'post', '')),
            'models' => trim($nv_Request->get_textarea('models', '', '', false)),
            'priority' => $nv_Request->get_int('priority', 'post', 0),
            'weight' => min(1000, $nv_Request->get_absint('weight', 'post', 0)),
            'max_concurrency' => min(10000, $nv_Request->get_absint('max_concurrency', 'post', 0)),
            'timeout' => max(30, min(3600, $nv_Request->get_absint('timeout', 'post', 600))),
            'status' => $nv_Request->get_bool('status', 'post', false) ? 1 : 0
        ];
        $api_key = trim($nv_Request->get_string('api_key', 'post', ''));
        $aws_secret = trim($nv_Request->get_string('aws_secret_key', 'post', ''));

        if ($data['title'] === '') {
            nv_jsonOutput(['status' => 'error', 'input' => 'title', 'mess' => $nv_Lang->getModule('upstream_title_empty')]);
        }
        if (!isset($providers[$data['provider']])) {
            nv_jsonOutput(['status' => 'error', 'input' => 'provider', 'mess' => $nv_Lang->getModule('upstream_provider_invalid')]);
        }
        $entry = ProviderCatalog::get($data['catalog']);
        if (!empty($entry['google'])) {
            // Khóa Google Cloud là JSON, lấy nguyên văn để dấu nháy và ký tự xuống dòng không bị đổi
            $api_key = trim($nv_Request->get_string('api_key', 'post', '', true, false));
        }
        if ($entry === null) {
            $data['catalog'] = '';
        } else {
            // Nhà cung cấp trong danh mục luôn đi theo kiểu tương thích
            $data['provider'] = $providers[$data['provider']]['format'] . '_compat';
            $data['base_url'] = rtrim($data['base_url'] ?: $entry['bases'][$entry['default']], '/');
        }
        if (str_contains($data['base_url'], '{')) {
            nv_jsonOutput(['status' => 'error', 'input' => 'base_url', 'mess' => $nv_Lang->getModule('upstream_base_placeholder')]);
        }
        if ($data['base_url'] !== '' and !preg_match('#^https?://[^\s/$.?\#].[^\s]*$#i', $data['base_url'])) {
            nv_jsonOutput(['status' => 'error', 'input' => 'base_url', 'mess' => $nv_Lang->getModule('upstream_base_invalid')]);
        }
        if ($data['base_url'] === '' and $providers[$data['provider']]['base'] === '' and $data['provider'] !== 'bedrock') {
            nv_jsonOutput(['status' => 'error', 'input' => 'base_url', 'mess' => $nv_Lang->getModule('upstream_base_required')]);
        }
        if ($data['provider'] === 'bedrock' and $data['aws_region'] === '' and $data['base_url'] === '') {
            nv_jsonOutput(['status' => 'error', 'input' => 'aws_region', 'mess' => $nv_Lang->getModule('upstream_region_required')]);
        }
        if ($data['models'] === '') {
            nv_jsonOutput(['status' => 'error', 'input' => 'models', 'mess' => $nv_Lang->getModule('upstream_models_empty')]);
        }
        $hasKey = ($api_key !== '' || (!empty($row) && $row['api_key'] !== ''));
        $hasAws = ($data['aws_access_key'] !== '' and ($aws_secret !== '' or (!empty($row) and $row['aws_secret_key'] !== '')));
        if (!$hasKey and empty($entry['no_key']) and !($data['provider'] === 'bedrock' and $hasAws)) {
            nv_jsonOutput(['status' => 'error', 'input' => 'api_key', 'mess' => $nv_Lang->getModule('upstream_key_empty')]);
        }

        if ($api_key !== '' and !empty($entry['google']) and GoogleAuth::parse($api_key) === null) {
            nv_jsonOutput(['status' => 'error', 'input' => 'api_key', 'mess' => $nv_Lang->getModule('vertex_key_invalid')]);
        }

        // Header bổ sung, mỗi dòng "Tên: giá trị"
        $headers = [];
        foreach (preg_split('/\r?\n/', $nv_Request->get_textarea('extra_headers', '', '', false)) as $line) {
            if (preg_match('/^\s*([A-Za-z0-9-]+)\s*:\s*(.+?)\s*$/', $line, $m)) {
                $headers[$m[1]] = $m[2];
            }
        }
        $data['extra_headers'] = empty($headers) ? '' : json_encode($headers, JSON_UNESCAPED_UNICODE);
        $data['api_format'] = $providers[$data['provider']]['format'];

        [$address, $tail] = Declared::address($data['base_url'], $data['catalog'], $data['provider']);
        [$names, $table] = Declared::models($data['models']);
        $legacy = ['tail' => $tail, 'aws_secret_key' => $aws_secret !== '' ? $crypt->encrypt($aws_secret) : (string) ($row['aws_secret_key'] ?? '')];
        foreach (['provider', 'catalog', 'api_format', 'aws_region', 'aws_access_key', 'extra_headers', 'max_concurrency', 'timeout'] as $f) {
            $legacy[$f] = $data[$f];
        }
        $set = [
            'type' => Declared::type($data['catalog'], $data['provider'], $data['api_format']), 'name' => $data['title'], 'base_url' => $address, 'models' => implode(',', $names),
            'model_mapping' => $table ? json_encode($table, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, 'priority' => $data['priority'], 'weight' => $data['weight'],
            'status' => $data['status'] ? Channel::ENABLED : Channel::DISABLED, 'legacy' => json_encode($legacy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        ];
        if ($api_key !== '') {
            $set += ['api_key' => $crypt->encrypt($api_key), 'access_token' => null];
        }
        if ($id > 0) {
            $core->sql->exec('UPDATE ' . $aigw_table . '_channels SET ' . implode('=?, ', array_keys($set)) . '=? WHERE id=?', [...array_values($set), $id]);
        } else {
            $core->sql->insert($aigw_table . '_channels', $set + ['api_key' => '', 'created_time' => NV_CURRENTTIME, 'settings' => '', 'setting' => '']);
        }
        nv_insert_logs(NV_LANG_DATA, $module_name, $id ? 'Edit upstream' : 'Add upstream', $data['title'], $admin_info['userid']);
        $mess = $nv_Lang->getGlobal('save_success');
        if ($nv_Request->get_bool('add_models', 'post', false)) {
            $mess .= '. ' . $nv_Lang->getModule('catalog_models_added', ...Declared::price($core, $data['models'], $data['catalog'], $data['provider']));
        }
        nv_jsonOutput(['status' => 'success', 'mess' => $mess, 'redirect' => nv_aigw_admin_url($op, [], false)]);
    }

    if (!$row) {
        $row = ['id' => 0, 'title' => '', 'provider' => 'anthropic', 'catalog' => '', 'base_url' => '', 'aws_region' => 'us-east-1', 'aws_access_key' => '', 'models' => "*", 'priority' => 0, 'weight' => 0, 'max_concurrency' => 0, 'timeout' => 600, 'status' => 1, 'api_key' => '', 'aws_secret_key' => '', 'extra_headers' => ''];
    }
    $row['has_key'] = $row['api_key'] !== '';
    $row['has_secret'] = $row['aws_secret_key'] !== '';
    $row['headers_text'] = '';
    foreach ((array) json_decode((string) $row['extra_headers'], true) as $k => $v) {
        $row['headers_text'] .= $k . ': ' . $v . "\n";
    }

    $page_title = $row['id'] ? $nv_Lang->getModule('upstream_edit') : $nv_Lang->getModule('upstream_add');
    $tpl = nv_aigw_admin_tpl('upstream_form.tpl');
    $tpl->assign('ROW', $row);
    $tpl->assign('PROVIDERS', $providers);
    $catalog = ProviderCatalog::forForm();
    $tpl->assign('CATALOG', $catalog);
    // NukeViet dời thẻ script xuống cuối trang bằng preg_replace nên ký tự $ trong ghi chú giá phải được mã hóa
    $tpl->assign('CATALOG_JSON', str_replace('$', '\u0024', json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)));
    $tpl->assign('FORM_ACTION', nv_aigw_admin_url($op, $row['id'] ? ['id' => $row['id']] : []));
    $tpl->assign('BACK_URL', nv_aigw_admin_url($op));
    $contents = $tpl->fetch('upstream_form.tpl');

    include NV_ROOTDIR . '/includes/header.php';
    echo nv_admin_theme($contents);
    include NV_ROOTDIR . '/includes/footer.php';
}

// Danh sách
$page_title = $nv_Lang->getModule('menu_upstreams');
$rows = [];
foreach ($core->channels->select('ORDER BY priority DESC, id') as $c) {
    $r = nv_aigw_declared($c);
    if ($r === null) {
        continue;
    }
    $models = Channel::csv($c->models);
    $rows[] = [
        'catalog_name' => ProviderCatalog::get((string) $r['catalog'])['name'] ?? '',
        'cooling' => $c->cooldownUntil > NV_CURRENTTIME,
        'cool_left' => max(0, $c->cooldownUntil - NV_CURRENTTIME),
        'models_list' => array_slice($models, 0, 6),
        'models_more' => max(0, count($models) - 6),
        'url_edit' => nv_aigw_admin_url($op, ['id' => $c->id])
    ] + $r;
}

$tpl = nv_aigw_admin_tpl('upstreams.tpl');
$tpl->assign('ROWS', $rows);
$tpl->assign('CONSOLE_URL', nv_aigw_console_url('channels'));
$tpl->assign('ADD_URL', nv_aigw_admin_url($op, ['add' => 1]));
$contents = $tpl->fetch('upstreams.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
