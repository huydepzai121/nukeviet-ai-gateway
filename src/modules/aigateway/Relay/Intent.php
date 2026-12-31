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
 * Model cần suy nghĩ nhiều hay ít: đọc từ yêu cầu ở cả ba định dạng hoặc từ phần đuôi của tên model
 */
final class Intent
{
    public const EFFORTS = ['none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max'];

    /**
     * @param string    $mode   on, adaptive, off hoặc rỗng khi không nói gì
     * @param string    $effort Một trong EFFORTS hoặc rỗng
     * @param int|null  $budget Số token được dùng để nghĩ: 0 là không nghĩ, -1 là để model tự quyết
     * @param bool|null $show   Có trả phần suy nghĩ về hay không
     * @param bool      $named  Tên model yêu cầu chứ không phải thân yêu cầu
     */
    public function __construct(public string $mode = '', public string $effort = '', public ?int $budget = null, public ?bool $show = null, public bool $named = false)
    {
    }

    public static function ofEffort(string $effort): self
    {
        return new self($effort === '' ? '' : ($effort === 'none' ? 'off' : 'on'), $effort);
    }

    /**
     * @return string|null Mức suy nghĩ theo tên, null khi là từ không ai biết
     */
    public static function effort(string $word): ?string
    {
        $word = strtolower(trim($word));

        return $word === '' || in_array($word, self::EFFORTS, true) ? $word : null;
    }

    public static function effortFor(int $budget): string
    {
        return $budget === 0 ? 'none' : ($budget < 0 ? 'high' : ($budget <= 1024 ? 'low' : ($budget <= 8192 ? 'medium' : 'high')));
    }

    public function isStrong(): bool
    {
        return $this->mode !== '' || $this->effort !== '' || $this->budget !== null;
    }

    public function isEmpty(): bool
    {
        return !$this->isStrong() && $this->show === null;
    }

    public function isOff(): bool
    {
        return $this->mode === 'off' || $this->effort === 'none';
    }

    /**
     * Gỡ mâu thuẫn: số token thắng chế độ và mức, mức none thắng chế độ
     */
    public function settled(): self
    {
        $out = clone $this;
        if ($this->budget !== null) {
            $out->budget = max($this->budget, -1);
            if ($out->budget === 0) {
                $out->mode = 'off';
                $out->effort = 'none';
            } elseif ($this->isOff()) {
                $out->mode = 'on';
                $out->effort = '';
            } elseif ($this->mode === '') {
                $out->mode = 'on';
            }
        }
        if ($out->effort === 'none') {
            $out->mode = 'off';
        }

        return $out;
    }

    /**
     * Gộp ý của yêu cầu với ý của tên model. Tên thắng, nhưng tên chỉ bật suy nghĩ thì mức vẫn theo yêu cầu
     */
    public function withName(self $name): self
    {
        $a = $this->settled();
        $b = $name->settled();
        if (!$a->isStrong()) {
            $b->show = $a->show ?? $b->show;

            return $b;
        }
        if (!$b->isStrong()) {
            $a->show ??= $b->show;

            return $a;
        }
        $b->show = $a->show ?? $b->show;
        if ($a->isOff() or $b->isOff()) {
            return $b;
        }
        if ($b->mode === 'on' and $a->mode === 'adaptive') {
            $b->mode = 'adaptive';
        }
        if ($b->effort === '' and $b->budget === null) {
            $b->effort = $a->effort;
            $b->budget = $a->budget;
        }

        return $b;
    }

    /**
     * Một từ duy nhất mà OpenAI dùng cho việc này
     */
    public function asEffort(): string
    {
        $a = $this->settled();
        if ($a->mode === 'off') {
            return 'none';
        }
        if ($a->effort !== '') {
            return $a->effort;
        }
        if ($a->budget !== null) {
            return self::effortFor($a->budget);
        }

        return $a->mode === '' ? '' : 'high';
    }

    private static function effortIn(mixed $from, string $name, string &$problem): string
    {
        $word = Field::str($from, $name);
        $effort = self::effort($word);
        if ($effort === null) {
            $problem = 'unsupported reasoning effort: ' . Field::encode($word);
        }

        return $effort ?? '';
    }

    private static function whole(mixed $from, string $name): ?int
    {
        return Field::get($from, $name) === null ? null : Field::int($from, $name);
    }

    /**
     * reasoning_effort, và đối tượng reasoning của OpenRouter
     */
    public static function fromChat(\stdClass $c, string &$problem): self
    {
        $first = self::ofEffort(self::effortIn($c, 'reasoning_effort', $problem));
        $r = Field::get($c, 'reasoning');
        if (!($r instanceof \stdClass)) {
            return $first;
        }
        $more = self::ofEffort(self::effortIn($r, 'effort', $problem));
        $more->budget = self::whole($r, 'max_tokens');
        $on = Field::get($r, 'enabled');
        if ($on === false) {
            $more->effort = 'none';
        } elseif ($on === true and $more->mode === '') {
            $more->mode = 'on';
        }
        $hide = Field::get($r, 'exclude');
        if (is_bool($hide)) {
            $more->show = !$hide;
        }
        $a = $first->settled();
        $b = $more->settled();
        if (!$a->isStrong()) {
            return $b;
        }
        $a->show ??= $b->show;
        if ($a->isOff() or $b->isOff()) {
            return $a;
        }
        $a->budget ??= $b->budget;

        return $a->settled();
    }

