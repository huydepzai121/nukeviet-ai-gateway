<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Combos;
use NukeViet\Module\aigateway\Shared\Pricing;

$page_title = $nv_Lang->getModule('nav_models');
$page_url = $aigw_base_url . '&amp;' . NV_OP_VARIABLE . '=' . $op;
$canonicalUrl = getCanonicalUrl($page_url);

$known = ['anthropic' => 'Anthropic', 'openai' => 'OpenAI', 'google' => 'Google'];
$groups = [];
$media = [];
// Các hãng để lọc, kèm số model đang hiện trong bảng giá
$vendors = [];
foreach (Pricing::all($db, $aigw_table) as $row) {
    if ((int) $row['status'] !== 1 or (int) $row['is_public'] !== 1) {
        continue;
    }
    foreach (['price_input', 'price_output', 'price_cache_write', 'price_cache_read'] as $f) {
        $row['sell_' . $f] = Pricing::displayPrice((float) $row[$f], $aigw_config);
    }
    $row['sell_price_unit'] = Pricing::displayPrice((float) $row['price_unit'], $aigw_config);
    $vendor = $row['vendor'] ?: 'other';
    $vendors[$vendor] ??= [
        'name' => $known[$vendor] ?? ($vendor === 'other' ? $nv_Lang->getModule('lp_vendor_other') : ucfirst($vendor)),
        'dot' => isset($known[$vendor]) ? $vendor : 'other',
        'count' => 0
    ];
    ++$vendors[$vendor]['count'];
    $row['vendor'] = $vendor;
    if ($row['kind'] !== '') {
        // Ảnh, giọng nói, video, tìm kiếm bán theo đơn vị riêng nên để bảng riêng
        $media[$row['kind']][] = $row;
        continue;
    }
    $groups[$vendor][] = $row;
}

$contents = nv_aigw_page('models.tpl', [
    'GROUPS' => $groups,
    'MEDIA' => $media,
    'VENDORS' => $vendors,
    'MODEL_COUNT' => array_sum(array_column($vendors, 'count')),
    'COMBOS' => array_filter(Combos::all($db, $aigw_table), fn ($c) => (int) $c['is_public'] === 1),
    'CURRENCY' => $aigw_billing->currency()
]);

include NV_ROOTDIR . '/includes/header.php';
echo nv_site_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
