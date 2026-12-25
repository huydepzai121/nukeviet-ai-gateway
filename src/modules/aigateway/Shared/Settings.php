<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Đọc cấu hình module từ bảng _config
 */
class Settings
{
    private static array $cache = [];

    public const DEFAULTS = [
        'gateway_enabled' => '1',
        'gateway_url' => '',
        'billing_mode' => 'balance',
        'currency' => 'VND',
        'usd_rate' => '26000',
        'price_markup' => '1',
        'min_balance' => '0',
        'free_credit' => '0',
        'allow_unknown_models' => '0',
        'allowed_groups' => '',
        'max_keys_per_user' => '10',
        'default_rpm' => '60',
        'default_concurrency' => '5',
        'default_daily_limit' => '0',
        'default_monthly_limit' => '0',
        'default_max_tokens' => '8192',
        'max_attempts' => '3',
        'cooldown_seconds' => '60',
        'upstream_retry' => '1',
        'combo_sticky_limit' => '1',
        'capacity_adapter' => '{}',
        'rtk_enabled' => '0',
        'caveman_level' => '',
        'ponytail_level' => '',
        'prompt_preset' => '',
        'prompt_presets' => '[]',
        'sticky_ttl' => '3600',
        'log_retention_days' => '90',
        'log_errors_body' => '0',
        'topup_enabled' => '1',
        'topup_min' => '20000',
        'topup_max' => '50000000',
        'topup_prefix' => 'AIGW',
        'topup_expire_minutes' => '60',
        'bank_code' => '',
        'bank_account' => '',
        'bank_account_name' => '',
        'sepay_api_key' => '',
        'wallet_module' => 'wallet',
        'wallet_settle_amount' => '10000'
    ];

    /**
     * @param \PDO $db
     * @param string $table Tiền tố bảng của module, ví dụ nv5_aigateway
     * @return array
     */
    public static function load($db, string $table): array
    {
        if (isset(self::$cache[$table])) {
            return self::$cache[$table];
        }
        $config = self::DEFAULTS;
        try {
            $result = $db->query('SELECT config_name, config_value FROM ' . $table . '_config');
            while ($row = $result->fetch()) {
                $config[$row['config_name']] = $row['config_value'];
            }
        } catch (\Throwable $e) {
            // Bảng chưa có, dùng mặc định
        }
        self::$cache[$table] = $config;

        return $config;
    }

    public static function reset(): void
    {
        self::$cache = [];
    }
}
