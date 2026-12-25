<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Pricing;

// Trang giới thiệu dịch vụ
$page_title = $module_info['custom_title'];
$key_words = $module_info['keywords'];
$description = $nv_Lang->getModule('module_tagline');
$page_url = nv_aigw_url('main');
$canonicalUrl = getCanonicalUrl($page_url, true, true);

$models = [];
$vendors = [];
foreach (Pricing::all($db, $aigw_table) as $row) {
    if ((int) $row['status'] !== 1 or (int) $row['is_public'] !== 1 or $row['kind'] !== '') {
        continue;
    }
    $row['sell_price_input'] = Pricing::displayPrice((float) $row['price_input'], $aigw_config);
    $row['sell_price_output'] = Pricing::displayPrice((float) $row['price_output'], $aigw_config);
    $models[] = $row;
    $vendors[$row['vendor'] ?: 'other'] = true;
}

// Danh sách nhà cung cấp hiển thị ở trang chủ, đánh dấu loại đang có model mở bán
$known = [
    'anthropic' => ['name' => 'Claude', 'letter' => 'C', 'tone' => 'orange'],
    'openai' => ['name' => 'GPT', 'letter' => 'G', 'tone' => 'green'],
    'google' => ['name' => 'Gemini', 'letter' => 'G', 'tone' => 'blue']
];
$providers = [];
foreach ($known as $code => $info) {
    $info['supported'] = isset($vendors[$code]);
    $providers[] = $info;
}
foreach (array_keys($vendors) as $code) {
    if (!isset($known[$code]) and $code !== 'other') {
        $providers[] = ['name' => ucfirst($code), 'letter' => nv_strtoupper(nv_substr($code, 0, 1)), 'tone' => 'rose', 'supported' => true];
    }
}

$contents = nv_aigw_page('main.tpl', [
    'PROVIDERS' => $providers,
    'YEAR' => date('Y'),
    'FEATURED' => array_slice($models, 0, 6),
    'MODEL_COUNT' => count($models),
    'VENDOR_COUNT' => count($vendors),
    'VENDORS' => array_keys($vendors),
    'CURRENCY' => $aigw_billing->currency(),
    'FREE_CREDIT' => $aigw_billing->mode() === 'balance' ? (float) $aigw_config['free_credit'] : 0
]);

include NV_ROOTDIR . '/includes/header.php';
echo nv_site_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
