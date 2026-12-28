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
use NukeViet\Module\aigateway\Shared\Topup;

// Trang giới thiệu dịch vụ
$page_title = $module_info['custom_title'];
$key_words = $module_info['keywords'];
$description = $nv_Lang->getModule('module_tagline');
$page_url = nv_aigw_url('main');
$canonicalUrl = getCanonicalUrl($page_url, true, true);

$known = ['anthropic' => 'Claude', 'openai' => 'GPT', 'google' => 'Gemini'];
$models = [];
$vendors = array_fill_keys(array_keys($known), null);
foreach (Pricing::all($db, $aigw_table) as $row) {
    if ((int) $row['is_public'] !== 1 or $row['kind'] !== '') {
        continue;
    }
    $code = $row['vendor'] ?: 'other';
    $model = [
        'model' => $row['model'],
        'title' => $row['title'] ?: $row['model'],
        'vendor' => $code,
        'vendor_name' => $known[$code] ?? ($code === 'other' ? $nv_Lang->getModule('lp_vendor_other') : ucfirst($code)),
        'dot' => isset($known[$code]) ? $code : 'other',
        'sell_price_input' => Pricing::displayPrice((float) $row['price_input'], $aigw_config),
        'sell_price_output' => Pricing::displayPrice((float) $row['price_output'], $aigw_config)
    ];
    $models[] = $model;
    $vendors[$code] ??= ['code' => $code, 'name' => $model['vendor_name'], 'dot' => $model['dot'], 'count' => 0, 'sample' => null];
    ++$vendors[$code]['count'];
    // Model đại diện của hãng trong đoạn mã mẫu: model đầu tiên đã có giá
    if ($vendors[$code]['sample'] === null and $model['sell_price_input'] > 0 and $model['sell_price_output'] > 0) {
        $vendors[$code]['sample'] = $model;
    }
}
$vendors = array_values(array_filter($vendors));

// Tối đa 3 model trong đoạn mã mẫu, ưu tiên mỗi hãng một model
$samples = [];
foreach (array_merge(array_filter(array_column($vendors, 'sample')), $models) as $model) {
    if (count($samples) < 3) {
        $samples[$model['model']] = $model;
    }
}
$samples = array_values($samples);
$sample_model = $samples[0]['model'] ?? $nv_Lang->getModule('lp_model_placeholder');

// Tên các hãng đang mở bán, dùng trong lời giới thiệu: "Claude, GPT và Gemini"
$names = array_column(array_filter($vendors, fn ($v) => $v['code'] !== 'other'), 'name');
$last_name = count($names) > 1 ? array_pop($names) : '';
$vendor_names = implode(', ', $names) . ($last_name !== '' ? ' ' . $nv_Lang->getModule('lp_and') . ' ' . $last_name : '');

$currency = $aigw_billing->currency();
// Chỉ hứa nạp tiền tự động khi trang nạp tiền đang bật và đã có khóa nhận báo có của SePay
$topup_auto = (new Topup($db, $aigw_table, $aigw_config, $aigw_billing))->enabled() && $aigw_config['sepay_api_key'] !== '';

// CSS và JS riêng của trang chủ, chỉ nạp ở trang này
$home_theme = theme_file_exists($global_config['module_theme'] . '/css/aigateway.home.css') ? $global_config['module_theme'] : 'default';
$my_head .= '<link rel="stylesheet" href="' . NV_STATIC_URL . 'themes/' . $home_theme . '/css/aigateway.home.css?t=' . $global_config['timestamp'] . '">' . PHP_EOL;

$contents = nv_aigw_page('main.tpl', [
    'MODELS' => $models,
    'VENDORS' => $vendors,
    'VENDOR_NAMES' => $vendor_names,
    'SAMPLES' => $samples,
    'SAMPLE_MODEL' => $sample_model,
    'CODEX_MODEL' => array_column($samples, 'model', 'vendor')['openai'] ?? $sample_model,
    'CURRENCY_NAME' => $currency === 'VND' ? $nv_Lang->getModule('lp_currency_vnd') : $currency,
    'TOPUP_AUTO' => $topup_auto,
    'HOME_JS' => NV_STATIC_URL . 'themes/' . $home_theme . '/js/aigateway.home.js?t=' . $global_config['timestamp']
]);

include NV_ROOTDIR . '/includes/header.php';
echo nv_site_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
