<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_MOD_AIGATEWAY')) {
    exit('Stop!!!');
}

/**
 * Dựng nội dung trang với các biến dùng chung (menu, liên kết, thông tin thành viên)
 */
function nv_aigw_page(string $file, array $vars): string
{
    global $global_config, $aigw_billing, $user_info, $my_head;

    // Chế độ sáng, tối: đặt trước khi vẽ trang để không nháy nền
    $my_head = '<script data-show="inline"' . (defined('NV_SCRIPT_NONCE') ? ' nonce="' . NV_SCRIPT_NONCE . '"' : '') . ">(function(){var p=null;try{p=localStorage.getItem('aigw_theme_pref')}catch(e){}"
        . "if(p!=='dark'&&p!=='light'){p=window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'}"
        . "document.documentElement.setAttribute('data-aigw-theme',p)})();</script>" . PHP_EOL . $my_head;

    $tpl = nv_aigw_tpl($file);
    $is_user = defined('NV_IS_USER');
    $users_url = NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=users';
    $urls = [
        'home' => nv_aigw_console_url(),
        'dashboard' => nv_aigw_console_url('dashboard'),
        'keys' => nv_aigw_console_url('keys'),
        'usage' => nv_aigw_console_url('usage-logs/common'),
        'topup' => nv_aigw_url('topup'),
        'models' => nv_aigw_console_url('pricing'),
        'docs' => nv_aigw_url('docs'),
        'login' => $users_url . '&amp;' . NV_OP_VARIABLE . '=login&amp;nv_redirect=' . nv_redirect_encrypt(NV_MY_DOMAIN . nv_aigw_console_url('dashboard')),
        'register' => $users_url . '&amp;' . NV_OP_VARIABLE . '=register',
        'account' => $users_url,
        'logout' => $users_url . '&amp;' . NV_OP_VARIABLE . '=logout',
        'site' => NV_BASE_SITEURL
    ];
    // Nút chính: đã đăng nhập thì vào bảng điều khiển, chưa thì đăng ký
    $urls['start'] = $is_user ? $urls['dashboard'] : $urls['register'];

    $nav = nv_aigw_nav();
    $tpl->assign('NAV', $nav);
    $tpl->assign('CURRENT_TITLE', implode('', array_column(array_filter($nav, fn ($item) => $item['active']), 'title')));
    $tpl->assign('SITE_DESC', $global_config['site_description'] ?? '');
    $tpl->assign('URLS', $urls);
    $tpl->assign('IS_USER', $is_user);
    $tpl->assign('BILLING_MODE', $aigw_billing->mode());
    $tpl->assign('ASSETS_URL', NV_STATIC_URL . 'themes/' . $global_config['module_theme'] . '/');
    $tpl->assign('GATEWAY_URL', nv_aigw_gateway_url());
    $tpl->assign('SITE_NAME', $global_config['site_name']);
    $tpl->assign('CAN_REGISTER', !empty($global_config['allowuserreg']));
    $tpl->assign('YEAR', date('Y'));
    if ($is_user) {
        $userid = (int) $user_info['userid'];
        $name = trim(($user_info['first_name'] ?? '') . ' ' . ($user_info['last_name'] ?? ''));
        $balance = $aigw_billing->info($userid);
        $tpl->assign('ME', [
            'username' => $user_info['username'],
            'name' => $name !== '' ? $name : $user_info['username'],
            'initial' => nv_strtoupper(nv_substr($name !== '' ? $name : $user_info['username'], 0, 1)),
            'balance' => $balance,
            'can_spend' => $balance['balance'] > 0
        ]);
    }
    foreach ($vars as $k => $v) {
        $tpl->assign($k, $v);
    }

    return $tpl->fetch($file);
}
