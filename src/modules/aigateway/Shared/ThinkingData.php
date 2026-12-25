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
 * Cách bật suy nghĩ và giới hạn của từng model, chuyển từ 9Router v0.6.5
 * (open-sse/providers/capabilities.js, thinkingLevels.js). Chỉ ghi phần khác mặc định.
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class ThinkingData
{
    public const PROVIDER = [
        'muse' => [
            'muse-ember-1.1' => ['r' => true, 'f' => 'openai-responses', 'off' => false, 'levels' => ['minimal', 'low', 'medium', 'high', 'xhigh', 'max'], 'max' => 524288, 'ctx' => 1048576],
            'muse-ember-1.0' => ['r' => true, 'f' => 'openai-responses', 'off' => false, 'levels' => ['minimal', 'low', 'medium', 'high', 'xhigh', 'max'], 'max' => 524288, 'ctx' => 1048576],
            'muse-wonder-1.0' => ['r' => true, 'f' => 'openai-responses', 'off' => false, 'levels' => ['minimal', 'low', 'medium', 'high', 'xhigh', 'max'], 'max' => 131072, 'ctx' => 1048576]
        ],
        'opencode-zen' => [
            'deepseek-v4.1-flash-fast' => ['r' => true, 'f' => 'openai', 'levels' => ['none', 'low', 'high', 'max'], 'max' => 384000, 'ctx' => 1000000],
            'glm-5.3-fast' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'high', 'max'], 'max' => 131072, 'ctx' => 1000000],
            'kimi-k3.1-pro-fast' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'high', 'max'], 'max' => 1048576, 'ctx' => 1048576],
            'gpt-6.3-astra' => ['r' => true, 'f' => 'openai-responses', 'off' => false, 'levels' => ['low', 'medium', 'high', 'xhigh', 'max'], 'max' => 128000, 'ctx' => 1050000],
            'muse-ember-1.1' => ['r' => true, 'f' => 'openai-responses', 'off' => false, 'levels' => ['minimal', 'low', 'medium', 'high', 'xhigh', 'max'], 'max' => 270000, 'ctx' => 1048576],
            'grok-4.7' => ['r' => true, 'f' => 'openai-responses', 'off' => false, 'levels' => ['low', 'medium', 'high', 'xhigh'], 'max' => 500000, 'ctx' => 500000],
            'amazon-ergo-1.0' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'medium', 'high', 'xhigh', 'max'], 'max' => 131072, 'ctx' => 1048576]
        ],
        'cloudflare-ai' => [
            '@cf/thinkingmachines/inkling-2-small' => ['r' => true, 'f' => 'openai', 'max' => 1048576, 'ctx' => 1048576],
            '@cf/deepseek-ai/deepseek-v4.1-flash-1214' => ['r' => true, 'f' => 'openai', 'max' => 384000, 'ctx' => 1048576]
        ],
        'alicode' => [
            'qwen3.7-plus' => ['r' => true, 'f' => 'qwen', 'max' => 131072, 'ctx' => 1000000],
            'qwen3.6-plus' => ['r' => true, 'f' => 'qwen', 'max' => 65536, 'ctx' => 1000000]
        ],
        'alims-intl' => [
            'qwen4-max' => ['r' => true, 'f' => 'qwen', 'max' => 262144, 'ctx' => 1000000],
            'glm-5.4' => ['r' => true, 'f' => 'zai', 'off' => false, 'effort' => true, 'levels' => ['low', 'high', 'max'], 'max' => 131072, 'ctx' => 1048576],
            'kimi-k3.1-pro' => ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 1048576, 'ctx' => 1048576],
            'deepseek-v4.1-flash-1214' => ['r' => true, 'f' => 'deepseek', 'max' => 393216, 'ctx' => 1000000]
        ],
        'volcengine-ark' => [
            'doubao-seed-2.1-pro' => ['r' => true, 'f' => 'openai', 'max' => 262144, 'ctx' => 1048576],
            'doubao-seed-2.1-lite' => ['r' => true, 'f' => 'openai', 'max' => 262144, 'ctx' => 1048576],
            'glm-5.4' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
            'deepseek-v4.1-flash-1214' => ['r' => true, 'f' => 'openai', 'max' => 393216, 'ctx' => 1048576],
            'kimi-k3.1-pro' => ['r' => true, 'f' => 'openai', 'max' => 1048576, 'ctx' => 1048576]
        ],
        'cerebras' => [
            'inkling-2-small' => ['r' => true, 'f' => 'openai', 'max' => 40960, 'ctx' => 262144],
            'qwen-3.8-27b' => ['r' => true, 'f' => 'openai', 'max' => 40960, 'ctx' => 131072]
        ],
        'groq' => [
            'qwen/qwen3.8-27b' => ['r' => true, 'f' => 'openai', 'max' => 16384, 'ctx' => 131072]
        ],
        'fireworks' => [
            'accounts/fireworks/models/deepseek-v4p1-flash-1214' => ['r' => true, 'f' => 'openai', 'max' => 384000, 'ctx' => 1048576],
            'accounts/fireworks/models/kimi-k3p1-pro' => ['r' => true, 'f' => 'openai', 'max' => 1048576, 'ctx' => 1048576],
            'accounts/fireworks/models/minimax-m3p1-flash' => ['r' => true, 'f' => 'openai', 'max' => 524288, 'ctx' => 1048576]
        ],
        'together' => [
            'deepseek-ai/DeepSeek-V4.1-Flash-1214' => ['r' => true, 'f' => 'openai', 'max' => 384000, 'ctx' => 1048576],
            'stepfun-ai/Step-5' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 1048576],
            'thinkingmachines/Inkling-2-Small' => ['r' => true, 'f' => 'openai', 'max' => 262144, 'ctx' => 1048576],
            'moonshotai/Kimi-K3.1-Pro' => ['r' => true, 'f' => 'openai', 'max' => 1048576, 'ctx' => 1048576],
            'MiniMaxAI/MiniMax-M3.1-Flash' => ['r' => true, 'f' => 'openai', 'max' => 524288, 'ctx' => 1048576]
        ],
        'synthetic' => [
            'hf:Amazon-FMR/Ergo' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'medium', 'high', 'xhigh', 'max'], 'max' => 65536, 'ctx' => 524288],
            'hf:deepseek-ai/DeepSeek-V4.1-Flash-1214' => ['r' => true, 'f' => 'openai', 'levels' => ['none', 'low', 'high', 'xhigh', 'max'], 'max' => 65536, 'ctx' => 524288],
            'hf:moonshotai/Kimi-K3.1-Pro' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'high', 'max'], 'max' => 65536, 'ctx' => 524288]
        ],
        'featherless' => [
            'Amazon-FMR/Ergo' => ['r' => true, 'f' => 'openai', 'max' => 32768, 'ctx' => 262144],
            'deepseek-ai/DeepSeek-V4.1-Flash-1214' => ['r' => true, 'f' => 'openai', 'max' => 32768, 'ctx' => 262144],
            'moonshotai/Kimi-K3.1-Pro' => ['r' => true, 'f' => 'openai', 'ctx' => 262144],
            'Qwen/Qwen4-35B-A3B' => ['r' => true, 'f' => 'openai', 'max' => 32768, 'ctx' => 1048576]
        ],
        'morph' => [
            'morph-ergo' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
            'morph-dsv41flash-1214' => ['r' => true, 'f' => 'openai', 'max' => 1048576, 'ctx' => 1048576],
            'morph-kimik31' => ['r' => true, 'f' => 'openai', 'max' => 1048576, 'ctx' => 1048576],
            'morph-qwen4-35b-a3b' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576]
        ],
        'deeprelay' => [
            'glm-5.4' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['minimal', 'low', 'medium', 'high', 'xhigh', 'max'], 'max' => 131072, 'ctx' => 1048576],
            'deepseek-v4.1-flash-1214' => ['r' => true, 'f' => 'openai', 'levels' => ['none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max'], 'max' => 393216, 'ctx' => 1048576]
        ],
        'runcrate' => [
            'deepseek-ai/DeepSeek-V4.1-Flash-1214' => ['r' => true, 'f' => 'openai', 'max' => 1048576, 'ctx' => 1048576],
            'Qwen/Qwen3.8-27B' => ['r' => true, 'f' => 'openai', 'max' => 235929, 'ctx' => 262144],
            'MiniMaxAI/minimax-m3-1-flash' => ['r' => true, 'f' => 'openai', 'max' => 1000000, 'ctx' => 1000000]
        ],
        'bazaarlink' => [
            'deepseek-v4.1-flash-1214' => ['r' => true, 'f' => 'openai', 'levels' => ['none', 'low', 'high', 'max'], 'max' => 943718, 'ctx' => 1048576],
            'qwen4-35b-a3b' => ['r' => true, 'f' => 'openai', 'levels' => ['none', 'low', 'high', 'xhigh'], 'max' => 65536, 'ctx' => 1048576],
            'qwen4-max' => ['r' => true, 'f' => 'openai', 'levels' => ['none', 'low', 'high', 'xhigh'], 'max' => 131072, 'ctx' => 1000000],
            'kimi-k3.1-pro' => ['r' => true, 'f' => 'openai', 'levels' => ['none', 'low', 'high', 'max'], 'max' => 943718, 'ctx' => 1048576],
            'gpt-6.3-astra' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'medium', 'high', 'xhigh', 'max'], 'max' => 128000, 'ctx' => 1050000],
            'minimax-m3.1-flash' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'medium', 'high', 'xhigh', 'max'], 'max' => 524288, 'ctx' => 1000000]
        ],
        'llm7' => [
            'ergo' => ['r' => true, 'f' => 'openai', 'ctx' => 1000000],
            'glm-5.4' => ['r' => true, 'f' => 'openai', 'ctx' => 1000000],
            'gpt-6.3-astra' => ['r' => true, 'f' => 'openai', 'ctx' => 1050000],
            'kimi-k3.1-pro' => ['r' => true, 'f' => 'openai', 'ctx' => 1000000],
            'minimax-m3.1-flash' => ['r' => true, 'f' => 'openai', 'ctx' => 975000]
        ],
        'kilo-gateway' => [
            'prime-intellect/intellect-4:free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
            'recursive/flint-v1.1:free' => ['r' => true, 'f' => 'openai', 'max' => 235929, 'ctx' => 262144],
            'nvidia/nemotron-3.5-super-vl:free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1000000],
            'nvidia/nemotron-3.5-lightning:free' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 1000000]
        ],
        'minimax' => [
            'MiniMax-M4' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'effort' => true, 'max' => 262144, 'ctx' => 1000000],
            'MiniMax-M4-Highspeed' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'effort' => true, 'max' => 262144, 'ctx' => 1000000],
            'DeepSeek-Flash' => ['r' => true, 'f' => 'claude-adaptive', 'effort' => true, 'max' => 393216, 'ctx' => 1000000]
        ],
        'mistral' => [
            'mistral-5-nano' => ['r' => true, 'f' => 'openai', 'max' => 256000, 'ctx' => 1048576],
            'mistral-5-flash' => ['r' => true, 'f' => 'openai', 'max' => 256000, 'ctx' => 1048576],
            'zai-glm-5-4' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'high', 'max'], 'max' => 128000, 'ctx' => 1048576],
            'mistral-large-latest' => ['ctx' => 1048576],
            'mistral-large-4' => ['ctx' => 1048576],
            'mistral-large-4-0' => ['ctx' => 1048576]
        ],
        'nvidia' => [
            'qwen/qwen4-35b-a3b' => ['r' => true, 'f' => 'openai', 'max' => 1048576, 'ctx' => 1048576],
            'stepfun-ai/step-5-preview' => ['r' => true, 'f' => 'openai', 'max' => 1048576, 'ctx' => 1048576],
            'thinkingmachines/inkling-2-mini' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 1048576],
            'thinkingmachines/inkling-2-small' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
            'nvidia/nemotron-3.5-super-vl-120b-a12b' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
            'moonshotai/kimi-k3.1-pro' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 1048576],
            'z-ai/glm-5.3-flash' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1000000],
            'nvidia/nemotron-3.5-bolt-e4b' => ['max' => 8192, 'ctx' => 128000],
            'nvidia/nemotron-3.5-lightning-30b-a3b' => ['r' => true, 'f' => 'openai', 'max' => 8192, 'ctx' => 128000],
            'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning' => ['r' => true, 'f' => 'openai', 'max' => 8192, 'ctx' => 128000],
            'nvidia/nemotron-3-ultra-550b-a55b' => ['r' => true, 'f' => 'openai', 'max' => 8192, 'ctx' => 1000000],
            'poolside/laguna-xs-2.1' => ['max' => 32000],
            'meta/llama-guard-4-12b' => ['max' => 4096, 'ctx' => 128000],
            'nvidia/riva-translate-4b-instruct-v2' => ['max' => 4096, 'ctx' => 128000],
            'meta/llama-3.3-70b-instruct' => ['max' => 4096, 'ctx' => 128000],
            'minimaxai/minimax-m2.7' => ['r' => true, 'f' => 'openai', 'off' => false, 'max' => 131072],
            'minimaxai/minimax-m3.1-flash' => ['r' => true, 'f' => 'openai', 'off' => false, 'max' => 131072, 'ctx' => 262144],
            'minimaxai/minimax-m3' => ['r' => true, 'f' => 'openai', 'off' => false, 'max' => 131072, 'ctx' => 512000],
            'z-ai/glm-5.2' => ['r' => true, 'f' => 'openai', 'max' => 128000],
            'deepseek-ai/deepseek-v4-pro' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 1000000],
            'deepseek-ai/deepseek-v4-flash' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 1000000]
        ],
        'opencode-go' => [
            'deepseek-v4.1-flash-fast' => ['r' => true, 'f' => 'openai', 'levels' => ['none', 'low', 'high', 'max'], 'max' => 384000, 'ctx' => 1000000],
            'glm-5.3-fast' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'high', 'max'], 'max' => 131072, 'ctx' => 1000000],
            'kimi-k3.1-pro-fast' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'high', 'max'], 'max' => 1048576, 'ctx' => 1048576],
            'step-5' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'medium', 'high', 'xhigh', 'max'], 'max' => 65536, 'ctx' => 1000000],
            'glm-5.4' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'high', 'max'], 'max' => 131072, 'ctx' => 1000000],
            'minimax-m4' => ['r' => true, 'f' => 'openai', 'off' => false, 'levels' => ['low', 'medium', 'high', 'xhigh', 'max'], 'max' => 262144, 'ctx' => 1000000],
            'qwen4-max' => ['r' => true, 'f' => 'claude-adaptive', 'levels' => ['none', 'low', 'high', 'xhigh'], 'max' => 262144, 'ctx' => 1000000],
            'muse-ember-1.1' => ['r' => true, 'f' => 'openai', 'max' => 270000, 'ctx' => 1048576],
            'glm-5.3-flash' => ['r' => true, 'f' => 'openai', 'off' => false, 'max' => 131072, 'ctx' => 1000000],
            'claude-haiku-5-5' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000]
        ],
        'poolside' => [
            'laguna-s-2.1' => ['r' => true, 'f' => 'openai', 'max' => 32000, 'ctx' => 1000000],
            'laguna-xs-2.1' => ['r' => true, 'f' => 'openai', 'max' => 32000]
        ],
        'ollama' => [
            'glm-5.4' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
            'ergo' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
            'kimi-k3.1-pro' => ['r' => true, 'f' => 'openai', 'max' => 1048576, 'ctx' => 1048576],
            'deepseek-v4.1-flash:1214' => ['r' => true, 'f' => 'deepseek', 'max' => 384000, 'ctx' => 1048576],
            'minimax-m3.1-flash' => ['r' => true, 'f' => 'openai', 'max' => 524288, 'ctx' => 1000000],
            'inkling-2-small' => ['r' => true, 'f' => 'openai', 'max' => 262144, 'ctx' => 1048576],
            'deepseek-v4.1-flash:cloud' => ['r' => true, 'f' => 'deepseek', 'max' => 384000, 'ctx' => 1000000]
        ],
        'alitp-intl' => [
            'qwen4-max' => ['r' => true, 'f' => 'qwen', 'max' => 393216, 'ctx' => 1000000],
            'qwen4-max-preview' => ['r' => true, 'f' => 'qwen', 'max' => 393216, 'ctx' => 1000000],
            'qwen3.8-max' => ['r' => true, 'f' => 'qwen', 'max' => 131072, 'ctx' => 1000000],
            'qwen3.8-flash' => ['r' => true, 'f' => 'qwen', 'max' => 131072, 'ctx' => 1000000],
            'qwen3.7-max' => ['r' => true, 'f' => 'qwen', 'max' => 131072, 'ctx' => 1000000],
            'qwen3.7-plus' => ['r' => true, 'f' => 'qwen', 'max' => 131072, 'ctx' => 1000000],
            'deepseek-v4-pro-0813' => ['r' => true, 'f' => 'deepseek', 'effort' => true, 'max' => 393216, 'ctx' => 1000000]
        ],
        'qwencloud' => [
            'qwen4-max' => ['r' => true, 'f' => 'qwen', 'max' => 393216, 'ctx' => 1000000],
            'qwen4-max-preview' => ['r' => true, 'f' => 'qwen', 'max' => 393216, 'ctx' => 1000000],
            'qwen3.8-max' => ['r' => true, 'f' => 'qwen', 'max' => 131072, 'ctx' => 1000000],
            'qwen3.8-flash' => ['r' => true, 'f' => 'qwen', 'max' => 131072, 'ctx' => 1000000],
            'qwen3.7-max' => ['r' => true, 'f' => 'qwen', 'max' => 131072, 'ctx' => 1000000],
            'qwen3.7-plus' => ['r' => true, 'f' => 'qwen', 'max' => 131072, 'ctx' => 1000000],
            'deepseek-v4-pro-0813' => ['r' => true, 'f' => 'deepseek', 'effort' => true, 'max' => 393216, 'ctx' => 1000000]
        ],
        'alicode-intl' => [
            'qwen3.7-plus' => ['r' => true, 'f' => 'qwen', 'max' => 131072, 'ctx' => 1000000],
            'qwen3.6-plus' => ['r' => true, 'f' => 'qwen', 'max' => 65536, 'ctx' => 1000000]
        ],
        'minimax-cn' => [
            'MiniMax-M4' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'effort' => true, 'max' => 262144, 'ctx' => 1000000],
            'MiniMax-M4-Highspeed' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'effort' => true, 'max' => 262144, 'ctx' => 1000000],
            'DeepSeek-Flash' => ['r' => true, 'f' => 'claude-adaptive', 'effort' => true, 'max' => 393216, 'ctx' => 1000000]
        ],
        'sensenova-intl' => [
            'sensenova-6.8-flash' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 262144],
            'sensenova-6.8-flash-lite' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 262144],
            'sensenova-6.7-flash-lite' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 262144]
        ]
    ];

    public const MODEL = [
        'sensenova-6.8-flash-lite' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1000000],
        'claude-fable-5-2' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-fable-5-1' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-haiku-5-5' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5.5' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5.5-thinking' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5.5-agentic' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5.5-thinking-agentic' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5.5' => ['r' => true, 'f' => 'claude-adaptive', 'off_type' => 'between_tools', 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5-6' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5-6' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5-5' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5-5-thinking' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5-5-max' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5-5-high' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5-5-medium' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5-5-low' => ['r' => true, 'f' => 'claude-adaptive', 'off' => false, 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5-thinking' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5-agentic' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-5-thinking-agentic' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-4.6' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-4.7' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-4-7' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-4.8' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-4-6' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-4-8' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-4.8-thinking' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-opus-4-8-thinking' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-4.6' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-4-6' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5-5' => ['r' => true, 'f' => 'claude-adaptive', 'off_type' => 'between_tools', 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5-5-thinking' => ['r' => true, 'f' => 'claude-adaptive', 'off_type' => 'between_tools', 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5-5-max' => ['r' => true, 'f' => 'claude-adaptive', 'off_type' => 'between_tools', 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5-5-high' => ['r' => true, 'f' => 'claude-adaptive', 'off_type' => 'between_tools', 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5-5-medium' => ['r' => true, 'f' => 'claude-adaptive', 'off_type' => 'between_tools', 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5-5-low' => ['r' => true, 'f' => 'claude-adaptive', 'off_type' => 'between_tools', 'forced' => false, 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5-thinking' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5-agentic' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'claude-sonnet-5-thinking-agentic' => ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000],
        'gpt-image-1' => [],
        'glm-5.3-flash' => ['r' => true, 'f' => 'zai', 'off' => false, 'max' => 131072, 'ctx' => 1000000],
        'glm-4.6v' => ['r' => true, 'f' => 'zai', 'max' => 32768, 'ctx' => 128000],
        'glm-4.5v' => ['r' => true, 'f' => 'zai', 'max' => 16384, 'ctx' => 64000],
        'glm-5.2' => ['r' => true, 'f' => 'zai', 'off' => false, 'effort' => true, 'max' => 131072, 'ctx' => 1000000],
        'glm-5.3-flash-free' => ['r' => true, 'f' => 'openai', 'off' => false, 'max' => 128000, 'ctx' => 1000000],
        'deepseek-v4-flash-vision-exp' => ['r' => true, 'f' => 'deepseek', 'max' => 384000, 'ctx' => 1000000],
        'deepseek-v4.1-flash' => ['r' => true, 'f' => 'deepseek', 'max' => 384000, 'ctx' => 1000000],
        'deepseek-v4-1-flash' => ['r' => true, 'f' => 'deepseek', 'max' => 384000, 'ctx' => 1000000],
        'deepseek-flash' => ['r' => true, 'f' => 'deepseek', 'ctx' => 128000],
        'vision-model' => ['r' => true, 'f' => 'qwen', 'ctx' => 1000000],
        'coder-model' => ['r' => true, 'f' => 'qwen', 'ctx' => 1000000],
        'kimi-k3' => ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 131072, 'ctx' => 1048576],
        'k3' => ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 131072, 'ctx' => 1048576],
        'kimi-k3.1-pro' => ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 131072, 'ctx' => 1048576],
        'k3.1-pro' => ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 131072, 'ctx' => 1048576],
        'k3.1-pro-highspeed' => ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 131072, 'ctx' => 1048576],
        'kimi-for-coding' => ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 65536, 'ctx' => 262144],
        'kimi-for-coding-highspeed' => ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 65536, 'ctx' => 262144],
        'kimi-k2.7-code' => ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 65536, 'ctx' => 262144],
        'kimi-k2.7-code-highspeed' => ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 65536, 'ctx' => 262144],
        'muse-spark-1.2-contributor-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
        'muse-spark-1.3-contributor-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
        'union-alpha' => ['max' => 131072, 'ctx' => 262144],
        'space-bunny-free' => ['r' => true, 'f' => 'openai', 'max' => 524288, 'ctx' => 1048576],
        'space-bunny' => ['r' => true, 'f' => 'openai', 'max' => 524288, 'ctx' => 1048576],
        'big-pickle' => ['r' => true, 'f' => 'openai', 'max' => 32000],
        'exo-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
        'fledge-alpha-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
        'longcat-2.0' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1000000],
        'longcat-2.0-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1000000],
        'longcat-2.5-preview-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1000000],
        'north-mini-code-free' => ['r' => true, 'f' => 'openai', 'ctx' => 256000],
        'ring-2.6-1t-free' => ['r' => true, 'f' => 'openai', 'max' => 66000, 'ctx' => 262000],
        'x-preview-f-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1000000],
        'longcat-2.5-free' => ['r' => true, 'f' => 'openai', 'max' => 262144, 'ctx' => 1000000],
        'iceman-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 262144],
        'inkling-2-small-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
        'beam-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
        'flint-40b-free' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 262144],
        'nemotron-3.5-super-vl-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576],
        'jev-1.13-free' => ['f' => 'openai', 'max' => 32000, 'ctx' => 64000],
        'nemotron-3.5-lightning-free' => ['r' => true, 'f' => 'openai', 'max' => 262144, 'ctx' => 262144],
        'hy4-flash-free' => ['r' => true, 'f' => 'openai', 'max' => 65536, 'ctx' => 1048576],
        'tidepool-alpha-free' => ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576]
    ];

    public const PATTERN = [
        ['*claude*opus-5*', ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000]],
        ['*claude*sonnet-5*', ['r' => true, 'f' => 'claude-adaptive', 'max' => 128000, 'ctx' => 1000000]],
        ['*claude*opus-4.6*', ['r' => true, 'f' => 'claude-adaptive']],
        ['*claude*opus-4.7*', ['r' => true, 'f' => 'claude-adaptive']],
        ['*claude*opus-4.8*', ['r' => true, 'f' => 'claude-adaptive']],
        ['*claude*sonnet-4.6*', ['r' => true, 'f' => 'claude-adaptive']],
        ['*claude*sonnet-4.7*', ['r' => true, 'f' => 'claude-adaptive']],
        ['*claude*haiku-5*', ['r' => true, 'f' => 'claude-budget']],
        ['*claude*haiku-4*', ['r' => true, 'f' => 'claude-budget']],
        ['*claude*opus-4*', ['r' => true, 'f' => 'claude-budget']],
        ['*claude*sonnet-4*', ['r' => true, 'f' => 'claude-budget']],
        ['*claude*haiku*', ['r' => true, 'f' => 'claude-budget']],
        ['*claude*opus*', ['r' => true, 'f' => 'claude-budget']],
        ['*claude*sonnet*', ['r' => true, 'f' => 'claude-budget']],
        ['*claude*fable*', ['r' => true, 'f' => 'claude-budget', 'max' => 128000, 'ctx' => 1000000]],
        ['*claude*mythos*', ['r' => true, 'f' => 'claude-budget', 'max' => 128000, 'ctx' => 1000000]],
        ['*claude-3*', []],
        ['*claude*', ['r' => true, 'f' => 'claude-budget']],
        ['*gemini*image*', ['ctx' => 1048576]],
        ['*gemini-4-hydrogen*', ['r' => true, 'f' => 'gemini-level', 'off' => false, 'max' => 65536, 'ctx' => 1048576]],
        ['*gemini-helium*', ['r' => true, 'f' => 'gemini-level', 'off' => false, 'max' => 65536, 'ctx' => 1048576]],
        ['*gemini-4*', ['r' => true, 'f' => 'gemini-level', 'off' => false, 'max' => 65536, 'ctx' => 1048576]],
        ['*gemini-3.8*', ['r' => true, 'f' => 'gemini-level', 'off' => false, 'max' => 65536, 'ctx' => 1048576]],
        ['*gemini-3.7*', ['r' => true, 'f' => 'gemini-level', 'off' => false, 'max' => 65536, 'ctx' => 1048576]],
        ['*gemini-3*pro*', ['r' => true, 'f' => 'gemini-level', 'off' => false, 'max' => 65535, 'ctx' => 1048576]],
        ['*gemini-3*', ['r' => true, 'f' => 'gemini-level', 'off' => false, 'max' => 65536, 'ctx' => 1048576]],
        ['*gemini-2.5*', ['r' => true, 'f' => 'gemini-budget', 'range' => ['min' => 0, 'max' => 24576], 'max' => 65536, 'ctx' => 1048576]],
        ['*gemini-2*', ['max' => 65536, 'ctx' => 1048576]],
        ['*gemini*', ['ctx' => 1048576]],
        ['*gemma*', ['ctx' => 128000]],
        ['*nanobanana*', []],
        ['*gpt-6*image*', []],
        ['*gpt-6*', ['r' => true, 'f' => 'openai', 'max' => 128000, 'ctx' => 1050000]],
        ['*gpt-5*image*', []],
        ['*gpt-5*codex*', ['r' => true, 'f' => 'openai', 'max' => 128000, 'ctx' => 400000]],
        ['*gpt-5.4-mini*', ['r' => true, 'f' => 'openai', 'max' => 128000, 'ctx' => 400000]],
        ['*gpt-5.4-nano*', ['r' => true, 'f' => 'openai', 'max' => 128000, 'ctx' => 400000]],
        ['*gpt-5.4*', ['r' => true, 'f' => 'openai', 'max' => 128000, 'ctx' => 1050000]],
        ['*gpt-5.5*', ['r' => true, 'f' => 'openai', 'max' => 128000, 'ctx' => 1050000]],
        ['*gpt-5.6*', ['r' => true, 'f' => 'openai', 'max' => 128000, 'ctx' => 1050000]],
        ['*gpt-5*', ['r' => true, 'f' => 'openai', 'max' => 128000, 'ctx' => 400000]],
        ['*gpt-4o*', ['max' => 16384, 'ctx' => 128000]],
        ['*gpt-4.1*', ['max' => 32768, 'ctx' => 1000000]],
        ['*gpt-4-turbo*', ['ctx' => 128000]],
        ['*gpt-4*', ['ctx' => 128000]],
        ['*gpt-3.5*', ['max' => 4096, 'ctx' => 16385]],
        ['*gpt-oss*', ['r' => true, 'f' => 'openai', 'ctx' => 128000]],
        ['*o1-mini*', ['r' => true, 'f' => 'openai', 'ctx' => 128000]],
        ['*o1*', ['r' => true, 'f' => 'openai', 'max' => 100000]],
        ['*o3*', ['r' => true, 'f' => 'openai', 'max' => 100000]],
        ['*o4*', ['r' => true, 'f' => 'openai', 'max' => 100000]],
        ['*grok*image*', []],
        ['*grok-code*', ['r' => true, 'f' => 'openai', 'ctx' => 256000]],
        ['*grok-4.7*', ['r' => true, 'f' => 'openai', 'max' => 500000, 'ctx' => 500000]],
        ['*grok-4.6*', ['r' => true, 'f' => 'openai', 'max' => 500000, 'ctx' => 500000]],
        ['*grok-4.5*', ['r' => true, 'f' => 'openai', 'ctx' => 500000]],
        ['*grok-4*', ['r' => true, 'f' => 'openai', 'ctx' => 256000]],
        ['*grok-3*', ['r' => true, 'f' => 'openai', 'ctx' => 131072]],
        ['*grok*', ['r' => true, 'f' => 'openai', 'ctx' => 256000]],
        ['*qwen*vl*', ['r' => true, 'f' => 'qwen', 'ctx' => 262144]],
        ['*qwen*omni*', ['r' => true, 'f' => 'qwen', 'max' => 65536, 'ctx' => 262144]],
        ['*qwen*coder*', ['r' => true, 'f' => 'qwen', 'ctx' => 1000000]],
        ['*qwen*max*', ['r' => true, 'f' => 'qwen', 'max' => 65536, 'ctx' => 1000000]],
        ['*qwen3.5*', ['r' => true, 'f' => 'qwen', 'max' => 65536, 'ctx' => 1000000]],
        ['*qwen3.6*', ['r' => true, 'f' => 'qwen', 'max' => 65536, 'ctx' => 1000000]],
        ['*qwen3.7*', ['r' => true, 'f' => 'qwen', 'max' => 65536, 'ctx' => 1000000]],
        ['*qwen*plus*', ['r' => true, 'f' => 'qwen', 'max' => 65536, 'ctx' => 1000000]],
        ['*qwen*235b*', ['r' => true, 'f' => 'qwen', 'ctx' => 262144]],
        ['*qwq*', ['r' => true, 'f' => 'qwen', 'off' => false, 'ctx' => 131072]],
        ['*qwen*', ['r' => true, 'f' => 'qwen', 'ctx' => 262144]],
        ['*kimi*k3*', ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 131072, 'ctx' => 1048576]],
        ['*kimi*for-coding*', ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 65536, 'ctx' => 262144]],
        ['*kimi*k2.7*code*', ['r' => true, 'f' => 'kimi', 'off' => false, 'max' => 65536, 'ctx' => 262144]],
        ['*kimi*k2*', ['r' => true, 'f' => 'kimi', 'max' => 262144, 'ctx' => 262144]],
        ['*kimi*', ['r' => true, 'f' => 'kimi', 'ctx' => 262144]],
        ['*glm-5.4*', ['r' => true, 'f' => 'zai', 'off' => false, 'effort' => true, 'max' => 128000, 'ctx' => 1000000]],
        ['*glm-5.3*', ['r' => true, 'f' => 'zai', 'off' => false, 'effort' => true, 'max' => 128000, 'ctx' => 1000000]],
        ['*glm-5.2*', ['r' => true, 'f' => 'zai', 'effort' => true, 'max' => 128000, 'ctx' => 1000000]],
        ['*glm-5*', ['r' => true, 'f' => 'zai', 'max' => 128000]],
        ['*glm-4.7*', ['r' => true, 'f' => 'zai', 'max' => 128000]],
        ['*glm-4*', ['r' => true, 'f' => 'zai']],
        ['*glm*', ['r' => true, 'f' => 'zai']],
        ['*deepseek-v4.*', ['r' => true, 'f' => 'deepseek', 'effort' => true, 'max' => 128000, 'ctx' => 1000000]],
        ['*deepseek-v4-1*', ['r' => true, 'f' => 'deepseek', 'effort' => true, 'max' => 128000, 'ctx' => 1000000]],
        ['*deepseek-v41*', ['r' => true, 'f' => 'deepseek', 'effort' => true, 'max' => 128000, 'ctx' => 1000000]],
        ['*deepseek-v4*', ['r' => true, 'f' => 'deepseek', 'effort' => true, 'max' => 384000, 'ctx' => 1000000]],
        ['*reasoner*', ['r' => true, 'f' => 'deepseek', 'off' => false, 'ctx' => 128000]],
        ['*deepseek-r*', ['r' => true, 'f' => 'deepseek', 'off' => false, 'ctx' => 128000]],
        ['*deepseek-chat*', ['ctx' => 128000]],
        ['*deepseek*', ['r' => true, 'f' => 'deepseek', 'ctx' => 128000]],
        ['*minimax*image*', []],
        ['*minimax-m3*', ['r' => true, 'f' => 'minimax', 'max' => 131072, 'ctx' => 1000000]],
        ['*minimax-m2.7*', ['r' => true, 'f' => 'minimax', 'off' => false, 'max' => 131072, 'ctx' => 204800]],
        ['*minimax-m2.5*', ['r' => true, 'f' => 'minimax', 'off' => false, 'max' => 131072, 'ctx' => 204800]],
        ['*minimax*', ['r' => true, 'f' => 'minimax', 'off' => false, 'max' => 131072]],
        ['*mimo*v2.6*', ['r' => true, 'f' => 'deepseek', 'off' => false, 'max' => 131072, 'ctx' => 1048576]],
        ['*mimo*v2.5*', ['r' => true, 'f' => 'deepseek', 'off' => false, 'max' => 131072, 'ctx' => 1048576]],
        ['*mimo*omni*', ['r' => true, 'f' => 'deepseek', 'off' => false, 'max' => 131072, 'ctx' => 262144]],
        ['*mimo*', ['r' => true, 'f' => 'deepseek', 'off' => false, 'max' => 131072, 'ctx' => 262144]],
        ['*llama-4*', ['ctx' => 1000000]],
        ['*llama*', ['ctx' => 128000]],
        ['*codestral*', ['ctx' => 256000]],
        ['*mistral-large*', ['ctx' => 256000]],
        ['*mistral*', ['ctx' => 128000]],
        ['*command-a-vision*', ['ctx' => 128000]],
        ['*command*', ['ctx' => 128000]],
        ['*sonar*', ['ctx' => 128000]],
        ['*pplx*', ['ctx' => 128000]],
        ['*perplexity*', ['ctx' => 128000]],
        ['*laguna-s-2.1*free*', ['r' => true, 'f' => 'openai', 'max' => 32000]],
        ['*laguna-s-2.1*', ['r' => true, 'f' => 'openai', 'max' => 32000, 'ctx' => 1000000]],
        ['*laguna*', ['r' => true, 'f' => 'openai', 'max' => 32000]],
        ['*muse*ember*', ['r' => true, 'f' => 'openai', 'max' => 524288, 'ctx' => 1048576]],
        ['*muse*spark*', ['r' => true, 'f' => 'openai', 'max' => 131072, 'ctx' => 1048576]],
        ['*hunyuan*', ['r' => true, 'f' => 'hunyuan', 'max' => 262144, 'ctx' => 262144]],
        ['hy3*', ['r' => true, 'f' => 'hunyuan', 'max' => 262144, 'ctx' => 262144]],
        ['*step-*', ['r' => true, 'f' => 'step', 'ctx' => 128000]],
        ['*nemotron*', ['r' => true, 'ctx' => 128000]],
        ['*ling-*', ['r' => true, 'ctx' => 128000]]
    ];

    /**
     * Các mức suy nghĩ theo định dạng
     */
    public const FORMAT_LEVELS = [
        'openai' => ['none', 'minimal', 'low', 'medium', 'high', 'xhigh'],
        'claude-adaptive' => ['none', 'low', 'medium', 'high', 'xhigh', 'max'],
        'claude-budget' => ['none', 'low', 'medium', 'high', 'xhigh', 'max'],
        'gemini-level' => ['minimal', 'low', 'medium', 'high'],
        'gemini-budget' => ['none', 'low', 'medium', 'high'],
        'zai' => ['none', 'thinking'],
        'qwen' => ['none', 'low', 'medium', 'high'],
        'kimi' => ['none', 'low', 'medium', 'high', 'max'],
        'deepseek' => ['none', 'high', 'max'],
        'commandcode' => ['none', 'low', 'medium', 'high', 'xhigh', 'max'],
        'minimax' => ['none', 'thinking'],
        'hunyuan' => ['none', 'low', 'medium', 'high'],
        'step' => ['none', 'low', 'medium', 'high'],
        'nous' => ['none', 'low', 'medium', 'high']
    ];

    /**
     * Các mức suy nghĩ theo tên model: [nhà cung cấp, mẫu tên, các mức]
     */
    public const PATTERN_LEVELS = [
        ['', '*gemini-helium*', ['minimal', 'low', 'medium', 'high', 'xhigh']],
        ['', '*gemini-4-neon*', ['low', 'medium', 'high', 'xhigh']],
        ['', '*gemini-4-hydrogen*', ['low', 'medium', 'high', 'xhigh']],
        ['', '*gemini-4*', ['low', 'medium', 'high']],
        ['', '*claude*4.6*', ['none', 'low', 'medium', 'high', 'max']],
        ['', '*claude*4-6*', ['none', 'low', 'medium', 'high', 'max']],
        ['', '*codex*', ['low', 'medium', 'high', 'xhigh']],
        ['', '*mimo*v2.6*', ['none', 'low', 'medium', 'high', 'xhigh']],
        ['opencode-go', '*muse-ember*', ['none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max']],
        ['openrouter', '*muse-ember*', ['none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max']],
        ['', '*muse-ember*', ['none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max']],
        ['', '*mimo*v2.5-pro*', ['none', 'low', 'medium', 'high', 'xhigh']],
        ['', '*deepseek-v4.1-flash-free*', ['low', 'high', 'max']],
        ['', '*deepseek-v4.*', ['none', 'low', 'medium', 'high', 'xhigh', 'max']]
    ];
}
