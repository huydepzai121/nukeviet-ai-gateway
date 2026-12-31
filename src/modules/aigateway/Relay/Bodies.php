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
 * Viết lại thân yêu cầu cho một kênh: đổi tên model, mức suy nghĩ và giới hạn theo cách kênh hiểu, giữ nguyên phần còn lại
 */
final class Bodies
{
    public const BAD = 'The request body is not a valid chat request';

    /**
     * Bản sao của $c bỏ các trường trong $drop và thêm $more
     */
    private static function refit(\stdClass $c, array $drop, array $more): \stdClass
    {
        $out = clone $c;
        foreach ($drop as $name) {
            unset($out->{$name});
        }
        foreach ($more as $name => $value) {
            $out->{$name} = $value;
        }

        return $out;
    }

    /**
     * Cách viết yêu cầu cho $model, theo cài đặt Claude, Gemini và phần đuôi của tên
     */
    public static function manner(Core $core, string $to, string $model, bool $stream): Manner
    {
        $o = $core->options;
        $m = new Manner($model, $stream);
        if ($to === Ask::CLAUDE) {
            $table = $o->json('claude.default_max_tokens');
            $m->claudeMax = (int) ($table[$model] ?? $table['default'] ?? 8192);
            $m->share = $o->float('claude.thinking_adapter_budget_tokens_percentage');
        } elseif ($to === Ask::GEMINI) {
            $m->pictures = in_array($model, $o->json('gemini.supported_imagine_models'), true);
            $m->safety = $o->json('gemini.safety_settings');
            $m->signCalls = $o->on('gemini.function_call_thought_signature_enabled');
            $m->keepAnswerIds = !$o->on('gemini.remove_function_response_id_enabled');
            $m->share = $o->float('gemini.thinking_adapter_budget_tokens_percentage');
        }
        $named = $core->names->split($model);
        // Một cổng khác đứng sau kênh dạng OpenAI tự hiểu tên kiểu claude-...-thinking
        if ($named !== null and ($to !== Ask::OPENAI or (!str_contains($named[0], 'claude-') and !str_contains($named[0], 'gemini-')) or str_contains($model, '@'))) {
            [$m->model, $m->think] = $named;
        }

        return $m;
    }

    /**
     * Yêu cầu dạng OpenAI cho kênh dạng OpenAI: suy nghĩ và giới hạn viết bằng từ mà model biết
     *
     * @param string $problem Chỗ sai trong yêu cầu, nói cho bên gọi
     */
    public static function reasoned(\stdClass $c, string $path, Manner $m, int $type, string &$problem): string
    {
        $drop = ['model', 'group'];
        $more = ['model' => $m->model];
        if ($path === '/v1/responses') {
            if ($m->think->isStrong()) {
                $old = Field::get($c, 'reasoning');
                $more['reasoning'] = self::refit($old instanceof \stdClass ? $old : new \stdClass(), ['effort'], ['effort' => $m->think->asEffort()]);
            }

            return Field::encode(self::refit($c, $drop, $more));
        }
        $effort = Intent::effort(Field::str($c, 'reasoning_effort')) ?? '';
        if ($m->router or Field::has($c, 'reasoning') or $m->think->isStrong()) {
            $think = Intent::fromChat($c, $problem)->withName($m->think);
            if ($problem !== '') {
                return '';
            }
            $effort = $think->asEffort();
            if ($m->router) {
                $drop[] = 'reasoning_effort';
                $thought = ChatWords::router($think);
                if ($thought !== null) {
                    $more['reasoning'] = $thought;
                }
            } else {
                // OpenAI và Azure từ chối đối tượng mà nơi khác nhận
                if ($type === 1 or $type === 3) {
                    $drop[] = 'reasoning';
                }
                if ($type === 43 and $m->think->isStrong()) {
                    // DeepSeek có công tắc riêng, mức chỉ gửi khi được nêu
                    $t = $m->think->settled();
                    $more['thinking'] = ['type' => $t->mode === 'off' ? 'disabled' : 'enabled'];
                    $effort = $t->mode === 'off' || ($t->effort === '' && $t->budget === null) ? '' : $effort;
                    $drop[] = 'reasoning_effort';
                }
                if ($effort !== '') {
                    $more['reasoning_effort'] = $effort;
                }
            }
        }
        if ($m->router and !Field::has($c, 'usage')) {
            $more['usage'] = ['include' => true];
        }
        ['newLimit' => $newLimit, 'developer' => $developer, 'temperature' => $temperature, 'topP' => $topP] = ChatWords::can($m->model, $effort);
        $most = Field::int($c, 'max_tokens');
        if ($newLimit and Field::int($c, 'max_completion_tokens') === 0 and $most > 0) {
            array_push($drop, 'max_tokens', 'max_completion_tokens');
            $more['max_completion_tokens'] = $most;
        }
        if (!$temperature) {
            $drop[] = 'temperature';
        }
        if (!$topP) {
            array_push($drop, 'top_p', 'logprobs', 'top_logprobs');
        }
        if ($developer and is_array(Field::get($c, 'messages'))) {
            $list = $c->messages;
            if (Field::str($list[0] ?? null, 'role') === 'system') {
                $list[0] = self::refit($list[0], [], ['role' => 'developer']);
            }
            $more['messages'] = $list;
        }
        if ($m->stream) {
            $more['stream_options'] = ['include_usage' => true];
        }

        return Field::encode(self::refit($c, $drop, $more));
    }

