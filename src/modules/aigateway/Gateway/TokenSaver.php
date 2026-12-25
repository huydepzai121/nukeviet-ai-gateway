<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Shared\SaverPrompts;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Áp dụng các cách tiết kiệm token lên request ngay trước khi gửi cho upstream.
 * Chuyển từ 9Router v0.6.5 (open-sse/rtk/systemInject.js, customPrompt.js, open-sse/handlers/chatCore.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class TokenSaver
{
    private const SEP = "\n\n";

    /**
     * @param string $body JSON sắp gửi đi
     * @param string $format anthropic|openai|responses, định dạng của upstream
     * @param bool $savers false khi client tắt tiết kiệm token bằng header; lời nhắc riêng của quản trị viên vẫn áp dụng
     */
    public static function apply(string $body, string $format, array $config, bool $savers): string
    {
        $rtk = ($savers and !empty($config['rtk_enabled']));
        $prompts = [];
        if ($savers) {
            $prompts[] = SaverPrompts::CAVEMAN[$config['caveman_level']] ?? '';
            $prompts[] = SaverPrompts::PONYTAIL[$config['ponytail_level']] ?? '';
        }
        $prompts = array_filter($prompts);
        $preset = self::activePreset($config);
        if (!$rtk and empty($prompts) and $preset === null) {
            return $body;
        }
        $obj = json_decode($body);
        if (!is_object($obj)) {
            return $body;
        }
        $rtk && Rtk::compress($obj);
        foreach ($prompts as $p) {
            self::inject($obj, $format, $p);
        }
        if ($preset !== null) {
            self::prependPairs($obj, $preset['pairs']);
            trim($preset['system']) !== '' && self::inject($obj, $format, $preset['system']);
        }
        $out = json_encode($obj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return is_string($out) ? $out : $body;
    }

    /**
     * Mẫu lời nhắc đang bật: name, system, pairs (user, assistant)
     */
    private static function activePreset(array $config): ?array
    {
        if (empty($config['prompt_preset'])) {
            return null;
        }
        foreach ((array) json_decode((string) $config['prompt_presets'], true) as $p) {
            if (($p['name'] ?? '') === $config['prompt_preset']) {
                return ['name' => $p['name'], 'system' => (string) ($p['system'] ?? ''), 'pairs' => (array) ($p['pairs'] ?? [])];
            }
        }

        return null;
    }

    private static function has(string $text, string $prompt): bool
    {
        return $text === $prompt or in_array($prompt, explode(self::SEP, $text), true);
    }

    private static function append(string $text, string $prompt): string
    {
        return $text === '' ? $prompt : (self::has($text, $prompt) ? $text : $text . self::SEP . $prompt);
    }

    /**
     * Nối lời nhắc vào chỉ dẫn hệ thống theo định dạng của request, không nối hai lần
     */
    public static function inject(object $body, string $format, string $prompt): void
    {
        if ($format === 'anthropic') {
            self::injectAnthropic($body, $prompt);
        } elseif (is_string($body->instructions ?? null)) {
            $body->instructions = self::append($body->instructions, $prompt);
        } elseif (is_array($body->messages ?? null)) {
            self::injectMessages($body->messages, $prompt, false);
        } elseif (is_array($body->input ?? null)) {
            self::injectMessages($body->input, $prompt, true);
        }
    }

    private static function injectMessages(array &$items, string $prompt, bool $responses): void
    {
        $type = $responses ? 'input_text' : 'text';
        $target = null;
        foreach ($items as $m) {
            if (!is_object($m) or !in_array($m->role ?? '', ['system', 'developer'], true) or ($responses and ($m->type ?? '') !== 'message')) {
                continue;
            }
            $target ??= $m;
            foreach (is_array($m->content ?? null) ? $m->content : [(object) ['text' => $m->content ?? null]] as $part) {
                if (is_object($part) and is_string($part->text ?? null) and self::has($part->text, $prompt)) {
                    return;
                }
            }
        }
        $block = (object) ['type' => $type, 'text' => $prompt];
        if ($target === null) {
            array_unshift($items, (object) ($responses ? ['type' => 'message', 'role' => 'system', 'content' => [$block]] : ['role' => 'system', 'content' => $prompt]));
        } elseif (is_string($target->content ?? null)) {
            $target->content = self::append($target->content, $prompt);
        } elseif (is_array($target->content ?? null)) {
            $target->content[] = $block;
        } else {
            $target->content = $responses ? [$block] : $prompt;
        }
    }

    private static function injectAnthropic(object $body, string $prompt): void
    {
        $sys = $body->system ?? null;
        if (!is_array($sys)) {
            $body->system = is_string($sys) ? self::append($sys, $prompt) : $prompt;

            return;
        }
        // Chèn trước khối có cache_control cuối cùng để điểm cache vẫn nằm ở cuối
        $at = count($sys);
        foreach ($sys as $i => $b) {
            if (is_object($b) and ($b->text ?? null) === $prompt) {
                return;
            }
            if (is_object($b) and !empty($b->cache_control)) {
                $at = $i;
            }
        }
        // Dòng giới thiệu của Claude Code phải luôn đứng đầu
        if (is_string($sys[$at]->text ?? null) and str_starts_with($sys[$at]->text, "You are Claude Code, Anthropic's official CLI for Claude.")) {
            $at++;
        }
        array_splice($sys, $at, 0, [(object) ['type' => 'text', 'text' => $prompt]]);
        $body->system = $sys;
    }

    /**
     * Chèn các cặp hỏi đáp mẫu vào đầu hội thoại, sau chỉ dẫn hệ thống
     */
    public static function prependPairs(object $body, array $pairs): void
    {
        if (empty($pairs) or !empty($body->previous_response_id) or !empty($body->conversation)) {
            return;
        }
        $responses = !is_array($body->messages ?? null);
        $key = $responses ? 'input' : 'messages';
        $message = fn (string $role, string $text) => (object) ($responses
            ? ['type' => 'message', 'role' => $role, 'content' => [(object) ['type' => $role === 'user' ? 'input_text' : 'output_text', 'text' => $text]]]
            : ['role' => $role, 'content' => $text]);
        $items = $body->{$key} ?? null;
        if ($responses and is_string($items)) {
            $items = [$message('user', $items)];
        }
        if (!is_array($items)) {
            return;
        }
        $start = 0;
        while (in_array($items[$start]->role ?? '', ['system', 'developer'], true)) {
            $start++;
        }
        $first = $items[$start] ?? null;
        if (!is_object($first) or ($first->role ?? '') === 'tool' or in_array($first->type ?? '', ['function_call_output', 'custom_tool_call_output'], true)
            or (is_array($first->content ?? null) and ($first->content[0]->type ?? '') === 'tool_result')) {
            return;
        }
        $prefix = [];
        foreach ($pairs as $p) {
            $prefix[] = $message('user', (string) $p['user']);
            $prefix[] = $message('assistant', (string) $p['assistant']);
        }
        $text = function ($m) {
            $c = is_object($m) ? ($m->content ?? null) : null;

            return is_array($c) ? (count($c) === 1 ? ($c[0]->text ?? null) : null) : $c;
        };
        foreach ($prefix as $i => $m) {
            if (($items[$start + $i]->role ?? null) !== $m->role or $text($items[$start + $i]) !== $text($m)) {
                array_splice($items, $start, 0, $prefix);
                $body->{$key} = $items;

                return;
            }
        }
    }
}
