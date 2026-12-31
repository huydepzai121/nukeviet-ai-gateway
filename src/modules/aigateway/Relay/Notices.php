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

use NukeViet\Module\aigateway\Console\Mail;
use NukeViet\Module\aigateway\Console\Member;
use NukeViet\Module\aigateway\Tasks\Files;

/**
 * Báo cho người dùng về số dư, cho quản trị về kênh, bằng email, webhook, Bark hoặc Gotify.
 * Tin được để lại trong bảng _notices rồi gửi khi bên gọi đã nhận câu trả lời, nên không ai phải chờ
 */
final class Notices
{
    /** Cùng một việc chỉ báo cho một người từng này lần trong mười phút */
    private const LIMIT = 2;
    private const SPAN = 600;
    private const HOPS = 6;

    /** Lượt chạy này có tin cần gửi */
    public bool $waiting = false;
    /** @var array<int, array{0: string, 1: string, 2: string}> Địa chỉ, tiêu đề, nội dung HTML */
    private array $mails = [];

    public function __construct(private Core $core)
    {
    }

    /**
     * @param string[] $words Tiếng Anh, Việt, Trung giản thể, Trung phồn thể
     */
    private static function in(Member $m, array $words): string
    {
        return $words[array_search((string) ($m->setting['language'] ?? ''), ['en', 'vi', 'zh', 'zh-TW'], true) ?: 0];
    }

    // Ghi tin

    private function may(int $userid, string $kind): bool
    {
        $sql = $this->core->sql;
        $table = $this->core->table . '_notice_counts';
        $now = time();
        $sql->exec('DELETE FROM ' . $table . ' WHERE since<=?', [$now - self::SPAN]);
        $sql->exec('INSERT INTO ' . $table . ' (userid, kind, since, n) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE n=n+1', [$userid, $kind, $now]);

        return (int) $sql->val('SELECT n FROM ' . $table . ' WHERE userid=? AND kind=?', [$userid, $kind]) <= self::LIMIT;
    }

    private static function bark(string $url, string $title, string $text): string
    {
        return strtr($url, ['{{title}}' => rawurlencode($title), '{{content}}' => rawurlencode($text)]);
    }

    /**
     * @param string $kind   Việc gì, ví dụ quota_exceed. Webhook nhận nó, và số lần báo tính theo nó
     * @param string $html   Nội dung cho email
     * @param array  $values Các phần thay đổi, cho webhook
     * @param bool   $again  Gửi hỏng thì lần sau nhắc lại
     */
    private function send(Member $to, string $kind, string $title, string $text, string $html, array $values = [], bool $again = false): void
    {
        if (!$this->may($to->id, $kind)) {
            return;
        }
        $w = fn (string $name) => is_string($to->setting[$name] ?? null) ? $to->setting[$name] : '';
        [$url, $body, $secret] = ['', '', ''];
        switch ($w('notify_type')) {
            case 'webhook':
                [$url, $secret] = [$w('webhook_url'), $w('webhook_secret')];
                $body = Field::encode(['type' => $kind, 'title' => $title, 'content' => $text] + ($values ? ['values' => $values] : []) + ['timestamp' => time()]);
                break;
            case 'bark':
                $url = self::bark($w('bark_url'), $title, $text);
                break;
            case 'gotify':
                if ($w('gotify_token') === '') {
                    return;
                }
                $url = preg_replace('#/$#', '', $w('gotify_url')) . '/message?token=' . rawurlencode($w('gotify_token'));
                $body = Field::encode(['title' => $title, 'message' => $text, 'priority' => (int) ($to->setting['gotify_priority'] ?? 0)]);
                break;
            default:
                $mail = $w('notification_email') ?: $to->email;
                if ($mail !== '') {
                    $this->mails[] = [$mail, $title, $html];
                    $this->waiting = true;
                }

                return;
        }
        if ($url === '') {
            return;
        }
        $this->core->sql->insert($this->core->table . '_notices', ['userid' => $to->id, 'url' => $url, 'body' => $body, 'secret' => $secret === '' ? '' : $this->core->crypt->encrypt($secret), 'again' => $again ? 1 : 0]);
        $this->waiting = true;
    }

    // Số dư

