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


use NukeViet\Module\aigateway\Relay\Fence;

/**
 * Xem và sửa cài đặt hệ thống, chỉ quản trị tối cao được dùng
 */
final class Desk
{
    /** Công tắc đăng nhập bằng dịch vụ ngoài: những ô phải điền trước khi bật, và lời từ chối */
    private const NEEDS = [
        'GitHubOAuthEnabled' => [['GitHubClientId'], 'Cannot enable GitHub OAuth. Enter the GitHub OAuth Client ID and Client Secret first.'],
        'discord.enabled' => [['discord.client_id'], 'Cannot enable Discord OAuth. Enter the Discord OAuth Client ID and Client Secret first.'],
        'oidc.enabled' => [['oidc.client_id'], 'Cannot enable OIDC. Enter the OIDC Client ID and Client Secret first.'],
        'LinuxDOOAuthEnabled' => [['LinuxDOClientId'], 'Cannot enable LinuxDO OAuth. Enter the LinuxDO OAuth Client ID and Client Secret first.'],
        'WeChatAuthEnabled' => [['WeChatServerAddress'], 'Cannot enable WeChat login. Enter the WeChat login settings first.'],
        'TelegramOAuthEnabled' => [['telegram.client_id', 'telegram.client_secret'], 'Telegram login is not configured']
    ];

    private const ONE_OF = [
        'payment_setting.epay_sign_type' => ['MD5', 'RSA'],
        'monitor_setting.channel_test_mode' => ['scheduled_all', 'auto_ban_only', 'passive_recovery'],
        'general_setting.quota_display_type' => ['USD', 'CNY', 'CUSTOM', 'TOKENS'],
        'channel_affinity_setting.session_mode' => ['off', 'prefer', 'strict'],
        'passkey.user_verification' => ['required', 'preferred', 'discouraged'],
        'passkey.attachment_preference' => ['', 'platform', 'cross-platform']
    ];

    /** Hai tên này cùng đọc và ghi tỷ giá trong cấu hình của module */
    private const RATES = ['general_setting.custom_currency_exchange_rate', 'USDExchangeRate'];

    public function __construct(private App $app)
    {
    }

    public function list(): Reply
    {
        $want = $this->app->req->query('keys');
        $names = $want === '' ? array_filter(array_keys(OptionDefaults::ALL), fn ($k) => !str_starts_with($k, 'kept.')) : explode(',', $want);
        $out = [];
        foreach ($names as $name) {
            // Giá trị bí mật chỉ nhận vào, không bao giờ gửi ra
            $out[] = ['key' => $name, 'value' => in_array($name, OptionDefaults::SECRETS, true) || str_starts_with($name, 'kept.') ? '' : $this->app->options->get($name)];
        }

        return Reply::data($out);
    }

    /**
     * @param bool $many Thân yêu cầu là danh sách {key, value}: lưu tất cả hoặc không lưu gì
     */
    public function save(bool $many): Reply
    {
        $req = $this->app->req;
        $list = [];
        foreach ($many ? $req->body() : [$req->body()] as $one) {
            $one = $req->part($one);
            $list[$one->str('key')] = $one->str('value');
        }
        if (count($list) > 200) {
            return Reply::refuse('Invalid parameters');
        }
        foreach ($list as $name => $value) {
            $why = $this->problem((string) $name, $value);
            if ($why !== '') {
                return Reply::refuse($why);
            }
            if (trim($value) === 'false' and $this->locksOut((string) $name)) {
                return Reply::refuse('Turn on another way to sign in first, or nobody could sign in');
            }
        }
        $o = $this->app->options;
        $next = fn (string $name) => isset($list[$name]) && ($list[$name] !== '' || !in_array($name, OptionDefaults::SECRETS, true)) ? trim($list[$name]) : trim($o->get($name));
        if ($next('TurnstileCheckEnabled') === 'true' and $next('TurnstileSiteKey') === '') {
            return Reply::refuse('Cannot enable Turnstile verification. Enter the Turnstile settings first.');
        }
        foreach (self::NEEDS as $switch => [$needs, $why]) {
            if (trim($list[$switch] ?? '') === 'true' and in_array('', array_map($next, $needs), true)) {
                return $switch === 'TelegramOAuthEnabled' ? Reply::problem('TELEGRAM_OAUTH_NOT_CONFIGURED', $why) : Reply::refuse($why);
            }
        }
        $why = $this->epayProblem($list, $next);
        if ($why !== '') {
            return Reply::refuse($why);
        }
        $this->saveRate($list);
        $o->save(array_diff_key($list, array_flip(self::RATES)));

        return Reply::ok();
    }

    /**
     * Tỷ giá nằm trong cấu hình của module, để số tiền trong ví và trong console luôn theo một tỷ giá
     */
    private function saveRate(array $list): void
    {
        $now = $this->app->usdRate;
        foreach (self::RATES as $name) {
            if (isset($list[$name]) and (float) $list[$name] !== $now) {
                $this->app->sql->exec('UPDATE ' . $this->app->table . "_config SET config_value=? WHERE config_name='usd_rate'", [trim($list[$name])]);
            }
        }
    }

