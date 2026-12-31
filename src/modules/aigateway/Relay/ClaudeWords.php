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
 * Cách nói về suy nghĩ mà từng model Claude chấp nhận
 */
final class ClaudeWords
{
    /** adaptive: tự điều chỉnh; manual: nhận số token; byItself: tự nghĩ khi không nói gì; canStop: tắt được */
    private bool $adaptive = false;
    private bool $manual = true;
    private bool $byItself = false;
    private bool $canStop = true;
    /** Nói "tắt" bằng between_tools */
    private bool $between = false;
    private bool $effort = false;
    private bool $xhigh = false;
    private bool $max = false;
    /** Từ chối temperature, top_p và top_k */
    private bool $strict = false;
    private string $usual = 'high';

    private static function can(string $model): self
    {
        $m = Intent::last(strtolower($model));
        $new = new self();
        $new->adaptive = $new->effort = $new->max = true;
        if (str_starts_with($m, 'claude-mythos-preview')) {
            $new->byItself = $new->strict = true;
            $new->canStop = false;

            return $new;
        }
        if (Intent::startsAny($m, ['claude-opus-4-6', 'claude-sonnet-4-6'])) {
            return $new;
        }
        $new->manual = false;
        $new->xhigh = $new->strict = true;
        if (Intent::startsAny($m, ['claude-fable-5', 'claude-mythos-5'])) {
            $new->byItself = true;
            $new->canStop = false;

            return $new;
        }
        if (Intent::startsAny($m, ['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-opus-5-6', 'claude-sonnet-5-6'])) {
            $new->byItself = true;
            $new->canStop = false;
            $new->between = str_starts_with($m, 'claude-sonnet-5-5');
            $new->usual = $new->between ? 'high' : 'medium';

            return $new;
        }
        if (Intent::startsAny($m, ['claude-opus-5', 'claude-sonnet-5', 'claude-haiku-5'])) {
            $new->byItself = true;
            $new->usual = str_starts_with($m, 'claude-haiku-5') ? 'medium' : 'high';

            return $new;
        }
        if (Intent::startsAny($m, ['claude-opus-4-8', 'claude-opus-4-7'])) {
            return $new;
        }
        $old = new self();
        $old->effort = str_starts_with($m, 'claude-opus-4-5');

        return $old;
    }

    /**
     * Các luật ở trên có viết cho model này hay không
     */
    private static function known(string $model): bool
    {
        return Intent::startsAny(Intent::last(strtolower($model)), ['claude-fable-5', 'claude-mythos-5', 'claude-mythos-preview', 'claude-opus-5', 'claude-sonnet-5', 'claude-haiku-5', 'claude-haiku-4-5', 'claude-opus-4-', 'claude-sonnet-4-', 'claude-3-7-sonnet']);
    }

    private function fit(string $e): string
    {
        if (!$this->effort or $e === 'none') {
            return '';
        }

        return match ($e) {
            'minimal' => 'low',
            'xhigh' => $this->xhigh ? 'xhigh' : ($this->max ? 'max' : 'high'),
            'max' => $this->max ? 'max' : 'high',
            default => $e
        };
    }

    private static function object(string $kind, ?int $budget, ?bool $show): \stdClass
    {
        $out = (object) ['type' => $kind];
        if ($budget !== null) {
            $out->budget_tokens = $budget;
        }
        if ($show !== null) {
            $out->display = $show ? 'summarized' : 'omitted';
        }

        return $out;
    }

    /**
     * Phần nói về suy nghĩ của một yêu cầu gửi Claude
     *
     * @param int   $most   Giới hạn độ dài câu trả lời
     * @param bool  $chosen Người gọi tự đặt giới hạn đó
     * @param float $share  Phần giới hạn dành để nghĩ khi chỉ được bảo là "nghĩ"
     * @return array{thinking: \stdClass|null, effort: string, most: int, strict: bool, narrow: bool} strict: bỏ hết temperature, top_p, top_k; narrow: chỉ nhận top_p từ 0.95 đến 1
     */
    public static function thought(string $model, Intent $asked, int $most, bool $chosen, float $share): array
    {
        $i = $asked->settled();
        $can = self::can($model);
        $out = ['thinking' => null, 'effort' => '', 'most' => $most, 'strict' => $can->strict, 'narrow' => false];
        if (!$i->isStrong()) {
            if ($i->show !== null and $can->adaptive and $can->byItself) {
                $out['thinking'] = self::object('adaptive', null, $i->show);
            }

            return $out;
        }
        if ($i->mode === 'adaptive' and !self::known($model)) {
            $i->mode = 'on';
            $i->effort = $i->effort ?: 'high';
        }
        if ($i->isOff()) {
            if ($can->between) {
                $out['thinking'] = (object) ['type' => 'between_tools'];
            } elseif ($can->canStop) {
                $out['thinking'] = (object) ['type' => 'disabled'];
            } else {
                $out['thinking'] = self::object('adaptive', null, $i->show);
                $out['effort'] = 'low';
            }

            return $out;
        }
        $byNumber = $can->manual && $i->budget !== null && $i->mode !== 'adaptive';
        if ($can->adaptive and !$byNumber) {
            $e = $i->effort;
            if ($e === '' and $i->budget !== null) {
                $e = Intent::effortFor($i->budget);
            }
            if ($e === '' and $i->mode === 'on') {
                $e = $can->usual;
            }
            $out['effort'] = $can->fit($e);
            if ($i->mode !== '') {
                $out['thinking'] = self::object('adaptive', null, $i->show);
                $out['narrow'] = !$can->strict;
            }

            return $out;
        }
        if ($i->mode === 'adaptive' and $i->effort === '') {
            $i->effort = $can->usual;
        }
        $out['effort'] = $can->fit($i->effort);
        if ($i->mode === '') {
            return $out;
        }
        $wanted = min($i->budget ?? -1, 1000000000);
        if ($out['most'] <= 1024) {
            $out['most'] = max(1280, $wanted + 1);
        } elseif (!$chosen) {
            $out['most'] = max($out['most'], $wanted + 1);
        }
        if ($wanted >= 0) {
            $budget = max($wanted, 1024);
        } else {
            $whole = (int) ($share * 100 + 0.5);
            $percent = match ($i->effort) {
                'minimal' => 5,
                'low' => 20,
                'medium' => 50,
                'high' => 80,
                'xhigh', 'max' => 95,
                default => $whole <= 0 ? 80 : min($whole, 99)
            };
            $budget = max(intdiv($out['most'] * $percent, 100), 1024);
        }
        $out['thinking'] = self::object('enabled', min($budget, $out['most'] - 1), $i->show);
        $out['narrow'] = true;

        return $out;
    }

    /**
     * Việc một model Claude tự làm khi yêu cầu nói ít, để model của hãng khác làm theo
     */
    public static function like(string $model, Intent $i): Intent
    {
        $can = self::can($model);
        $out = clone $i;
        if (!$i->isStrong()) {
            if (!$can->byItself) {
                return $i;
            }
            $out->mode = 'adaptive';
            $out->effort = $can->usual;
        } elseif ($i->effort === '' and $i->budget === null) {
            $out->effort = $can->usual;
        }

        return $out;
    }
}
