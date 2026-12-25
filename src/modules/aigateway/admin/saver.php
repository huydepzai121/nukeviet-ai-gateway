<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_ADMIN')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\SaverPrompts;
use NukeViet\Module\aigateway\Shared\Settings;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    nv_aigw_admin_check();
    // Lời nhắc được phép chứa thẻ và ngoặc vuông nên lấy nguyên văn, khi hiển thị luôn escape
    $raw = $nv_Request->get_string('presets', 'post', '[]', true, false);
    if (strlen($raw) > 1048576) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('preset_too_big')]);
    }
    $presets = [];
    foreach ((array) json_decode($raw, true) as $p) {
        $name = is_string($p['name'] ?? null) ? nv_substr(trim(strip_tags($p['name'])), 0, 100) : '';
        if ($name === '') {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('preset_name_empty')]);
        }
        $key = mb_strtolower($name);
        if (isset($presets[$key])) {
            nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('preset_name_dup', nv_htmlspecialchars($name))]);
        }
        $pairs = [];
        foreach ((array) ($p['pairs'] ?? []) as $pair) {
            $pair = ['user' => (string) ($pair['user'] ?? ''), 'assistant' => (string) ($pair['assistant'] ?? '')];
            if (trim($pair['user']) === '' or trim($pair['assistant']) === '') {
                nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getModule('preset_pair_empty', nv_htmlspecialchars($name))]);
            }
            $pairs[] = $pair;
        }
        $presets[$key] = ['name' => $name, 'system' => is_string($p['system'] ?? null) ? $p['system'] : '', 'pairs' => $pairs];
    }
    $active = $nv_Request->get_string('prompt_preset', 'post', '', true, false);
    $caveman = $nv_Request->get_title('caveman_level', 'post', '');
    $ponytail = $nv_Request->get_title('ponytail_level', 'post', '');
    $new = [
        'rtk_enabled' => $nv_Request->get_bool('rtk_enabled', 'post', false) ? 1 : 0,
        'caveman_level' => isset(SaverPrompts::CAVEMAN[$caveman]) ? $caveman : '',
        'ponytail_level' => isset(SaverPrompts::PONYTAIL[$ponytail]) ? $ponytail : '',
        'prompt_preset' => in_array($active, array_column($presets, 'name'), true) ? $active : '',
        'prompt_presets' => json_encode(array_values($presets), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    ];
    $sth = $db->prepare('UPDATE ' . $aigw_table . '_config SET config_value=:v WHERE config_name=:n');
    foreach ($new as $name => $value) {
        $sth->bindValue(':n', $name, PDO::PARAM_STR);
        $sth->bindValue(':v', (string) $value, PDO::PARAM_STR);
        $sth->execute();
    }
    Settings::reset();
    nv_insert_logs(NV_LANG_DATA, $module_name, 'Save token saver', '', $admin_info['userid']);
    nv_jsonOutput(['status' => 'success', 'mess' => $nv_Lang->getGlobal('save_success'), 'refresh' => 1]);
}

$page_title = $nv_Lang->getModule('menu_saver');
$tpl = nv_aigw_admin_tpl('saver.tpl');
$tpl->assign('SAVERS', ['caveman' => array_keys(SaverPrompts::CAVEMAN), 'ponytail' => array_keys(SaverPrompts::PONYTAIL)]);
$contents = $tpl->fetch('saver.tpl');

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
