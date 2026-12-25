<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Shared\Combos;
use NukeViet\Module\aigateway\Shared\ModelCaps;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Chạy combo model: dự phòng, xoay vòng, hợp nhất (fusion), combo lồng nhau.
 * Cách xử lý chuyển từ 9Router v0.6.5 (open-sse/services/combo.js, capacityAdapter.js, src/sse/handlers/chat.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 *
 * Kết quả của một lượt gọi (outcome) là mảng:
 *  ok, status, message, type, retry_at; khi ok có thêm model, spent (token đã dùng theo từng model),
 *  body (không stream), empty (stream không có nội dung), zero (JSON không có nội dung), finish
 */
class ComboRunner
{
    // Fusion: số câu trả lời tối thiểu, thời gian chờ thêm model chậm, thời gian chờ tối đa
    public const MIN_PANEL = 2;
    public const STRAGGLER_GRACE_MS = 8000;
    public const PANEL_TIMEOUT_MS = 90000;

    private $db;
    private string $table;
    private array $combos;
    private int $stickyLimit;
    /** @var callable function(array $req, string $raw, string $model): array */
    private $single;
    /** @var callable function(array $req, string $raw, string[] $models): array */
    private $panel;
    /** @var callable|null function(array $req, string[] $models, string $routerModel): ?array */
    private $choose = null;
    private ?string $session = null;
    /** Cấu hình model dự phòng, xem CapacityAdapter */
    private array $pools = [];
    /** @var callable|null function(string $model): bool, khóa API có được dùng model dự phòng này không */
    private $allowed = null;

    public function __construct($db, string $table, array $combos, int $stickyLimit, callable $single, callable $panel)
    {
        $this->db = $db;
        $this->table = $table;
        $this->combos = $combos;
        $this->stickyLimit = max(1, $stickyLimit);
        $this->single = $single;
        $this->panel = $panel;
    }

    /**
     * Bật Smart Router
     *
     * @param string|null $session Mã phiên hội thoại đã gắn với khóa API, null thì không giữ model giữa các lượt
     */
    public function withSmart(?string $session, callable $choose): self
    {
        $this->session = $session;
        $this->choose = $choose;

        return $this;
    }

    /**
     * Bật model dự phòng cho ảnh, PDF, âm thanh, video
     */
    public function withAdapter(array $pools, callable $allowed): self
    {
        $this->pools = $pools;
        $this->allowed = $allowed;

        return $this;
    }

    /**
     * Gọi một model đơn, đặt các model dự phòng lên trước
     *
     * @param string[] $required
     * @return array|null null khi model tự đọc được request hoặc không có model dự phòng phù hợp
     */
    public function runSolo(string $model, array $required, array $req, string $raw): ?array
    {
        $extra = $this->adapterModels([$model], $required, []);
        if (empty($extra)) {
            return null;
        }
        if (count($extra) > 1 and CapacityAdapter::rotates($this->pools, $required)) {
            // Model đơn không có bộ đếm lượt như combo nên chọn ngẫu nhiên chỗ bắt đầu
            $start = random_int(0, count($extra) - 1);
            $extra = array_merge(array_slice($extra, $start), array_slice($extra, 0, $start));
        }

        return $this->runOrder(array_merge($extra, [$model]), $extra, $required, $req, $raw, [], null, null);
    }

    /**
     * Model dự phòng đọc được request, rỗng khi đã có thành viên đọc được
     *
     * @return string[]
     */
    private function adapterModels(array $members, array $required, array $path): array
    {
        if ($this->allowed === null or empty($required)) {
            return [];
        }
        foreach ($members as $m) {
            if ($this->capable($m, $required, $path)) {
                return [];
            }
        }

        return array_values(array_filter(
            array_diff(CapacityAdapter::models($this->pools), $members),
            fn ($m) => !isset($path[$m]) && $this->capable($m, $required, $path) && ($this->allowed)($m)
        ));
    }

    /**
     * Chạy combo theo tên
     */
    public function run(string $name, array $req, string $raw): array
    {
        return $this->runCombo($name, $this->combos[$name]['models'], $req, $raw, [], null);
    }

    /**
     * @param array $path Tên các combo cha, dùng để chặn vòng lặp
     * @param callable|null $deferUp Nhận các lượt thử chỉ nên chạy sau những model đủ khả năng của combo cha
     */
    private function runCombo(string $name, array $members, array $req, string $raw, array $path, ?callable $deferUp): array
    {
        $path[$name] = true;
        $members = array_values(array_filter($members, fn ($m) => !isset($path[$m])));
        if (empty($members)) {
            return self::fail(400, 'No reachable combo members');
        }
        $combo = $this->combos[$name];
        $required = self::requiredCaps($req);
        if ($combo['strategy'] === 'fusion') {
            return $this->runFusion($name, $members, $req, $raw, $path, $required, $deferUp);
        }

        $extra = $this->adapterModels($members, $required, $path);
        $order = array_merge($extra, $members);
        if ($combo['strategy'] === 'round-robin' and count($order) > 1) {
            $start = intdiv(Combos::nextTurn($this->db, $this->table, (int) $combo['id']), $this->stickyLimit) % count($order);
            $order = array_merge(array_slice($order, $start), array_slice($order, 0, $start));
        }
        // Model đang gắn với phiên mà lỗi thì gỡ ra để lượt sau chọn lại
        $forget = null;
        if ($combo['strategy'] === 'smart') {
            [$order, $pinned, $hash] = $this->smartOrder($combo, $members, $req);
            $order = array_merge($extra, $order);
            if ($pinned !== '') {
                $forget = function (string $model) use ($pinned, $hash) {
                    $model === $pinned && Combos::clearSession($this->db, $this->table, $hash);
                };
            }
        }

        return $this->runOrder($order, $extra, $required, $req, $raw, $path, $forget, $deferUp);
    }

    /**
     * Thử lần lượt các model theo thứ tự đã chọn
     *
     * @param string[] $extra Model dự phòng nằm trong $order, được rút gọn hội thoại cho vừa ngữ cảnh
     * @param callable|null $forget fn(string $model): gỡ model bị lỗi khỏi phiên
     */
    private function runOrder(array $order, array $extra, array $required, array $req, string $raw, array $path, ?callable $forget, ?callable $deferUp): array
    {
        // Đưa model đọc được ảnh, PDF, âm thanh... lên trước nếu request có loại dữ liệu đó
        $capable = [];
        $unsupported = [];
        foreach ($order as $model) {
            if (empty($required) or $this->capable($model, $required, $path)) {
                $capable[] = $model;
            } else {
                $unsupported[] = $model;
            }
        }
        $attempts = [];
        foreach (array_merge($capable, $unsupported) as $i => $model) {
            $attempts[] = [
                'model' => $model,
                'forget' => $forget,
                'run' => function (array $q, string $r, ?callable $defer) use ($model, $path, $extra) {
                    if (in_array($model, $extra, true)) {
                        [$q, $r] = CapacityAdapter::trim($q, $r, $model);
                    }

                    return $this->runMember($model, $q, $r, $path, $defer);
                },
                'last_resort' => $i >= count($capable)
            ];
        }

        $insertAt = count($capable);
        $defer = null;
        if (!empty($required) and ($deferUp !== null or count($capable) > 1)) {
            $defer = function (array $later) use (&$attempts, &$insertAt) {
                array_splice($attempts, $insertAt, 0, $later);
                $insertAt += count($later);
            };
        }

        $lastError = '';
        $lastStatus = 0;
        $rejected = null;
        $retryAt = 0;
        for ($i = 0; $i < count($attempts); $i++) {
            if ($deferUp !== null and $attempts[$i]['last_resort']) {
                $deferUp(array_slice($attempts, $i));
                break;
            }
            $res = $attempts[$i]['run']($req, $raw, $i < count($capable) ? $defer : null);
            $isLast = $i === count($attempts) - 1;
            if ($res['ok']) {
                // Trả 200 nhưng không có nội dung: thử model tiếp theo, trừ khi bị bộ lọc nội dung chặn
                if (!$isLast and (!empty($res['zero']) or (!empty($res['empty']) and ($res['finish'] ?? '') !== 'content_filter'))) {
                    isset($attempts[$i]['forget']) && $attempts[$i]['forget']($attempts[$i]['model']);
                    $lastError = 'Empty generation';
                    $lastStatus = $lastStatus ?: 502;
                    continue;
                }

                return $res;
            }
            isset($attempts[$i]['forget']) && $attempts[$i]['forget']($attempts[$i]['model']);
            $rule = ErrorRules::check((int) $res['status'], (string) $res['message']);
            $lastError = (string) $res['message'];
            $lastStatus = $lastStatus ?: ((int) $res['status'] ?: 502);
            if ($rule['request_scoped']) {
                $rejected ??= $res;
                continue;
            }
            if (!empty($res['retry_at'])) {
                $retryAt = $retryAt ? min($retryAt, (int) $res['retry_at']) : (int) $res['retry_at'];
            }
            // Quá tải thoáng qua: chờ một chút rồi mới sang model sau
            if (!$isLast and empty($res['retry_at']) and $rule['cooldown_ms'] <= 5000 and in_array((int) $res['status'], [502, 503, 504], true)) {
                usleep($rule['cooldown_ms'] * 1000);
            }
        }
        // Có model từ chối chính request này: trả lỗi gốc của model đó để khách biết nguyên nhân
        if ($rejected !== null) {
            return $rejected;
        }

        return self::fail($lastStatus ?: 503, $lastError ?: 'All combo models unavailable', $retryAt);
    }

    /**
     * Thứ tự model theo Smart Router. Không hỏi được model định tuyến thì giữ thứ tự khai báo
     *
     * @return array [thứ tự model, model đang gắn với phiên (rỗng nếu không có), mã băm của phiên]
     */
    private function smartOrder(array $combo, array $members, array $req): array
    {
        $policy = (string) $combo['smart_policy'];
        $threshold = ($policy === 'custom' and (int) $combo['smart_threshold'] > 0) ? (int) $combo['smart_threshold'] / 100 : 0.8;
        $hash = ($policy !== 'per-turn' and $this->session !== null) ? sha1($combo['name'] . '|' . $this->session) : '';
        $pinned = $hash !== '' ? Combos::sessionModel($this->db, $this->table, $hash) : '';
        if (!in_array($pinned, $members, true)) {
            $pinned = '';
        }
        $keep = $pinned === '' ? $members : array_merge([$pinned], array_values(array_diff($members, [$pinned])));
        $answer = (($pinned !== '' and $policy === 'strict') or $this->choose === null) ? null : ($this->choose)($req, $members, (string) $combo['router_model']);
        $choice = $answer['choice'] ?? '';
        $sure = ($answer !== null and in_array($choice, $members, true));
        if ($sure and $pinned !== '') {
            $sure = ($choice !== $pinned and $answer['confidence'] !== null and $answer['confidence'] >= $threshold);
        } elseif ($sure) {
            $sure = ($answer['confidence'] === null or $answer['confidence'] >= $threshold);
        }
        if ($sure) {
            $keep = SystemOne::order($members, $answer);
            $pinned = $hash !== '' ? $choice : '';
        }
        if ($pinned !== '') {
            Combos::setSessionModel($this->db, $this->table, $hash, $pinned);
        }

        return [$keep, $pinned, $hash];
    }

    private function runMember(string $model, array $req, string $raw, array $path, ?callable $defer): array
    {
        if (isset($path[$model])) {
            return self::fail(400, 'Circular combo reference');
        }
        if (isset($this->combos[$model])) {
            return $this->runCombo($model, $this->combos[$model]['models'], $req, $raw, $path, $defer);
        }

        return ($this->single)($req, $raw, $model);
    }

    /**
     * Fusion: hỏi mọi model cùng lúc rồi để một model làm giám khảo viết câu trả lời cuối
     */
    private function runFusion(string $name, array $members, array $req, string $raw, array $path, array $required, ?callable $deferUp): array
    {
        $panel = $members;
        if ($deferUp !== null and !empty($required)) {
            $panel = array_values(array_filter($members, fn ($m) => $this->capable($m, $required, $path)));
            $rest = array_values(array_diff($members, $panel));
            if (!empty($rest)) {
                $parents = $path;
                unset($parents[$name]);
                $deferUp([[
                    'run' => fn (array $q, string $r, ?callable $defer) => $this->runCombo($name, $rest, $q, $r, $parents, null),
                    'last_resort' => true
                ]]);
            }
            if (empty($panel)) {
                return self::fail(503, 'No capable fusion panel models');
            }
        }
        if (count($panel) === 1) {
            return $this->runMember($panel[0], $req, $raw, $path, null);
        }

        // Hội đồng trả lời không stream, không dùng công cụ
        $set = ['stream' => false];
        foreach (['messages', 'input'] as $k) {
            if (isset($req[$k]) and is_array($req[$k])) {
                $set[$k] = self::flattenTools($req[$k]);
                break;
            }
        }
        $drop = ['tools', 'tool_choice', 'stream_options'];
        $panelReq = array_diff_key(array_merge($req, $set), array_flip($drop));
        $panelRaw = Json::patchRaw($raw, $set, $drop);
        $plain = array_values(array_unique(array_filter($panel, fn ($m) => !isset($this->combos[$m]))));
        $results = empty($plain) ? [] : ($this->panel)($panelReq, $panelRaw, $plain);

        $answers = [];
        $spent = [];
        foreach ($panel as $model) {
            // Combo lồng trong hội đồng chạy lần lượt sau các model đơn
            $res = isset($this->combos[$model]) ? $this->runMember($model, $panelReq, $panelRaw, $path, null) : ($results[$model] ?? null);
            if (empty($res['ok'])) {
                continue;
            }
            $spent = array_merge($spent, $res['spent']);
            // Một model xuất hiện hai lần trong hội đồng chỉ được hỏi và tính tiền một lần
            unset($results[$model]);
            $text = self::answerText(json_decode((string) $res['body'], true));
            if (trim($text) !== '') {
                $answers[] = ['model' => $model, 'text' => $text];
            }
        }
        if (empty($answers)) {
            return self::fail(503, 'All fusion panel models failed');
        }
        if (count($answers) === 1) {
            $res = $this->runMember($answers[0]['model'], $req, $raw, $path, null);
        } else {
            $judge = trim((string) $this->combos[$name]['judge_model']) ?: $panel[0];
            [$judgeReq, $judgeRaw] = self::appendUserTurn($req, $raw, self::judgePrompt($answers));
            $res = $this->runMember($judge, $judgeReq, $judgeRaw, $path, null);
        }
        if ($res['ok']) {
            $res['spent'] = array_merge($spent, $res['spent']);
        }

        return $res;
    }

    /**
     * Model, hoặc ít nhất một model bên trong combo, có đọc được dữ liệu request cần không
     */
    private function capable(string $model, array $required, array $seen): bool
    {
        if (isset($seen[$model])) {
            return false;
        }
        if (!isset($this->combos[$model])) {
            return ModelCaps::supports($model, $required);
        }
        $seen[$model] = true;
        foreach ($this->combos[$model]['models'] as $child) {
            if ($this->capable($child, $required, $seen)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Danh sách model đơn bên trong combo, theo thứ tự khai báo
     *
     * @return string[]
     */
    public static function leaves(array $combos, string $name, array $path = []): array
    {
        if (!isset($combos[$name])) {
            return [$name];
        }
        $path[$name] = true;
        $out = [];
        foreach ($combos[$name]['models'] as $m) {
            if (!isset($path[$m])) {
                $out = array_merge($out, self::leaves($combos, $m, $path));
            }
        }

        return array_values(array_unique($out));
    }

    public static function fail(int $status, string $message, int $retryAt = 0): array
    {
        return ['ok' => false, 'status' => $status, 'errno' => 0, 'message' => $message, 'retry_at' => $retryAt];
    }

    /**
     * Khả năng mà request cần, chỉ xét lượt hỏi cuối cùng của người dùng
     *
     * @return string[]
     */
    public static function requiredCaps(array $req): array
    {
        $need = [];
        $byMime = function ($mime) use (&$need) {
            if (!is_string($mime)) {
                return;
            }
            foreach (['image/' => 'vision', 'audio/' => 'audioInput', 'video/' => 'videoInput'] as $prefix => $cap) {
                if (str_starts_with($mime, $prefix)) {
                    $need[$cap] = true;
                }
            }
            $mime === 'application/pdf' && $need['pdf'] = true;
        };
        $dataMime = fn ($v) => (is_string($v) and preg_match('/^data:([^;,]+)/', $v, $m)) ? $m[1] : null;
        $byType = [
            'image_url' => 'vision', 'image' => 'vision', 'input_image' => 'vision',
            'input_audio' => 'audioInput', 'audio_url' => 'audioInput', 'audio' => 'audioInput',
            'input_video' => 'videoInput', 'video_url' => 'videoInput', 'video' => 'videoInput'
        ];
        $scan = function ($content) use (&$need, $byMime, $byType, $dataMime) {
            foreach (is_array($content) ? $content : [] as $b) {
                if (!is_array($b)) {
                    continue;
                }
                $type = is_string($b['type'] ?? null) ? $b['type'] : '';
                isset($byType[$type]) && $need[$byType[$type]] = true;
                if (in_array($type, ['file', 'document', 'input_file'], true)) {
                    $mime = $dataMime($b['file']['file_data'] ?? null) ?? ($b['source']['media_type'] ?? $dataMime($b['source']['data'] ?? null));
                    $mime ? $byMime($mime) : $need['pdf'] = true;
                }
            }
        };
        foreach (self::lastUserItems($req['messages'] ?? null) as $m) {
            if (!is_array($m)) {
                continue;
            }
            !empty($m['images']) && is_array($m['images']) && $need['vision'] = true;
            foreach ((array) ($m['experimental_attachments'] ?? ($m['attachments'] ?? [])) as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $mime = $att['contentType'] ?? ($att['mediaType'] ?? $dataMime($att['url'] ?? null));
                if ($mime) {
                    $byMime($mime);
                } elseif (!empty($att['url']) or !empty($att['data'])) {
                    $need['vision'] = true;
                }
            }
            (!empty($m['image_url']) or !empty($m['image'])) && $need['vision'] = true;
            (!empty($m['audio_url']) or !empty($m['audio'])) && $need['audioInput'] = true;
            $content = $m['content'] ?? null;
            $scan($content);
            if (is_string($content)) {
                if (str_contains($content, 'data:image/')) {
                    $need['vision'] = true;
                } elseif (str_contains($content, 'data:audio/')) {
                    $need['audioInput'] = true;
                } elseif (str_contains($content, 'data:application/pdf')) {
                    $need['pdf'] = true;
                }
            }
        }
        foreach (self::lastUserItems($req['input'] ?? null) as $it) {
            $scan($it['content'] ?? null);
        }

        return array_keys($need);
    }

    private static function lastUserItems($items): array
    {
        if (!is_array($items)) {
            return [];
        }
        $items = array_values($items);
        $i = count($items) - 1;
        while ($i >= 0 and !in_array($items[$i]['role'] ?? '', ['assistant', 'model'], true)) {
            $i--;
        }

        return array_slice($items, $i + 1);
    }

    /**
     * JSON trả về 200 nhưng không có nội dung dùng được
     */
    public static function isZeroContent($data): bool
    {
        if (!is_array($data)) {
            return false;
        }
        if (isset($data['choices']) and is_array($data['choices'])) {
            $choice = $data['choices'][0] ?? null;
            if (empty($choice)) {
                return true;
            }
            $msg = $choice['message'] ?? ($choice['delta'] ?? []);
            $content = $msg['content'] ?? null;
            $has = is_string($content) ? trim($content) !== '' : !empty($content);
            $has = $has || !empty($msg['tool_calls']) || !empty($msg['function_call']) || trim((string) ($msg['reasoning_content'] ?? '')) !== '';

            return !$has and !in_array($choice['finish_reason'] ?? null, ['stop', 'length', 'tool_calls', 'function_call'], true);
        }
        if (isset($data['content']) and is_array($data['content'])) {
            foreach ($data['content'] as $c) {
                if (($c['type'] ?? '') === 'tool_use' or (($c['type'] ?? '') === 'text' and trim((string) ($c['text'] ?? '')) !== '')) {
                    return false;
                }
            }

            return in_array($data['stop_reason'] ?? null, [null, '', 'in_progress', 'incomplete'], true);
        }

        return false;
    }

    private static function text($content): string
    {
        if (is_string($content)) {
            return $content;
        }
        $out = [];
        foreach (is_array($content) ? $content : [] as $c) {
            if (is_array($c) and is_string($c['text'] ?? null)) {
                $out[] = $c['text'];
            }
        }

        return implode("\n", $out);
    }

    /**
     * Phần chữ trong câu trả lời, nhận mọi định dạng gateway hỗ trợ
     */
    public static function answerText($json): string
    {
        if (!is_array($json)) {
            return '';
        }
        if (isset($json['choices'][0])) {
            return self::text($json['choices'][0]['message']['content'] ?? '');
        }
        if (isset($json['content'])) {
            return self::text($json['content']);
        }
        $out = '';
        foreach ((array) ($json['output'] ?? []) as $o) {
            foreach ((array) ($o['content'] ?? []) as $c) {
                $out .= is_array($c) ? (string) ($c['text'] ?? '') : '';
            }
        }

        return $out;
    }

    /**
     * Đổi các lượt gọi công cụ thành văn xuôi để hội đồng vẫn hiểu ngữ cảnh mà không gọi công cụ
     */
    public static function flattenTools(array $messages): array
    {
        $out = [];
        foreach ($messages as $m) {
            if (!is_array($m)) {
                continue;
            }
            $role = $m['role'] ?? '';
            $content = $m['content'] ?? null;
            if ($role === 'tool' or $role === 'function') {
                $out[] = ['role' => 'assistant', 'content' => '[Tool result: ' . self::text($content) . ']'];
                continue;
            }
            // Responses API đặt lượt gọi công cụ thành phần tử riêng, không có role
            if (($m['type'] ?? '') === 'function_call') {
                $out[] = ['role' => 'assistant', 'content' => '[Called tools: ' . ($m['name'] ?? 'tool') . ']'];
                continue;
            }
            if (($m['type'] ?? '') === 'function_call_output') {
                $out[] = ['role' => 'assistant', 'content' => '[Tool result: ' . self::text($m['output'] ?? '') . ']'];
                continue;
            }
            $texts = [];
            $names = [];
            $results = [];
            if ($role === 'assistant' and !empty($m['tool_calls']) and is_array($m['tool_calls'])) {
                $texts[] = self::text($content);
                $names = array_map(fn ($c) => $c['function']['name'] ?? ($c['name'] ?? 'tool'), $m['tool_calls']);
                unset($m['tool_calls']);
            } elseif (is_array($content)) {
                foreach ($content as $b) {
                    $type = is_array($b) ? ($b['type'] ?? '') : '';
                    if ($type === 'text') {
                        $texts[] = (string) ($b['text'] ?? '');
                    } elseif ($type === 'tool_use') {
                        $names[] = $b['name'] ?? 'tool';
                    } elseif ($type === 'tool_result') {
                        $results[] = self::text($b['content'] ?? '');
                    }
                }
            }
            if (!empty($names) or !empty($results)) {
                $texts = array_filter($texts, fn ($t) => $t !== '');
                !empty($names) && $texts[] = '[Called tools: ' . implode(', ', $names) . ']';
                !empty($results) && $texts[] = '[Tool result: ' . implode("\n", $results) . ']';
                $m['content'] = implode("\n", $texts);
            }
            $out[] = $m;
        }

        return $out;
    }

    /**
     * Thêm một lượt người dùng vào cuối hội thoại, giữ nguyên phần còn lại của JSON gốc
     *
     * @return array [req, raw]
     */
    public static function appendUserTurn(array $req, string $raw, string $text): array
    {
        $key = isset($req['input']) ? 'input' : 'messages';
        $turn = ['role' => 'user', 'content' => $text];
        $items = $req[$key] ?? [];
        if (is_string($items)) {
            $items = [['role' => 'user', 'content' => $items]];
        }
        $req[$key] = array_merge($items, [$turn]);
        $obj = json_decode($raw);
        $list = $obj->{$key} ?? [];
        if (is_string($list)) {
            $list = [(object) ['role' => 'user', 'content' => $list]];
        }
        $list[] = (object) $turn;
        $obj->{$key} = $list;

        return [$req, json_encode($obj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)];
    }

    /**
     * Lời nhắc cho giám khảo, giữ nguyên văn của 9Router
     */
    private static function judgePrompt(array $answers): string
    {
        $panel = [];
        foreach ($answers as $i => $a) {
            $panel[] = '[Source ' . ($i + 1) . "]\n" . $a['text'];
        }

        return implode("\n", [
            'You are the JUDGE in a model-fusion panel. ' . count($answers) . ' expert models independently answered the user\'s most recent request. Their responses are below, anonymized by source.',
            '',
            'Do NOT mention that multiple models were used, and do NOT refer to the sources. Produce ONE authoritative final answer addressed directly to the user.',
            '',
            'First, internally analyze the panel along these dimensions: consensus (points most sources agree on — treat as higher-confidence), contradictions (where they disagree — resolve with your own judgment), partial coverage, unique insights only one source surfaced, and blind spots every source missed. Then write the best possible final answer grounded in that analysis — more complete and correct than any single response, with no filler.',
            '',
            '=== PANEL RESPONSES ===',
            implode("\n\n", $panel),
            '=== END PANEL RESPONSES ===',
            '',
            'Now write the final answer to the user\'s original request.'
        ]);
    }
}
