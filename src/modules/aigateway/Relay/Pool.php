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
 * Chạy nhiều việc cùng lúc trong một tiến trình: việc nào đang chờ nhà cung cấp trả lời thì nhường cho việc khác
 */
final class Pool
{
    private static ?\CurlMultiHandle $group = null;

    /**
     * Như curl_exec, nhưng trong một việc của run() thì nhường lượt trong lúc chờ
     *
     * @return int Mã lỗi của curl
     */
    public static function exec(\CurlHandle $ch): int
    {
        if (self::$group === null or \Fiber::getCurrent() === null) {
            return curl_exec($ch) === false ? curl_errno($ch) : 0;
        }
        curl_multi_add_handle(self::$group, $ch);

        return \Fiber::suspend($ch);
    }

    /**
     * @param callable[] $jobs
     * @param int        $most Số việc chạy cùng lúc
     */
    public static function run(array $jobs, int $most): void
    {
        $group = self::$group = curl_multi_init();
        $waiting = [];
        // Việc chạy tới chỗ chờ thì đứng lại đó, chạy hết thì thôi
        $hold = function (\Fiber $job, mixed $ch) use (&$waiting) {
            $job->isTerminated() || $waiting[spl_object_id($ch)] = $job;
        };
        try {
            while ($jobs or $waiting) {
                while ($jobs and count($waiting) < max($most, 1)) {
                    $job = new \Fiber(array_shift($jobs));
                    $hold($job, $job->start());
                }
                curl_multi_exec($group, $running);
                while ($told = curl_multi_info_read($group)) {
                    $ch = $told['handle'];
                    $job = $waiting[spl_object_id($ch)];
                    unset($waiting[spl_object_id($ch)]);
                    curl_multi_remove_handle($group, $ch);
                    $hold($job, $job->resume($told['result']));
                }
                $waiting && curl_multi_select($group, 0.2);
            }
        } finally {
            self::$group = null;
            curl_multi_close($group);
        }
    }
}