    /**
     * thinking và output_config.effort của Claude
     */
    public static function fromClaude(\stdClass $c, string &$problem): self
    {
        $out = new self();
        $t = Field::get($c, 'thinking');
        if ($t instanceof \stdClass) {
            $out->mode = match (Field::str($t, 'type')) {
                'adaptive' => 'adaptive',
                'disabled' => 'off',
                default => 'on'
            };
            $out->budget = self::whole($t, 'budget_tokens');
            $out->show = match (Field::str($t, 'display')) {
                'summarized' => true,
                'omitted' => false,
                default => null
            };
        }
        $o = Field::get($c, 'output_config');
        if ($o instanceof \stdClass and $out->mode !== 'off') {
            $out->effort = self::effortIn($o, 'effort', $problem);
        }

        return $out->settled();
    }

    /**
     * thinkingConfig của Gemini, đưa vào phần generationConfig
     */
    public static function fromGemini(mixed $g, string &$problem): self
    {
        $t = Field::either($g, 'thinkingConfig', 'thinking_config');
        if (!($t instanceof \stdClass)) {
            return new self();
        }
        $out = self::ofEffort(self::effortIn($t, Field::has($t, 'thinkingLevel') ? 'thinkingLevel' : 'thinking_level', $problem));
        $out->budget = self::whole($t, 'thinkingBudget') ?? self::whole($t, 'thinking_budget');
        foreach (['includeThoughts', 'include_thoughts'] as $name) {
            if (is_bool(Field::get($t, $name))) {
                $out->show = Field::get($t, $name);
            }
        }

        return $out->settled();
    }

    /**
     * Phần sau dấu gạch chéo cuối của tên model
     */
    public static function last(string $name): string
    {
        $at = strrpos($name, '/');

        return $at === false ? $name : substr($name, $at + 1);
    }

    /**
     * @param string[] $list
     */
    public static function startsAny(string $name, array $list): bool
    {
        foreach ($list as $p) {
            if (str_starts_with($name, $p)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tách tên như gpt-5-high, claude-opus-4-6-thinking hay gemini-2.5-pro-thinking-1024 thành model và mức suy nghĩ
     *
     * @return array{0: string, 1: self}|null null khi tên không yêu cầu gì
     */
    public static function splitName(string $name, bool $claudeOn, bool $geminiOn): ?array
    {
        $bare = self::last($name);
        $claude = str_starts_with($bare, 'claude-');
        // DeepSeek V4 có đuôi -none, -low và -max
        if (preg_match('/^(deepseek-flash|deepseek-v4-.+)-(none|low|max)$/D', $name, $m)) {
            $out = self::ofEffort($m[2]);
            $out->named = true;

            return [$m[1], $out];
        }
        if (!$claude and !str_starts_with($bare, 'gemini-')) {
            // gpt-5.1-codex-max là tên thật của một model
            if (!preg_match('/^(gpt-|o[1-9])/', $bare) or $bare === 'gpt-5.1-codex-max' or ($cut = self::cutEffort($name)) === null) {
                return null;
            }
            $left = self::last($cut[0]);
            if ($left === 'gpt' or strlen($left) < 2) {
                return null;
            }
            $out = self::ofEffort($cut[1]);
            $out->named = true;

            return [$cut[0], $out];
        }
        if (!($claude ? $claudeOn : $geminiOn)) {
            return null;
        }
        $at = strrpos($name, '-thinking-');
        if ($at !== false) {
            $budget = substr($name, $at + 10);

            return preg_match('/^-?\d{1,18}$/', $budget) ? [substr($name, 0, $at), new self('', '', (int) $budget, true, true)] : null;
        }
        if (str_ends_with($name, '-nothinking')) {
            return [substr($name, 0, -11), new self('off', 'none', null, null, true)];
        }
        if (str_ends_with($name, '-thinking')) {
            return [substr($name, 0, -9), new self('on', '', null, true, true)];
        }
        $cut = self::cutEffort($name);
        if ($cut === null or in_array(self::last($cut[0]), ['claude', 'gemini'], true)) {
            return null;
        }
        $out = self::ofEffort($cut[1]);
        $out->named = true;
        $out->show = $cut[1] === 'none' ? null : true;

        return [$cut[0], $out];
    }

    private static function cutEffort(string $name): ?array
    {
        return preg_match('/^(.*)-(max|xhigh|high|medium|low|minimal|none)$/sD', $name, $m) ? [$m[1], $m[2]] : null;
    }
}
