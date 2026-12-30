<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Console;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Thông tin chung của site mà giao diện đọc trước khi đăng nhập
 */
final class Site
{
    /**
     * Mục menu chưa có máy chủ, ẩn đi cho tới khi làm xong
     */
    private const NOT_READY = [
        'nav.pricing', 'nav.rankings', 'side.chat', 'side.admin', 'side.drawing', 'side./playground', 'side./chat', 'side./keys', 'side./usage-logs/common',
        'side./usage-logs/audit', 'side./usage-logs/task', 'side./wallet', 'side./channels', 'side./models/metadata', 'side./users',
        'side./redemption-codes', 'side./subscriptions', 'side./system-info', 'side./task-plugins', 'side./request-processing',
        'side./system-settings'
    ];

    public function __construct(private App $app)
    {
    }

    /**
     * Khóa Turnstile đang dùng, trống khi không bật. NukeViet đặt Turnstile làm captcha thì dùng khóa của NukeViet
     */
    public function turnstileKey(): string
    {
        global $global_config;

        if (nv_module_captcha('users') === 'turnstile') {
            return (string) $global_config['turnstile_sitekey'];
        }

        return $this->app->options->on('TurnstileCheckEnabled') ? $this->app->options->get('TurnstileSiteKey') : '';
    }

    public function status(): array
    {
        global $global_config;

        $o = $this->app->options;
        $site = $this->turnstileKey();
        $canRegister = !empty($global_config['allowuserreg']);
        $canLogin = !empty($global_config['allowuserlogin']);
        $list = fn (string $name, string $switch) => $o->on($switch) ? $o->json($name) : [];
        $presets = $o->json('list.chats');

        return [
            'setup' => true,
            'start_time' => (int) @filemtime(NV_ROOTDIR . '/assets/aigateway/console/version.txt'),
            'version' => App::VERSION,
            'system_name' => $o->get('SystemName'),
            'logo' => $o->get('Logo'),
            'theme' => 'default',
            'footer_html' => $o->get('Footer'),
            'docs_link' => $o->get('general_setting.docs_link'),
            'quota_per_unit' => App::QUOTA_PER_UNIT,
            'display_in_currency' => $o->get('general_setting.quota_display_type') !== 'TOKENS',
            'quota_display_type' => $o->get('general_setting.quota_display_type'),
            'custom_currency_symbol' => $o->get('general_setting.custom_currency_symbol'),
            'custom_currency_exchange_rate' => $o->float('general_setting.custom_currency_exchange_rate'),
            'price' => $o->float('Price'),
            'usd_exchange_rate' => $o->float('USDExchangeRate'),
            'stripe_unit_price' => 8,
            'self_use_mode_enabled' => $o->on('SelfUseModeEnabled'),
            'demo_site_enabled' => $o->on('DemoSiteEnabled'),
            'register_enabled' => $canRegister && $o->on('RegisterEnabled'),
            'password_login_enabled' => $canLogin && $o->on('PasswordLoginEnabled'),
            'password_register_enabled' => $canRegister && $o->on('PasswordRegisterEnabled'),
            'password_login_encryption_enabled' => false,
            'email_verification' => (new Register($this->app))->mustVerify(),
            'turnstile_check' => $site !== '',
            'turnstile_site_key' => $site,
            'github_oauth' => false,
            'github_client_id' => '',
            'discord_oauth' => false,
            'discord_client_id' => '',
            'linuxdo_oauth' => false,
            'linuxdo_client_id' => '',
            'linuxdo_minimum_trust_level' => 0,
            'oidc_enabled' => false,
            'oidc_client_id' => '',
            'oidc_authorization_endpoint' => '',
            'oidc_display_name' => '',
            'telegram_oauth' => false,
            'telegram_oauth_configured' => false,
            'telegram_bot_name' => '',
            'wechat_login' => false,
            'wechat_qrcode' => '',
            'custom_oauth_providers' => [],
            'passkey_login' => false,
            'quota_remind_enabled' => $o->on('QuotaRemindEnabled'),
            'quota_remind_threshold' => $o->int('QuotaRemindThreshold'),
            'checkin_enabled' => false,
            'default_collapse_sidebar' => $o->on('DefaultCollapseSidebar'),
            'user_agreement_enabled' => trim($o->get('legal.user_agreement')) !== '',
            'privacy_policy_enabled' => trim($o->get('legal.privacy_policy')) !== '',
            'HeaderNavModules' => '',
            'SidebarModulesAdmin' => '',
            'announcements_enabled' => $o->on('console_setting.announcements_enabled'),
            'announcements' => $list('list.announcements', 'console_setting.announcements_enabled'),
            'api_info_enabled' => $o->on('console_setting.api_info_enabled'),
            'api_info' => $list('list.api_info', 'console_setting.api_info_enabled'),
            'faq_enabled' => $o->on('console_setting.faq_enabled'),
            'faq' => $list('list.faq', 'console_setting.faq_enabled'),
            'uptime_kuma_enabled' => false,
            'server_address' => $o->get('ServerAddress'),
            'enable_data_export' => $o->on('DataExportEnabled'),
            'data_export_default_time' => $o->get('DataExportDefaultTime'),
            'log_export_enabled' => $o->on('log_setting.user_export_enabled'),
            'log_max_range_days' => $o->int('log_setting.max_range_days'),
            'hidden' => array_values(array_unique([...$o->hidden(), ...self::NOT_READY])),
            'chat_presets' => $presets,
            'chats' => array_map(fn ($p) => [(string) ($p['name'] ?? '') => (string) ($p['url'] ?? '')], $presets),
            'default_use_auto_group' => $o->on('DefaultUseAutoGroup'),
            'mj_notify_enabled' => $o->on('MjNotifyEnabled'),
            'enable_batch_update' => false,
            'enable_drawing' => true,
            'enable_task' => true
        ];
    }
}
