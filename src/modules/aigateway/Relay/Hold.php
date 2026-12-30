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
 * Phần được giữ trước cho một yêu cầu
 */
final class Hold
{
    /** Quota đã giữ */
    public int $taken = 0;
    /** Gói đăng ký trả tiền, 0 là ví */
    public int $subId = 0;
    /** Quota của gói, 0 là không giới hạn, và mức đã dùng sau khi giữ */
    public int $total = 0;
    public int $used = 0;
    public int $planId = 0;
    public string $planTitle = '';
    /** Nguồn tiền mà người dùng chọn, rỗng khi chưa chọn */
    public string $choice = '';

    /**
     * Phần nhật ký nói ai trả tiền
     *
     * @param int $moved Mức đã dùng của gói thay đổi bao nhiêu khi có giá thật
     */
    public function about(int $moved = 0): array
    {
        $told = $this->choice === '' ? [] : ['billing_preference' => $this->choice];
        if ($this->subId === 0) {
            return ['billing_source' => 'wallet'] + $told;
        }
        $used = max($this->used + $moved, 0);

        return ['billing_source' => 'subscription'] + $told + ['subscription_id' => $this->subId, 'subscription_pre_consumed' => $this->taken]
            + ($moved === 0 ? [] : ['subscription_post_delta' => $moved])
            + ['subscription_plan_id' => $this->planId, 'subscription_plan_title' => $this->planTitle]
            + ($this->total > 0 ? ['subscription_total' => $this->total, 'subscription_used' => $used, 'subscription_remain' => max($this->total - $used, 0)] : [])
            + ($this->taken + $moved > 0 ? ['subscription_consumed' => $this->taken + $moved] : [])
            + ['wallet_quota_deducted' => 0];
    }
}
