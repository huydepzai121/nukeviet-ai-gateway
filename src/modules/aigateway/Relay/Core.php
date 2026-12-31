<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Relay;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Console\Groups;
use NukeViet\Module\aigateway\Console\Mail;
use NukeViet\Module\aigateway\Console\Mailer;
use NukeViet\Module\aigateway\Console\Members;
use NukeViet\Module\aigateway\Console\Options;
use NukeViet\Module\aigateway\Console\Sql;
use NukeViet\Module\aigateway\Shared\Billing;
use NukeViet\Module\aigateway\Shared\Settings;

/**
 * Những thứ mà cả cổng gọi API và console cùng dùng: cài đặt, kênh, giá, khóa và tiền
 */
final class Core
{
    public Groups $groups;
    public Names $names;
    public Prices $prices;
    public Channels $channels;
    public Tokens $tokens;
    public Funds $funds;
    public Books $books;
    public Members $members;
    public Notices $notices;
    public Subs $subs;

    /**
     * @param string $table Tiền tố bảng của module, ví dụ nv5_aigateway
     * @param string $users Bảng users
     * @param \NukeViet\Core\Encryption $crypt
     * @param array  $config Cấu hình module, xem Shared\Settings
     * @param string $moduleAdmins Mã các quản trị của module, cách nhau bằng dấu phẩy
     * @param string $module Tên module trên site
     */
    public function __construct(public Sql $sql, public Options $options, public Billing $billing, public string $table, public string $users, public $crypt, public array $config, public string $ip = '', string $moduleAdmins = '', public string $module = 'aigateway')
    {
        $this->groups = new Groups($options);
        $this->names = new Names($options);
        $this->prices = new Prices($this);
        $this->channels = new Channels($this);
        $this->tokens = new Tokens($this);
        $this->funds = new Funds($this);
        $this->books = new Books($this);
        $this->members = new Members($this, $moduleAdmins);
        $this->notices = new Notices($this);
        $this->subs = new Subs($this);
    }

    /**
     * Lõi của module $module trên site đang chạy
     */
    public static function ofSite(string $module): self
    {
        global $db, $db_config, $crypt, $global_config, $sys_mods;

        $table = $db_config['prefix'] . '_' . $sys_mods[$module]['module_data'];
        $config = Settings::load($db, $table);
        $sql = new Sql($db);
        $options = new Options($sql, $table, $crypt, (string) $global_config['site_name'], rtrim(NV_MY_DOMAIN . NV_BASE_SITEURL, '/'), max((float) $config['usd_rate'], 0.000001));

        Mail::$mailer = new Mailer($options, (string) $global_config['site_email']);

        return new self($sql, $options, new Billing($db, $table, $config, $db_config['prefix']), $table, NV_USERS_GLOBALTABLE, $crypt, $config, NV_CLIENT_IP, (string) $sys_mods[$module]['admins'], $module);
    }

    /**
     * Mã yêu cầu theo khuôn của New API: giờ UTC tới phần tỷ giây rồi tới chữ ngẫu nhiên
     */
    public static function requestId(): string
    {
        [$micro, $now] = explode(' ', microtime());

        return gmdate('YmdHis', (int) $now) . str_pad((string) (int) ((float) $micro * 1e9), 9, '0', STR_PAD_LEFT) . \NukeViet\Module\aigateway\Console\Text::random(16);
    }

    /**
     * Số quota viết theo loại tiền mà site hiển thị
     */
    public function shownQuota(int $quota): string
    {
        [$sign, $rate] = match ($this->options->get('general_setting.quota_display_type')) {
            'TOKENS' => ['', 0.0],
            'CNY' => ['¥', $this->options->float('USDExchangeRate')],
            'CUSTOM' => [trim($this->options->get('general_setting.custom_currency_symbol')) ?: '¤', $this->options->float('general_setting.custom_currency_exchange_rate')],
            default => ['＄', 1.0]
        };

        return $rate == 0.0 ? $quota . ' quota points' : $sign . number_format($quota / Price::QUOTA_PER_UNIT * $rate, 6, '.', '');
    }

    /**
     * Mã trong danh sách như 401,500-503
     */
    public static function codeIn(string $list, int $code): bool
    {
        foreach (explode(',', $list) as $part) {
            $ends = array_map('trim', explode('-', trim($part)));
            if (ctype_digit($ends[0]) and $code >= (int) $ends[0] and $code <= (int) (count($ends) === 2 ? $ends[1] : $ends[0])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Báo cho quản trị một việc cổng tự làm, ví dụ tắt kênh hỏng, và ghi vào nhật ký hệ thống của NukeViet
     */
    public function tell(string $what, array $about): void
    {
        nv_insert_logs(NV_LANG_DATA, 'aigateway', $what, Field::encode($about), 0);
        $what === 'model_update' ? $this->notices->models($about) : $this->notices->channels($what, $about);
    }
}
