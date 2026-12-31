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
 * Nhật ký gọi API và số liệu sức khỏe của model
 */
final class Books
{
    public const TOPUP = 1;
    public const CONSUME = 2;
    public const MANAGE = 3;
    public const SYSTEM = 4;
    public const ERROR = 5;
    public const REFUND = 6;

    public function __construct(private Core $core)
    {
    }

    /**
     * @param array $row Các cột của _usage_logs, thiếu thì để mặc định. other là mảng
     */
    public function write(array $row): int
    {
        $row += ['userid' => 0, 'created_at' => time(), 'type' => self::CONSUME, 'content' => '', 'username' => '', 'token_name' => '', 'model_name' => '', 'ip' => '', 'other' => []];
        // Địa chỉ IP chỉ được ghi khi người dùng đã bật ở trang Security
        if ($row['ip'] !== '' and !($this->core->members->find((int) $row['userid'])?->setting['record_ip_log'] ?? false)) {
            $row['ip'] = '';
        }
        $row['other'] = $row['other'] ? Field::encode($row['other']) : '';
        foreach (['token_name' => 190, 'model_name' => 190, 'username' => 100, 'ip' => 64] as $name => $most) {
            $row[$name] = mb_substr((string) $row[$name], 0, $most);
        }

        return $this->core->sql->insert($this->core->table . '_usage_logs', $row);
    }

    /**
     * Cộng một yêu cầu đã xong vào số liệu của model. Lượt gọi bị từ chối vì nội dung yêu cầu không nói gì về sức khỏe của
     * nhà cung cấp nên không tính
     *
     * @param int $first Mili giây tới chữ đầu tiên, -1 khi không biết
     */
    public function health(string $model, string $group, int $status, int $took, int $first, int $tokens): void
    {
        $o = $this->core->options;
        if (!$o->on('perf_metrics_setting.enabled') or in_array($status, [0, 400, 405, 409, 413, 415, 422], true)) {
            return;
        }
        $width = ['minute' => 60, '5min' => 300][$o->get('perf_metrics_setting.bucket_time')] ?? 3600;
        $now = time();
        $ok = $status === 200;
        $this->core->sql->exec('INSERT INTO ' . $this->core->table . '_perf_metrics (model_name, grp, bucket_ts, request_count, success_count, total_latency_ms, ttft_sum_ms, ttft_count, output_tokens, generation_ms) VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE request_count=request_count+1, success_count=success_count+VALUES(success_count), total_latency_ms=total_latency_ms+VALUES(total_latency_ms), ttft_sum_ms=ttft_sum_ms+VALUES(ttft_sum_ms), ttft_count=ttft_count+VALUES(ttft_count), output_tokens=output_tokens+VALUES(output_tokens), generation_ms=generation_ms+VALUES(generation_ms)', [
                mb_substr($model, 0, 190), $group, $now - $now % $width, $ok, $took, max($first, 0), $first >= 0, $ok ? $tokens : 0, $first >= 0 && $took > $first ? $took - $first : $took
            ]);
        $days = $o->int('perf_metrics_setting.retention_days');
        if ($days > 0 and random_int(1, 50) === 1) {
            $this->core->sql->exec('DELETE FROM ' . $this->core->table . '_perf_metrics WHERE bucket_ts < ?', [$now - $days * 86400]);
        }
    }

    /**
     * Phần nhật ký nói về đầu vào ghi vào cache
     */
    public static function cacheFacts(Usage $u, Price $p, bool $claude): array
    {
        if ($u->written === 0) {
            return [];
        }
        $out = ['cache_creation_ratio' => $p->write, 'cache_creation_tokens' => $u->written, 'cache_write_tokens' => $u->written];
        $long = min($u->writtenLong, $u->written);
        if ($long === 0) {
            return $out;
        }
        if (!$claude) {
            return $out + ['cache_creation_ratio_12h' => $p->write * Price::LONG_WRITE, 'cache_creation_tokens_12h' => $long];
        }

        return $out + ($u->written > $long ? ['cache_creation_ratio_5m' => $p->write, 'cache_creation_tokens_5m' => $u->written - $long] : []) + ['cache_creation_ratio_1h' => $p->write * Price::LONG_WRITE, 'cache_creation_tokens_1h' => $long];
    }
}