    /**
     * Nhắc người vừa trả tiền cho một yêu cầu khi nó đưa số dư, hoặc phần còn lại của gói, xuống dưới mức họ đặt
     *
     * @param int $moved Kết quả của Funds::settle
     * @param int $price Giá của yêu cầu
     */
    public function low(int $userid, Hold $hold, int $moved, int $price): void
    {
        $o = $this->core->options;
        if ($price <= 0 or !$o->on('QuotaRemindEnabled')) {
            return;
        }
        $m = $this->core->members->find($userid);
        if ($m === null or !($m->setting['quota_warning_enabled'] ?? true)) {
            return;
        }
        $line = (float) ($m->setting['quota_warning_threshold'] ?? 0) ?: (float) $o->int('QuotaRemindThreshold');
        if ($hold->subId > 0) {
            [$before, $after] = [$hold->total - ($hold->used - $hold->taken), $hold->total - ($hold->used + $moved)];
            if ($hold->total > 0 and $before >= $line and $after < $line) {
                $this->sendLow($m, ['Your subscription quota is running low', 'Quota gói đăng ký của bạn sắp hết', '您的订阅额度即将用尽', '您的訂閱額度即將用盡'], $after, false);
            }

            return;
        }
        if ($this->core->billing->mode() !== 'wallet') {
            return;
        }
        // Phần đang giữ cho các yêu cầu còn chạy thì chưa tiêu
        $left = $m->quota + (int) $this->core->sql->val('SELECT COALESCE(SUM(amount), 0) FROM ' . $this->core->table . '_holds WHERE userid=? AND sub_id=0', [$userid]);
        if ($left >= $line) {
            return;
        }
        // Mỗi lần số dư tụt qua mức chỉ nhắc một lần. Yêu cầu này vừa làm nó tụt qua thì lần nhắc trước không còn tính
        $crossed = $left + $price >= $line;
        $first = $this->core->sql->exec('UPDATE ' . $this->core->table . '_members SET reminded=1 WHERE userid=? AND reminded=0', [$userid]) > 0;
        if ($crossed or $first) {
            $this->sendLow($m, ['Your quota is running low', 'Số dư của bạn sắp hết', '您的额度即将用尽', '您的額度即將用盡'], $left, true);
        }
    }

    private function sendLow(Member $m, array $titles, int $left, bool $again): void
    {
        $title = self::in($m, $titles);
        $sum = $this->core->shownQuota(max($left, 0));
        $link = rtrim(trim($this->core->options->get('ServerAddress')), '/') . '/console/wallet';
        $to = htmlspecialchars($link, ENT_QUOTES);
        $html = self::in($m, [
            "$title. Your remaining quota is $sum. Top up soon to keep using the service.<br/>Top-up link: <a href='$to'>$to</a>",
            "$title. Bạn còn $sum. Hãy nạp thêm sớm để dùng tiếp không bị gián đoạn.<br/>Nạp tiền tại: <a href='$to'>$to</a>",
            "{$title}，当前剩余额度为 {$sum}，为了不影响您的使用，请及时充值。<br/>充值链接：<a href='$to'>$to</a>",
            "{$title}，目前剩餘額度為 {$sum}，為了不影響您的使用，請及時儲值。<br/>儲值連結：<a href='$to'>$to</a>"
        ]);
        $text = match ($m->setting['notify_type'] ?? '') {
            'webhook' => $html,
            'bark' => self::in($m, ["$title, remaining quota: $sum. Please top up soon", "$title, còn lại: $sum. Hãy nạp thêm sớm", "{$title}，剩余额度：{$sum}，请及时充值", "{$title}，剩餘額度：{$sum}，請及時儲值"]),
            default => self::in($m, ["$title. Your remaining quota is $sum. Please top up soon.", "$title. Bạn còn $sum. Hãy nạp thêm sớm.", "{$title}，当前剩余额度为 {$sum}，请及时充值。", "{$title}，目前剩餘額度為 {$sum}，請及時儲值。"])
        };
        $this->send($m, 'quota_exceed', $title, $text, $html, [$title, $sum, $link, $link], $again);
    }

    // Kênh

    /**
     * @return Member[]
     */
    private function admins(): array
    {
        return $this->core->members->many(' WHERE u.active=1 AND ' . $this->core->members->roleSql() . '>=? ORDER BY u.userid', [Member::ROLE_ADMIN]);
    }

