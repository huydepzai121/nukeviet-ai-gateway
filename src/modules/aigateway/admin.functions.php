<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_ADMIN') or !defined('NV_MAINFILE') or !defined('NV_IS_MODADMIN')) {
    exit('Stop!!!');
}

define('NV_IS_FILE_ADMIN', true);

require_once NV_ROOTDIR . '/modules/' . $module_file . '/global.functions.php';

$aigw_admin_url = NV_BASE_ADMINURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=' . $module_name;

/**
 * Đường dẫn admin tới một func
 */
function nv_aigw_admin_url(string $func, array $params = [], bool $amp = true): string
{
    global $module_name;

    $sep = $amp ? '&amp;' : '&';
    $url = NV_BASE_ADMINURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . $sep . NV_NAME_VARIABLE . '=' . $module_name . $sep . NV_OP_VARIABLE . '=' . $func;
    foreach ($params as $k => $v) {
        $url .= $sep . $k . '=' . urlencode((string) $v);
    }

    return $url;
}

/**
 * Kiểm tra CSRF cho request AJAX của admin, sai thì trả JSON lỗi
 */
function nv_aigw_admin_check(): void
{
    global $nv_Request, $csrf_key, $nv_Lang;

    if (!csrf_check($nv_Request->get_string('checkss', 'post'), $csrf_key)) {
        nv_jsonOutput(['status' => 'error', 'mess' => $nv_Lang->getGlobal('error_checkss')]);
    }
}

/**
 * Smarty cho trang admin, có sẵn biến chung
 */
function nv_aigw_admin_tpl(string $file): \NukeViet\Template\NVSmarty
{
    global $csrf_key, $aigw_config, $aigw_billing;

    $tpl = nv_aigw_tpl($file);
    $tpl->assign('CHECKSS', csrf_create($csrf_key));
    $tpl->assign('CONFIG', $aigw_config);
    $tpl->assign('BILLING_MODE', $aigw_billing->mode());
    $tpl->assign('CURRENCY', $aigw_billing->currency());
    $tpl->assign('GATEWAY_URL', nv_aigw_gateway_url());
    $tpl->assign('FORM_ACTION', nv_aigw_admin_url($GLOBALS['op']));

    return $tpl;
}

/**
 * Tìm thành viên theo tên đăng nhập hoặc email
 */
function nv_aigw_find_user(string $q): array
{
    global $db;

    $q = trim($q);
    if ($q === '') {
        return [];
    }
    // Nhận tên đăng nhập, email hoặc #ID
    $id = preg_match('/^#(\d+)$/', $q, $m) ? (int) $m[1] : 0;
    $sth = $db->prepare('SELECT userid, username, email, first_name, last_name FROM ' . NV_USERS_GLOBALTABLE . ' WHERE username=:u OR email=:e' . ($id ? ' OR userid=' . $id : '') . ' ORDER BY username=:o DESC LIMIT 1');
    // Mỗi tham số chỉ dùng một lần vì PDO không cho lặp tên khi prepare thật
    $sth->bindValue(':u', $q, PDO::PARAM_STR);
    $sth->bindValue(':e', $q, PDO::PARAM_STR);
    $sth->bindValue(':o', $q, PDO::PARAM_STR);
    $sth->execute();

    return $sth->fetch() ?: [];
}

/**
 * Đường dẫn riêng của các nhà cung cấp video, ảnh, nhạc và Midjourney, khách gọi bằng SDK của chính nhà cung cấp đó
 */
const NV_AIGW_TASK_PATHS = 'mj(?:-fast|-relax|-turbo)?|suno|sunoapi|ali|alibaba|doubao|google|hailuo|jimeng|kling|vertex-ai|vidu|xai|ent|text-to-video|image-to-video|omni-video|api/(?:v1|v3|common)|dashboard/billing';

/**
 * Khối rule Apache đưa /v1/*, /v1beta/*, /console/* và đường dẫn tác vụ về aigw.php, đặt ngoài khối NUKEVIET_* nên hệ thống không ghi đè khi lưu cấu hình rewrite
 */