    /**
     * Yêu cầu dạng OpenAI cho các đường dẫn khác, chỉ đổi tên model
     */
    public static function renamed(\stdClass $c, string $model, bool $stream, bool $playground): string
    {
        return Field::encode(self::refit($c, $playground ? ['group'] : [], ['model' => $model] + ($stream ? ['stream_options' => ['include_usage' => true]] : [])));
    }

    /**
     * Yêu cầu dạng Claude cho kênh Claude. Chỉ tên model nói về suy nghĩ mới làm đổi nhiều hơn cái tên
     */
    public static function claude(\stdClass $c, Manner $m): string
    {
        if (!$m->think->isStrong()) {
            return Field::encode(self::refit($c, [], ['model' => $m->model]));
        }
        $ignored = '';
        $think = Intent::fromClaude($c, $ignored)->withName($m->think);
        $asked = Field::int($c, 'max_tokens');
        ['thinking' => $thinking, 'effort' => $effort, 'most' => $most, 'strict' => $strict, 'narrow' => $narrow] = ClaudeWords::thought($m->model, $think, $asked > 0 ? $asked : $m->claudeMax, $asked > 0, $m->share);
        $drop = ['thinking', 'output_config'];
        $more = ['model' => $m->model, 'max_tokens' => $most];
        if ($thinking !== null) {
            $more['thinking'] = $thinking;
        }
        $old = Field::get($c, 'output_config');
        $config = self::refit($old instanceof \stdClass ? $old : new \stdClass(), ['effort'], $effort === '' ? [] : ['effort' => $effort]);
        if ((array) $config) {
            $more['output_config'] = $config;
        }
        if ($strict or $narrow) {
            array_push($drop, 'temperature', 'top_k');
            $p = Field::num($c, 'top_p') ?? 1.0;
            if ($strict or $p < 0.95 or $p > 1.0) {
                $drop[] = 'top_p';
            }
        }

        return Field::encode(self::refit($c, $drop, $more));
    }

    /**
     * Yêu cầu dạng Gemini cho kênh Gemini, chỉ đổi khi tên model nói về suy nghĩ
     */
    public static function gemini(\stdClass $c, string $raw, Manner $m): string
    {
        if (!$m->think->isStrong()) {
            return $raw;
        }
        $ignored = '';
        $g = Field::either($c, 'generationConfig', 'generation_config');
        $g = $g instanceof \stdClass ? $g : new \stdClass();
        $thought = GeminiWords::thought($m->model, Intent::fromGemini($g, $ignored)->withName($m->think), Field::int($g, 'maxOutputTokens'), $m->share);

        return Field::encode(self::refit($c, ['generation_config'], ['generationConfig' => self::refit($g, ['thinkingConfig', 'thinking_config'], $thought === null ? [] : ['thinkingConfig' => $thought])]));
    }

    /**
     * Khoảng một token cho mỗi bốn byte chữ. Ảnh và phần khác không tính
     */
    public static function guess(\stdClass $c): int
    {
        if (Field::has($c, 'input')) {
            return intdiv(strlen(Field::encode($c->input)), 4) + 1;
        }
        $list = Field::get($c, 'messages');
        if (!is_array($list)) {
            return 0;
        }
        $bytes = 0;
        foreach ($list as $m) {
            $content = Field::get($m, 'content');
            if (is_string($content)) {
                $bytes += strlen($content);
            } elseif (is_array($content)) {
                foreach ($content as $part) {
                    $bytes += strlen(Field::str($part, 'text'));
                }
            }
        }

        return intdiv($bytes, 4) + 1;
    }
}
