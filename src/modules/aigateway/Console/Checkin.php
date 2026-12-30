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

use NukeViet\Module\aigateway\Relay\Books;

/**
 * Điểm danh mỗi ngày một lần, nhận thưởng ngẫu nhiên. Ngày tính theo múi giờ của site
 */
final class Checkin
{
    private string $table;

    public function __construct(private App $app, private Member $me)
    {
        $this->table = $app->table . '_checkins';
        ($app->options->on('checkin_setting.enabled') && (new Funds($app))->hasWallet()) || Stop::refuse('Check-in feature is not enabled');
    }

    /**
     * GET /api/user/checkin?month=YYYY-MM
     */
    public function status(): Reply
    {
        $today = date('Y-m-d');
        $month = $this->app->req->query('month') ?: substr($today, 0, 7);
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            return Reply::refuse('Invalid parameters');
        }
        $sql = $this->app->sql;
        $rows = $sql->all('SELECT checkin_date, quota_awarded FROM ' . $this->table . ' WHERE userid=? AND checkin_date BETWEEN ? AND ? ORDER BY checkin_date DESC', [$this->me->id, $month . '-01', $month . '-31']);
        $sum = $sql->row('SELECT COUNT(*) AS n, COALESCE(SUM(quota_awarded), 0) AS total, COALESCE(SUM(checkin_date=?), 0) AS today FROM ' . $this->table . ' WHERE userid=?', [$today, $this->me->id]);

        return Reply::data([
            'enabled' => true,
            'min_quota' => $this->app->options->int('checkin_setting.min_quota'),
            'max_quota' => $this->app->options->int('checkin_setting.max_quota'),
            'stats' => [
                'total_quota' => (int) $sum['total'],
                'total_checkins' => (int) $sum['n'],
                'checkin_count' => count($rows),
                'checked_in_today' => $sum['today'] > 0,
                'records' => array_map(fn ($r) => ['checkin_date' => $r['checkin_date'], 'quota_awarded' => (int) $r['quota_awarded']], $rows)
            ]
        ]);
    }

    /**
     * POST /api/user/checkin
     */
    public function go(): Reply
    {
        // Captcha hình của NukeViet không áp cho việc này, chỉ Turnstile
        $this->app->site->turnstileKey() !== '' && Guard::captcha($this->app, 'checkin');
        $least = $this->app->options->int('checkin_setting.min_quota');
        $most = $this->app->options->int('checkin_setting.max_quota');
        $reward = $most > $least ? random_int($least, $most) : $least;
        $today = date('Y-m-d');
        // Bảng chỉ giữ một dòng cho mỗi người mỗi ngày, nên bấm hai lần cùng lúc vẫn nhận một lần
        $fresh = $this->app->sql->atomic(function () use ($reward, $today) {
            if ($this->app->sql->exec('INSERT IGNORE INTO ' . $this->table . ' (userid, checkin_date, quota_awarded, created_at) VALUES (?, ?, ?, ?)', [$this->me->id, $today, $reward, time()]) !== 1) {
                return false;
            }
            if ($reward > 0 and !$this->app->billing->moveQuota($this->me->id, $reward, 'checkin', 'checkin:' . $this->me->id . ':' . $today, 'Điểm danh ngày ' . $today)) {
                throw new \RuntimeException('Can not write to the wallet');
            }

            return true;
        });
        if (!$fresh) {
            return Reply::refuse('Already checked in today');
        }
        (new Orders($this->app))->note($this->me->id, Books::SYSTEM, 'Daily check-in, received ' . $this->app->core->shownQuota($reward));

        return Reply::json(200, ['data' => ['quota_awarded' => $reward, 'checkin_date' => $today], 'message' => 'Check-in successful', 'message_key' => 'Check-in successful', 'success' => true]);
    }
}