    /**
     * Báo cho quản trị muốn biết. Người chưa chọn thì chỉ quản trị tối cao được báo
     *
     * @param string $what  channel_off, channel_on hoặc channels_tested
     * @param array  $about id của kênh và why là lý do
     */
    public function channels(string $what, array $about): void
    {
        $id = (int) ($about['id'] ?? 0);
        $name = (string) $this->core->channels->find($id)?->name;
        foreach ($this->admins() as $m) {
            if (!($m->setting['channel_notify_enabled'] ?? $m->isRoot())) {
                continue;
            }
            if ($what === 'channels_tested') {
                $kind = 'channel_test';
                $title = self::in($m, ['Channel test completed', 'Đã thử xong các kênh', '通道测试完成', '管道測試完成']);
                $text = self::in($m, ['All channel tests have completed', 'Mọi kênh đã được thử xong', '所有通道测试已完成', '所有管道測試已完成']);
            } else {
                $off = $what === 'channel_off';
                $kind = 'channel_update_' . $id . '_' . ($off ? Channel::AUTO_OFF : Channel::ENABLED);
                $title = $text = $off
                    ? self::in($m, ["Channel \"$name\" (#$id) has been disabled", "Kênh \"$name\" (#$id) đã bị tắt", "通道「{$name}」（#{$id}）已被禁用", "管道「{$name}」（#{$id}）已被停用"])
                    : self::in($m, ["Channel \"$name\" (#$id) has been enabled", "Kênh \"$name\" (#$id) đã được bật", "通道「{$name}」（#{$id}）已被启用", "管道「{$name}」（#{$id}）已被啟用"]);
                $why = (string) ($about['why'] ?? '');
                $off && $text .= self::in($m, ['. Reason: ', '. Lý do: ', '，原因：', '，原因：']) . $why;
            }
            $this->send($m, $kind, $title, $text, nv_htmlspecialchars($text));
        }
    }

    /**
     * Báo cho quản trị muốn biết model của nhà cung cấp thay đổi
     *
     * @param array $s Kết quả lượt kiểm tra, kèm lines, new, old, lost là các tên cần kể
     */
    public function models(array $s): void
    {
        foreach ($this->admins() as $m) {
            if (empty($m->setting['upstream_model_update_notify_enabled'])) {
                continue;
            }
            $text = $this->survey($m, $s);
            $this->send($m, 'channel_update', self::in($m, ['Upstream model check notice', 'Kết quả kiểm tra model của nhà cung cấp', '上游模型巡检通知', '上游模型巡檢通知']), $text, nl2br(nv_htmlspecialchars($text)));
        }
    }

    private function survey(Member $m, array $s): string
    {
        [$all, $changed, $add, $gone, $auto, $failed] = [$s['checked_channels'], $s['changed_channels'], $s['detected_add_models'], $s['detected_remove_models'], $s['auto_added_models'], $s['failed_channels']];
        $out = self::in($m, [
            "Upstream model check summary: $all channels checked, $changed changed, $add models added, $gone models removed, $auto added automatically, $failed failed.",
            "Đã kiểm tra $all kênh: $changed kênh thay đổi, thêm $add model, mất $gone model, tự thêm $auto model, $failed kênh lỗi.",
            "上游模型巡检摘要：检测渠道 $all 个，发现变更 $changed 个，新增 $add 个，删除 $gone 个，自动同步新增 $auto 个，失败 $failed 个。",
            "上游模型巡檢摘要：檢測管道 $all 個，發現變更 $changed 個，新增 $add 個，刪除 $gone 個，自動同步新增 $auto 個，失敗 $failed 個。"
        ]);
        $lines = $s['lines'];
        if ($lines) {
            $all = count($lines);
            $n = min($all, 8);
            $left = $all - $n;
            $out .= "\n\n" . self::in($m, ["Changed channels (showing $n/$all):", "Các kênh thay đổi ($n/$all):", "变更渠道明细（展示 $n/$all）：", "變更管道明細（顯示 $n/$all）："]);
            $out .= "\n" . implode("\n", array_slice($lines, 0, $n));
            $left > 0 && $out .= "\n- " . self::in($m, ["$left more channels omitted", "còn $left kênh nữa", "其余 $left 个渠道已省略", "其餘 $left 個管道已省略"]);
        }

        return $out
            . self::some($m, $s['new'], 12, ['Added model examples', 'Model mới', '新增模型示例', '新增模型範例'])
            . self::some($m, $s['old'], 12, ['Removed model examples', 'Model không còn', '删除模型示例', '刪除模型範例'])
            . self::some($m, $s['lost'], 10, ['Failed channel IDs', 'Mã kênh lỗi', '失败渠道 ID', '失敗管道 ID']);
    }

    private static function some(Member $m, array $list, int $most, array $titles): string
    {
        if (!$list) {
            return '';
        }
        $all = count($list);
        $n = min($all, $most);
        $left = $all - $n;
        $some = implode(', ', array_slice($list, 0, $n));
        [$en, $vi, $zh, $tw] = $titles;

        return "\n\n" . self::in($m, ["$en (showing $n/$all): $some", "$vi ($n/$all): $some", "{$zh}（展示 $n/$all）：$some", "{$tw}（顯示 $n/$all）：$some"])
            . ($left > 0 ? self::in($m, [" ($left more omitted)", " (còn $left nữa)", "（其余 $left 个已省略）", "（其餘 $left 個已省略）"]) : '');
    }

