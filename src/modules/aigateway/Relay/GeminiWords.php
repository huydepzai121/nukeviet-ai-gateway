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
 * Cách nói về suy nghĩ mà từng model Gemini chấp nhận
 */
final class GeminiWords
{
    /**
     * @return array Loại: ['?'], ['fixed', có hiện suy nghĩ], ['budget', ít nhất, nhiều nhất, tắt được], ['level']
     */
    private static function can(string $m): array
    {
        if (Intent::startsAny($m, ['gemini-2.5-flash-native-audio', 'gemini-live-2.5-flash-preview-native-audio'])) {
            return ['budget', 0, 24576, true];
        }
        if (str_starts_with($m, 'gemini-2.5-flash-image') or str_contains($m, '-tts') or str_contains($m, '-native-audio') or str_contains($m, '-live')) {
            return ['fixed', false];
        }
        if (Intent::startsAny($m, ['gemini-3-pro-image', 'nano-banana-pro'])) {
            return ['fixed', true];
        }
        if (in_array($m, ['gemini-flash-latest', 'gemini-flash-lite-latest', 'gemini-pro-latest'], true)) {
            return ['level'];
        }
        if (str_starts_with($m, 'gemini-2.5-pro')) {
            return ['budget', 128, 32768, false];
        }
        if (str_starts_with($m, 'gemini-2.5-flash-lite')) {
            return ['budget', 512, 24576, true];
        }
        if (str_starts_with($m, 'gemini-2.5-')) {
            return ['budget', 0, 24576, true];
        }

        return Intent::startsAny($m, ['gemini-3', 'gemini-4-', 'gemini-helium']) ? ['level'] : ['?'];
    }

    private static function usual(string $m): string
    {
        if (str_starts_with($m, 'gemini-4-argon-cyber-permissive')) {
            return 'high';
        }
        if ($m === 'gemini-flash-lite-latest' or Intent::startsAny($m, ['gemini-3.5-flash-lite', 'gemini-3.1-flash-lite'])) {
            return 'minimal';
        }
        if ($m === 'gemini-flash-latest' or Intent::startsAny($m, ['gemini-4-argon', 'gemini-3.5-flash', 'gemini-3.6-flash'])) {
            return 'medium';
        }
        if ($m === 'gemini-pro-latest' or Intent::startsAny($m, ['gemini-3.1-pro', 'gemini-3-pro', 'gemini-3-flash'])) {
            return 'high';
        }

        return '';
    }

    /**
     * thinkingLevel gần nhất với một mức
     */
    private static function level(string $m, string $e): string
    {
        $least = $e === 'minimal' || $e === 'none';
        $most = $e === 'xhigh' || $e === 'max';
        if (Intent::startsAny($m, ['gemini-3.1-flash-image', 'gemini-3.1-flash-lite-image'])) {
            return $least || $e === 'low' ? 'minimal' : 'high';
        }
        if (str_starts_with($m, 'gemini-3-pro')) {
            return $least || $e === 'low' ? 'low' : 'high';
        }
        if ($most and Intent::startsAny($m, ['gemini-4-neon', 'gemini-4-hydrogen', 'gemini-helium'])) {
            return 'xhigh';
        }
        if ($least and (Intent::startsAny($m, ['gemini-4-', 'gemini-3.1-pro']) or $m === 'gemini-pro-latest')) {
            return 'low';
        }

        return $most ? 'high' : ($least ? 'minimal' : $e);
    }

    /**
     * thinkingConfig của một yêu cầu Gemini, null khi không cần gửi
     *
     * @param int $most Giới hạn độ dài câu trả lời, hoặc 0
     */
    public static function thought(string $model, Intent $asked, int $most, float $share): ?\stdClass
    {
        $m = Intent::last(strtolower($model));
        $i = $asked->settled();
        if ($i->isEmpty()) {
            return null;
        }
        $out = [];
        $can = self::can($m);
        if ($can[0] === 'fixed' and !$can[1]) {
            return null;
        }
        if ($can[0] === 'level') {
            $e = $i->effort;
            if ($e === '' and $i->budget !== null) {
                $e = Intent::effortFor($i->budget);
            }
            if ($i->isOff()) {
                $e = 'none';
            }
            if ($e === '' and $i->mode === 'on') {
                $e = self::usual($m);
            }
            if ($e !== '') {
                $out['thinkingLevel'] = self::level($m, $e);
            }
        } elseif ($can[0] === 'budget') {
            [, $least, $top, $canStop] = $can;
            $part = $share <= 0 ? 0.6 : min($share, 1.0);
            if ($i->isOff()) {
                $budget = $canStop ? 0 : $least;
            } elseif ($i->budget !== null) {
                $budget = $i->budget === -1 ? -1 : min(max($i->budget, $least), $top);
            } else {
                $budget = match ($i->effort) {
                    'minimal', 'low' => 1024,
                    'medium' => 8192,
                    'high' => 24576,
                    'xhigh', 'max' => $top,
                    default => $i->mode === '' ? null : ($most > 0 && ($i->named || $i->mode === 'adaptive') ? min(max((int) ($most * $part + 0.5), $least), $top) : ($i->mode === 'on' ? -1 : null))
                };
            }
            if ($budget !== null) {
                $out['thinkingBudget'] = $budget;
            }
        }
        if ($i->show !== null) {
            $out['includeThoughts'] = $i->show;
        }

        return $out ? (object) $out : null;
    }

    /**
     * Việc một model Gemini tự làm khi yêu cầu nói ít, để model của hãng khác làm theo
     */
    public static function like(string $model, Intent $i): Intent
    {
        if ($i->isStrong()) {
            return $i;
        }
        $m = Intent::last(strtolower($model));
        $out = clone $i;
        $kind = self::can($m)[0];
        if ($kind === 'budget') {
            if (str_starts_with(Intent::last($model), 'gemini-2.5-flash-lite')) {
                $out->mode = 'off';
                $out->effort = 'none';
            } else {
                $out->mode = 'on';
                $out->budget = -1;
            }
        } elseif ($kind === 'level') {
            $out->effort = self::usual($m);
            $out->mode = $out->effort === '' ? $out->mode : 'on';
        }

        return $out;
    }
}
