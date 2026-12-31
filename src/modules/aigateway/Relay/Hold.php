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
    /** Nguồn tiền mà người dùng chọn, rỗng khi chưa chọn */
    public string $choice = '';

    /**
     * Phần nhật ký nói ai trả tiền
     */
    public function about(): array
    {
        return ['billing_source' => 'wallet'] + ($this->choice === '' ? [] : ['billing_preference' => $this->choice]);
    }
}
