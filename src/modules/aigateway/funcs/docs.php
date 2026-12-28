<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Shared\Topup;

$page_title = $nv_Lang->getModule('nav_docs');
$description = $nv_Lang->getModule('docs_desc');
$page_url = nv_aigw_url('docs');
$canonicalUrl = getCanonicalUrl($page_url);

$contents = nv_aigw_page('docs.tpl', [
    'CURRENCY' => $aigw_billing->currency(),
    'TOPUP_ENABLED' => (new Topup($db, $aigw_table, $aigw_config, $aigw_billing))->enabled()
]);

include NV_ROOTDIR . '/includes/header.php';
echo nv_site_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
