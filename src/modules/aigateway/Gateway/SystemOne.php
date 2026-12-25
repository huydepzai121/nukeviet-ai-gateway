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
 * System One: loại model chuyên ra quyết định (Jev, Clef, Drex...), dùng để chọn model cho combo Smart Router.
 * Chuyển từ 9Router v0.6.5 (open-sse/services/systemoneRouter.js, open-sse/handlers/systemoneCore.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class SystemOne
{
    public const TIMEOUT = 8;
    private const MAX_STATE_CHARS = 2000;

    /**
     * Câu hỏi gửi cho model định tuyến, null nếu request không có chữ để phân loại
     */
    public static function question(array $req, array $models): ?array
    {
        $state = self::promptState($req);
        if ($state === '' or count($models) <= 1) {
            return null;
        }

        return [
            'state' => $state,
            'questions' => [
                'route' => [
                    'type' => 'choice',
                    'instructions' => 'Which of these configured models is the most appropriate for this request?',
                    'criteria' => (object) array_fill_keys($models, null)
                ]
            ]
        ];
    }

    /**
     * Chữ trong lượt hỏi gần nhất của người dùng
     */
    public static function promptState(array $req): string
    {
        $items = null;
        foreach (['messages', 'input'] as $k) {
            if (isset($req[$k]) and is_array($req[$k])) {
                $items = array_values($req[$k]);
                break;
            }
        }
        if (!empty($items)) {
            foreach (array_reverse($items) as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $role = $m['role'] ?? '';
                if ($role === 'user' or ($m['type'] ?? '') === 'message' or ($role === '' and !empty($m['content']))) {
                    $text = trim(self::text($m['content'] ?? ($m['text'] ?? null)));
                    if ($text !== '') {
                        return mb_substr($text, 0, self::MAX_STATE_CHARS);
                    }
                }
            }
            $last = end($items);
            $text = is_array($last) ? trim(self::text($last['content'] ?? ($last['text'] ?? null))) : '';
            if ($text !== '') {
                return mb_substr($text, 0, self::MAX_STATE_CHARS);
            }
        }
        foreach (['prompt', 'input'] as $k) {
            if (is_string($req[$k] ?? null) and trim($req[$k]) !== '') {
                return mb_substr(trim($req[$k]), 0, self::MAX_STATE_CHARS);
            }
        }

        return '';
    }

    private static function text($content): string
    {
        if (is_string($content)) {
            return $content;
        }
        $out = [];
        foreach (is_array($content) ? $content : [] as $part) {
            if (is_string($part)) {
                $out[] = $part;
            } elseif (is_array($part) and in_array($part['type'] ?? '', ['text', 'input_text'], true) and is_string($part['text'] ?? null)) {
                // input_text là kiểu của Responses API, 9Router bỏ sót nên Codex không được phân loại
                $out[] = $part['text'];
            }
        }

        return implode(' ', array_filter($out, fn ($t) => $t !== ''));
    }

    /**
     * @return array|null choice, confidence (null nếu không có), probabilities (theo tên model)
     */
    public static function parseAnswer($json): ?array
    {
        $route = is_array($json) ? ($json['answers']['route'] ?? null) : null;
        $choice = (is_array($route) and is_string($route['choice'] ?? null)) ? trim($route['choice']) : '';
        if ($choice === '') {
            return null;
        }
        $confidence = $route['confidence'] ?? null;
        $prob = is_array($route['probabilities'] ?? null) ? $route['probabilities'] : [];

        return [
            'choice' => $choice,
            'confidence' => (is_int($confidence) or is_float($confidence)) ? (float) $confidence : null,
            'probabilities' => array_map('floatval', array_filter($prob, 'is_numeric'))
        ];
    }

    /**
     * Model được chọn lên đầu, các model còn lại xếp theo xác suất giảm dần
     *
     * @return string[]
     */
    public static function order(array $models, array $answer): array
    {
        if (!in_array($answer['choice'], $models, true)) {
            return $models;
        }
        $others = array_values(array_filter($models, fn ($m) => $m !== $answer['choice']));
        $prob = $answer['probabilities'];
        usort($others, fn ($a, $b) => ($prob[$b] ?? 0) <=> ($prob[$a] ?? 0));

        return array_merge([$answer['choice']], $others);
    }

    /**
     * Kiểm tra request gửi thẳng tới /v1/systemone, trả về thông báo lỗi hoặc chuỗi rỗng
     */
    public static function payloadError(array $req): string
    {
        if (!isset($req['state'])) {
            return 'Missing required field: state';
        }
        foreach (['questions', 'fields'] as $k) {
            if (isset($req[$k]) and is_array($req[$k]) and (empty($req[$k]) or !array_is_list($req[$k]))) {
                return '';
            }
        }

        return 'Missing required field: questions';
    }

    /**
     * URL và tên model gửi lên. Cloudflare đặt model trong đường dẫn và nhận tên rút gọn trong body
     *
     * @return array [url, model]
     */
    public static function target(string $base, string $model): array
    {
        $base = rtrim($base, '/');
        if (preg_match('#^(https://api\.cloudflare\.com/client/v4/accounts/[^/]+)(/|$)#', $base, $m)) {
            return [$m[1] . '/ai/run/' . $model, basename($model)];
        }

        return [str_ends_with($base, '/systemone') ? $base : $base . '/systemone', $model];
    }

    /**
     * Mã phiên hội thoại để giữ model giữa các lượt, null khi chưa nhận ra được phiên
     */
    public static function sessionId(array $headers, array $req): ?string
    {
        $norm = fn ($v) => (is_string($v) and trim($v) !== '' and strlen(trim($v)) <= 256) ? trim($v) : null;
        $user = $norm($req['metadata']['user_id'] ?? null);
        if ($user !== null) {
            $claude = preg_match('/_session_([a-f0-9-]+)$/', $user, $m) ? $m[1] : ($user[0] === '{' ? $norm(json_decode($user, true)['session_id'] ?? null) : null);
            if ($claude !== null) {
                return 'claude:' . $claude;
            }
        }
        if (($claude = $norm($headers['x-claude-code-session-id'] ?? null)) !== null) {
            return 'claude:' . $claude;
        }
        $candidates = array_merge(
            array_map(fn ($k) => $headers[$k] ?? null, ['x-session-id', 'session-id', 'session_id', 'x-amp-thread-id', 'x-client-request-id']),
            array_map(fn ($k) => $req[$k] ?? null, ['prompt_cache_key', 'session_id', 'conversation_id']),
            [$user]
        );
        foreach ($candidates as $c) {
            if (($id = $norm($c)) !== null) {
                return $id;
            }
        }
        // Client không gửi mã phiên: nhận ra hội thoại qua 50 ký tự đầu trong lời của trợ lý
        $text = '';
        $items = is_array($req['messages'] ?? null) ? $req['messages'] : (is_array($req['input'] ?? null) ? $req['input'] : []);
        foreach ($items as $m) {
            if (!is_array($m) or ($m['role'] ?? '') !== 'assistant') {
                continue;
            }
            $content = $m['content'] ?? '';
            if (is_string($content)) {
                $text .= $content;
            } else {
                foreach ((array) $content as $c) {
                    $text .= is_string($c['text'] ?? null) ? $c['text'] : '';
                }
            }
            if (mb_strlen($text) >= 50) {
                return 'text:' . sha1(mb_substr($text, 0, 50));
            }
        }

        return null;
    }
}