    // Gửi

    /**
     * Gửi các tin đang chờ, gọi khi bên gọi đã nhận xong câu trả lời
     */
    public function deliver(): void
    {
        $this->waiting = false;
        [$mails, $this->mails] = [$this->mails, []];
        foreach ($mails as [$to, $title, $html]) {
            Mail::send($to, $title, [$html]);
        }
        $sql = $this->core->sql;
        foreach ($sql->all('SELECT * FROM ' . $this->core->table . '_notices ORDER BY id LIMIT 50') as $r) {
            // Ai xóa được dòng thì người đó gửi, nên không tin nào đi hai lần
            if (!$sql->exec('DELETE FROM ' . $this->core->table . '_notices WHERE id=?', [$r['id']])) {
                continue;
            }
            $why = $this->post($r['url'], $r['body'], $r['secret'] === '' ? '' : (string) $this->core->crypt->decrypt($r['secret']));
            if ($why !== '') {
                // Địa chỉ có thể chứa khóa nên không ghi ra
                trigger_error('AI Gateway: a notice for user ' . $r['userid'] . ' was not delivered: ' . $why, E_USER_NOTICE);
                $r['again'] && $sql->exec('UPDATE ' . $this->core->table . '_members SET reminded=0 WHERE userid=?', [$r['userid']]);
            }
        }
    }

    /**
     * @return string Vì sao không gửi được, rỗng là đã gửi
     */
    private function post(string $url, string $body, string $secret): string
    {
        if (trim($this->core->options->get('WorkerUrl')) !== '') {
            return $this->byWorker($url, $body, $secret);
        }
        for ($hop = 0; $hop < self::HOPS; ++$hop) {
            $call = Files::outside($this->core, $url);
            if ($call === null) {
                return 'the address is not allowed';
            }
            if ($body === '') {
                $call->with('User-Agent', 'OneAPI-Bark-Notify/1.0');
            } else {
                [$call->method, $call->body] = ['POST', $body];
                $call->with('Content-Type', 'application/json');
                $secret === '' || $call->with('X-Webhook-Signature', hash_hmac('sha256', $body, $secret));
            }
            [$status] = $call->send(15, 65536);
            $to = $call->heard['location'] ?? '';
            if (!in_array($status, [301, 302, 303, 307, 308], true) or $to === '') {
                return $status >= 200 && $status < 300 ? '' : ($status === 0 ? 'the connection failed' : 'the answer had status ' . $status);
            }
            // 307 và 308 giữ nguyên cách gửi, các mã khác chuyển sang GET
            $status < 307 && $body = '';
            $url = self::onward($url, $to);
        }

        return 'too many redirects';
    }

    /**
     * Nhờ worker của trang Worker Proxy gửi hộ, khi máy chủ không tự gọi ra ngoài được
     */
    private function byWorker(string $url, string $body, string $secret): string
    {
        $o = $this->core->options;
        if (!$o->on('WorkerAllowHttpImageRequestEnabled') and stripos($url, 'https://') !== 0) {
            return 'the worker only takes https addresses';
        }
        if (Files::outside($this->core, $url) === null) {
            return 'the address is not allowed';
        }
        $headers = $body === '' ? ['User-Agent' => 'OneAPI-Bark-Notify/1.0'] : ['Content-Type' => 'application/json'];
        $secret === '' || $headers['X-Webhook-Signature'] = hash_hmac('sha256', $body, $secret);
        $ask = ['url' => $url, 'key' => $o->get('WorkerValidKey'), 'method' => $body === '' ? 'GET' : 'POST', 'headers' => $headers];
        $body === '' || $ask['body'] = json_decode($body);
        [$status] = (new Call(rtrim(trim($o->get('WorkerUrl')), '/'), Field::encode($ask)))->send(30, 65536);

        return $status >= 200 && $status < 300 ? '' : ($status === 0 ? 'the worker could not be reached' : 'the worker answered with status ' . $status);
    }

    private static function onward(string $from, string $to): string
    {
        if (preg_match('#^https?://#i', $to)) {
            return $to;
        }
        $at = parse_url($from);
        if (str_starts_with($to, '//')) {
            return $at['scheme'] . ':' . $to;
        }
        $home = $at['scheme'] . '://' . $at['host'] . (isset($at['port']) ? ':' . $at['port'] : '');

        return $home . ($to[0] === '/' ? $to : preg_replace('#[^/]*$#', '', $at['path'] ?? '/') . $to);
    }
}
