<?php

/**
 * Soạn src/modules/aigateway/plugins/index.json: mã, bản và phần tự giới thiệu của các plugin đi kèm module.
 * Chạy lại sau khi thêm hoặc sửa một plugin: php tools/aigateway-console/plugins.php
 */

declare(strict_types=1);

use NukeViet\Module\aigateway\Tasks\Gears;

if (PHP_SAPI !== 'cli') {
    exit('Stop!!!');
}
define('NV_MAINFILE', true);
$module = dirname(__DIR__, 2) . '/src/modules/aigateway/';
spl_autoload_register(function (string $class) use ($module) {
    require $module . str_replace(['NukeViet\\Module\\aigateway\\', '\\'], ['', '/'], $class) . '.php';
});

$out = [];
foreach (glob($module . 'plugins/*/plugin.js') as $file) {
    $source = (string) file_get_contents($file);
    $p = Gears::read($source, time());
    $out[$p['key']] = ['version' => $p['version'], 'source_hash' => hash('sha256', $source), 'icon' => is_file(dirname($file) . '/icon.svg'), 'meta' => $p['meta'], 'hooks' => $p['hooks']];
}
file_put_contents($module . 'plugins/index.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
echo count($out) . " plugin\n";
