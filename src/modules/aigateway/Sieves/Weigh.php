<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Sieves;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Js\Tree;
use NukeViet\Module\aigateway\Js\Unfit;

/**
 * Cỡ của một yêu cầu và mức suy nghĩ nó xin, đủ để plugin chọn mức suy nghĩ mà không cần đọc nội dung
 */
final class Weigh
{
    private static function letters(?Tree $t): int
    {
        return $t?->isText() ? mb_strlen($t->shown(), 'UTF-8') : 0;
    }

    /**
     * @return array{0: int, 1: bool} Số chữ, và có ảnh hay không
     */
    private static function measure(?Tree $c): array
    {
        if ($c?->isText()) {
            return [self::letters($c), false];
        }
        [$n, $image] = [0, false];
        foreach ($c->v ?? [] as $p) {
            $image = $image || in_array($p->words('type'), ['image_url', 'input_image', 'image'], true);
            $n += self::letters($p->member('text'));
            foreach (['inlineData.mimeType', 'inline_data.mime_type', 'fileData.mimeType', 'file_data.mime_type'] as $path) {
                $image = $image || str_starts_with($p->dig($path)?->shown() ?? '', 'image/');
            }
        }

        return [$n, $image];
    }

    private static function read(string $body): Tree
    {
        try {
            return Tree::read($body);
        } catch (Unfit) {
            return new Tree(Tree::DICT);
        }
    }

    public static function summary(string $body, string $effort): array
    {
        $t = self::read($body);
        [$messages, $last, $total, $tools, $images] = [0, 0, 0, 0, false];
        $list = $t->member('messages') ?? $t->member('contents') ?? $t->member('input') ?? new Tree();
        $inside = $t->member('messages') === null && $t->member('contents') !== null ? 'parts' : 'content';
        if ($list->isText()) {
            $messages = 1;
            $last = $total = self::letters($list);
        }
        foreach ($list->shape === Tree::LIST ? $list->v : [] as $m) {
            ++$messages;
            [$n, $image] = self::measure($m->member($inside));
            $total += $n;
            $images = $images || $image;
            $m->words('role') === 'user' && $last = $n;
        }
        foreach (['system', 'instructions', 'systemInstruction.parts', 'system_instruction.parts'] as $path) {
            $total += self::measure($t->dig($path))[0];
        }
        foreach ($t->member('tools')->v ?? [] as $one) {
            $d = $one->member('functionDeclarations') ?? $one->member('function_declarations');
            $tools += $d?->shape === Tree::LIST ? count($d->v) : 1;
        }

        return ['messageCount' => $messages, 'toolCount' => $tools, 'lastUserTextLength' => $last, 'totalTextLength' => $total, 'hasImages' => $images, 'reasoningEffort' => $effort];
    }

    private static function byBudget(Tree $v): string
    {
        if (!$v->isNumber()) {
            return '';
        }
        $n = (float) $v->raw;

        return $n === 0.0 ? 'none' : ($n < 0 || $n > 8192 ? 'high' : ($n <= 1024 ? 'low' : 'medium'));
    }

    /**
     * Mức suy nghĩ mà yêu cầu xin, rỗng khi không nói gì
     */
    public static function effort(string $format, string $body): string
    {
        $t = self::read($body);
        $at = function (string $path) use ($t) {
            $v = $t->dig($path);

            return $v?->isText() ? trim($v->shown()) : '';
        };
        if ($format === 'openai') {
            $own = $at('reasoning_effort');
            if ($own !== '') {
                return $own;
            }
            $on = $t->dig('reasoning.enabled');
            if ($on !== null and $on->raw !== 'true') {
                return $on->raw === 'false' ? 'none' : '';
            }
            $budget = $t->dig('reasoning.max_tokens');

            return $at('reasoning.effort') ?: ($budget !== null ? self::byBudget($budget) : ($on !== null ? 'high' : ''));
        }
        if ($format === 'openai_responses') {
            return $at('reasoning.effort');
        }
        if ($format === 'claude') {
            $own = $at('output_config.effort');
            $kind = $at('thinking.type');
            if ($own !== '' or $kind === 'disabled') {
                return $own ?: 'none';
            }
            $budget = $t->dig('thinking.budget_tokens');

            return $budget !== null ? self::byBudget($budget) : ($kind === 'enabled' || $kind === 'adaptive' ? 'high' : '');
        }
        if ($format === 'gemini') {
            foreach ([['generationConfig.thinkingConfig.thinkingLevel', 'generationConfig.thinkingConfig.thinkingBudget'], ['generation_config.thinking_config.thinking_level', 'generation_config.thinking_config.thinking_budget']] as [$level, $tokens]) {
                $budget = $t->dig($tokens);
                if ($at($level) !== '' or $budget !== null) {
                    return $at($level) ?: self::byBudget($budget);
                }
            }
        }

        return '';
    }
}