    private function problem(string $name, string $value): string
    {
        $v = trim($value);
        if (strlen($value) > 1000000 or !isset(OptionDefaults::ALL[$name]) or str_starts_with($name, 'payment_setting.compliance') or str_starts_with($name, 'kept.')) {
            return 'Invalid parameters';
        }
        if (!$this->app->options->known($name)) {
            return 'The setting ' . $name . ' is missing, run the upgrade SQL of the module first';
        }
        $usual = OptionDefaults::ALL[$name];
        if (in_array($usual, ['true', 'false'], true) and !in_array($v, ['true', 'false'], true)) {
            return 'Invalid parameters';
        }
        if (is_numeric($usual)) {
            if (!is_numeric($v)) {
                return $name . ' must be a number';
            }
            if ((float) $v < 0) {
                return $name . " can't be negative";
            }
        }
        $json = in_array($usual[0] ?? '', ['{', '['], true) ? json_decode($v, true) : null;
        if (in_array($usual[0] ?? '', ['{', '['], true) and (!is_array($json) or ($v[0] ?? '') !== $usual[0])) {
            return $name . ' is not valid JSON';
        }
        if (isset(self::ONE_OF[$name]) and !in_array($v, self::ONE_OF[$name], true)) {
            return $name === 'payment_setting.epay_sign_type' ? 'Epay signature type must be MD5 or RSA' : 'Invalid parameters';
        }
        if (in_array($name, self::RATES, true) and (float) $v < 0.0001) {
            return 'Exchange rate must be greater than 0';
        }

        return match ($name) {
            'TopupGroupRatio', 'payment_setting.amount_discount' => self::all($json, 'is_numeric') ? '' : $name . ' is not valid JSON',
            'payment_setting.amount_options' => self::all($json, 'is_int') ? '' : $name . ' is not valid JSON',
            'AutoGroups' => self::all($json, 'is_string') ? '' : $name . ' is not valid JSON',
            'PayMethods', 'CreemProducts', 'WaffoPayMethods', 'group_ratio_setting.group_special_usable_group' => self::all($json, 'is_array') ? '' : $name . ' is not valid JSON',
            'GroupGroupRatio' => self::ratiosProblem($json),
            'PayAddress' => $v === '' || preg_match('#^https?://#', $v) ? '' : 'Invalid parameters',
            'general_setting.ping_interval_seconds' => (int) $v < 1 ? 'Invalid parameters' : '',
            'general_setting.custom_currency_symbol' => $v === '' || mb_strlen($v) > 8 ? 'Custom currency symbol is required' : '',
            'fetch_setting.allowed_ports' => Fence::portsProblem($v),
            'fetch_setting.ip_list' => Fence::ipsProblem($v),
            'list.groups' => self::groupsProblem($json),
            'MaxTokenAutoGroups' => (int) $v < 1 ? 'MaxTokenAutoGroups must be a positive integer' : '',
            default => ''
        };
    }

    private static function all(array $list, callable $is): bool
    {
        return count(array_filter($list, $is)) === count($list);
    }

    private static function ratiosProblem(array $rules): string
    {
        foreach ($rules as $own) {
            foreach (is_array($own) ? $own : ['' => null] as $name => $x) {
                if (!is_int($x) and !is_float($x)) {
                    return 'GroupGroupRatio is not valid JSON';
                }
                if ($x < 0) {
                    return 'The ratio of ' . $name . ' must be a number, 0 or more';
                }
            }
        }

        return '';
    }

    private static function groupsProblem(array $list): string
    {
        $seen = [];
        foreach ($list as $g) {
            if (!is_array($g) or !self::all($g, 'is_string')) {
                return 'The group list is not valid';
            }
            $name = $g['name'] ?? '';
            if (trim($name) === '' or str_contains($name, ',')) {
                return 'Every group needs a name without commas';
            }
            $x = trim($g['ratio'] ?? '1');
            if (!is_numeric($x) or (float) $x < 0) {
                return 'The ratio of ' . $name . ' must be a number, 0 or more';
            }
            if (isset($seen[$name])) {
                return 'Group ' . $name . ' is listed twice';
            }
            $seen[$name] = true;
        }

        return isset($seen['default']) ? '' : "The group default can't be removed";
    }

    /**
     * Tắt công tắc này thì có còn cách nào để đăng nhập không
     */
    private function locksOut(string $name): bool
    {
        $o = $this->app->options;
        if ($name !== 'PasswordLoginEnabled' and !isset(self::NEEDS[$name])) {
            return false;
        }
        $other = array_filter(array_keys(self::NEEDS), fn ($switch) => $switch !== $name && $o->on($switch));

        return !$other && ($name === 'PasswordLoginEnabled' || !$o->on('PasswordLoginEnabled'));
    }

    private function epayProblem(array $list, callable $next): string
    {
        $names = ['payment_setting.epay_sign_type', 'payment_setting.epay_merchant_private_key', 'payment_setting.epay_platform_public_key'];
        if (!array_intersect($names, array_keys($list))) {
            return '';
        }
        [$way, $own, $theirs] = array_map($next, $names);
        $pem = fn (string $key, string $kind) => str_contains($key, '-----') ? $key : "-----BEGIN $kind KEY-----\n" . chunk_split(preg_replace('/\s+/', '', $key), 64, "\n") . "-----END $kind KEY-----\n";
        if (($way === 'RSA' or $own !== '') and !openssl_pkey_get_private($pem($own, 'PRIVATE')) and !openssl_pkey_get_private($pem($own, 'RSA PRIVATE'))) {
            return 'The Epay merchant private key is missing or invalid';
        }
        if (($way === 'RSA' or $theirs !== '') and !openssl_pkey_get_public($pem($theirs, 'PUBLIC'))) {
            return 'The Epay platform public key is missing or invalid';
        }

        return '';
    }
}
