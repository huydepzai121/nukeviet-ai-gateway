<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2009-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet The NukeViet CMS GitHub project
 */

if (!defined('NV_SYSTEM') or !defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Template\Config;

$theme_config = [
    'pagination' => [
        // Nếu dùng bootstrap 3: 'pagination'
        // Nếu dùng bootstrap 4/5: 'pagination justify-content-center'
        'ul_class' => 'pagination',
        // Nếu dùng bootstrap 3: '',
        // Nếu dùng bootstrap 4/5: 'page-item'
        'li_class' => 'page-item',
        // Nếu dùng bootstrap 3: '',
        // Nếu dùng bootstrap 4/5: 'page-link'
        'a_class' => 'page-link'
    ]
];

/**
 * Hàm xử lý chính của giao diện
 *
 * @param string $contents
 * @param bool   $full
 * @return string
 */
function nv_site_theme($contents, $full = true)
{
    global $home, $array_mod_title, $nv_Lang, $global_config, $site_mods, $module_name, $module_info, $op_file, $my_head, $my_footer, $client_info, $module_config, $op, $opensearch_link, $custom_preloads;

    // Xác định tệp tpl
    $layout_file = ($full) ? 'layout.' . $module_info['layout_funcs'][$op_file] . '.tpl' : 'simple.tpl';
    // Trang đăng nhập, đăng ký, quên mật khẩu; kể cả form đăng nhập mở trong cửa sổ riêng
    $is_auth = $full ? $layout_file == 'layout.auth.tpl' : str_contains((string) $contents, 'ag-auth-window');

    if (!theme_file_exists($global_config['module_theme'] . '/layout/' . $layout_file)) {
        nv_info_die($nv_Lang->getGlobal('error_layout_title'), $nv_Lang->getGlobal('error_layout_title'), $nv_Lang->getGlobal('error_layout_content'));
    }

    if (isset($global_config['sitetimestamp'])) {
        $global_config['timestamp'] += $global_config['sitetimestamp'];
    }

    // Đọc ngôn ngữ của giao diện
    $nv_Lang->loadFile(NV_ROOTDIR . '/themes/' . $global_config['module_theme'] . '/language/' . NV_LANG_INTERFACE . '.php');

    /**
     * @hook sector4 Ngoài site, khi bắt đầu dựng giao diện chung của theme, sau khi đọc ngôn ngữ giao diện
     */
    nv_apply_hook('', 'sector4');

    $tpl = new \NukeViet\Template\NVSmarty();
    $tpl->setTemplateDir(NV_ROOTDIR . '/themes/' . $global_config['module_theme'] . '/layout');
    $tpl->assign('LANG', $nv_Lang);
    $tpl->assign('GCONFIG', $global_config);
    $tpl->assign('TCONFIG', Config::class);
    $tpl->assign('THEME_PAGE_TITLE', nv_html_page_title(false));
    $tpl->assign('CLIENT_INFO', $client_info);
    $tpl->assign('OUTDATED_BROWSER', nv_outdated_browser());
    $tpl->assign('SITE_MODS', $site_mods);

    $tpl->assign('HOME', $home);
    $tpl->assign('MODULE_NAME', $module_name);
    $tpl->assign('OP', $op);
    $tpl->assign('MODULE_CONTENT', $contents);
    $tpl->assign('H1_EXISTS', preg_match("/<h1[^\>]*\>/i", $contents));

    // Meta-tags
    $metatags = nv_html_meta_tags(false);
    if ($global_config['current_theme_type'] == 'r') {
        $metatags[] = [
            'name' => 'name',
            'value' => 'viewport',
            'content' => 'width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0'
        ];
    }
    $tpl->assign('METATAGS', $metatags);

    // Icon của site
    $site_favicon = NV_BASE_SITEURL . 'favicon.ico';
    if (!empty($global_config['site_favicon'])) {
        $site_favicon = NV_BASE_SITEURL . $global_config['site_favicon'];
    }
    $tpl->assign('SITE_FAVICON', $site_favicon);

    // Xác định biến $custom_preloads - tải trước tập tin (không bắt buộc)
    // Các tập tin hình ảnh, font chữ được liệt kê trong các file css nguồn
    // theo mặc định sẽ được tải sau khi trình duyệt đã phân tích xong toàn bộ file css.
    // Tải trước các tập tin hình ảnh, font chữ này sẽ khiến việc load trang nhanh hơn.
    // Thuộc tính 'as' và 'href' bắt buộc khai báo, thuộc tính 'type' - không bắt buộc,
    // thuộc tính 'crossorigin' - bắt buộc nếu tập tin đòi hỏi CORS (ví dụ: font chữ).
    // Nếu đường dẫn của tập tin trong file css nguồn là tương đối thì giá trị của thuộc tính 'href'
    // sẽ là đường dẫn đến nó tính từ thư mục gốc của site (tương tự như của file css nguồn).
    // Chỉ nên tải trước tập tin được dùng ngay ở phần đầu trang, tải trước tập tin không dùng tới sẽ phí băng thông.
    $custom_preloads[] = [
        'as' => 'font',
        'href' => NV_STATIC_URL . 'themes/' . $global_config['module_theme'] . '/webfonts/fa-solid-900.woff2',
        'type' => 'font/woff2',
        'crossorigin' => true
    ];
    /*
    $custom_preloads[] = [
        'as' => 'font',
        'href' => NV_STATIC_URL . 'themes/' . $global_config['module_theme'] . '/webfonts/fa-brands-400.woff2',
        'type' => 'font/woff2',
        'crossorigin' => true
    ];
    */

    /*
     * Links
     */
    $html_links = [];
    $styles = Config::isRtl()
    ? array_merge(
        $global_config['current_theme_type'] != 'r' ? ['style.d.rtl.css'] : [],
        ['style.r.rtl.css', 'nv.style.rtl.css', 'style.rtl.css']
    )
    : [];
    if ($global_config['current_theme_type'] != 'r') {
        $styles[] = 'style.d.css';
    }
    $styles = array_merge($styles, ['style.r.css', 'nv.style.css', 'style.css']);
    foreach ($styles as $style) {
        if (theme_file_exists($global_config['module_theme'] . '/css/' . $style)) {
            $html_links[] = [
                'rel' => 'stylesheet',
                'href' => NV_STATIC_URL . 'themes/' . $global_config['module_theme'] . '/css/' . $style
            ];
            break;
        }
    }
    $html_links = array_merge_recursive($html_links, nv_html_links(false));
    // Bảng màu, font và nút đổi sáng tối dùng chung với các trang của module AI Gateway
    if ($is_auth) {
        $html_links[] = [
            'rel' => 'stylesheet',
            'href' => NV_STATIC_URL . 'themes/default/css/aigateway.css?t=' . $global_config['timestamp']
        ];
    }
    // CSS riêng của theme, nạp sau CSS module để đồng bộ khung trang
    $html_links[] = [
        'rel' => 'stylesheet',
        'href' => NV_STATIC_URL . 'themes/' . $global_config['module_theme'] . '/css/site.css?t=' . $global_config['timestamp']
    ];
    if ($is_auth) {
        $html_links[] = [
            'rel' => 'stylesheet',
            'href' => NV_STATIC_URL . 'themes/' . $global_config['module_theme'] . '/css/auth.css?t=' . $global_config['timestamp']
        ];
        // Chế độ sáng, tối: đặt trước khi vẽ trang để không nháy nền, cùng lựa chọn với các trang AI Gateway
        $my_head = '<script data-show="inline"' . (defined('NV_SCRIPT_NONCE') ? ' nonce="' . NV_SCRIPT_NONCE . '"' : '') . ">(function(){var p=null,h=document.documentElement;try{p=localStorage.getItem('aigw_theme_pref')}catch(e){}"
            . "if(p!=='dark'&&p!=='light'){p=window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'}"
            . "h.setAttribute('data-aigw-theme',p);h.setAttribute('data-bs-theme',p)})();</script>" . PHP_EOL . $my_head;
    }

    // Tùy chỉnh giao diện
    $color_mode = 'light';
    if (isset($module_config['themes'][$global_config['module_theme']]) and !empty($module_config['themes'][$global_config['module_theme']])) {
        $config_theme = json_decode($module_config['themes'][$global_config['module_theme']], true);
        !is_array($config_theme) && $config_theme = [];

        // Chế độ giao diện
        if (isset($config_theme['color'])) {
            $color_mode = $config_theme['color']['mode'] ?? $color_mode;
            if ($color_mode == 'light') {
                $color_mode = $config_theme['color']['light'] ?? $color_mode;
            }
        }

        // CSS biến hoặc toàn cục
        if (!empty($config_theme['variables']) or !empty($config_theme['css']) or (isset($config_theme['gfont']) and !empty($config_theme['gfont']['family']))) {
            $html_links[] = [
                'rel' => 'stylesheet',
                'href' => NV_STATIC_URL . NV_ASSETS_DIR . '/css/' . $global_config['module_theme'] . '.' . NV_LANG_DATA . '.' . $global_config['idsite'] . '.css'
            ];
        }

        // Google Fonts version 2
        if (isset($config_theme['gfont']) and !empty($config_theme['gfont']['family'])) {
            $gf = new NukeViet\Client\Gfonts2($global_config['module_theme'], $config_theme['gfont']);
            array_unshift($html_links, [
                'rel' => 'stylesheet',
                'href' => $gf->getLink()
            ]);
        }

        unset($config_theme, $gf);
    }
    $tpl->assign('COLOR_MODE', $color_mode);

    if (!empty($opensearch_link)) {
        foreach ($opensearch_link as $ol => $nd) {
            if ($ol == '_site') {
                if (!empty($nd['active'])) {
                    $html_links[] = [
                        'rel' => 'search',
                        'type' => 'application/opensearchdescription+xml',
                        'href' => NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=seek&' . NV_OP_VARIABLE . '=opensearch',
                        'title' => $nd['shortname']
                    ];
                }
                continue;
            }
            if (isset($site_mods[$ol]) and !empty($site_mods[$ol]['is_search']) and !empty($nd['active'])) {
                $html_links[] = [
                    'rel' => 'search',
                    'type' => 'application/opensearchdescription+xml',
                    'href' => NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=seek&' . NV_OP_VARIABLE . '=opensearch/' . $ol,
                    'title' => $nd['shortname']
                ];
            }
        }
    }
    $tpl->assign('HTML_LINKS', $html_links);

    /*
     * JS
     */
    $html_js = nv_html_site_js(false);
    $html_js[] = [
        'ext' => 1,
        'content' => NV_STATIC_URL . 'themes/' . $global_config['module_theme'] . '/js/nv.main.js'
    ];
    $html_js[] = [
        'ext' => 1,
        'content' => NV_STATIC_URL . 'themes/' . $global_config['module_theme'] . '/js/nv.custom.js'
    ];

    // JS của nút ẩn/hiện mật khẩu
    if (($global_config['passshow_button'] === 1) or ($global_config['passshow_button'] === 2 and defined('NV_IS_USER')) or ($global_config['passshow_button'] === 3 and defined('NV_IS_ADMIN'))) {
        $html_js[] = [
            'ext' => 1,
            'content' => ASSETS_STATIC_URL . '/js/show-pass-btn/bootstrap5-show-pass.js'
        ];
    }

    // Nạp sau JS của nút ẩn/hiện mật khẩu vì cần thêm nhãn cho nút đó
    if ($is_auth) {
        $html_js[] = [
            'ext' => 1,
            'content' => NV_STATIC_URL . 'themes/default/js/aigateway.js'
        ];
        $html_js[] = [
            'ext' => 1,
            'content' => NV_STATIC_URL . 'themes/' . $global_config['module_theme'] . '/js/auth.js'
        ];
    }
    $tpl->assign('HTML_JS', $html_js);

    // Thông báo thu thập cookie lần đầu
    $tpl->assign('COOKIE_NOTICE', ($global_config['cookie_notice_popup'] and !isset($_COOKIE[$global_config['cookie_prefix'] . '_cn'])));

    // Breadcrumbs
    $breadcrumbs = [];
    if ($full and !$home) {
        if ($global_config['rewrite_op_mod'] != $module_name) {
            array_unshift($array_mod_title, [
                'catid' => 0,
                'title' => $module_info['custom_title'],
                'link' => NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=' . $module_name
            ]);
        }
        if (!empty($array_mod_title)) {
            $breadcrumbs = array_values($array_mod_title);
        }
    }
    $tpl->assign('BREADCRUMBS', $breadcrumbs);

    // Menu, trạng thái thành viên và liên kết chân trang của theme AI Gateway
    $ag_data = nv_aigw_theme_data();
    $tpl->assign('AG', $ag_data);
    if ($is_auth and $full) {
        $tpl->assign('AUTH', nv_aigw_auth_data((string) $contents, $ag_data));
    }
    if (class_exists('\NukeViet\Module\aigateway\Shared\Icons')) {
        $tpl->registerPlugin('modifier', 'icon', ['\NukeViet\Module\aigateway\Shared\Icons', 'get']);
    } else {
        $tpl->registerPlugin('modifier', 'icon', 'nv_aigw_theme_noicon');
    }

    $sitecontent = $tpl->fetch($layout_file);

    // Giao diện đầy đủ thì có thêm block và thông báo lỗi
    if ($full) {
        $sitecontent = nv_blocks_content($sitecontent);
        $sitecontent = str_replace('[THEME_ERROR_INFO]', nv_error_info(), $sitecontent);
    }

    if (!empty($my_head)) {
        $sitecontent = preg_replace('/(<\/head>)/i', $my_head . '\\1', $sitecontent, 1);
    }
    if (!empty($my_footer)) {
        $sitecontent = preg_replace('/(<\/body>)/i', $my_footer . '\\1', $sitecontent, 1);
    }

    if (defined('NV_IS_ADMIN') and $full) {
        $sitecontent = preg_replace('/(<\/body>)/i', PHP_EOL . nv_admin_menu() . PHP_EOL . '\\1', $sitecontent, 1);
    }

    return $sitecontent;
}

/**
 * Giao diện thông báo lỗi ví dụ lỗi 404, 403, 500
 *
 * @param string $title
 * @param string $content
 * @param int    $code
 */
function nv_error_theme($title, $content, $code)
{
    nv_info_die($title, $title, $content, $code);
}

/**
 * Giao diện xử lý khung các block
 *
 * @param string $content
 * @param array $row
 * @param string $template
 * @return string
 */
function nv_block_theme($content, $row, $template)
{
    global $nv_Lang;

    $tpl = new \NukeViet\Template\NVSmarty();
    $tpl->setTemplateDir(NV_ROOTDIR . '/themes/' . $template . '/layout');
    $tpl->assign('LANG', $nv_Lang);
    $tpl->assign('BLOCK', $row);
    $tpl->assign('CONTENT', $content);
    $tpl->assign('TEMPLATE', $template);

    return $tpl->fetch('block.' . $row['template'] . '.tpl');
}

/**
 * Biểu tượng rỗng khi module AI Gateway chưa được cài
 *
 * @param string $name
 * @param string $class
 * @return string
 */
function nv_aigw_theme_noicon($name, $class = '')
{
    return '';
}

/**
 * Dữ liệu menu, tài khoản và chân trang cho theme
 *
 * @return array
 */
function nv_aigw_theme_data()
{
    global $site_mods, $module_name, $op, $home, $user_info, $nv_Lang, $global_config;

    $base = NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA;
    $gw = '';
    foreach ($site_mods as $mname => $mod) {
        if ($mod['module_file'] == 'aigateway') {
            $gw = $mname;
            break;
        }
    }
    $gw_url = function ($func) use ($base, $gw) {
        return $base . '&amp;' . NV_NAME_VARIABLE . '=' . $gw . ($func != 'main' ? '&amp;' . NV_OP_VARIABLE . '=' . $func : '');
    };
    $is_gw = ($gw !== '' and $module_name == $gw);
    $app_ops = ['dashboard', 'keys', 'usage', 'topup'];

    $nav = [];
    $home_url = $gw !== '' ? $gw_url('main') : $base;
    $nav[] = [
        'title' => $nv_Lang->getModule('ag_nav_home'),
        'url' => $home_url,
        'active' => ($home or ($is_gw and $op == 'main'))
    ];
    if ($gw !== '' and defined('NV_IS_USER')) {
        // Đã đăng nhập: vào thẳng các trang làm việc
        $nav[] = [
            'title' => $nv_Lang->getModule('ag_nav_console'),
            'url' => $gw_url('dashboard'),
            'active' => ($is_gw and in_array($op, $app_ops, true))
        ];
        $nav[] = [
            'title' => $nv_Lang->getModule('ag_nav_pricing'),
            'url' => $gw_url('models'),
            'active' => ($is_gw and $op == 'models')
        ];
        $nav[] = [
            'title' => $nv_Lang->getModule('ag_nav_docs'),
            'url' => $gw_url('docs'),
            'active' => ($is_gw and $op == 'docs')
        ];
    } elseif ($gw !== '') {
        // Khách: chỉ có trang chủ, menu trỏ tới các phần của trang chủ
        foreach (['features' => 'ag_nav_features', 'pricing' => 'ag_nav_pricing', 'integrations' => 'ag_nav_integrations', 'faq' => 'ag_nav_faq'] as $anchor => $key) {
            $nav[] = [
                'title' => $nv_Lang->getModule($key),
                'url' => $home_url . '#' . $anchor,
                'active' => false
            ];
        }
    }

    $users = $base . '&amp;' . NV_NAME_VARIABLE . '=users';
    $data = [
        'nav' => $nav,
        'gw' => $gw,
        'home_url' => $gw !== '' ? $gw_url('main') : $base,
        'login_url' => $users . '&amp;' . NV_OP_VARIABLE . '=login',
        'register_url' => $users . '&amp;' . NV_OP_VARIABLE . '=register',
        'account_url' => $users,
        'logout_url' => $users . '&amp;' . NV_OP_VARIABLE . '=logout',
        'contact_url' => isset($site_mods['contact']) ? $base . '&amp;' . NV_NAME_VARIABLE . '=contact' : '',
        'terms_url' => isset($site_mods['siteterms']) ? $base . '&amp;' . NV_NAME_VARIABLE . '=siteterms' : '',
        'year' => date('Y'),
        'is_user' => defined('NV_IS_USER'),
        'user' => []
    ];
    if ($gw !== '') {
        foreach (['models', 'docs', 'dashboard', 'keys', 'usage', 'topup'] as $f) {
            $data[$f . '_url'] = $gw_url($f);
        }
    }
    if (defined('NV_IS_USER')) {
        $name = trim(($user_info['first_name'] ?? '') . ' ' . ($user_info['last_name'] ?? ''));
        $name = $name !== '' ? $name : $user_info['username'];
        $data['user'] = [
            'name' => $name,
            'username' => $user_info['username'],
            'email' => $user_info['email'] ?? '',
            'initial' => nv_strtoupper(nv_substr($name, 0, 1))
        ];
    }

    return $data;
}

/**
 * Dữ liệu cho khung trang đăng nhập, đăng ký, quên mật khẩu và lấy lại liên kết kích hoạt
 *
 * @param string $contents Nội dung module đã dựng
 * @param array  $ag       Kết quả của nv_aigw_theme_data()
 * @return array
 */
function nv_aigw_auth_data($contents, $ag)
{
    global $global_config, $nv_Lang, $op_file, $page_title, $nv_redirect, $site_mods, $db, $db_config, $aigw_table, $aigw_config, $aigw_billing;

    $pages = ['login', 'register', 'lostpass', 'lostactivelink'];
    // Trang kích hoạt tài khoản chỉ có thông báo, dùng lời giới thiệu của trang đăng ký
    $page = in_array($op_file, $pages, true) ? $op_file : 'register';
    $has_form = str_contains($contents, '<form');

    // Địa chỉ gateway và việc nạp tiền có đang mở hay không, lấy từ cấu hình của module AI Gateway
    $base_url = '';
    $topup = false;
    if ($ag['gw'] !== '' and class_exists('\NukeViet\Module\aigateway\Shared\Topup')) {
        if (!function_exists('nv_aigw_gateway_url')) {
            $module_data = $site_mods[$ag['gw']]['module_data'];
            require NV_ROOTDIR . '/modules/aigateway/global.functions.php';
        }
        $base_url = nv_aigw_gateway_url();
        $topup = (new \NukeViet\Module\aigateway\Shared\Topup($db, $aigw_table, $aigw_config, $aigw_billing))->enabled();
    }

    // Các bước: site tắt câu hỏi bảo mật thì trang quên mật khẩu không có bước 2
    $steps = [];
    if ($page == 'lostpass') {
        $steps = ['step1' => 'user', 'step2' => 'question', 'step3' => 'verify', 'step4' => 'password'];
        if (empty($global_config['allowquestion'])) {
            unset($steps['step2']);
        }
    } elseif ($page == 'lostactivelink') {
        $steps = ['step1' => 'inactive', 'step2' => 'resend'];
    }
    $step = $page == 'lostactivelink' && str_contains($contents, 'name="answer"') ? 2 : 1;

    // Trang chỉ có thông báo, không có biểu mẫu: thành công, thất bại hoặc ngừng đăng ký
    $state = '';
    if (!$has_form) {
        $state = 'warn';
        $ok_keys = ['active' => ['account_active_ok', 'account_change_mail_ok'], 'lostactivelink' => ['lostactivelink_send']];
        foreach ($ok_keys[$op_file] ?? [] as $key) {
            // Lời nhắn có thể chứa email ở chỗ %s nên chỉ so phần đứng trước
            if (str_contains($contents, explode('%s', $nv_Lang->getModule($key))[0])) {
                $state = 'ok';
            }
        }
        $state == 'ok' && $step = count($steps) + 1;
    }

    $redirect = !empty($nv_redirect) ? '&amp;nv_redirect=' . htmlspecialchars((string) $nv_redirect, ENT_QUOTES) : '';
    $list = [];
    foreach (array_keys($steps) as $i => $id) {
        $list[] = [
            'id' => $id,
            'title' => $nv_Lang->getModule('ag_auth_step_' . $steps[$id]),
            'state' => $i + 1 < $step ? 'done' : ($i + 1 == $step ? 'active' : '')
        ];
    }

    return [
        'page' => $page,
        'title' => $page == 'login' ? $nv_Lang->getModule('login') : $page_title,
        'sub' => $has_form ? $nv_Lang->getModule('ag_auth_sub_' . $page) : '',
        'kicker' => $nv_Lang->getModule('ag_auth_kicker_' . $page),
        'heading' => $nv_Lang->getModule('ag_auth_heading_' . $page),
        'heading_em' => $nv_Lang->getModule('ag_auth_heading_em_' . $page),
        'desc' => $nv_Lang->getModule('ag_auth_desc_' . $page . (($page == 'login' and $topup) ? '_topup' : '')),
        'steps' => $list,
        'step' => $step,
        'state' => $state,
        'busy' => $nv_Lang->getModule('ag_auth_busy_' . (in_array($page, ['login', 'register'], true) ? $page : 'send')),
        'base_url' => $base_url,
        'can_register' => !empty($global_config['allowuserreg']),
        'login_url' => $ag['login_url'] . $redirect,
        'register_url' => $ag['register_url'] . $redirect
    ];
}
