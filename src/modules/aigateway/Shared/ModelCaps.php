<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Khả năng đọc ảnh, PDF, âm thanh, video của model, suy ra từ tên.
 * Dữ liệu và thứ tự tra cứu chuyển từ 9Router v0.6.5 (open-sse/providers/capabilities.js, visionPatterns.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class ModelCaps
{
    public const KEYS = ['vision', 'pdf', 'audioInput', 'videoInput'];

    /**
     * Khớp đúng tên model
     */
    private const EXACT = [
        'sensenova-6.8-flash-lite' => ['vision'],
        'claude-fable-5-2' => ['vision', 'pdf'],
        'claude-fable-5-1' => ['vision', 'pdf'],
        'claude-haiku-5-5' => ['vision', 'pdf'],
        'claude-opus-5.5' => ['vision', 'pdf'],
        'claude-opus-5.5-thinking' => ['vision', 'pdf'],
        'claude-opus-5.5-agentic' => ['vision', 'pdf'],
        'claude-opus-5.5-thinking-agentic' => ['vision', 'pdf'],
        'claude-sonnet-5.5' => ['vision', 'pdf'],
        'claude-opus-5-6' => ['vision', 'pdf'],
        'claude-sonnet-5-6' => ['vision', 'pdf'],
        'claude-opus-5-5' => ['vision', 'pdf'],
        'claude-opus-5-5-thinking' => ['vision', 'pdf'],
        'claude-opus-5-5-max' => ['vision', 'pdf'],
        'claude-opus-5-5-high' => ['vision', 'pdf'],
        'claude-opus-5-5-medium' => ['vision', 'pdf'],
        'claude-opus-5-5-low' => ['vision', 'pdf'],
        'claude-opus-5' => ['vision', 'pdf'],
        'claude-opus-5-thinking' => ['vision', 'pdf'],
        'claude-opus-5-agentic' => ['vision', 'pdf'],
        'claude-opus-5-thinking-agentic' => ['vision', 'pdf'],
        'claude-opus-4.6' => ['vision', 'pdf'],
        'claude-opus-4.7' => ['vision', 'pdf'],
        'claude-opus-4-7' => ['vision', 'pdf'],
        'claude-opus-4.8' => ['vision', 'pdf'],
        'claude-opus-4-6' => ['vision', 'pdf'],
        'claude-opus-4-8' => ['vision', 'pdf'],
        'claude-opus-4.8-thinking' => ['vision', 'pdf'],
        'claude-opus-4-8-thinking' => ['vision', 'pdf'],
        'claude-sonnet-4.6' => ['vision', 'pdf'],
        'claude-sonnet-4-6' => ['vision', 'pdf'],
        'claude-sonnet-5-5' => ['vision', 'pdf'],
        'claude-sonnet-5-5-thinking' => ['vision', 'pdf'],
        'claude-sonnet-5-5-max' => ['vision', 'pdf'],
        'claude-sonnet-5-5-high' => ['vision', 'pdf'],
        'claude-sonnet-5-5-medium' => ['vision', 'pdf'],
        'claude-sonnet-5-5-low' => ['vision', 'pdf'],
        'claude-sonnet-5' => ['vision', 'pdf'],
        'claude-sonnet-5-thinking' => ['vision', 'pdf'],
        'claude-sonnet-5-agentic' => ['vision', 'pdf'],
        'claude-sonnet-5-thinking-agentic' => ['vision', 'pdf'],
        'gpt-image-1' => [],
        'glm-5.3-flash' => ['vision', 'pdf', 'videoInput'],
        'glm-4.6v' => ['vision', 'videoInput'],
        'glm-4.5v' => ['vision', 'videoInput'],
        'glm-5.2' => [],
        'glm-5.3-flash-free' => ['vision', 'pdf', 'videoInput'],
        'deepseek-v4-flash-vision-exp' => ['vision'],
        'deepseek-v4.1-flash' => ['vision'],
        'deepseek-v4-1-flash' => ['vision'],
        'deepseek-flash' => ['vision'],
        'vision-model' => ['vision'],
        'coder-model' => [],
        'kimi-k3' => ['vision', 'videoInput'],
        'k3' => ['vision', 'videoInput'],
        'kimi-k3.1-pro' => ['vision', 'videoInput'],
        'k3.1-pro' => ['vision', 'videoInput'],
        'k3.1-pro-highspeed' => ['vision', 'videoInput'],
        'kimi-for-coding' => ['vision', 'videoInput'],
        'kimi-for-coding-highspeed' => ['vision', 'videoInput'],
        'kimi-k2.7-code' => ['vision', 'videoInput'],
        'kimi-k2.7-code-highspeed' => ['vision', 'videoInput'],
        'muse-spark-1.2-contributor-free' => ['vision'],
        'muse-spark-1.3-contributor-free' => ['vision'],
        'union-alpha' => ['vision'],
        'space-bunny-free' => ['vision', 'videoInput'],
        'space-bunny' => ['vision', 'videoInput'],
        'big-pickle' => [],
        'exo-free' => ['vision'],
        'fledge-alpha-free' => ['vision'],
        'longcat-2.0' => [],
        'longcat-2.0-free' => [],
        'longcat-2.5-preview-free' => ['vision'],
        'north-mini-code-free' => [],
        'ring-2.6-1t-free' => [],
        'x-preview-f-free' => ['vision', 'videoInput'],
        'longcat-2.5-free' => [],
        'iceman-free' => [],
        'inkling-2-small-free' => [],
        'beam-free' => [],
        'flint-40b-free' => [],
        'nemotron-3.5-super-vl-free' => [],
        'jev-1.13-free' => [],
        'nemotron-3.5-lightning-free' => [],
        'hy4-flash-free' => [],
        'tidepool-alpha-free' => []
    ];

    /**
     * Khớp theo mẫu, mẫu đầu tiên khớp được dùng
     */
    private const PATTERNS = [
        '*claude*opus-5*' => ['vision', 'pdf'],
        '*claude*sonnet-5*' => ['vision', 'pdf'],
        '*claude*opus-4.6*' => ['vision', 'pdf'],
        '*claude*opus-4.7*' => ['vision', 'pdf'],
        '*claude*opus-4.8*' => ['vision', 'pdf'],
        '*claude*sonnet-4.6*' => ['vision', 'pdf'],
        '*claude*sonnet-4.7*' => ['vision', 'pdf'],
        '*claude*haiku-5*' => ['vision', 'pdf'],
        '*claude*haiku-4*' => ['vision', 'pdf'],
        '*claude*opus-4*' => ['vision', 'pdf'],
        '*claude*sonnet-4*' => ['vision', 'pdf'],
        '*claude*haiku*' => ['vision'],
        '*claude*opus*' => ['vision'],
        '*claude*sonnet*' => ['vision'],
        '*claude*fable*' => ['vision', 'pdf'],
        '*claude*mythos*' => ['vision', 'pdf'],
        '*claude-3*' => ['vision'],
        '*claude*' => ['vision'],
        '*gemini*image*' => ['vision'],
        '*gemini-4-hydrogen*' => ['vision', 'pdf', 'audioInput', 'videoInput'],
        '*gemini-helium*' => ['vision', 'pdf', 'audioInput', 'videoInput'],
        '*gemini-4*' => ['vision', 'audioInput', 'videoInput'],
        '*gemini-3.8*' => ['vision', 'audioInput', 'videoInput'],
        '*gemini-3.7*' => ['vision', 'audioInput', 'videoInput'],
        '*gemini-3*pro*' => ['vision', 'audioInput', 'videoInput'],
        '*gemini-3*' => ['vision', 'audioInput', 'videoInput'],
        '*gemini-2.5*' => ['vision', 'audioInput', 'videoInput'],
        '*gemini-2*' => ['vision', 'audioInput', 'videoInput'],
        '*gemini*' => ['vision'],
        '*gemma*' => ['vision'],
        '*nanobanana*' => ['vision'],
        '*gpt-6*image*' => [],
        '*gpt-6*' => ['vision'],
        '*gpt-5*image*' => [],
        '*gpt-5*codex*' => [],
        '*gpt-5.4-mini*' => ['vision'],
        '*gpt-5.4-nano*' => ['vision'],
        '*gpt-5.4*' => ['vision'],
        '*gpt-5.5*' => ['vision'],
        '*gpt-5.6*' => ['vision'],
        '*gpt-5*' => ['vision'],
        '*gpt-4o*' => ['vision'],
        '*gpt-4.1*' => ['vision'],
        '*gpt-4-turbo*' => ['vision'],
        '*gpt-4*' => [],
        '*gpt-3.5*' => [],
        '*gpt-oss*' => [],
        '*o1-mini*' => [],
        '*o1*' => ['vision'],
        '*o3*' => ['vision'],
        '*o4*' => ['vision'],
        '*grok*image*' => [],
        '*grok-code*' => [],
        '*grok-4.7*' => ['vision'],
        '*grok-4.6*' => ['vision'],
        '*grok-4.5*' => ['vision'],
        '*grok-4*' => ['vision'],
        '*grok-3*' => ['vision'],
        '*grok*' => ['vision'],
        '*qwen*vl*' => ['vision'],
        '*qwen*omni*' => ['vision', 'audioInput', 'videoInput'],
        '*qwen*coder*' => [],
        '*qwen*max*' => ['vision'],
        '*qwen3.5*' => ['vision', 'videoInput'],
        '*qwen3.6*' => ['vision', 'videoInput'],
        '*qwen3.7*' => ['vision', 'videoInput'],
        '*qwen*plus*' => ['vision'],
        '*qwen*235b*' => [],
        '*qwq*' => [],
        '*qwen*' => [],
        '*kimi*k3*' => ['vision', 'videoInput'],
        '*kimi*for-coding*' => ['vision', 'videoInput'],
        '*kimi*k2.7*code*' => ['vision', 'videoInput'],
        '*kimi*k2*' => ['vision'],
        '*kimi*' => [],
        '*glm-5.4*' => ['vision', 'pdf', 'videoInput'],
        '*glm-5.3*' => [],
        '*glm-5.2*' => [],
        '*glm-5*' => [],
        '*glm-4.7*' => [],
        '*glm-4*' => [],
        '*glm*' => [],
        '*deepseek-v4.*' => ['vision'],
        '*deepseek-v4-1*' => ['vision'],
        '*deepseek-v41*' => ['vision'],
        '*deepseek-v4*' => [],
        '*reasoner*' => [],
        '*deepseek-r*' => [],
        '*deepseek-chat*' => [],
        '*deepseek*' => [],
        '*minimax*image*' => [],
        '*minimax-m3*' => ['vision'],
        '*minimax-m2.7*' => ['vision'],
        '*minimax-m2.5*' => ['vision'],
        '*minimax*' => [],
        '*mimo*v2.6*' => ['vision', 'audioInput', 'videoInput'],
        '*mimo*v2.5*' => ['vision', 'audioInput', 'videoInput'],
        '*mimo*omni*' => ['vision', 'audioInput'],
        '*mimo*' => ['vision'],
        '*llama-4*' => ['vision'],
        '*llama*' => [],
        '*codestral*' => [],
        '*mistral-large*' => ['vision'],
        '*mistral*' => [],
        '*command-a-vision*' => ['vision'],
        '*command*' => [],
        '*sonar*' => [],
        '*pplx*' => [],
        '*perplexity*' => [],
        '*laguna-s-2.1*free*' => [],
        '*laguna-s-2.1*' => [],
        '*laguna*' => [],
        '*muse*ember*' => ['vision', 'pdf', 'videoInput'],
        '*muse*spark*' => ['vision'],
        '*hunyuan*' => [],
        'hy3*' => [],
        '*step-*' => [],
        '*nemotron*' => [],
        '*ling-*' => []
    ];

    // Model sinh ảnh, giọng nói... cũng chứa các từ này nhưng không đọc được ảnh
    private const NOT_VISION = '#(^|[-_/:.])(image|img)([-_/:.]|$)|stable-image|gen[0-9]_image|nanobanana|imagine|t2v|i2v|flux|dall|sdxl|diffusion|embed|rerank|guard|moderation|tts|stt|whisper|voice|speech|audio#i';

    private const VISION_NAME = '#(^|[-_/:.])(vision|vl|vlm|multimodal|omni|visual)([-_/:.]|$)|[0-9]\.[0-9]+v([-_/:.]|$)|(^|[-_/:.])glm-[0-9]+v([-_/:.]|$)|(^|[-_/:.])(llava|pixtral|internvl|cogvlm|minicpm-v|moondream|idefics|fuyu)#i';

    private static array $cache = [];
    /** Model có dòng riêng trong bảng */
    private static array $listed = [];

    /**
     * Danh sách khả năng của model
     *
     * @return string[]
     */
    public static function of(string $model): array
    {
        return self::$cache[$model] ??= self::resolve($model);
    }

    private static function resolve(string $model): array
    {
        if ($model === '') {
            return [];
        }
        $slash = strrpos($model, '/');
        $base = $slash === false ? $model : substr($model, $slash + 1);
        $normalized = preg_replace('/^glm-(\d+)-(\d+)(?=-|$)/i', 'glm-$1.$2', $base);
        $caps = self::EXACT[$base] ?? (self::EXACT[$model] ?? (self::EXACT[$normalized] ?? null));
        if ($caps === null) {
            $spaced = preg_replace('/[\s_]+/', '-', $normalized);
            foreach (self::PATTERNS as $pattern => $list) {
                $regex = '#^' . str_replace('\*', '.*', preg_quote((string) $pattern, '#')) . '$#i';
                if (preg_match($regex, $normalized) or preg_match($regex, $model) or preg_match($regex, $spaced)) {
                    $caps = $list;
                    break;
                }
            }
        }
        if ($caps !== null) {
            self::$listed[$model] = true;
        }
        $caps ??= [];
        if (!in_array('vision', $caps, true) and !preg_match(self::NOT_VISION, $model) and preg_match(self::VISION_NAME, $model)) {
            $caps[] = 'vision';
        }

        return $caps;
    }

    /**
     * Model có trong bảng khả năng, hoặc tên cho biết nó đọc được ảnh
     */
    public static function known(string $model): bool
    {
        return self::of($model) !== [] || isset(self::$listed[$model]);
    }

    /**
     * Model đọc được mọi loại dữ liệu request cần không
     */
    public static function supports(string $model, array $required): bool
    {
        return array_diff($required, self::of($model)) === [];
    }
}
