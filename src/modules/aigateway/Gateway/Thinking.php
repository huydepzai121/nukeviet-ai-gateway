<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Shared\ThinkingCaps;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Đổi yêu cầu suy nghĩ của client sang cách ghi mà nhà cung cấp hiểu.
 * Chuyển từ 9Router v0.6.5 (open-sse/translator/concerns/thinkingUnified.js, thinking.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class Thinking
{
    private const BUDGET = ['none' => 0, 'minimal' => 512, 'low' => 1024, 'medium' => 8192, 'high' => 24576, 'xhigh' => 32768, 'max' => 128000];

    /**
     * Định dạng chỉ dùng được với API gốc, không dùng trên đường OpenAI
     */
    private const NATIVE_ONLY = ['gemini-level', 'gemini-budget', 'claude-budget', 'claude-adaptive', 'kiro'];

    /**
     * Tách hậu tố "model(mức)": tên model sạch và yêu cầu suy nghĩ, null nếu không có hoặc không nhận ra
     *
     * @return array{0: string, 1: ?array}
     */
    public static function suffix(string $model): array
    {
        if (!preg_match('/^(.*)\(([^()]+)\)\s*$/', $model, $m)) {
            return [$model, null];
        }
        $name = trim($m[1]);
        $raw = strtolower(trim($m[2]));
        if ($raw === 'none' or $raw === 'off') {
            return [$name, ['mode' => 'none']];
        }
        if ($raw === 'auto') {
            return [$name, ['mode' => 'auto']];
        }
        if (ctype_digit($raw)) {
            return [$name, ['mode' => 'budget', 'budget' => (int) $raw]];
        }
        if ($raw === 'ultra' or isset(self::BUDGET[$raw])) {
            return [$name, ['mode' => 'level', 'level' => $raw]];
        }

        return [$name, null];
    }

    /**
     * Yêu cầu suy nghĩ trong request của client: mode none|auto|level|budget
     */
    public static function extract(array $body): ?array
    {
        $outputConfig = is_array($body['output_config'] ?? null) ? $body['output_config'] : [];
        $reasoning = is_array($body['reasoning'] ?? null) ? $body['reasoning'] : [];
        foreach ([$outputConfig['effort'] ?? null, $body['reasoning_effort'] ?? ($reasoning['effort'] ?? null)] as $effort) {
            if (is_string($effort) and $effort !== '') {
                $level = strtolower($effort);
                if ($level === 'none' or $level === 'off') {
                    return ['mode' => 'none'];
                }

                return $level === 'auto' ? ['mode' => 'auto'] : ['mode' => 'level', 'level' => $level];
            }
        }
        $thinking = $body['thinking'] ?? null;
        if (is_array($thinking)) {
            $type = $thinking['type'] ?? '';
            if ($type === 'disabled') {
                return ['mode' => 'none'];
            }
            if ($type === 'adaptive' or $type === 'enabled') {
                $budget = $thinking['budget_tokens'] ?? null;

                return is_numeric($budget) && $budget > 0 ? ['mode' => 'budget', 'budget' => $budget + 0] : ['mode' => 'auto'];
            }
        }
        if (($body['enable_thinking'] ?? null) === false) {
            return ['mode' => 'none'];
        }
        if (($body['enable_thinking'] ?? null) === true) {
            $budget = $body['thinking_budget'] ?? null;

            return is_numeric($budget) && $budget > 0 ? ['mode' => 'budget', 'budget' => $budget + 0] : ['mode' => 'auto'];
        }

        return null;
    }

    /**
     * Như extract(), kèm việc client chuẩn OpenAI có muốn nhận nội dung suy nghĩ không
     */
    public static function capture(array $body): ?array
    {
        $cfg = self::extract($body);
        if ($cfg === null or $cfg['mode'] === 'none') {
            return $cfg;
        }
        if (!empty($body['reasoning']) and is_array($body['reasoning'])) {
            $summary = $body['reasoning']['summary'] ?? null;
            if (is_string($summary) and $summary !== '' and $summary !== 'none') {
                $cfg['display'] = 'summarized';
            }
        } elseif (is_string($body['reasoning_effort'] ?? null)) {
            $cfg['display'] = 'summarized';
        }

        return $cfg;
    }

    /**
     * Yêu cầu suy nghĩ của request, mức ghi trong tên model được ưu tiên
     */
    public static function intent(array $body, ?array $suffix): ?array
    {
        $cfg = self::capture($body);
        if ($suffix === null) {
            return $cfg;
        }

        return $suffix + (isset($cfg['display']) ? ['display' => $cfg['display']] : []);
    }

    /**
     * Ghi yêu cầu suy nghĩ vào thân request gửi lên nhà cung cấp
     *
     * @param string $wire openai|anthropic|responses
     * @param array|null $entry Dòng của nhà cung cấp trong danh mục
     */
    public static function apply(object $body, string $wire, string $provider, ?array $entry, string $model, ?array $cfg): void
    {
        $caps = ThinkingCaps::of($provider, $model);
        if (!$caps['r']) {
            self::strip($body);

            return;
        }
        if ($cfg === null) {
            return;
        }
        $levels = ThinkingCaps::levels($provider, $model, $caps);
        $format = self::format($wire, $entry, $caps);
        $display = is_object($body->thinking ?? null) && is_string($body->thinking->display ?? null) ? $body->thinking->display : ($cfg['display'] ?? null);
        self::strip($body);
        self::write($body, $format, $cfg, $caps, $levels, $display, $model);
    }

    private static function format(string $wire, ?array $entry, array $caps): string
    {
        $own = $entry['thinking_by'][$wire] ?? ($entry['thinking'] ?? null);
        if ($own !== null) {
            return $own;
        }
        if ($caps['f'] !== null and !($wire !== 'anthropic' and in_array($caps['f'], self::NATIVE_ONLY, true))) {
            return $caps['f'];
        }

        return $wire === 'anthropic' ? 'claude-budget' : 'openai';
    }

    private static function strip(object $body): void
    {
        unset($body->thinking, $body->reasoning_effort, $body->reasoning, $body->thinkingConfig, $body->enable_thinking, $body->thinking_budget, $body->output_config);
    }

    private static function budget(array $cfg, ?array $range)
    {
        if ($cfg['mode'] === 'auto') {
            return -1;
        }
        $budget = $cfg['mode'] === 'budget' ? $cfg['budget'] : (self::BUDGET[$cfg['level'] ?? ''] ?? null);
        if ($budget === null) {
            return null;
        }

        return min(max($budget, $range['min'] ?? $budget), $range['max'] ?? PHP_INT_MAX);
    }

    private static function level(array $cfg): ?string
    {
        if ($cfg['mode'] === 'level') {
            return $cfg['level'];
        }
        if ($cfg['mode'] === 'auto') {
            return 'auto';
        }
        if ($cfg['mode'] !== 'budget') {
            return null;
        }
        $budget = $cfg['budget'];
        if ($budget <= 0) {
            return 'medium';
        }
        foreach (['minimal' => 768, 'low' => 4096, 'medium' => 16384, 'high' => 28672, 'xhigh' => 80384] as $level => $top) {
            if ($budget <= $top) {
                return $level;
            }
        }

        return 'max';
    }

    /**
     * Mức max, ultra chỉ giữ khi model nhận, không thì hạ xuống xhigh
     */
    private static function openaiLevel(string $level, array $levels): string
    {
        if (!in_array($level, ['max', 'ultra'], true) or in_array($level, $levels, true)) {
            return $level;
        }

        return $level === 'ultra' && in_array('max', $levels, true) ? 'max' : 'xhigh';
    }

    private static function write(object $body, string $format, array $cfg, array $caps, array $levels, ?string $display, string $model): void
    {
        $none = $cfg['mode'] === 'none';
        $off = $none && $caps['off'];
        // Model không tắt suy nghĩ được thì dùng mức thấp nhất
        $eff = $none && !$caps['off'] ? ['mode' => 'level', 'level' => 'minimal'] : $cfg;
        if ($caps['levels'] !== null and $eff['mode'] !== 'none') {
            $level = self::level($eff);
            if (!in_array($level, $levels, true)) {
                $fallback = ['minimal' => 'low', 'xhigh' => end($levels), 'max' => end($levels), 'ultra' => end($levels)][$level] ?? 'high';
                $eff = ['mode' => 'level', 'level' => $fallback];
            }
        }
        $level = self::level($eff);
        $extra = $display === null || $display === '' ? [] : ['display' => $display];

        switch ($format) {
            case 'openai':
                if ($off) {
                    $body->reasoning_effort = 'none';
                } elseif ($level !== null) {
                    $body->reasoning_effort = self::openaiLevel($level, $levels);
                }
                break;
            case 'openai-responses':
                if (!$off and $level !== null) {
                    $body->reasoning = (object) ['effort' => self::openaiLevel($level, $levels), 'summary' => 'auto'];
                }
                break;
            case 'claude-adaptive':
                if ($off) {
                    $body->thinking = (object) ['type' => 'disabled'];
                    break;
                }
                if ($caps['off'] or (!empty($extra) and $level !== 'minimal' and stripos($model, 'claude') !== false)) {
                    $body->thinking = (object) (['type' => 'adaptive'] + $extra);
                }
                if ($level === 'auto' or ($level === 'xhigh' and !in_array('xhigh', $levels, true))) {
                    $level = 'high';
                } elseif ($level === 'minimal') {
                    $level = 'low';
                }
                $body->output_config = (object) ['effort' => $level];
                break;
            case 'claude-budget':
                if ($off) {
                    $body->thinking = (object) ['type' => 'disabled'];
                    break;
                }
                $budget = self::budget($eff, $caps['range']);
                $body->thinking = (object) (['type' => 'enabled'] + ($budget === -1 ? [] : ['budget_tokens' => $budget ?: 8192]) + $extra);
                break;
            case 'zai':
                if ($off) {
                    $body->enable_thinking = false;
                    break;
                }
                $body->thinking = (object) ['type' => 'enabled'];
                if ($caps['effort']) {
                    $body->reasoning_effort = ['minimal' => 'low', 'low' => 'low', 'medium' => 'high', 'high' => 'high'][$level] ?? 'max';
                }
                break;
            case 'qwen':
                if ($off) {
                    $body->enable_thinking = false;
                    break;
                }
                $body->enable_thinking = true;
                $budget = self::budget($eff, $caps['range']);
                if ($budget !== null and $budget > 0) {
                    $body->thinking_budget = $budget;
                }
                break;
            case 'deepseek':
                if ($off) {
                    $body->thinking = (object) ['type' => 'disabled'];
                    break;
                }
                $body->thinking = (object) ['type' => 'enabled'];
                $want = 'high';
                if (($level === 'xhigh' or $level === 'max') and in_array('max', $levels, true)) {
                    $want = 'max';
                } elseif (($level === 'low' or $level === 'minimal') and in_array('low', $levels, true)) {
                    $want = 'low';
                }
                $body->reasoning_effort = $want;
                break;
            case 'kimi':
                if ($off) {
                    $body->thinking = (object) ['type' => 'disabled'];
                    break;
                }
                $effort = ['auto' => 'high', 'minimal' => 'low', 'xhigh' => 'max', 'low' => 'low', 'medium' => 'medium', 'high' => 'high', 'max' => 'max'][$level] ?? null;
                if ($effort !== null) {
                    $body->reasoning_effort = $effort;
                }
                break;
            case 'minimax':
                $body->thinking = (object) ['type' => $off ? 'disabled' : 'adaptive'];
                break;
            case 'hunyuan':
                if ($off) {
                    $body->thinking = (object) ['type' => 'disabled'];
                    break;
                }
                $budget = self::budget($eff, $caps['range']);
                $body->thinking = (object) (['type' => 'enabled'] + ($budget === -1 ? [] : ['budget_tokens' => $budget ?: 8192]));
                break;
            case 'step':
                if (!$off and $level !== null) {
                    $body->reasoning_effort = in_array($level, ['xhigh', 'max'], true) ? 'high' : $level;
                }
                break;
            case 'nous':
                if (!$off) {
                    $body->reasoning = (object) (['enabled' => true] + ['effort' => $eff['mode'] === 'auto' ? 'medium' : $level]);
                }
                break;
            case 'tokenrouter':
                if (!$none and $eff['mode'] !== 'auto' and $level !== null) {
                    $body->reasoning_effort = $level;
                }
                break;
        }
    }
}
