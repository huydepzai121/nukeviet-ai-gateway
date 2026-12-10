<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_ADMIN') or !defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

$module_version = [
    'name' => 'AI Gateway',
    'modfuncs' => 'main,dashboard,keys,usage,topup,models,docs',
    'submenu' => 'dashboard,keys,usage,topup,models,docs',
    'is_sysmod' => 0,
    'virtual' => 0,
    'version' => '5.0.00',
    'date' => 'Thu, 10 Dec 2026 00:00:00 GMT',
    'author' => 'Huydz',
    'note' => 'Cổng API AI tương thích OpenAI và Anthropic: định tuyến key upstream, key người dùng, tính phí theo token, nạp tiền',
    'uploads_dir' => [$module_upload]
];
