<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Thử lại cùng một upstream khi nhà cung cấp lỗi tạm thời.
 * Chuyển từ 9Router v0.6.5 (open-sse/config/runtimeConfig.js, open-sse/executors/base.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class RetryRules
{
    /** Mã HTTP => [số lần thử lại, thời gian chờ mỗi lần (ms)] */
    private const DEFAULTS = [502 => [3, 3000], 503 => [3, 2000], 504 => [2, 3000]];

    /** Quy định riêng theo mã nhà cung cấp trong danh mục */
    private const CATALOG = [
        'vercel-ai-gateway' => [429 => [2, 2000]],
        'tokenharbor' => [429 => [2, 2000]],
        'opendesign-go' => [502 => [1, 2000]]
    ];

    /**
     * Thời gian chờ trước lần thử lại, null là không thử nữa
     *
     * @param array $result outcome lỗi, có http khi lỗi đến từ mã HTTP hoặc kết nối
     * @param int $tries Số lần đã thử lại
     */
    public static function wait(array $result, string $catalog, int $tries): ?int
    {
        // Hết thời gian chờ thì gọi lại chỉ làm khách đợi thêm một lượt dài như vậy
        if (empty($result['http']) or $result['errno'] === CURLE_OPERATION_TIMEDOUT) {
            return null;
        }
        // Mất kết nối theo quy định của 502
        $status = $result['errno'] !== 0 ? 502 : (int) $result['status'];
        [$max, $ms] = self::CATALOG[$catalog][$status] ?? (self::DEFAULTS[$status] ?? [0, 0]);

        return $tries < $max ? $ms : null;
    }
}
