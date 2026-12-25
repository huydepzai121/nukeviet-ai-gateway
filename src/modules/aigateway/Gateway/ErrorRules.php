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
 * Phân loại lỗi của upstream: lỗi do khóa/nhà cung cấp hay do chính request, và cần nghỉ bao lâu.
 * Quy tắc chuyển từ 9Router v0.6.5 (open-sse/config/errorConfig.js, services/accountFallback.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class ErrorRules
{
    private const BACKOFF_BASE_MS = 2000;
    private const BACKOFF_MAX_MS = 300000;
    private const BACKOFF_MAX_LEVEL = 15;
    private const LONG_MS = 120000;
    private const SHORT_MS = 5000;
    private const TRANSIENT_MS = 30000;

    /**
     * Xét từ trên xuống, chuỗi con trong thông báo lỗi. null là nghỉ tăng dần
     */
    private const TEXT = [
        'no credentials' => self::LONG_MS,
        'request not allowed' => self::SHORT_MS,
        'improperly formed request' => self::LONG_MS,
        'rate limit' => null,
        'too many requests' => null,
        'rate_limit_exceeded' => null,
        'tokens per minute' => null,
        'requests per minute' => null,
        'exceeded your current quota' => null,
        'quota exceeded' => null,
        'insufficient credit' => null,
        'credit balance is too low' => null,
        'capacity' => null,
        'overloaded' => null
    ];

    private const STATUS = [
        401 => self::LONG_MS,
        402 => self::LONG_MS,
        403 => self::LONG_MS,
        404 => self::LONG_MS,
        429 => null
    ];

    /**
     * Thời gian nghỉ (ms) theo số lần bị giới hạn liên tiếp: 2s, 4s, 8s... tối đa 5 phút
     */
    public static function backoffMs(int $level): int
    {
        return (int) min(self::BACKOFF_BASE_MS * (2 ** max(0, $level - 1)), self::BACKOFF_MAX_MS);
    }

    /**
     * @return array cooldown_ms, backoff (nghỉ tăng dần), level (mức mới), request_scoped (request bị từ chối, khóa vẫn tốt)
     */
    public static function check(int $status, string $message, int $level = 0): array
    {
        $message = strtolower($message);
        foreach (self::TEXT as $text => $ms) {
            if (str_contains($message, $text)) {
                return self::result($ms, $level);
            }
        }
        if (array_key_exists($status, self::STATUS)) {
            return self::result(self::STATUS[$status], $level);
        }
        if ($status >= 400 and $status < 500) {
            return ['cooldown_ms' => 0, 'backoff' => false, 'level' => $level, 'request_scoped' => true];
        }

        return self::result(self::TRANSIENT_MS, $level);
    }

    private static function result(?int $ms, int $level): array
    {
        if ($ms === null) {
            $level = min($level + 1, self::BACKOFF_MAX_LEVEL);

            return ['cooldown_ms' => self::backoffMs($level), 'backoff' => true, 'level' => $level, 'request_scoped' => false];
        }

        return ['cooldown_ms' => $ms, 'backoff' => false, 'level' => $level, 'request_scoped' => false];
    }
}