function nv_aigw_apache_rule(): string
{
    return "#AIGATEWAY_START (module AI Gateway: base URL https://domain/v1, giao diện https://domain/console)\n"
        . "<IfModule mod_rewrite.c>\n"
        . "  RewriteEngine On\n"
        . '  RewriteBase ' . NV_BASE_SITEURL . "\n"
        . "  RewriteRule ^((?:v1(?:beta)?|console)(?:/.*)?)$ aigw.php?_p=$1 [L,QSA]\n"
        . '  RewriteRule ^((?:' . NV_AIGW_TASK_PATHS . ")/.+)$ aigw.php?_p=$1 [L,QSA]\n"
        . "</IfModule>\n"
        . "#AIGATEWAY_END\n";
}

/**
 * Cấu hình mẫu cho Nginx
 */
function nv_aigw_nginx_rule(): string
{
    $base = NV_BASE_SITEURL;

    return "location ^~ {$base}v1/ {\n"
        . "    rewrite ^{$base}v1/(.*)\$ {$base}aigw.php?_p=v1/\$1 last;\n"
        . "}\n"
        . "location ^~ {$base}v1beta/ {\n"
        . "    rewrite ^{$base}v1beta/(.*)\$ {$base}aigw.php?_p=v1beta/\$1 last;\n"
        . "}\n"
        . "location ~ ^{$base}console(/|\$) {\n"
        . "    rewrite ^{$base}(console.*)\$ {$base}aigw.php?_p=\$1 last;\n"
        . "}\n"
        . "location ~ ^{$base}(?:" . NV_AIGW_TASK_PATHS . ")/ {\n"
        . "    rewrite ^{$base}(.*)\$ {$base}aigw.php?_p=\$1 last;\n"
        . "}\n"
        . "location = {$base}aigw.php {\n"
        . "    include fastcgi_params;\n"
        . "    fastcgi_param SCRIPT_FILENAME \$document_root{$base}aigw.php;\n"
        . "    fastcgi_pass unix:/run/php/php-fpm.sock;\n"
        . "    fastcgi_buffering off;\n"
        . "    fastcgi_read_timeout 600s;\n"
        . "}\n";
}

/**
 * Trạng thái rule rewrite trong .htaccess: null nếu máy chủ không phải Apache, false khi chưa có hoặc là bản cũ thiếu /v1beta, /console, đường dẫn tác vụ
 */
function nv_aigw_apache_rule_exists(): ?bool
{
    global $sys_info;

    if (($sys_info['supports_rewrite'] ?? '') !== 'rewrite_mode_apache') {
        return null;
    }
    $file = NV_ROOTDIR . '/.htaccess';

    return file_exists($file) and str_contains((string) file_get_contents($file), NV_AIGW_TASK_PATHS . ')/.+)$ aigw.php?_p=$1');
}

/**
 * Ghi khối rule vào .htaccess, đặt trước khối rewrite của NukeViet để chạy trước rule chung
 */
function nv_aigw_apache_rule_write(): bool
{
    $file = NV_ROOTDIR . '/.htaccess';
    $content = file_exists($file) ? (string) file_get_contents($file) : '';
    $content = preg_replace('/\n*#AIGATEWAY_START.*?#AIGATEWAY_END\n?/s', "\n", $content);
    $block = nv_aigw_apache_rule();
    $marker = "##################################################################################\n#NUKEVIET_REWRITE_START";
    $pos = strpos($content, $marker);
    if ($pos === false) {
        $content = rtrim($content) . "\n\n" . $block;
    } else {
        $content = rtrim(substr($content, 0, $pos)) . "\n\n" . $block . "\n" . substr($content, $pos);
    }

    return file_put_contents($file, $content, LOCK_EX) !== false;
}

/**
 * Gọi thử base URL từ máy chủ để xem rule rewrite đã chạy chưa
 *
 * @param string $suffix Rỗng là /v1, beta là /v1beta cho client Gemini
 */
function nv_aigw_base_url_works(string $suffix = ''): bool
{
    if (!function_exists('curl_init')) {
        return false;
    }
    $ch = curl_init(nv_aigw_gateway_url() . $suffix . '/status');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return $code === 200 and str_contains($body, 'nukeviet-ai-gateway');
}
