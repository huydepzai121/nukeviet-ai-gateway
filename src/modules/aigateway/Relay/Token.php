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


/**
 * Một khóa API
 */
final class Token
{
    public const ENABLED = 1;
    public const DISABLED = 2;
    public const EXPIRED = 3;
    public const EXHAUSTED = 4;

    public int $id = 0;
    public int $userid = 0;
    public int $status = self::ENABLED;
    public string $name = '';
    public string $hint = '';
    public string $sealed = '';
    public int $createdTime = 0;
    public int $accessedTime = 0;
    public int $expiredTime = -1;
    public int $remain = 0;
    public bool $unlimited = false;
    public bool $limitsModels = false;
    public string $models = '';
    public string $allowIps = '';
    public int $used = 0;
    public string $group = '';
    private string $autoGroups = '';
    public bool $crossGroup = false;
    public int $rpm = 0;
    public int $concurrency = 0;
    public int $dayLimit = 0;
    public int $monthLimit = 0;
    private array $row = [];

    public static function fromRow(array $r): self
    {
        $t = new self();
        $t->row = $r;
        foreach (['id' => 'id', 'userid' => 'userid', 'status' => 'status', 'createdTime' => 'created_time', 'accessedTime' => 'accessed_time', 'expiredTime' => 'expired_time', 'remain' => 'remain_quota', 'used' => 'used_quota', 'rpm' => 'rpm_limit', 'concurrency' => 'concurrency_limit', 'dayLimit' => 'day_limit', 'monthLimit' => 'month_limit'] as $to => $from) {
            $t->$to = (int) $r[$from];
        }
        foreach (['name' => 'name', 'hint' => 'key_hint', 'sealed' => 'key_enc', 'models' => 'model_limits', 'allowIps' => 'allow_ips', 'group' => 'grp', 'autoGroups' => 'auto_groups'] as $to => $from) {
            $t->$to = (string) $r[$from];
        }
        foreach (['unlimited' => 'unlimited_quota', 'limitsModels' => 'model_limits_enabled', 'crossGroup' => 'cross_group_retry'] as $to => $from) {
            $t->$to = (bool) $r[$from];
        }

        return $t;
    }

    /**
     * Thế chỗ khóa cho một cuộc gọi của người đang đăng nhập, từ sân chơi
     */
    public static function playground(int $userid, string $group): self
    {
        $t = new self();
        [$t->userid, $t->name, $t->unlimited, $t->group] = [$userid, 'playground-' . $group, true, $group];

        return $t;
    }

    /**
     * Đủ để nhận ra khóa, không đủ để dùng nó
     */
    public static function mask(string $key): string
    {
        $n = strlen($key);
        if ($n <= 4) {
            return str_repeat('*', $n);
        }

        return $n <= 8 ? substr($key, 0, 2) . '****' . substr($key, -2) : substr($key, 0, 4) . '**********' . substr($key, -4);
    }

    /**
     * Các nhóm mà chính khóa này liệt kê cho auto
     *
     * @return string[]
     */
    public function ownGroups(): array
    {
        return $this->group === 'auto' ? Channel::csv($this->autoGroups) : [];
    }

    public function allows(string $model, Names $names): bool
    {
        if (!$this->limitsModels) {
            return true;
        }

        return Channel::matches($this->models, $model) || Channel::matches($this->models, $names->base($model));
    }

    /**
     * Quota đã dùng hôm nay và trong tháng này
     *
     * @return int[]
     */
    public function recent(): array
    {
        return [
            (int) ($this->row['day_key'] ?? 0) === (int) date('Ymd') ? (int) $this->row['day_quota'] : 0,
            (int) ($this->row['month_key'] ?? 0) === (int) date('Ym') ? (int) $this->row['month_quota'] : 0
        ];
    }

    public function json(): array
    {
        return [
            'id' => $this->id, 'user_id' => $this->userid, 'key' => $this->hint, 'status' => $this->status, 'name' => $this->name,
            'created_time' => $this->createdTime, 'accessed_time' => $this->accessedTime, 'expired_time' => $this->expiredTime,
            'remain_quota' => $this->remain, 'unlimited_quota' => $this->unlimited, 'model_limits_enabled' => $this->limitsModels,
            'model_limits' => $this->models, 'allow_ips' => $this->allowIps, 'used_quota' => $this->used, 'group' => $this->group,
            'cross_group_retry' => $this->crossGroup, 'DeletedAt' => null, 'allow_user_quota_query' => true, 'auto_groups' => $this->ownGroups() ?: null
        ];
    }
}
