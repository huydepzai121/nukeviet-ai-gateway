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
 * Một tài khoản của module users nhìn từ console, kèm phần riêng của cổng trong bảng _members
 */
final class Member
{
    public const ROLE_USER = 1;
    public const ROLE_ADMIN = 10;
    public const ROLE_ROOT = 100;

    /**
     * Đuôi email đặt tạm cho tài khoản đăng ký không cần email, NukeViet bắt buộc mỗi tài khoản một email
     */
    public const NO_EMAIL = '@noemail.invalid';

    public int $id;
    public string $username;
    public string $displayName;
    public string $email;
    public int $role = self::ROLE_USER;
    /** 1 đang hoạt động, 2 bị khóa */
    public int $status;
    public string $group;
    public array $setting;
    public string $remark;
    public string $affCode;
    public int $affCount;
    public int $affQuota;
    public int $affHistory;
    public int $inviterId;
    public int $quota = 0;
    public int $usedQuota = 0;
    public int $requestCount = 0;
    /** @var array<string, string>|\Closure Tài khoản ở dịch vụ khác, chỉ đọc khi cần */
    public array|\Closure $linked = [];

    /**
     * @param array $row Dòng của bảng users, đã gộp với _members
     */
    public function __construct(public array $row)
    {
        $this->id = (int) $row['userid'];
        $this->username = (string) $row['username'];
        $this->email = str_ends_with((string) $row['email'], self::NO_EMAIL) ? '' : (string) $row['email'];
        $this->displayName = (string) ($row['display_name'] ?? '');
        if ($this->displayName === '') {
            $this->displayName = nv_show_name_user((string) $row['first_name'], (string) $row['last_name'], $this->username);
        }
        $this->status = $row['active'] ? 1 : 2;
        $this->group = (string) ($row['grp'] ?? '') ?: 'default';
        $this->setting = json_decode((string) ($row['setting'] ?? ''), true) ?: [];
        $this->remark = (string) ($row['remark'] ?? '');
        $this->affCode = (string) ($row['aff_code'] ?? '');
        $this->affCount = (int) ($row['aff_count'] ?? 0);
        $this->affQuota = (int) ($row['aff_quota'] ?? 0);
        $this->affHistory = (int) ($row['aff_history'] ?? 0);
        $this->inviterId = (int) ($row['inviter_id'] ?? 0);
    }

    private function accountAt(string $service): string
    {
        if ($this->linked instanceof \Closure) {
            $this->linked = ($this->linked)();
        }

        return $this->linked[$service] ?? '';
    }

    public function isAdmin(): bool
    {
        return $this->role >= self::ROLE_ADMIN;
    }

    public function isRoot(): bool
    {
        return $this->role === self::ROLE_ROOT;
    }

    /**
     * Tài khoản như trang quản lý người dùng đọc
     */
    public function adminJson(): array
    {
        $out = [
            'id' => $this->id,
            'username' => $this->username,
            'password' => '',
            'original_password' => '',
            'display_name' => $this->displayName,
            'role' => $this->role,
            'status' => $this->status,
            'email' => $this->email,
            'github_id' => $this->accountAt('github'),
            'discord_id' => $this->accountAt('discord'),
            'oidc_id' => $this->accountAt('oidc'),
            'wechat_id' => $this->accountAt('wechat'),
            'telegram_id' => $this->accountAt('telegram'),
            'verification_code' => '',
            'quota' => $this->quota,
            'used_quota' => $this->usedQuota,
            'request_count' => $this->requestCount,
            'group' => $this->group,
            'aff_code' => $this->affCode,
            'aff_count' => $this->affCount,
            'aff_quota' => $this->affQuota,
            'aff_history_quota' => $this->affHistory,
            'inviter_id' => $this->inviterId,
            'DeletedAt' => null,
            'linux_do_id' => $this->accountAt('linuxdo'),
            'setting' => $this->setting ? Reply::encode($this->setting) : '',
            'stripe_customer' => (string) ($this->row['stripe_customer'] ?? ''),
            'created_at' => (int) $this->row['regdate'],
            'last_login_at' => (int) $this->row['last_login']
        ];

        return $this->remark === '' ? $out : $out + ['remark' => $this->remark];
    }

    /**
     * Hồ sơ mà giao diện đọc, không bao giờ có mật khẩu
     */
    public function profile(): array
    {
        $none = new \stdClass();

        return [
            'id' => $this->id,
            'username' => $this->username,
            'display_name' => $this->displayName,
            'email' => $this->email,
            'role' => $this->role,
            'status' => $this->status,
            'group' => $this->group,
            'quota' => $this->quota,
            'used_quota' => $this->usedQuota,
            'request_count' => $this->requestCount,
            'aff_code' => $this->affCode,
            'aff_count' => $this->affCount,
            'aff_quota' => $this->affQuota,
            'aff_history_quota' => $this->affHistory,
            'inviter_id' => $this->inviterId,
            'has_password' => $this->row['password'] !== '',
            'setting' => $this->setting ? Reply::encode($this->setting) : '',
            'sidebar_modules' => (string) ($this->setting['sidebar_modules'] ?? ''),
            'github_id' => $this->accountAt('github'),
            'discord_id' => $this->accountAt('discord'),
            'linux_do_id' => $this->accountAt('linuxdo'),
            'oidc_id' => $this->accountAt('oidc'),
            'telegram_id' => $this->accountAt('telegram'),
            'wechat_id' => $this->accountAt('wechat'),
            'stripe_customer' => (string) ($this->row['stripe_customer'] ?? ''),
            'permissions' => $this->isAdmin() ? [
                'admin_permissions' => [
                    'audit' => ['read' => true],
                    'channel' => ['operate' => true, 'read' => true, 'secret_view' => true, 'sensitive_write' => true, 'write' => true],
                    'task_plugin' => ['bind' => true]
                ],
                'sidebar_modules' => $none,
                'sidebar_settings' => false
            ] : ['sidebar_modules' => $none, 'sidebar_settings' => true]
        ] + ($this->isAdmin() ? ['admin_url' => NV_MY_DOMAIN . NV_BASE_ADMINURL] : []); // Tên thư mục quản trị chỉ quản trị viên được biết
    }
}
