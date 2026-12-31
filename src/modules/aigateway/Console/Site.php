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
    private const NOT_READY = [];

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
        $oauth = new Oauth($this->app);
        $realms = $canLogin && !Auth::mustUseSite() ? (new Realms($this->app))->status() : [];

        return [
            'setup' => true,
            'start_time' => (int) @filemtime(NV_ROOTDIR . '/assets/aigateway/console/version.txt'),
            'version' => App::VERSION,
            'system_name' => $o->get('SystemName'),
            'logo' => $o->get('Logo'),
            'theme' => 'default',
            'footer_html' => $o->get('Footer'),
            'docs_link' => $o->get('general_setting.docs_link'),
            'site_url' => NV_MY_DOMAIN . NV_BASE_SITEURL,
            'quota_per_unit' => App::QUOTA_PER_UNIT,
            'display_in_currency' => $o->get('general_setting.quota_display_type') !== 'TOKENS',
            'quota_display_type' => $o->get('general_setting.quota_display_type'),
            'custom_currency_symbol' => $o->get('general_setting.custom_currency_symbol'),
            'custom_currency_exchange_rate' => $o->float('general_setting.custom_currency_exchange_rate'),
            'price' => $o->float('Price'),
            'usd_exchange_rate' => $o->float('USDExchangeRate'),
            'stripe_unit_price' => $o->float('StripeUnitPrice'),
            'self_use_mode_enabled' => $o->on('SelfUseModeEnabled'),
            'demo_site_enabled' => $o->on('DemoSiteEnabled'),
            'register_enabled' => $canRegister && $o->on('RegisterEnabled'),
            'password_login_enabled' => $canLogin && $o->on('PasswordLoginEnabled'),
            'password_register_enabled' => $canRegister && $o->on('PasswordRegisterEnabled'),
            'password_login_encryption_enabled' => false,
            'email_verification' => (new Register($this->app))->mustVerify(),
            'turnstile_check' => $site !== '',
            'turnstile_site_key' => $site,
            'github_oauth' => $oauth->on('github'),
            'github_client_id' => $o->get('GitHubClientId'),
            'discord_oauth' => $oauth->on('discord'),
            'discord_client_id' => $o->get('discord.client_id'),
            'linuxdo_oauth' => $oauth->on('linuxdo'),
            'linuxdo_client_id' => $o->get('LinuxDOClientId'),
            'linuxdo_minimum_trust_level' => $o->int('LinuxDOMinimumTrustLevel'),
            'oidc_enabled' => $oauth->on('oidc'),
            'oidc_client_id' => $o->get('oidc.client_id'),
            'oidc_authorization_endpoint' => $o->get('oidc.authorization_endpoint'),
            'oidc_display_name' => $oauth->oidcName(),
            'telegram_oauth' => $oauth->on('telegram'),
            'telegram_oauth_configured' => $oauth->telegramReady(),
            'wechat_login' => $oauth->on('wechat'),
            'wechat_qrcode' => $o->get('WeChatAccountQRCodeImageURL'),
            'quota_remind_enabled' => $o->on('QuotaRemindEnabled'),
            'quota_remind_threshold' => $o->int('QuotaRemindThreshold'),
            'checkin_enabled' => $o->on('checkin_setting.enabled') && (new Funds($this->app))->hasWallet(),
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
            'hidden' => array_values(array_unique([...$o->hidden(), ...self::NOT_READY, ...($o->on('DrawingEnabled') ? [] : ['side.drawing'])])),
            'chat_presets' => $presets,
            'chats' => array_map(fn ($p) => [(string) ($p['name'] ?? '') => (string) ($p['url'] ?? '')], $presets),
            'default_use_auto_group' => $o->on('DefaultUseAutoGroup'),
            'mj_notify_enabled' => $o->on('MjNotifyEnabled'),
            'enable_batch_update' => false,
            'enable_drawing' => $o->on('DrawingEnabled'),
            'enable_task' => $o->on('TaskEnabled')
        ] + ($realms ? ['custom_oauth_providers' => $realms] : []) + (new Passkeys($this->app))->status();
    }
}
