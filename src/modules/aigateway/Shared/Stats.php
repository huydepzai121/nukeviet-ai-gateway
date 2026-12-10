<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Số liệu thống kê cho dashboard
 */
class Stats
{
    /**
     * Tổng hợp trong khoảng thời gian
     *
     * @param int $userid 0 là toàn site
     */
    public static function summary($db, string $table, int $from, int $to, int $userid = 0, int $keyId = 0): array
    {
        $where = 'add_time>=' . $from . ' AND add_time<' . $to;
        $userid > 0 && $where .= ' AND userid=' . $userid;
        $keyId > 0 && $where .= ' AND key_id=' . $keyId;
        $row = $db->query('SELECT COUNT(*) AS requests, SUM(status_code>=400) AS errors, SUM(input_tokens) AS input_tokens, SUM(output_tokens) AS output_tokens,
            SUM(cache_read_tokens) AS cache_read_tokens, SUM(cache_write_tokens) AS cache_write_tokens, SUM(cost_usd) AS cost_usd, SUM(charged) AS charged,
            AVG(CASE WHEN status_code<400 THEN duration_ms END) AS avg_ms FROM ' . $table . '_logs WHERE ' . $where)->fetch();

        return [
            'requests' => (int) $row['requests'],
            'errors' => (int) $row['errors'],
            'input_tokens' => (int) $row['input_tokens'],
            'output_tokens' => (int) $row['output_tokens'],
            'cache_read_tokens' => (int) $row['cache_read_tokens'],
            'cache_write_tokens' => (int) $row['cache_write_tokens'],
            'tokens' => (int) $row['input_tokens'] + (int) $row['output_tokens'] + (int) $row['cache_read_tokens'] + (int) $row['cache_write_tokens'],
            'cost_usd' => (float) $row['cost_usd'],
            'charged' => (float) $row['charged'],
            'avg_ms' => (int) $row['avg_ms']
        ];
    }

    /**
     * Chuỗi theo ngày cho biểu đồ
     */
    public static function daily($db, string $table, int $days, int $userid = 0): array
    {
        $start = mktime(0, 0, 0, (int) date('n'), (int) date('j') - $days + 1, (int) date('Y'));
        $where = 'add_time>=' . $start;
        $userid > 0 && $where .= ' AND userid=' . $userid;
        $data = [];
        for ($i = 0; $i < $days; $i++) {
            $d = date('Y-m-d', $start + $i * 86400 + 3600);
            $data[$d] = ['date' => $d, 'label' => date('d/m', $start + $i * 86400 + 3600), 'requests' => 0, 'tokens' => 0, 'charged' => 0.0, 'errors' => 0];
        }
        $result = $db->query('SELECT FROM_UNIXTIME(add_time, \'%Y-%m-%d\') AS d, COUNT(*) AS requests, SUM(input_tokens+output_tokens+cache_read_tokens+cache_write_tokens) AS tokens,
            SUM(charged) AS charged, SUM(status_code>=400) AS errors FROM ' . $table . '_logs WHERE ' . $where . ' GROUP BY d');
        while ($row = $result->fetch()) {
            if (isset($data[$row['d']])) {
                $data[$row['d']]['requests'] = (int) $row['requests'];
                $data[$row['d']]['tokens'] = (int) $row['tokens'];
                $data[$row['d']]['charged'] = round((float) $row['charged'], 2);
                $data[$row['d']]['errors'] = (int) $row['errors'];
            }
        }

        return array_values($data);
    }

    /**
     * Top model theo chi phí
     */
    public static function topModels($db, string $table, int $from, int $userid = 0, int $limit = 8): array
    {
        $where = 'add_time>=' . $from;
        $userid > 0 && $where .= ' AND userid=' . $userid;
        $rows = [];
        $result = $db->query('SELECT model, COUNT(*) AS requests, SUM(input_tokens+output_tokens+cache_read_tokens+cache_write_tokens) AS tokens, SUM(charged) AS charged
            FROM ' . $table . '_logs WHERE ' . $where . ' GROUP BY model ORDER BY charged DESC, requests DESC LIMIT ' . $limit);
        while ($row = $result->fetch()) {
            $rows[] = $row;
        }

        return $rows;
    }
}
