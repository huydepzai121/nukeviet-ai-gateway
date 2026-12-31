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
 * Bộ xử lý, bộ nhớ và ổ đĩa của máy đang bận tới đâu. Hosting chặn /proc bằng open_basedir thì hai số đầu là 0
 */
final class Load
{
    /** Số giây một lần đo được dùng lại */
    private const FRESH = 5;

    private static function proc(string $file): string
    {
        return PHP_OS_FAMILY === 'Linux' ? (string) @file_get_contents('/proc/' . $file) : '';
    }

    public static function percent(float $part, float $whole): float
    {
        return $whole <= 0 ? 0.0 : round(min(max($part, 0) * 100 / $whole, 100), 2);
    }

    /**
     * Thời gian bận và tổng thời gian của mọi bộ xử lý
     *
     * @return int[]
     */
    public static function ticks(): array
    {
        if (!preg_match('/^cpu +([\d ]+)/m', self::proc('stat'), $m)) {
            return [0, 0];
        }
        $n = array_map('intval', array_slice(explode(' ', $m[1]), 0, 8));
        $all = array_sum($n);

        return [$all - ($n[3] ?? 0) - ($n[4] ?? 0), $all];
    }

    public static function memory(): float
    {
        preg_match_all('/^(MemTotal|MemAvailable): +(\d+)/m', self::proc('meminfo'), $m);
        $n = array_combine($m[1], array_map('intval', $m[2]));

        return isset($n['MemTotal'], $n['MemAvailable']) ? self::percent($n['MemTotal'] - $n['MemAvailable'], $n['MemTotal']) : 0.0;
    }

    public static function disk(): float
    {
        $total = (float) @disk_total_space(NV_ROOTDIR);

        return self::percent($total - (float) @disk_free_space(NV_ROOTDIR), $total);
    }

    /**
     * Mức bận của bộ xử lý từ lần đo trước, mốc nằm ở tệp tạm của máy
     */
    private static function processor(): float
    {
        $file = sys_get_temp_dir() . '/aigw_cpu_' . md5(NV_ROOTDIR);
        $last = @is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        $now = microtime(true);
        if (is_array($last) and $now - (float) ($last['at'] ?? 0) < self::FRESH) {
            return (float) ($last['cpu'] ?? 0);
        }
        [$busy, $all] = self::ticks();
        // Số đo quá cũ không nói gì về lúc này, lần gọi sau mới có số để so
        $known = isset($last['busy'], $last['all']) && $all > $last['all'] && $now - $last['at'] < 60;
        $cpu = $known ? self::percent($busy - $last['busy'], $all - $last['all']) : 0.0;
        @file_put_contents($file, json_encode(['at' => $now, 'busy' => $busy, 'all' => $all, 'cpu' => $cpu]), LOCK_EX);

        return $cpu;
    }

    /**
     * Máy vượt ngưỡng ở trang Performance thì không nhận thêm yêu cầu gọi model
     *
     * @throws Refused
     */
    public static function check(Core $core): void
    {
        $o = $core->options;
        if (!$o->on('performance_setting.monitor_enabled')) {
            return;
        }
        foreach (['cpu' => self::processor(...), 'memory' => self::memory(...), 'disk' => self::disk(...)] as $part => $read) {
            $most = $o->int('performance_setting.monitor_' . $part . '_threshold');
            if ($most > 0 and (int) $read() > $most) {
                throw new Refused(503, 'system_' . $part . '_overloaded', 'system ' . $part . ' overloaded');
            }
        }
    }
}
