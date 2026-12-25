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
 * Danh mục nhà cung cấp gọi bằng khóa API, chuyển từ 9Router v0.6.5 (open-sse/providers/registry).
 * models: tên model => [tên hiển thị, tên gửi lên nhà cung cấp, các định dạng hỗ trợ].
 * media: endpoint ngoài chat (embedding, image, tts, stt, video, search, fetch), loại => [url, headers, models => [tên hiển thị, có cần input_type không], ...]
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class ProviderData
{
    public const ALL = [
        'alicode-intl' => [
            'name' => 'Alibaba Coding',
            'color' => '#FF6A00',
            'text' => 'ALi',
            'website' => 'https://www.alibabacloud.com/product/coding',
            'key_url' => 'https://www.alibabacloud.com/product/coding',
            'default' => 'openai',
            'bases' => ['openai' => 'https://coding-intl.dashscope.aliyuncs.com/v1'],
            'quirks' => ['preserveCacheControl' => true],
            'models' => [
                'qwen3.5-plus' => ['Qwen3.5 Plus'],
                'qwen3.7-plus' => ['Qwen3.7 Plus'],
                'qwen3.6-plus' => ['Qwen3.6 Plus'],
                'kimi-k2.5' => ['Kimi K2.5'],
                'glm-5' => ['GLM 5'],
                'MiniMax-M2.5' => ['MiniMax M2.5'],
                'qwen3-coder-next' => ['Qwen3 Coder Next'],
                'qwen3-coder-plus' => ['Qwen3 Coder Plus'],
                'glm-4.7' => ['GLM 4.7']
            ]
        ],
        'alicode' => [
            'name' => 'Alibaba',
            'color' => '#FF6A00',
            'text' => 'ALi',
            'website' => 'https://bailian.console.aliyun.com',
            'key_url' => 'https://bailian.console.aliyun.com/?apiKey=1',
            'default' => 'openai',
            'bases' => ['openai' => 'https://coding.dashscope.aliyuncs.com/v1'],
            'quirks' => ['preserveCacheControl' => true],
            'models' => [
                'qwen3.5-plus' => ['Qwen3.5 Plus'],
                'qwen3.7-plus' => ['Qwen3.7 Plus'],
                'qwen3.6-plus' => ['Qwen3.6 Plus'],
                'kimi-k2.5' => ['Kimi K2.5'],
                'glm-5' => ['GLM 5'],
                'MiniMax-M2.5' => ['MiniMax M2.5'],
                'qwen3-max-2026-01-23' => ['Qwen3 Max'],
                'qwen3-coder-next' => ['Qwen3 Coder Next'],
                'qwen3-coder-plus' => ['Qwen3 Coder Plus'],
                'glm-4.7' => ['GLM 4.7']
            ]
        ],
        'assemblyai' => [
            'name' => 'AssemblyAI',
            'color' => '#0062FF',
            'text' => 'AA',
            'website' => 'https://assemblyai.com',
            'key_url' => 'https://www.assemblyai.com/app/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.assemblyai.com/v2'],
            'media_only' => true,
            'media' => [
                'stt' => [
                    'url' => 'https://api.assemblyai.com/v2/transcript',
                    'format' => 'assemblyai',
                    'auth' => 'authorization',
                    'models' => [
                        'universal-3-pro' => ['Universal 3 Pro'],
                        'universal-2' => ['Universal 2'],
                        'best' => ['Best (Nano + Universal)'],
                        'nano' => ['Nano (Fast)']
                    ]
                ]
            ],
            'models' => []
        ],
        'azure' => [
            'name' => 'Azure OpenAI',
            'color' => '#0078D4',
            'text' => 'AZ',
            'website' => 'https://azure.microsoft.com/en-us/products/ai-services/openai-service',
            'key_url' => 'https://portal.azure.com/#view/Microsoft_Azure_ProjectOxford/CognitiveServicesHub/~/OpenAI',
            'default' => 'openai',
            'bases' => ['openai' => 'https://{resource}.openai.azure.com?api-version=2024-10-01-preview'],
            'models' => []
        ],
        'black-forest-labs' => [
            'name' => 'Black Forest Labs',
            'color' => '#111827',
            'text' => 'BF',
            'website' => 'https://blackforestlabs.ai',
            'key_url' => 'https://api.bfl.ai',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.bfl.ai/v1'],
            'media_only' => true,
            'media' => [
                'image' => [
                    'url' => 'https://api.bfl.ai/v1',
                    'models' => [
                        'flux-pro-1.1' => ['FLUX Pro 1.1'],
                        'flux-pro-1.1-ultra' => ['FLUX Pro 1.1 Ultra'],
                        'flux-pro' => ['FLUX Pro'],
                        'flux-dev' => ['FLUX Dev'],
                        'flux-kontext-pro' => ['FLUX Kontext Pro (Edit)'],
                        'flux-kontext-max' => ['FLUX Kontext Max (Edit)']
                    ]
                ]
            ],
            'models' => []
        ],
        'blackbox' => [
            'name' => 'Blackbox AI',
            'color' => '#5B5FEF',
            'text' => 'BB',
            'website' => 'https://blackbox.ai',
            'key_url' => 'https://www.blackbox.ai/api-management',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.blackbox.ai/v1'],
            'thinking' => 'openai',
            'models' => [
                'claude-fable-5' => ['Claude Fable 5', 'blackboxai/anthropic/claude-fable-5'],
                'claude-opus-4.8' => ['Claude Opus 4.8', 'blackboxai/anthropic/claude-opus-4.8'],
                'claude-sonnet-4.6' => ['Claude Sonnet 4.6', 'blackboxai/anthropic/claude-sonnet-4.6'],
                'gpt-5.5' => ['GPT-5.5', 'blackboxai/openai/gpt-5.5'],
                'gpt-5.4-pro' => ['GPT-5.4 Pro', 'blackboxai/openai/gpt-5.4-pro'],
                'gpt-5.4' => ['GPT-5.4', 'blackboxai/openai/gpt-5.4'],
                'gpt-5.3-codex' => ['GPT-5.3 Codex', 'blackboxai/openai/gpt-5.3-codex'],
                'gpt-5.4-nano' => ['GPT-5.4 Nano', 'blackboxai/openai/gpt-5.4-nano'],
                'deepseek-v4-flash' => ['DeepSeek V4 Flash', 'blackboxai/deepseek/deepseek-v4-flash'],
                'grok-4.3' => ['Grok 4.3', 'blackboxai/x-ai/grok-4.3']
            ]
        ],
        'brave-search' => [
            'name' => 'Brave Search',
            'color' => '#FB542B',
            'text' => 'BR',
            'website' => 'https://brave.com/search/api',
            'key_url' => 'https://api-dashboard.search.brave.com/app/keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.search.brave.com/res/v1'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://api.search.brave.com/res/v1',
                    'cost' => 0.005,
                    'types' => ['web', 'news'],
                    'default' => 5,
                    'max' => 20,
                    'timeout' => 10,
                    'models' => [
                        'brave-search' => ['Brave Search']
                    ]
                ]
            ],
            'models' => []
        ],
        'byteplus' => [
            'name' => 'BytePlus ModelArk',
            'color' => '#2563EB',
            'text' => 'BP',
            'website' => 'https://console.byteplus.com/ark',
            'key_url' => 'https://console.byteplus.com/ark/region:ark+ap-southeast-1/apiKey',
            'note' => 'Free credits for new accounts. Access to Seed 2.0, Kimi K2 Thinking, GLM 4.7, GPT-OSS-120B models.',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://ark.ap-southeast.bytepluses.com/api/coding/v3'],
            'models' => [
                'seed-2-0-pro-260328' => ['Seed 2.0 Pro'],
                'seed-2-0-code-preview-260328' => ['Seed 2.0 Code Preview'],
                'seed-2-0-mini-260215' => ['Seed 2.0 Mini'],
                'seed-2-0-lite-260228' => ['Seed 2.0 Lite'],
                'kimi-k2-thinking-251104' => ['Kimi K2 Thinking'],
                'glm-4-7-251222' => ['GLM 4.7'],
                'gpt-oss-120b-250805' => ['GPT-OSS-120B']
            ]
        ],
        'cerebras' => [
            'name' => 'Cerebras',
            'color' => '#FF4F00',
            'text' => 'CB',
            'website' => 'https://www.cerebras.ai',
            'key_url' => 'https://cloud.cerebras.ai/platform',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.cerebras.ai/v1'],
            'quirks' => ['dropClientMetadata' => true],
            'models_url' => 'https://api.cerebras.ai/v1/models',
            'models' => [
                'gpt-oss-120b' => ['GPT OSS 120B'],
                'inkling-2-small' => ['Inkling 2 Small'],
                'qwen-3.8-27b' => ['Qwen 3.8 27B'],
                'zai-glm-4.7' => ['ZAI GLM 4.7'],
                'llama-3.3-70b' => ['Llama 3.3 70B'],
                'llama-4-scout-17b-16e-instruct' => ['Llama 4 Scout'],
                'qwen-3-235b-a22b-instruct-2507' => ['Qwen3 235B A22B'],
                'qwen-3-32b' => ['Qwen3 32B']
            ]
        ],
        'chutes' => [
            'name' => 'Chutes AI',
            'color' => '#ffffff',
            'text' => 'CH',
            'website' => 'https://chutes.ai',
            'key_url' => 'https://chutes.ai/app/api',
            'default' => 'openai',
            'bases' => ['openai' => 'https://llm.chutes.ai/v1'],
            'models_url' => 'https://llm.chutes.ai/v1/models',
            'models' => []
        ],
        'cloudflare-ai' => [
            'name' => 'Cloudflare',
            'color' => '#F38020',
            'text' => 'CF',
            'website' => 'https://developers.cloudflare.com/workers-ai/',
            'key_url' => 'https://dash.cloudflare.com/profile/api-tokens',
            'note' => 'Workers AI free tier. Requires a Cloudflare API token and Account ID.',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.cloudflare.com/client/v4/accounts/{accountId}/ai/v1'],
            'thinking' => 'openai',
            'media' => [
                'image' => [
                    'url' => 'https://api.cloudflare.com/client/v4/accounts',
                    'models' => [
                        '@cf/black-forest-labs/flux-2-klein-9b' => ['FLUX.2 Klein 9B'],
                        '@cf/black-forest-labs/flux-2-klein-4b' => ['FLUX.2 Klein 4B'],
                        '@cf/black-forest-labs/flux-2-dev' => ['FLUX.2 Dev'],
                        '@cf/leonardo/lucid-origin' => ['Lucid Origin'],
                        '@cf/leonardo/phoenix-1.0' => ['Phoenix 1.0'],
                        '@cf/black-forest-labs/flux-1-schnell' => ['FLUX.1 Schnell']
                    ]
                ]
            ],
            'models' => [
                '@cf/meta/llama-3.1-8b-instruct-awq' => ['Llama 3.1 8B Instruct AWQ'],
                '@cf/mistralai/mistral-small-3.1-24b-instruct' => ['Mistral Small 3.1 24B Instruct'],
                '@cf/meta/llama-3.3-70b-instruct-fp8-fast' => ['Llama 3.3 70B Instruct FP8 Fast'],
                '@cf/meta/llama-4-scout-17b-16e-instruct' => ['Llama 4 Scout 17B Instruct'],
                '@cf/deepseek-ai/deepseek-v4.1-flash-1017' => ['DeepSeek V4.1 Flash'],
                '@cf/thinkingmachines/inkling-2-small' => ['Inkling 2 Small'],
                '@cf/deepseek-ai/deepseek-v4.1-flash-1214' => ['DeepSeek V4.1 Flash 1214'],
                '@cf/google/gemma-4-26b-a4b-it' => ['Gemma 4 26B A4B IT'],
                '@cf/moonshotai/kimi-k2.5' => ['Kimi K2.5'],
                '@cf/zai-org/glm-4.7-flash' => ['GLM 4.7 Flash'],
                '@cf/zai-org/glm-5.3' => ['GLM 5.3'],
                '@cf/openai/gpt-oss-120b' => ['GPT OSS 120B'],
                '@cf/openai/gpt-oss-20b' => ['GPT OSS 20B'],
                '@cf/qwen/qwen2.5-coder-32b-instruct' => ['Qwen 2.5 Coder 32B Instruct'],
                '@cf/qwen/qwen3.8-27b' => ['Qwen 3.8 27B']
            ]
        ],
        'cohere' => [
            'name' => 'Cohere',
            'color' => '#39594D',
            'text' => 'CO',
            'website' => 'https://cohere.com',
            'key_url' => 'https://dashboard.cohere.com/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.cohere.ai/v1'],
            'models_url' => 'https://api.cohere.ai/v1/models',
            'models' => [
                'command-r-plus-08-2024' => ['Command R+ (Aug 2024)'],
                'command-r-08-2024' => ['Command R (Aug 2024)'],
                'command-a-03-2025' => ['Command A (Mar 2025)']
            ]
        ],
        'deepgram' => [
            'name' => 'Deepgram',
            'color' => '#13EF93',
            'text' => 'DG',
            'website' => 'https://deepgram.com',
            'key_url' => 'https://console.deepgram.com/api-keys',
            'note' => '$200 free credit on signup (no card required). Aura-1: $0.015/1k chars, Aura-2: $0.030/1k chars (Pay-As-You-Go).',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.deepgram.com/v1/listen'],
            'media_only' => true,
            'media' => [
                'stt' => [
                    'url' => 'https://api.deepgram.com/v1/listen',
                    'format' => 'deepgram',
                    'auth' => 'token',
                    'models' => [
                        'nova-3' => ['Nova 3'],
                        'nova-2' => ['Nova 2'],
                        'whisper-large' => ['Whisper Large'],
                        'nova' => ['Nova']
                    ]
                ]
            ],
            'models' => []
        ],
        'deepseek' => [
            'name' => 'DeepSeek',
            'color' => '#4D6BFE',
            'text' => 'DS',
            'website' => 'https://deepseek.com',
            'key_url' => 'https://platform.deepseek.com/api_keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.deepseek.com', 'anthropic' => 'https://api.deepseek.com/anthropic'],
            'inject' => 'all',
            'quirks' => ['claudeSupportedToolTypes' => ['web_search_20250305', 'web_search_20260209']],
            'models_url' => 'https://api.deepseek.com/models',
            'models' => [
                'deepseek-v4-pro' => ['DeepSeek V4 Pro'],
                'deepseek-v4-pro-max' => ['DeepSeek V4 Pro Max', 'deepseek-v4-pro'],
                'deepseek-v4-pro-none' => ['DeepSeek V4 Pro No Thinking', 'deepseek-v4-pro'],
                'deepseek-v4.1-flash' => ['DeepSeek V4.1 Flash', 'deepseek-flash'],
                'deepseek-v4-flash' => ['DeepSeek V4 Flash'],
                'deepseek-v4-flash-vision-exp' => ['DeepSeek V4 Flash Vision (Exp)'],
                'deepseek-chat' => ['DeepSeek V3.2 Chat'],
                'deepseek-reasoner' => ['DeepSeek V3.2 Reasoner']
            ]
        ],
        'elevenlabs' => [
            'name' => 'ElevenLabs',
            'color' => '#6C47FF',
            'text' => 'EL',
            'website' => 'https://elevenlabs.io',
            'key_url' => 'https://elevenlabs.io/app/settings/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.elevenlabs.io/v1'],
            'media_only' => true,
            'media' => [
                'tts' => [
                    'url' => 'https://api.elevenlabs.io/v1/text-to-speech',
                    'format' => 'elevenlabs',
                    'models' => [
                        'eleven_v4' => ['Eleven v4']
                    ]
                ],
                'stt' => [
                    'url' => 'https://api.elevenlabs.io/v1/speech-to-text',
                    'format' => 'elevenlabs-stt',
                    'auth' => 'xi-api-key',
                    'formats' => ['segments' => 'seg_json', 'subtitles' => 'srt', 'captions' => 'vtt'],
                    'models' => [
                        'scribe_v1' => ['Scribe v1'],
                        'scribe_v3' => ['Scribe v3'],
                        'scribe_v2' => ['Scribe v2']
                    ]
                ]
            ],
            'models' => []
        ],
        'exa' => [
            'name' => 'Exa',
            'color' => '#2563EB',
            'text' => 'EX',
            'website' => 'https://exa.ai',
            'key_url' => 'https://dashboard.exa.ai/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.exa.ai'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://api.exa.ai/search',
                    'cost' => 0.007,
                    'types' => ['web', 'news'],
                    'default' => 5,
                    'max' => 100,
                    'timeout' => 10,
                    'models' => [
                        'exa' => ['Exa']
                    ]
                ],
                'fetch' => [
                    'url' => 'https://api.exa.ai/contents',
                    'cost' => 0.001,
                    'formats' => ['text', 'markdown'],
                    'timeout' => 15,
                    'models' => [
                        'exa' => ['Exa']
                    ]
                ]
            ],
            'models' => []
        ],
        'fal-ai' => [
            'name' => 'Fal.ai',
            'color' => '#2563EB',
            'text' => 'FL',
            'website' => 'https://fal.ai',
            'key_url' => 'https://fal.ai/dashboard/keys',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://queue.fal.run'],
            'media_only' => true,
            'media' => [
                'image' => [
                    'url' => 'https://queue.fal.run',
                    'models' => [
                        'fal-ai/flux/schnell' => ['FLUX Schnell'],
                        'fal-ai/flux/dev' => ['FLUX Dev'],
                        'fal-ai/flux-pro/v1.1' => ['FLUX Pro v1.1'],
                        'fal-ai/flux-pro/v1.1-ultra' => ['FLUX Pro v1.1 Ultra'],
                        'fal-ai/recraft-v3' => ['Recraft V3'],
                        'fal-ai/ideogram/v2' => ['Ideogram V2'],
                        'fal-ai/stable-diffusion-v35-large' => ['SD 3.5 Large']
                    ]
                ]
            ],
            'models' => []
        ],
        'featherless' => [
            'name' => 'Featherless',
            'color' => '#111827',
            'text' => 'FL',
            'website' => 'https://featherless.ai',
            'key_url' => 'https://featherless.ai/account/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.featherless.ai/v1'],
            'models_url' => 'https://api.featherless.ai/v1/models',
            'models' => [
                'deepseek-ai/DeepSeek-V4-Pro' => ['DeepSeek V4 Pro'],
                'Amazon-FMR/Ergo' => ['Amazon Ergo'],
                'deepseek-ai/DeepSeek-V4.1-Flash-1214' => ['DeepSeek V4.1 Flash 1214'],
                'moonshotai/Kimi-K3.1-Pro' => ['Kimi K3.1 Pro'],
                'Qwen/Qwen4-35B-A3B' => ['Qwen4 35B A3B'],
                'deepseek-ai/DeepSeek-V4-Flash' => ['DeepSeek V4 Flash'],
                'zai-org/GLM-5.2' => ['GLM 5.2'],
                'zai-org/GLM-5.1' => ['GLM 5.1'],
                'moonshotai/Kimi-K2.7-Code' => ['Kimi K2.7 Code'],
                'moonshotai/Kimi-K2.6' => ['Kimi K2.6'],
                'moonshotai/Kimi-K2.5' => ['Kimi K2.5']
            ]
        ],
        'firecrawl' => [
            'name' => 'Firecrawl',
            'color' => '#F59E0B',
            'text' => 'FC',
            'website' => 'https://firecrawl.dev',
            'key_url' => 'https://www.firecrawl.dev/app/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.firecrawl.dev/v2/scrape'],
            'media_only' => true,
            'media' => [
                'fetch' => [
                    'url' => 'https://api.firecrawl.dev/v2/scrape',
                    'cost' => 0.002,
                    'formats' => ['markdown', 'html'],
                    'timeout' => 30,
                    'models' => [
                        'firecrawl' => ['Firecrawl']
                    ]
                ]
            ],
            'models' => []
        ],
        'fireworks' => [
            'name' => 'Fireworks AI',
            'color' => '#7B2EF2',
            'text' => 'FW',
            'website' => 'https://fireworks.ai',
            'key_url' => 'https://fireworks.ai/account/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.fireworks.ai/inference/v1'],
            'models_url' => 'https://api.fireworks.ai/inference/v1/models',
            'media' => [
                'embedding' => [
                    'url' => 'https://api.fireworks.ai/inference/v1/embeddings',
                    'models' => [
                        'nomic-ai/nomic-embed-text-v1.5' => ['Nomic Embed Text v1.5']
                    ]
                ]
            ],
            'models' => [
                'accounts/fireworks/models/deepseek-v3p1' => ['DeepSeek V3.1'],
                'accounts/fireworks/models/deepseek-v4p1-flash-1214' => ['DeepSeek V4.1 Flash 1214'],
                'accounts/fireworks/models/kimi-k3p1-pro' => ['Kimi K3.1 Pro'],
                'accounts/fireworks/models/minimax-m3p1-flash' => ['MiniMax M3.1 Flash'],
                'accounts/fireworks/models/llama-v3p3-70b-instruct' => ['Llama 3.3 70B'],
                'accounts/fireworks/models/qwen3-235b-a22b' => ['Qwen3 235B']
            ]
        ],
        'glm-cn' => [
            'name' => 'GLM (China)',
            'color' => '#DC2626',
            'text' => 'GC',
            'website' => 'https://open.bigmodel.cn',
            'key_url' => 'https://open.bigmodel.cn/usercenter/apikeys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://open.bigmodel.cn/api/coding/paas/v4'],
            'models' => [
                'glm-5.4' => ['GLM 5.4'],
                'glm-5.3' => ['GLM 5.3'],
                'glm-5.3-flash' => ['GLM 5.3 Flash (Vision)'],
                'glm-5.2' => ['GLM 5.2'],
                'glm-5.1' => ['GLM 5.1'],
                'glm-5-turbo' => ['GLM 5 Turbo'],
                'glm-5' => ['GLM 5'],
                'glm-4.7' => ['GLM-4.7'],
                'glm-4.6v' => ['GLM 4.6V (Vision)'],
                'glm-4.6' => ['GLM-4.6'],
                'glm-4.5-air' => ['GLM-4.5-Air']
            ]
        ],
        'glm' => [
            'name' => 'Zai GLM Coding',
            'color' => '#2563EB',
            'text' => 'GL',
            'website' => 'https://open.bigmodel.cn',
            'key_url' => 'https://open.bigmodel.cn/usercenter/apikeys',
            'default' => 'anthropic',
            'bases' => ['openai' => 'https://api.z.ai/api/coding/paas/v4', 'anthropic' => 'https://api.z.ai/api/anthropic'],
            'suffix' => '?beta=true',
            'media' => [
                'search' => [
                    'url' => 'https://api.z.ai/api/mcp/web_search_prime/mcp',
                    'cost' => 0,
                    'types' => ['web'],
                    'default' => 5,
                    'max' => 50,
                    'timeout' => 10,
                    'models' => [
                        'glm' => ['Zai GLM Coding']
                    ]
                ]
            ],
            'models' => [
                'glm-5.4' => ['GLM 5.4'],
                'glm-5.3' => ['GLM 5.3'],
                'glm-5.3-flash' => ['GLM 5.3 Flash (Vision)'],
                'glm-5.2' => ['GLM 5.2'],
                'glm-5.1' => ['GLM 5.1'],
                'glm-5-turbo' => ['GLM 5 Turbo'],
                'glm-5' => ['GLM 5'],
                'glm-4.7' => ['GLM 4.7'],
                'glm-4.6v' => ['GLM 4.6V (Vision)']
            ]
        ],
        'google-pse' => [
            'name' => 'Google PSE',
            'color' => '#4285F4',
            'text' => 'GP',
            'website' => 'https://programmablesearchengine.google.com',
            'key_url' => 'https://programmablesearchengine.google.com/controlpanel/create',
            'default' => 'openai',
            'bases' => ['openai' => 'https://www.googleapis.com/customsearch/v1?cx={cx}'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://www.googleapis.com/customsearch/v1',
                    'cost' => 0.005,
                    'types' => ['web', 'news'],
                    'default' => 5,
                    'max' => 10,
                    'timeout' => 10,
                    'models' => [
                        'google-pse' => ['Google PSE']
                    ]
                ]
            ],
            'models' => []
        ],
        'groq' => [
            'name' => 'Groq',
            'color' => '#F55036',
            'text' => 'GQ',
            'website' => 'https://groq.com',
            'key_url' => 'https://console.groq.com/keys',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.groq.com/openai/v1'],
            'models_url' => 'https://api.groq.com/openai/v1/models',
            'media' => [
                'stt' => [
                    'url' => 'https://api.groq.com/openai/v1/audio/transcriptions',
                    'format' => 'openai',
                    'auth' => 'bearer',
                    'models' => [
                        'whisper-large-v3' => ['Whisper Large v3'],
                        'whisper-large-v3-turbo' => ['Whisper Large v3 Turbo'],
                        'distil-whisper-large-v3-en' => ['Distil Whisper Large v3 EN']
                    ]
                ]
            ],
            'models' => [
                'llama-3.3-70b-versatile' => ['Llama 3.3 70B'],
                'qwen/qwen3.8-27b' => ['Qwen 3.8 27B'],
                'meta-llama/llama-4-maverick-17b-128e-instruct' => ['Llama 4 Maverick'],
                'qwen/qwen3-32b' => ['Qwen3 32B'],
                'openai/gpt-oss-120b' => ['GPT-OSS 120B']
            ]
        ],
        'huggingface' => [
            'name' => 'HuggingFace',
            'color' => '#FFD21E',
            'text' => 'HF',
            'website' => 'https://huggingface.co',
            'key_url' => 'https://huggingface.co/settings/tokens',
            'note' => 'Runs through the Inference Providers router. Image and speech models are billed by the provider selected per model.',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://router.huggingface.co'],
            'media_only' => true,
            'media' => [
                'image' => [
                    'url' => 'https://router.huggingface.co',
                    'map' => [
                        'black-forest-labs/FLUX.1-schnell' => 'fal-ai/fal-ai/flux/schnell',
                        'black-forest-labs/FLUX.1-dev' => 'fal-ai/fal-ai/flux/dev',
                        'black-forest-labs/FLUX.1-Krea-dev' => 'fal-ai/fal-ai/flux/krea',
                        'black-forest-labs/FLUX.1-Kontext-dev' => ['path' => 'fal-ai/fal-ai/flux-kontext/dev', 'task' => 'image-to-image', 'imageField' => 'image_url'],
                        'black-forest-labs/FLUX.2-dev' => ['path' => 'fal-ai/fal-ai/flux-2/edit', 'task' => 'image-to-image'],
                        'black-forest-labs/FLUX.2-klein-9B' => ['path' => 'fal-ai/fal-ai/flux-2/klein/9b/edit', 'task' => 'image-to-image'],
                        'black-forest-labs/FLUX.2-klein-4B' => ['path' => 'fal-ai/fal-ai/flux-2/klein/4b/distilled/edit', 'task' => 'image-to-image'],
                        'black-forest-labs/FLUX.2-klein-base-9B' => ['path' => 'fal-ai/fal-ai/flux-2/klein/9b/base/edit', 'task' => 'image-to-image'],
                        'black-forest-labs/FLUX.2-klein-base-4B' => ['path' => 'fal-ai/fal-ai/flux-2/klein/4b/base/edit', 'task' => 'image-to-image'],
                        'stabilityai/stable-diffusion-xl-base-1.0' => 'fal-ai/fal-ai/fast-sdxl',
                        'stabilityai/stable-diffusion-3.5-large' => 'fal-ai/fal-ai/stable-diffusion-v35-large',
                        'stabilityai/stable-diffusion-3.5-large-turbo' => 'fal-ai/fal-ai/stable-diffusion-v35-large/turbo',
                        'Qwen/Qwen-Image' => 'fal-ai/fal-ai/qwen-image',
                        'Qwen/Qwen-Image-2512' => 'fal-ai/fal-ai/qwen-image-2512',
                        'Qwen/Qwen-Image-Edit' => ['path' => 'fal-ai/fal-ai/qwen-image-edit', 'task' => 'image-to-image'],
                        'Qwen/Qwen-Image-Edit-2509' => ['path' => 'fal-ai/fal-ai/qwen-image-edit-2509', 'task' => 'image-to-image'],
                        'Qwen/Qwen-Image-Edit-2511' => ['path' => 'fal-ai/fal-ai/qwen-image-edit-plus', 'task' => 'image-to-image'],
                        'ideogram-ai/ideogram-4-fp8' => 'fal-ai/ideogram/v4',
                        'tencent/HunyuanImage-3.0' => 'fal-ai/fal-ai/hunyuan-image/v3/text-to-image',
                        'Tongyi-MAI/Z-Image-Turbo' => 'fal-ai/fal-ai/z-image/turbo',
                        'krea/Krea-2-Turbo' => 'fal-ai/fal-ai/krea-2/turbo',
                        'HiDream-ai/HiDream-I1-Fast' => 'fal-ai/fal-ai/hidream-i1-fast',
                        'playgroundai/playground-v2.5-1024px-aesthetic' => 'fal-ai/fal-ai/playground-v25'
                    ],
                    'models' => [
                        'black-forest-labs/FLUX.1-schnell' => ['FLUX.1 Schnell'],
                        'black-forest-labs/FLUX.1-dev' => ['FLUX.1 Dev'],
                        'black-forest-labs/FLUX.1-Krea-dev' => ['FLUX.1 Krea'],
                        'black-forest-labs/FLUX.1-Kontext-dev' => ['FLUX.1 Kontext'],
                        'black-forest-labs/FLUX.2-dev' => ['FLUX.2 Dev'],
                        'black-forest-labs/FLUX.2-klein-9B' => ['FLUX.2 Klein 9B'],
                        'black-forest-labs/FLUX.2-klein-4B' => ['FLUX.2 Klein 4B'],
                        'black-forest-labs/FLUX.2-klein-base-9B' => ['FLUX.2 Klein Base 9B'],
                        'black-forest-labs/FLUX.2-klein-base-4B' => ['FLUX.2 Klein Base 4B'],
                        'stabilityai/stable-diffusion-xl-base-1.0' => ['SDXL Base 1.0'],
                        'stabilityai/stable-diffusion-3.5-large' => ['Stable Diffusion 3.5 Large'],
                        'stabilityai/stable-diffusion-3.5-large-turbo' => ['Stable Diffusion 3.5 Large Turbo'],
                        'Qwen/Qwen-Image' => ['Qwen Image'],
                        'Qwen/Qwen-Image-2512' => ['Qwen Image 2512'],
                        'Qwen/Qwen-Image-Edit' => ['Qwen Image Edit'],
                        'Qwen/Qwen-Image-Edit-2509' => ['Qwen Image Edit 2509'],
                        'Qwen/Qwen-Image-Edit-2511' => ['Qwen Image Edit 2511'],
                        'ideogram-ai/ideogram-4-fp8' => ['Ideogram 4'],
                        'tencent/HunyuanImage-3.0' => ['HunyuanImage 3.0'],
                        'Tongyi-MAI/Z-Image-Turbo' => ['Z-Image Turbo'],
                        'krea/Krea-2-Turbo' => ['Krea 2 Turbo'],
                        'HiDream-ai/HiDream-I1-Fast' => ['HiDream I1 Fast'],
                        'playgroundai/playground-v2.5-1024px-aesthetic' => ['Playground v2.5']
                    ]
                ],
                'stt' => [
                    'url' => 'https://router.huggingface.co/hf-inference/models',
                    'format' => 'huggingface-asr',
                    'auth' => 'bearer',
                    'models' => [
                        'openai/whisper-large-v3' => ['Whisper Large v3 (HF)'],
                        'openai/whisper-large-v3-turbo' => ['Whisper Large v3 Turbo (HF)']
                    ]
                ]
            ],
            'models' => []
        ],
        'hyperbolic' => [
            'name' => 'Hyperbolic',
            'color' => '#00D4FF',
            'text' => 'HY',
            'website' => 'https://hyperbolic.xyz',
            'key_url' => 'https://app.hyperbolic.xyz/settings',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.hyperbolic.xyz/v1'],
            'models_url' => 'https://api.hyperbolic.xyz/v1/models',
            'models' => [
                'Qwen/QwQ-32B' => ['QwQ 32B'],
                'deepseek-ai/DeepSeek-R1' => ['DeepSeek R1'],
                'deepseek-ai/DeepSeek-V3' => ['DeepSeek V3'],
                'meta-llama/Llama-3.3-70B-Instruct' => ['Llama 3.3 70B'],
                'meta-llama/Llama-3.2-3B-Instruct' => ['Llama 3.2 3B'],
                'Qwen/Qwen2.5-72B-Instruct' => ['Qwen 2.5 72B'],
                'Qwen/Qwen2.5-Coder-32B-Instruct' => ['Qwen 2.5 Coder 32B'],
                'NousResearch/Hermes-3-Llama-3.1-70B' => ['Hermes 3 70B']
            ]
        ],
        'inworld' => [
            'name' => 'Inworld TTS',
            'color' => '#FF6B6B',
            'text' => 'IW',
            'website' => 'https://inworld.ai',
            'key_url' => 'https://platform.inworld.ai/api-keys',
            'note' => 'Free tier: 40 minutes/month TTS. Paid: TTS-1.5 Mini $0.01/min ($15/1M chars), TTS-1.5 Max $0.025/min ($30/1M chars). 270+ voices, 15 languages.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.inworld.ai/tts/v1/voice'],
            'media_only' => true,
            'media' => [
                'tts' => [
                    'url' => 'https://api.inworld.ai/tts/v1/voice',
                    'format' => 'inworld',
                    'models' => [
                        'inworld-tts-1.5-mini' => ['Inworld TTS 1.5 Mini ($0.01/min)'],
                        'inworld-tts-1.5-max' => ['Inworld TTS 1.5 Max ($0.025/min)']
                    ]
                ]
            ],
            'models' => []
        ],
        'jina-ai' => [
            'name' => 'Jina AI',
            'color' => '#2563EB',
            'text' => 'JA',
            'website' => 'https://jina.ai',
            'key_url' => 'https://jina.ai/?sui=apikey',
            'note' => '10M free tokens on signup (non-commercial), no credit card required.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.jina.ai/v1'],
            'media_only' => true,
            'media' => [
                'embedding' => [
                    'url' => 'https://api.jina.ai/v1/embeddings',
                    'models' => [
                        'jina-embeddings-v3' => ['Jina Embeddings v3'],
                        'jina-embeddings-v2-base-en' => ['Jina Embeddings v2 Base EN'],
                        'jina-embeddings-v2-base-code' => ['Jina Embeddings v2 Base Code']
                    ]
                ]
            ],
            'models' => []
        ],
        'jina-reader' => [
            'name' => 'Jina Reader',
            'color' => '#000000',
            'text' => 'JR',
            'website' => 'https://jina.ai/reader',
            'key_url' => 'https://jina.ai/?sui=apikey',
            'default' => 'openai',
            'bases' => ['openai' => 'https://s.jina.ai'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://s.jina.ai',
                    'types' => ['web', 'news'],
                    'default' => 5,
                    'max' => 20,
                    'timeout' => 20,
                    'models' => [
                        'jina-reader' => ['Jina Reader']
                    ]
                ],
                'fetch' => [
                    'url' => 'https://r.jina.ai',
                    'cost' => 0,
                    'formats' => ['markdown', 'text', 'html'],
                    'timeout' => 30,
                    'models' => [
                        'jina-reader' => ['Jina Reader']
                    ]
                ]
            ],
            'models' => []
        ],
        'linkup' => [
            'name' => 'Linkup',
            'color' => '#0EA5E9',
            'text' => 'LK',
            'website' => 'https://linkup.so',
            'key_url' => 'https://app.linkup.so/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.linkup.so/v1/search'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://api.linkup.so/v1/search',
                    'cost' => 0.005,
                    'types' => ['web'],
                    'default' => 5,
                    'max' => 50,
                    'timeout' => 10,
                    'models' => [
                        'linkup' => ['Linkup']
                    ]
                ]
            ],
            'models' => []
        ],
        'minimax-cn' => [
            'name' => 'Minimax (China)',
            'color' => '#DC2626',
            'text' => 'MC',
            'website' => 'https://www.minimaxi.com',
            'key_url' => 'https://platform.minimaxi.com/user-center/basic-information/interface-key',
            'default' => 'anthropic',
            'bases' => ['openai' => 'https://api.minimaxi.com/v1', 'anthropic' => 'https://api.minimaxi.com/anthropic'],
            'suffix' => '?beta=true',
            'inject' => 'all',
            'quirks' => ['dropOutputConfig' => true, 'requireClaudeToolType' => true],
            'media' => [
                'tts' => [
                    'url' => 'https://api.minimaxi.com/v1/t2a_v2',
                    'format' => 'minimax-tts',
                    'models' => [
                        'speech-2.8-hd' => ['Speech 2.8 HD'],
                        'speech-2.8-turbo' => ['Speech 2.8 Turbo'],
                        'speech-2.6-hd' => ['Speech 2.6 HD'],
                        'speech-2.6-turbo' => ['Speech 2.6 Turbo'],
                        'speech-02-hd' => ['Speech 02 HD'],
                        'speech-02-turbo' => ['Speech 02 Turbo'],
                        'speech-01-hd' => ['Speech 01 HD'],
                        'speech-01-turbo' => ['Speech 01 Turbo']
                    ]
                ]
            ],
            'models' => [
                'MiniMax-M3.1-Flash' => ['MiniMax M3.1 Flash'],
                'MiniMax-M3' => ['MiniMax M3'],
                'MiniMax-M4' => ['MiniMax M4'],
                'MiniMax-M4-Highspeed' => ['MiniMax M4 Highspeed'],
                'DeepSeek-Flash' => ['DeepSeek Flash'],
                'MiniMax-M2.7' => ['MiniMax M2.7'],
                'MiniMax-M2.5' => ['MiniMax M2.5'],
                'MiniMax-M2.1' => ['MiniMax M2.1']
            ]
        ],
        'minimax' => [
            'name' => 'Minimax Coding',
            'color' => '#7C3AED',
            'text' => 'MM',
            'website' => 'https://www.minimaxi.com',
            'key_url' => 'https://platform.minimaxi.com/user-center/basic-information/interface-key',
            'default' => 'anthropic',
            'bases' => ['openai' => 'https://api.minimax.io/v1', 'anthropic' => 'https://api.minimax.io/anthropic'],
            'suffix' => '?beta=true',
            'inject' => 'all',
            'quirks' => ['dropOutputConfig' => true, 'requireClaudeToolType' => true],
            'media' => [
                'image' => [
                    'url' => 'https://api.minimaxi.com/v1/images/generations',
                    'models' => [
                        'minimax-image-01' => ['MiniMax Image 01']
                    ]
                ],
                'tts' => [
                    'url' => 'https://api.minimax.io/v1/t2a_v2',
                    'format' => 'minimax-tts',
                    'models' => [
                        'speech-2.8-hd' => ['Speech 2.8 HD'],
                        'speech-2.8-turbo' => ['Speech 2.8 Turbo'],
                        'speech-2.6-hd' => ['Speech 2.6 HD'],
                        'speech-2.6-turbo' => ['Speech 2.6 Turbo'],
                        'speech-02-hd' => ['Speech 02 HD'],
                        'speech-02-turbo' => ['Speech 02 Turbo'],
                        'speech-01-hd' => ['Speech 01 HD'],
                        'speech-01-turbo' => ['Speech 01 Turbo']
                    ]
                ],
                'search' => [
                    'url' => 'https://api.minimaxi.com/v1/text/chatcompletion_v2',
                    'chat' => 'MiniMax-M2.7',
                    'models' => [
                        'minimax' => ['Minimax Coding (tìm kiếm web)']
                    ]
                ]
            ],
            'models' => [
                'MiniMax-M3.1-Flash' => ['MiniMax M3.1 Flash'],
                'MiniMax-M3' => ['MiniMax M3'],
                'MiniMax-M4' => ['MiniMax M4'],
                'MiniMax-M4-Highspeed' => ['MiniMax M4 Highspeed'],
                'DeepSeek-Flash' => ['DeepSeek Flash'],
                'MiniMax-M2.7' => ['MiniMax M2.7'],
                'MiniMax-M2.5' => ['MiniMax M2.5'],
                'MiniMax-M2.1' => ['MiniMax M2.1']
            ]
        ],
        'mistral' => [
            'name' => 'Mistral',
            'color' => '#FF7000',
            'text' => 'MI',
            'website' => 'https://mistral.ai',
            'key_url' => 'https://console.mistral.ai/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.mistral.ai/v1'],
            'quirks' => ['dropClientMetadata' => true],
            'models_url' => 'https://api.mistral.ai/v1/models',
            'media' => [
                'embedding' => [
                    'url' => 'https://api.mistral.ai/v1/embeddings',
                    'models' => [
                        'mistral-embed' => ['Mistral Embed']
                    ]
                ]
            ],
            'models' => [
                'mistral-large-latest' => ['Mistral Large 4'],
                'mistral-5-nano' => ['Mistral 5 Nano (Preview)'],
                'mistral-5-flash' => ['Mistral 5 Flash (Preview)'],
                'zai-glm-5-4' => ['GLM 5.4'],
                'codestral-latest' => ['Codestral'],
                'mistral-medium-latest' => ['Mistral Medium 3']
            ]
        ],
        'nanobanana' => [
            'name' => 'NanoBanana API',
            'color' => '#FFD700',
            'text' => '🍌',
            'website' => 'https://nanobananaapi.ai',
            'key_url' => 'https://nanobananaapi.ai/dashboard',
            'note' => '3rd-party proxy for Google Nano Banana (Gemini 2.5/3 Flash Image). For official, use Gemini provider.',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.nanobananaapi.ai/api/v1/nanobanana'],
            'media_only' => true,
            'media' => [
                'image' => [
                    'url' => 'https://api.nanobananaapi.ai/api/v1/nanobanana/generate',
                    'poll' => 'https://api.nanobananaapi.ai/api/v1/nanobanana/record-info',
                    'models' => [
                        'nanobanana-flash' => ['NanoBanana Flash'],
                        'nanobanana-pro' => ['NanoBanana Pro']
                    ]
                ]
            ],
            'models' => []
        ],
        'nebius' => [
            'name' => 'Nebius AI',
            'color' => '#6C5CE7',
            'text' => 'NB',
            'website' => 'https://nebius.com',
            'key_url' => 'https://studio.nebius.com/settings/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.studio.nebius.ai/v1'],
            'models_url' => 'https://api.studio.nebius.ai/v1/models',
            'media' => [
                'embedding' => [
                    'url' => 'https://api.tokenfactory.nebius.com/v1/embeddings',
                    'models' => [
                        'Qwen/Qwen3-Embedding-8B' => ['Qwen3 Embedding 8B']
                    ]
                ]
            ],
            'models' => [
                'meta-llama/Llama-3.3-70B-Instruct' => ['Llama 3.3 70B Instruct']
            ]
        ],
        'nvidia' => [
            'name' => 'NVIDIA NIM',
            'color' => '#76B900',
            'text' => 'NV',
            'website' => 'https://developer.nvidia.com/nim',
            'key_url' => 'https://build.nvidia.com/settings/api-keys',
            'note' => 'Free access for NVIDIA Developer Program members (prototyping & testing).',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://integrate.api.nvidia.com/v1'],
            'quirks' => ['dropClientMetadata' => true, 'forceNonEmptyContentModels' => ['nvidia/nemotron-3.5-lightning-30b-a3b']],
            'models_url' => 'https://integrate.api.nvidia.com/v1/models',
            'media' => [
                'tts' => [
                    'url' => 'https://integrate.api.nvidia.com/v1/audio/speech',
                    'format' => 'nvidia-tts',
                    'models' => [
                        'fastpitch' => ['FastPitch'],
                        'tacotron2' => ['Tacotron2']
                    ]
                ],
                'embedding' => [
                    'url' => 'https://integrate.api.nvidia.com/v1/embeddings',
                    'models' => [
                        'nvidia/nemotron-3.5-embed-8b' => ['Nemotron 3.5 Embed 8B', true],
                        'nvidia/nemotron-3.5-embed-1b' => ['Nemotron 3.5 Embed 1B', true],
                        'nvidia/nemotron-3-embed-1b' => ['Nemotron 3 Embed 1B', true],
                        'nvidia/nv-embedqa-mistral-7b-v2' => ['NV EmbedQA Mistral 7B v2', true],
                        'nvidia/embed-qa-4' => ['Embed QA 4', true],
                        'nvidia/llama-3.2-nemoretriever-1b-vlm-embed-v1' => ['Llama 3.2 Nemoretriever 1B VLM Embed v1', true],
                        'nvidia/llama-3.2-nv-embedqa-1b-v1' => ['Llama 3.2 NV EmbedQA 1B v1', true],
                        'nvidia/nvclip' => ['NVCLIP']
                    ]
                ]
            ],
            'models' => [
                'nvidia/nemotron-3.5-lightning-30b-a3b' => ['Nemotron 3.5 Lightning'],
                'qwen/qwen4-35b-a3b' => ['Qwen4 35B A3B'],
                'stepfun-ai/step-5-preview' => ['Step 5 Preview'],
                'thinkingmachines/inkling-2-mini' => ['Inkling 2 Mini'],
                'thinkingmachines/inkling-2-small' => ['Inkling 2 Small'],
                'nvidia/nemotron-3.5-super-vl-120b-a12b' => ['Nemotron 3.5 Super VL 120B'],
                'moonshotai/kimi-k3.1-pro' => ['Kimi K3.1 Pro'],
                'z-ai/glm-5.3-flash' => ['GLM 5.3 Flash'],
                'nvidia/nemotron-3.5-bolt-e4b' => ['Nemotron 3.5 Bolt'],
                'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning' => ['Nemotron 3 Nano Omni'],
                'nvidia/nemotron-3-ultra-550b-a55b' => ['Nemotron 3 Ultra'],
                'poolside/laguna-xs-2.1' => ['Laguna XS 2.1'],
                'meta/llama-guard-4-12b' => ['Llama Guard 4 12B'],
                'nvidia/riva-translate-4b-instruct-v2' => ['Riva Translate 4B v2'],
                'meta/llama-3.3-70b-instruct' => ['Llama 3.3 70B Instruct'],
                'minimaxai/minimax-m2.7' => ['MiniMax M2.7'],
                'minimaxai/minimax-m3' => ['MiniMax M3'],
                'minimaxai/minimax-m3.1-flash' => ['MiniMax M3.1 Flash'],
                'z-ai/glm-5.2' => ['GLM 5.2'],
                'deepseek-ai/deepseek-v4-pro' => ['DeepSeek V4 Pro'],
                'deepseek-ai/deepseek-v4-flash' => ['DeepSeek V4 Flash'],
                'moonshotai/kimi-k2.6' => ['Kimi K2.6']
            ]
        ],
        'ollama-local' => [
            'name' => 'Ollama Local',
            'color' => '#ffffff',
            'text' => 'OL',
            'website' => 'https://ollama.com',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'http://localhost:11434/v1'],
            'no_key' => true,
            'media' => [
                'tts' => [
                    'url' => 'http://localhost:11434/v1/audio/speech',
                    'format' => 'openai',
                    'models' => [
                        'phonon:latest' => ['Phonon (Latest)'],
                        'phonon' => ['Phonon'],
                        'phonon:multilingual' => ['Phonon Multilingual'],
                        'phonon:40m-multilingual' => ['Phonon 40M Multilingual'],
                        'phonon:en' => ['Phonon English'],
                        'phonon:31m-en' => ['Phonon 31M English'],
                        'phonon:40m-en' => ['Phonon 40M English'],
                        'phonon:de' => ['Phonon German'],
                        'phonon:40m-de' => ['Phonon 40M German'],
                        'phonon:es' => ['Phonon Spanish'],
                        'phonon:40m-es' => ['Phonon 40M Spanish'],
                        'phonon:fr' => ['Phonon French'],
                        'phonon:40m-fr' => ['Phonon 40M French'],
                        'phonon:pt' => ['Phonon Portuguese'],
                        'phonon:40m-pt' => ['Phonon 40M Portuguese']
                    ]
                ],
                'embedding' => [
                    'url' => 'http://localhost:11434/v1/embeddings',
                    'models' => [
                        'nomic-embed-text' => ['Nomic Embed Text'],
                        'nomic-embed-text:latest' => ['Nomic Embed Text (Latest)'],
                        'nomic-embed-text:v1.5' => ['Nomic Embed Text v1.5'],
                        'nomic-embed-text:137m-v1.5-fp16' => ['Nomic Embed Text 137M v1.5 (FP16)'],
                        'nomic-embed-text-v2-moe' => ['Nomic Embed Text v2 MoE'],
                        'nomic-embed-text-v2-moe:latest' => ['Nomic Embed Text v2 MoE (Latest)'],
                        'qwen3-embedding' => ['Qwen3 Embedding'],
                        'qwen3-embedding:latest' => ['Qwen3 Embedding (Latest)'],
                        'qwen3-embedding:8b' => ['Qwen3 Embedding 8B'],
                        'qwen3-embedding:8b-q4_K_M' => ['Qwen3 Embedding 8B (Q4_K_M)'],
                        'qwen3-embedding:8b-q8_0' => ['Qwen3 Embedding 8B (Q8_0)'],
                        'qwen3-embedding:8b-fp16' => ['Qwen3 Embedding 8B (FP16)'],
                        'qwen3-embedding:4b' => ['Qwen3 Embedding 4B'],
                        'qwen3-embedding:4b-q4_K_M' => ['Qwen3 Embedding 4B (Q4_K_M)'],
                        'qwen3-embedding:4b-q8_0' => ['Qwen3 Embedding 4B (Q8_0)'],
                        'qwen3-embedding:4b-fp16' => ['Qwen3 Embedding 4B (FP16)'],
                        'qwen3-embedding:0.6b' => ['Qwen3 Embedding 0.6B'],
                        'qwen3-embedding:0.6b-q8_0' => ['Qwen3 Embedding 0.6B (Q8_0)'],
                        'qwen3-embedding:0.6b-fp16' => ['Qwen3 Embedding 0.6B (FP16)'],
                        'bge-m3' => ['BGE M3'],
                        'bge-m3:latest' => ['BGE M3 (Latest)'],
                        'bge-m3:567m' => ['BGE M3 567M'],
                        'bge-m3:567m-fp16' => ['BGE M3 567M (FP16)'],
                        'bge-large' => ['BGE Large'],
                        'bge-large:latest' => ['BGE Large (Latest)'],
                        'bge-large:335m' => ['BGE Large 335M'],
                        'bge-large:335m-en-v1.5-fp16' => ['BGE Large 335M EN v1.5 (FP16)'],
                        'mxbai-embed-large' => ['mxbai Embed Large'],
                        'mxbai-embed-large:latest' => ['mxbai Embed Large (Latest)'],
                        'mxbai-embed-large:335m' => ['mxbai Embed Large 335M'],
                        'mxbai-embed-large:v1' => ['mxbai Embed Large v1'],
                        'mxbai-embed-large:335m-v1-fp16' => ['mxbai Embed Large 335M v1 (FP16)'],
                        'embeddinggemma' => ['EmbeddingGemma'],
                        'embeddinggemma:latest' => ['EmbeddingGemma (Latest)'],
                        'embeddinggemma:300m' => ['EmbeddingGemma 300M'],
                        'embeddinggemma:300m-bf16' => ['EmbeddingGemma 300M (BF16)'],
                        'embeddinggemma:300m-qat-q4_0' => ['EmbeddingGemma 300M (QAT Q4_0)'],
                        'embeddinggemma:300m-qat-q8_0' => ['EmbeddingGemma 300M (QAT Q8_0)'],
                        'embeddinggemma-2' => ['EmbeddingGemma 2'],
                        'embeddinggemma-2:latest' => ['EmbeddingGemma 2 (Latest)'],
                        'embeddinggemma-2:740m' => ['EmbeddingGemma 2 740M'],
                        'embeddinggemma-2:740m-bf16' => ['EmbeddingGemma 2 740M (BF16)'],
                        'embeddinggemma-2:740m-q8_0' => ['EmbeddingGemma 2 740M (Q8_0)'],
                        'embeddinggemma-2:570m' => ['EmbeddingGemma 2 570M'],
                        'embeddinggemma-2:570m-bf16-text-audio' => ['EmbeddingGemma 2 570M Audio (BF16)'],
                        'embeddinggemma-2:570m-q8_0-text-audio' => ['EmbeddingGemma 2 570M Audio (Q8_0)'],
                        'embeddinggemma-2:440m' => ['EmbeddingGemma 2 440M'],
                        'embeddinggemma-2:440m-bf16-text-vision' => ['EmbeddingGemma 2 440M Vision (BF16)'],
                        'embeddinggemma-2:440m-q8_0-text-vision' => ['EmbeddingGemma 2 440M Vision (Q8_0)'],
                        'embeddinggemma-2:270m' => ['EmbeddingGemma 2 270M'],
                        'embeddinggemma-2:270m-bf16-text' => ['EmbeddingGemma 2 270M Text (BF16)'],
                        'embeddinggemma-2:270m-q8_0-text' => ['EmbeddingGemma 2 270M Text (Q8_0)'],
                        'all-minilm' => ['All-MiniLM'],
                        'all-minilm:latest' => ['All-MiniLM (Latest)'],
                        'all-minilm:33m' => ['All-MiniLM 33M (L12)'],
                        'all-minilm:22m' => ['All-MiniLM 22M (L6)'],
                        'all-minilm:l12-v2' => ['All-MiniLM L12 v2'],
                        'all-minilm:l6-v2' => ['All-MiniLM L6 v2'],
                        'all-minilm:33m-l12-v2-fp16' => ['All-MiniLM 33M L12 v2 (FP16)'],
                        'all-minilm:22m-l6-v2-fp16' => ['All-MiniLM 22M L6 v2 (FP16)'],
                        'snowflake-arctic-embed' => ['Snowflake Arctic Embed'],
                        'snowflake-arctic-embed:latest' => ['Snowflake Arctic Embed (Latest)'],
                        'snowflake-arctic-embed:335m' => ['Snowflake Arctic Embed 335M (L)'],
                        'snowflake-arctic-embed:137m' => ['Snowflake Arctic Embed 137M (M-Long)'],
                        'snowflake-arctic-embed:110m' => ['Snowflake Arctic Embed 110M (M)'],
                        'snowflake-arctic-embed:33m' => ['Snowflake Arctic Embed 33M (S)'],
                        'snowflake-arctic-embed:22m' => ['Snowflake Arctic Embed 22M (XS)'],
                        'snowflake-arctic-embed:l' => ['Snowflake Arctic Embed L'],
                        'snowflake-arctic-embed:m' => ['Snowflake Arctic Embed M'],
                        'snowflake-arctic-embed:m-long' => ['Snowflake Arctic Embed M-Long'],
                        'snowflake-arctic-embed:s' => ['Snowflake Arctic Embed S'],
                        'snowflake-arctic-embed:xs' => ['Snowflake Arctic Embed XS'],
                        'snowflake-arctic-embed:335m-l-fp16' => ['Snowflake Arctic Embed 335M L (FP16)'],
                        'snowflake-arctic-embed:137m-m-long-fp16' => ['Snowflake Arctic Embed 137M M-Long (FP16)'],
                        'snowflake-arctic-embed:110m-m-fp16' => ['Snowflake Arctic Embed 110M M (FP16)'],
                        'snowflake-arctic-embed:33m-s-fp16' => ['Snowflake Arctic Embed 33M S (FP16)'],
                        'snowflake-arctic-embed:22m-xs-fp16' => ['Snowflake Arctic Embed 22M XS (FP16)'],
                        'snowflake-arctic-embed2' => ['Snowflake Arctic Embed 2'],
                        'snowflake-arctic-embed2:latest' => ['Snowflake Arctic Embed 2 (Latest)'],
                        'snowflake-arctic-embed2:568m' => ['Snowflake Arctic Embed 2 568M'],
                        'snowflake-arctic-embed2:568m-l-fp16' => ['Snowflake Arctic Embed 2 568M L (FP16)'],
                        'granite-embedding' => ['Granite Embedding'],
                        'granite-embedding:latest' => ['Granite Embedding (Latest)'],
                        'granite-embedding:278m' => ['Granite Embedding 278M (Multilingual)'],
                        'granite-embedding:30m' => ['Granite Embedding 30M (EN)'],
                        'granite-embedding:30m-en' => ['Granite Embedding 30M EN'],
                        'granite-embedding:278m-fp16' => ['Granite Embedding 278M (FP16)'],
                        'granite-embedding:30m-en-fp16' => ['Granite Embedding 30M EN (FP16)'],
                        'paraphrase-multilingual' => ['Paraphrase Multilingual'],
                        'paraphrase-multilingual:latest' => ['Paraphrase Multilingual (Latest)'],
                        'paraphrase-multilingual:278m' => ['Paraphrase Multilingual 278M'],
                        'paraphrase-multilingual:278m-mpnet-base-v2-fp16' => ['Paraphrase Multilingual 278M (FP16)'],
                        'laya' => ['Laya'],
                        'laya:latest' => ['Laya (Latest)'],
                        'laya:421m-english-bf16' => ['Laya 421M English (BF16)'],
                        'laya:322m-multilingual-bf16' => ['Laya 322M Multilingual (BF16)'],
                        'laya:421m-typed-decisions-bf16' => ['Laya 421M Decisions (BF16)']
                    ]
                ]
            ],
            'models' => []
        ],
        'ollama' => [
            'name' => 'Ollama Cloud',
            'color' => '#ffffff',
            'text' => 'OL',
            'website' => 'https://ollama.com',
            'key_url' => 'https://ollama.com/settings/keys',
            'note' => 'Free tier: light usage, 1 cloud model at a time (limits reset every 5h & 7d). Pro $20/mo · Max $100/mo.',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://ollama.com/v1'],
            'media' => [
                'fetch' => [
                    'url' => 'https://ollama.com/api/web_fetch',
                    'formats' => ['markdown'],
                    'timeout' => 30,
                    'models' => [
                        'ollama' => ['Ollama Cloud (đọc trang web)']
                    ]
                ],
                'search' => [
                    'url' => 'https://ollama.com/api/web_search',
                    'cost' => 0,
                    'id' => 'ollama-search',
                    'types' => ['web'],
                    'default' => 5,
                    'max' => 10,
                    'timeout' => 10,
                    'models' => [
                        'ollama-search' => ['Ollama Search']
                    ]
                ]
            ],
            'models' => [
                'gpt-oss:120b' => ['GPT OSS 120B'],
                'glm-5.4' => ['GLM 5.4'],
                'ergo' => ['Amazon Ergo'],
                'kimi-k3.1-pro' => ['Kimi K3.1 Pro'],
                'deepseek-v4.1-flash:1214' => ['DeepSeek V4.1 Flash 1214'],
                'minimax-m3.1-flash' => ['MiniMax M3.1 Flash'],
                'inkling-2-small' => ['Inkling 2 Small'],
                'kimi-k2.5' => ['Kimi K2.5'],
                'glm-5' => ['GLM 5'],
                'minimax-m2.5' => ['MiniMax M2.5'],
                'glm-4.7-flash' => ['GLM 4.7 Flash'],
                'qwen3.5' => ['Qwen3.5'],
                'minimax-m3' => ['MiniMax M3'],
                'deepseek-v4.1-flash:cloud' => ['DeepSeek V4.1 Flash']
            ]
        ],
        'opencode-go' => [
            'name' => 'OpenCode Go',
            'color' => '#E87040',
            'text' => 'OC',
            'website' => 'https://opencode.ai/auth',
            'key_url' => 'https://opencode.ai/auth',
            'note' => 'OpenCode Go subscription: $5/mo (then 10/mo). Sign in with your OpenCode Console account or paste an API key.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://opencode.ai/inference/go/openai/v1', 'anthropic' => 'https://opencode.ai/inference/go/anthropic', 'responses' => 'https://opencode.ai/inference/go/openai/v1'],
            'thinking_by' => ['anthropic' => 'claude-adaptive', 'responses' => 'openai-responses'],
            'models_url' => 'https://opencode.ai/inference/go/v1/models',
            'models' => [
                'deepseek-flash' => ['DeepSeek Flash', '', ['openai']],
                'step-5' => ['Step 5', '', ['openai']],
                'glm-5.4' => ['GLM 5.4', '', ['openai']],
                'minimax-m4' => ['MiniMax M4', '', ['openai', 'anthropic']],
                'qwen4-max' => ['Qwen4 Max', '', ['anthropic']],
                'deepseek-v4.1-flash-fast' => ['DeepSeek V4.1 Flash Fast', '', ['openai']],
                'glm-5.3-fast' => ['GLM 5.3 Fast', '', ['openai']],
                'kimi-k3.1-pro-fast' => ['Kimi K3.1 Pro Fast', '', ['openai']],
                'glm-5.3-flash' => ['GLM 5.3 Flash (Vision)', '', ['openai']],
                'glm-5.3' => ['GLM 5.3', '', ['openai']],
                'glm-5.2' => ['GLM 5.2', '', ['openai']],
                'glm-5.1' => ['GLM 5.1', '', ['openai']],
                'glm-5' => ['GLM 5', '', ['openai']],
                'kimi-k2.7-code' => ['Kimi K2.7 Code', '', ['openai']],
                'kimi-k2.6' => ['Kimi K2.6', '', ['openai']],
                'kimi-k2.5' => ['Kimi K2.5', '', ['openai']],
                'kimi-k3' => ['Kimi K3', '', ['openai']],
                'kimi-k3.1-pro' => ['Kimi K3.1 Pro', '', ['openai']],
                'deepseek-v4-pro' => ['DeepSeek V4 Pro', '', ['openai', 'anthropic', 'responses']],
                'deepseek-v4-flash' => ['DeepSeek V4 Flash', '', ['openai', 'anthropic', 'responses']],
                'deepseek-v4-flash-vision-exp' => ['DeepSeek V4 Flash Vision (Exp)', '', ['openai', 'anthropic', 'responses']],
                'deepseek-v4.1-flash' => ['DeepSeek V4.1 Flash', '', ['openai', 'anthropic', 'responses']],
                'longcat-2.0' => ['LongCat 2.0', '', ['openai']],
                'mimo-v2.6-flash' => ['MiMo V2.6 Flash', '', ['openai']],
                'mimo-v2.6-pro' => ['MiMo V2.6 Pro', '', ['openai']],
                'mimo-v2.5' => ['MiMo V2.5', '', ['openai']],
                'mimo-v2.5-pro' => ['MiMo V2.5 Pro', '', ['openai']],
                'mimo-v2-pro' => ['MiMo V2 Pro', '', ['openai']],
                'mimo-v2-omni' => ['MiMo V2 Omni', '', ['openai']],
                'minimax-m3' => ['MiniMax M3', '', ['openai', 'anthropic']],
                'minimax-m2.7' => ['MiniMax M2.7', '', ['openai', 'anthropic']],
                'minimax-m2.5' => ['MiniMax M2.5', '', ['openai', 'anthropic']],
                'space-bunny-free' => ['Space Bunny Free', '', ['openai', 'anthropic']],
                'qwen3.8-max' => ['Qwen 3.8 Max', '', ['openai', 'anthropic']],
                'qwen3.8-flash' => ['Qwen 3.8 Flash', '', ['openai', 'anthropic']],
                'qwen3.7-max' => ['Qwen 3.7 Max', '', ['openai', 'anthropic']],
                'qwen3.7-plus' => ['Qwen 3.7 Plus', '', ['openai', 'anthropic']],
                'qwen3.6-plus' => ['Qwen 3.6 Plus', '', ['openai', 'anthropic']],
                'qwen3.5-plus' => ['Qwen 3.5 Plus', '', ['openai', 'anthropic']],
                'hy4-preview' => ['Hy4 Preview', '', ['openai']],
                'hy3' => ['Hy3', '', ['openai']],
                'hy3-preview' => ['Hy3 Preview', '', ['openai']],
                'omen-alpha' => ['Omen Alpha', '', ['openai']],
                'grok-4.7' => ['Grok 4.7', '', ['responses']],
                'grok-4.6' => ['Grok 4.6', '', ['responses']],
                'grok-4.5' => ['Grok 4.5', '', ['responses']],
                'gpt-5.6-luna' => ['GPT 5.6 Luna', '', ['responses']],
                'gpt-6-luna' => ['GPT 6 Luna', '', ['responses']],
                'muse-ember-1.1' => ['Muse Ember 1.1', '', ['responses']],
                'muse-spark-1.2-contributor' => ['Muse Spark 1.2 Contributor', '', ['responses']],
                'muse-spark-1.3-contributor' => ['Muse Spark 1.3 Contributor', '', ['responses']],
                'claude-haiku-5-5' => ['Claude Haiku 5.5', '', ['anthropic']]
            ]
        ],
        'opencode-zen' => [
            'name' => 'OpenCode Zen',
            'color' => '#E87040',
            'text' => 'OZ',
            'website' => 'https://opencode.ai/auth',
            'key_url' => 'https://opencode.ai/auth',
            'note' => 'OpenCode Zen PAYG: pay-as-you-go. Sign in with your OpenCode Console account or paste a key from https://opencode.ai/auth.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://opencode.ai/zen/v1', 'anthropic' => 'https://opencode.ai/zen', 'responses' => 'https://opencode.ai/zen/v1'],
            'models_url' => 'https://opencode.ai/zen/v1/models',
            'models' => [
                'claude-fable-5' => ['Claude Fable 5', '', ['anthropic']],
                'claude-opus-5' => ['Claude Opus 5', '', ['anthropic']],
                'claude-opus-4-8' => ['Claude Opus 4.8', '', ['anthropic']],
                'claude-opus-4-7' => ['Claude Opus 4.7', '', ['anthropic']],
                'claude-opus-4-6' => ['Claude Opus 4.6', '', ['anthropic']],
                'claude-opus-4-5' => ['Claude Opus 4.5', '', ['anthropic']],
                'claude-sonnet-5' => ['Claude Sonnet 5', '', ['anthropic']],
                'claude-sonnet-4-6' => ['Claude Sonnet 4.6', '', ['anthropic']],
                'claude-sonnet-4-5' => ['Claude Sonnet 4.5', '', ['anthropic']],
                'claude-sonnet-4' => ['Claude Sonnet 4', '', ['anthropic']],
                'claude-haiku-4-5' => ['Claude Haiku 4.5', '', ['anthropic']],
                'gemini-3.6-flash' => ['Gemini 3.6 Flash', '', ['openai']],
                'gemini-3.8-flash' => ['Gemini 3.8 Flash', '', ['openai']],
                'gemini-3.7-flash' => ['Gemini 3.7 Flash', '', ['openai']],
                'gemini-3.5-flash-lite' => ['Gemini 3.5 Flash Lite', '', ['openai']],
                'gemini-3.5-flash' => ['Gemini 3.5 Flash', '', ['openai']],
                'gemini-3.1-pro' => ['Gemini 3.1 Pro', '', ['openai']],
                'gemini-3-flash' => ['Gemini 3 Flash', '', ['openai']],
                'gpt-6-astra' => ['GPT 6 Astra', '', ['responses']],
                'gpt-6.3-astra' => ['GPT-6.3 Astra', '', ['responses']],
                'muse-ember-1.1' => ['Muse Ember 1.1', '', ['responses']],
                'grok-4.7' => ['Grok 4.7', '', ['responses']],
                'gpt-5.6-sol' => ['GPT 5.6 Sol', '', ['responses']],
                'gpt-5.6-terra' => ['GPT 5.6 Terra', '', ['responses']],
                'gpt-5.6-luna' => ['GPT 5.6 Luna', '', ['responses']],
                'gpt-5.5' => ['GPT 5.5', '', ['responses']],
                'gpt-5.5-pro' => ['GPT 5.5 Pro', '', ['responses']],
                'gpt-5.4' => ['GPT 5.4', '', ['responses']],
                'gpt-5.4-pro' => ['GPT 5.4 Pro', '', ['responses']],
                'gpt-5.4-mini' => ['GPT 5.4 Mini', '', ['responses']],
                'gpt-5.4-nano' => ['GPT 5.4 Nano', '', ['responses']],
                'gpt-5.3-codex-spark' => ['GPT 5.3 Codex Spark', '', ['responses']],
                'gpt-5.3-codex' => ['GPT 5.3 Codex', '', ['responses']],
                'gpt-5.2' => ['GPT 5.2', '', ['responses']],
                'gpt-5.2-codex' => ['GPT 5.2 Codex', '', ['responses']],
                'gpt-5.1' => ['GPT 5.1', '', ['responses']],
                'gpt-5.1-codex-max' => ['GPT 5.1 Codex Max', '', ['responses']],
                'gpt-5.1-codex' => ['GPT 5.1 Codex', '', ['responses']],
                'gpt-5.1-codex-mini' => ['GPT 5.1 Codex Mini', '', ['responses']],
                'gpt-5' => ['GPT 5', '', ['responses']],
                'gpt-5-codex' => ['GPT 5 Codex', '', ['responses']],
                'gpt-5-nano' => ['GPT 5 Nano', '', ['responses']],
                'grok-build-0.1' => ['Grok Build 0.1', '', ['responses']],
                'grok-4.6' => ['Grok 4.6', '', ['responses']],
                'grok-4.5' => ['Grok 4.5', '', ['responses']],
                'muse-spark-1.3' => ['Muse Spark 1.3', '', ['responses']],
                'muse-spark-1.2' => ['Muse Spark 1.2', '', ['responses']],
                'qwen3.6-plus' => ['Qwen 3.6 Plus', '', ['anthropic']],
                'qwen3.5-plus' => ['Qwen 3.5 Plus', '', ['anthropic']],
                'amazon-ergo-1.0' => ['Amazon Ergo 1.0', '', ['openai']],
                'deepseek-v4.1-flash-fast' => ['DeepSeek V4.1 Flash Fast', '', ['openai']],
                'glm-5.3-fast' => ['GLM 5.3 Fast', '', ['openai']],
                'kimi-k3.1-pro-fast' => ['Kimi K3.1 Pro Fast', '', ['openai']],
                'deepseek-v4-pro' => ['DeepSeek V4 Pro', '', ['openai']],
                'deepseek-v4-flash' => ['DeepSeek V4 Flash', '', ['openai']],
                'deepseek-v4-flash-vision-exp' => ['DeepSeek V4 Flash Vision Exp', '', ['openai']],
                'glm-5.3-flash' => ['GLM 5.3 Flash (Vision)', '', ['openai']],
                'glm-5.3' => ['GLM 5.3', '', ['openai']],
                'glm-5.2' => ['GLM 5.2', '', ['openai']],
                'glm-5.1' => ['GLM 5.1', '', ['openai']],
                'glm-5' => ['GLM 5', '', ['openai']],
                'minimax-m3' => ['MiniMax M3', '', ['openai']],
                'minimax-m2.7' => ['MiniMax M2.7', '', ['openai']],
                'minimax-m2.5' => ['MiniMax M2.5', '', ['openai']],
                'kimi-k3' => ['Kimi K3', '', ['openai']],
                'kimi-k2.7-code' => ['Kimi K2.7 Code', '', ['openai']],
                'kimi-k2.6' => ['Kimi K2.6', '', ['openai']],
                'kimi-k2.5' => ['Kimi K2.5', '', ['openai']],
                'big-pickle' => ['Big Pickle', '', ['openai']],
                'union-alpha' => ['Union Alpha', '', ['anthropic']],
                'deepseek-v4-flash-free' => ['DeepSeek V4 Flash Free', '', ['openai']],
                'mimo-v2.6-flash-free' => ['MiMo V2.6 Flash Free', '', ['openai']],
                'mimo-v2.5-free' => ['MiMo V2.5 Free', '', ['openai']],
                'ling-3.0-flash-fin-free' => ['Ling 3.0 Flash Fin Free', '', ['openai']],
                'nemotron-3-ultra-free' => ['Nemotron 3 Ultra Free', '', ['openai']],
                'nemotron-3.5-lightning-free' => ['Nemotron 3.5 Lightning Free', '', ['openai']],
                'muse-spark-1.3-contributor-free' => ['Muse Spark 1.3 Contributor Free', '', ['responses']],
                'muse-spark-1.2-contributor-free' => ['Muse Spark 1.2 Contributor Free', '', ['responses']]
            ]
        ],
        'openrouter' => [
            'name' => 'OpenRouter',
            'color' => '#F97316',
            'text' => 'OR',
            'website' => 'https://openrouter.ai',
            'key_url' => 'https://openrouter.ai/settings/keys',
            'note' => 'Free tier: 27+ free models, no credit card needed, 200 req/day. After  0 credit: 1,000 req/day.',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://openrouter.ai/api/v1'],
            'thinking' => 'openai',
            'models_url' => 'https://openrouter.ai/api/v1/models',
            'media' => [
                'image' => [
                    'url' => 'https://openrouter.ai/api/v1/images/generations',
                    'headers' => ['HTTP-Referer' => 'https://endpoint-proxy.local', 'X-Title' => 'Endpoint Proxy'],
                    'models' => [
                        'openai/dall-e-3' => ['DALL-E 3 (via OpenRouter)'],
                        'openai/gpt-image-1' => ['GPT Image 1 (via OpenRouter)'],
                        'google/imagen-3.0-generate-002' => ['Imagen 3 (via OpenRouter)'],
                        'black-forest-labs/FLUX.1-schnell' => ['FLUX.1 Schnell (via OpenRouter)']
                    ]
                ],
                'tts' => [
                    'url' => 'https://openrouter.ai/api/v1/audio/speech',
                    'format' => 'openrouter',
                    'headers' => ['HTTP-Referer' => 'https://endpoint-proxy.local', 'X-Title' => 'Endpoint Proxy'],
                    'models' => [
                        'elevenlabs/eleven-v4-turbo' => ['Eleven v4 Turbo (via OpenRouter)'],
                        'fish-audio/drama-3' => ['Fish Audio Drama 3 (via OpenRouter)'],
                        'openai/gpt-4o-mini-tts' => ['GPT-4o Mini TTS'],
                        'openai/tts-1-hd' => ['TTS-1 HD'],
                        'openai/tts-1' => ['TTS-1']
                    ]
                ],
                'video' => [
                    'url' => 'https://openrouter.ai/api/v1/videos',
                    'headers' => ['HTTP-Referer' => 'https://endpoint-proxy.local', 'X-Title' => 'Endpoint Proxy'],
                    'models' => [
                        'google/veo-3.1' => ['Veo 3.1 (via OpenRouter)'],
                        'openai/sora-2-pro' => ['Sora 2 Pro (via OpenRouter)'],
                        'bytedance/seedance-2.0' => ['Seedance 2.0 (via OpenRouter)']
                    ]
                ],
                'embedding' => [
                    'url' => 'https://openrouter.ai/api/v1/embeddings',
                    'headers' => ['HTTP-Referer' => 'https://endpoint-proxy.local', 'X-Title' => 'Endpoint Proxy'],
                    'models' => [
                        'openai/text-embedding-3-large' => ['OpenAI Text Embedding 3 Large'],
                        'openai/text-embedding-3-small' => ['OpenAI Text Embedding 3 Small'],
                        'openai/text-embedding-ada-002' => ['OpenAI Text Embedding Ada 002'],
                        'qwen/qwen3-embedding-8b' => ['Qwen3 Embedding 8B'],
                        'perplexity/pplx-embed-v1-4b' => ['Perplexity Embed V1 4B'],
                        'perplexity/pplx-embed-v1-0.6b' => ['Perplexity Embed V1 0.6B'],
                        'nvidia/llama-nemotron-embed-vl-1b-v2:free' => ['NVIDIA Nemotron Embed VL 1B V2 (Free)']
                    ]
                ]
            ],
            'models' => []
        ],
        'perplexity' => [
            'name' => 'Perplexity',
            'color' => '#20808D',
            'text' => 'PP',
            'website' => 'https://www.perplexity.ai',
            'key_url' => 'https://www.perplexity.ai/settings/api',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.perplexity.ai'],
            'models_url' => 'https://api.perplexity.ai/models',
            'media' => [
                'search' => [
                    'url' => 'https://api.perplexity.ai/chat/completions',
                    'chat' => 'sonar',
                    'models' => [
                        'perplexity' => ['Perplexity (tìm kiếm web)']
                    ]
                ]
            ],
            'models' => [
                'sonar-pro' => ['Sonar Pro'],
                'sonar' => ['Sonar']
            ]
        ],
        'perplexity-agent' => [
            'name' => 'Perplexity Agent',
            'color' => '#20808D',
            'text' => 'PA',
            'website' => 'https://www.perplexity.ai',
            'key_url' => 'https://www.perplexity.ai/settings/api',
            'note' => 'Perplexity Agent API exposes GPT, Claude, Gemini, Grok, GLM, Kimi, and Sonar models through one OpenAI-compatible Responses API.',
            'default' => 'responses',
            'bases' => ['responses' => 'https://api.perplexity.ai/v1'],
            'models_url' => 'https://api.perplexity.ai/v1/models',
            'media' => [
                'search' => [
                    'url' => 'https://api.perplexity.ai/v1/responses',
                    'chat' => 'perplexity/sonar',
                    'models' => [
                        'perplexity-agent' => ['Perplexity Agent (tìm kiếm web)']
                    ]
                ]
            ],
            'models' => [
                'perplexity/sonar' => ['Perplexity Sonar'],
                'openai/gpt-5.5' => ['GPT-5.5'],
                'openai/gpt-5.4' => ['GPT-5.4'],
                'openai/gpt-5.4-mini' => ['GPT-5.4 Mini'],
                'anthropic/claude-sonnet-4-6' => ['Claude Sonnet 4.6'],
                'anthropic/claude-opus-4-8' => ['Claude Opus 4.8'],
                'google/gemini-3.1-pro-preview' => ['Gemini 3.1 Pro'],
                'xai/grok-4.20-reasoning' => ['Grok 4.20 Reasoning'],
                'perplexity/glm-5.2' => ['GLM 5.2'],
                'perplexity/kimi-k2.7-code' => ['Kimi K2.7 Code'],
                'nvidia/nemotron-3-super-120b-a12b' => ['Nemotron 3 Super 120B']
            ]
        ],
        'recraft' => [
            'name' => 'Recraft',
            'color' => '#EC4899',
            'text' => 'RC',
            'website' => 'https://recraft.ai',
            'key_url' => 'https://www.recraft.ai/profile/api',
            'default' => 'openai',
            'bases' => ['openai' => 'https://external.api.recraft.ai/v1'],
            'media_only' => true,
            'media' => [
                'image' => [
                    'url' => 'https://external.api.recraft.ai/v1/images/generations',
                    'models' => [
                        'recraftv3' => ['Recraft V3'],
                        'recraftv2' => ['Recraft V2']
                    ]
                ]
            ],
            'models' => []
        ],
        'runwayml' => [
            'name' => 'Runway ML',
            'color' => '#000000',
            'text' => 'RW',
            'website' => 'https://runwayml.com',
            'key_url' => 'https://dev.runwayml.com',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.dev.runwayml.com/v1'],
            'media_only' => true,
            'media' => [
                'image' => [
                    'url' => 'https://api.dev.runwayml.com/v1',
                    'models' => [
                        'gen4_image' => ['Gen-4 Image'],
                        'gen4_image_turbo' => ['Gen-4 Image Turbo'],
                        'gen4_turbo' => ['Gen-4 Turbo'],
                        'gen3a_turbo' => ['Gen-3 Alpha Turbo']
                    ]
                ]
            ],
            'models' => []
        ],
        'sdwebui' => [
            'name' => 'SD WebUI',
            'color' => '#FF7043',
            'text' => 'SD',
            'website' => 'https://github.com/AUTOMATIC1111/stable-diffusion-webui',
            'default' => 'openai',
            'bases' => ['openai' => 'http://localhost:7860/sdapi/v1/txt2img'],
            'no_key' => true,
            'media_only' => true,
            'media' => [
                'image' => [
                    'url' => 'http://localhost:7860/sdapi/v1/txt2img',
                    'models' => [
                        'stable-diffusion-v1-5' => ['Stable Diffusion v1.5'],
                        'sdxl-base-1.0' => ['SDXL Base 1.0']
                    ]
                ]
            ],
            'models' => []
        ],
        'searchapi' => [
            'name' => 'SearchAPI',
            'color' => '#0EA5A4',
            'text' => 'SA',
            'website' => 'https://www.searchapi.io',
            'key_url' => 'https://www.searchapi.io/dashboard',
            'default' => 'openai',
            'bases' => ['openai' => 'https://www.searchapi.io/api/v1/search'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://www.searchapi.io/api/v1/search',
                    'cost' => 0.004,
                    'types' => ['web', 'news'],
                    'default' => 5,
                    'max' => 100,
                    'timeout' => 10,
                    'models' => [
                        'searchapi' => ['SearchAPI']
                    ]
                ]
            ],
            'models' => []
        ],
        'searxng' => [
            'name' => 'SearXNG',
            'color' => '#3B82F6',
            'text' => 'SX',
            'website' => 'https://docs.searxng.org',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'http://localhost:8888/search'],
            'no_key' => true,
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'http://localhost:8888/search',
                    'cost' => 0,
                    'types' => ['web', 'news'],
                    'default' => 5,
                    'max' => 50,
                    'timeout' => 10,
                    'models' => [
                        'searxng' => ['SearXNG']
                    ]
                ]
            ],
            'models' => []
        ],
        'serper' => [
            'name' => 'Serper',
            'color' => '#4F46E5',
            'text' => 'SP',
            'website' => 'https://serper.dev',
            'key_url' => 'https://serper.dev/api-key',
            'default' => 'openai',
            'bases' => ['openai' => 'https://google.serper.dev'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://google.serper.dev',
                    'cost' => 0.001,
                    'types' => ['web', 'news'],
                    'default' => 5,
                    'max' => 100,
                    'timeout' => 10,
                    'models' => [
                        'serper' => ['Serper']
                    ]
                ]
            ],
            'models' => []
        ],
        'siliconflow' => [
            'name' => 'SiliconFlow',
            'color' => '#5B6EF5',
            'text' => 'SF',
            'website' => 'https://cloud.siliconflow.com',
            'key_url' => 'https://cloud.siliconflow.com/account/ak',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.siliconflow.com/v1'],
            'thinking' => 'openai',
            'models_url' => 'https://api.siliconflow.com/v1/models',
            'models' => [
                'deepseek-ai/DeepSeek-V4-Pro' => ['DeepSeek V4 Pro'],
                'deepseek-ai/DeepSeek-V4-Flash' => ['DeepSeek V4 Flash'],
                'deepseek-ai/DeepSeek-V3.2' => ['DeepSeek V3.2'],
                'deepseek-ai/DeepSeek-V3.2-Exp' => ['DeepSeek V3.2 Exp'],
                'deepseek-ai/DeepSeek-V3.1' => ['DeepSeek V3.1'],
                'deepseek-ai/DeepSeek-V3.1-Terminus' => ['DeepSeek V3.1 Terminus'],
                'deepseek-ai/DeepSeek-R1' => ['DeepSeek R1'],
                'Qwen/Qwen3.5-397B-A17B' => ['Qwen 3.5 397B A17B'],
                'Qwen/Qwen3.5-122B-A10B' => ['Qwen 3.5 122B A10B'],
                'zai-org/GLM-5.1' => ['GLM 5.1'],
                'zai-org/GLM-5' => ['GLM 5'],
                'moonshotai/Kimi-K2.6' => ['Kimi K2.6'],
                'moonshotai/Kimi-K2.5' => ['Kimi K2.5'],
                'openai/gpt-oss-120b' => ['GPT OSS 120B'],
                'MiniMaxAI/MiniMax-M2.5' => ['MiniMax M2.5'],
                'inclusionAI/Ling-flash-2.0' => ['Ling Flash 2.0']
            ]
        ],
        'sensenova' => [
            'name' => 'SenseNova',
            'color' => '#5B5CE2',
            'text' => 'SN',
            'website' => 'https://token.sensenova.cn',
            'key_url' => 'https://token.sensenova.cn',
            'note' => 'For China accounts (token.sensenova.cn). International accounts (platform.sensenova.ai) use SenseNova (Intl).',
            'default' => 'openai',
            'bases' => ['openai' => 'https://token.sensenova.cn/v1'],
            'quirks' => ['reasoningAliasFields' => true],
            'models_url' => 'https://token.sensenova.cn/v1/models',
            'media' => [
                'image' => [
                    'url' => 'https://token.sensenova.cn/v1/images/generations',
                    'fields' => ['model', 'prompt', 'n', 'size', 'output_format', 'response_format', 'watermark', 'prompt_extend'],
                    'models' => [
                        'sensenova-u1.5-lite' => ['SenseNova U1.5 Lite'],
                        'sensenova-u1.5-fast' => ['SenseNova U1.5 Fast']
                    ]
                ]
            ],
            'models' => [
                'sensenova-6.8-flash' => ['SenseNova 6.8 Flash'],
                'sensenova-6.8-flash-lite' => ['SenseNova 6.8 Flash Lite'],
                'deepseek-flash' => ['DeepSeek V4.1 Flash'],
                'deepseek-v4-flash' => ['DeepSeek V4 Flash'],
                'glm-5.3' => ['GLM-5.3'],
                'glm-5.2' => ['GLM-5.2'],
                'kimi-k3' => ['Kimi K3']
            ]
        ],
        'stability-ai' => [
            'name' => 'Stability AI',
            'color' => '#8B5CF6',
            'text' => 'SA',
            'website' => 'https://stability.ai',
            'key_url' => 'https://platform.stability.ai/account/keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.stability.ai/v2beta/stable-image/generate'],
            'media_only' => true,
            'media' => [
                'image' => [
                    'url' => 'https://api.stability.ai/v2beta/stable-image/generate',
                    'models' => [
                        'stable-image-ultra' => ['Stable Image Ultra'],
                        'stable-image-core' => ['Stable Image Core'],
                        'sd3.5-large' => ['Stable Diffusion 3.5 Large'],
                        'sd3.5-large-turbo' => ['Stable Diffusion 3.5 Large Turbo'],
                        'sd3.5-medium' => ['Stable Diffusion 3.5 Medium']
                    ]
                ]
            ],
            'models' => []
        ],
        'tavily' => [
            'name' => 'Tavily',
            'color' => '#5B21B6',
            'text' => 'TV',
            'website' => 'https://tavily.com',
            'key_url' => 'https://app.tavily.com/home',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.tavily.com'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://api.tavily.com/search',
                    'cost' => 0.008,
                    'types' => ['web', 'news'],
                    'default' => 5,
                    'max' => 20,
                    'timeout' => 10,
                    'models' => [
                        'tavily' => ['Tavily']
                    ]
                ],
                'fetch' => [
                    'url' => 'https://api.tavily.com/extract',
                    'cost' => 0.008,
                    'formats' => ['markdown', 'text'],
                    'timeout' => 15,
                    'models' => [
                        'tavily' => ['Tavily']
                    ]
                ]
            ],
            'models' => []
        ],
        'together' => [
            'name' => 'Together AI',
            'color' => '#0F6FFF',
            'text' => 'TG',
            'website' => 'https://www.together.ai',
            'key_url' => 'https://api.together.xyz/settings/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.together.xyz/v1'],
            'models_url' => 'https://api.together.xyz/v1/models',
            'media' => [
                'embedding' => [
                    'url' => 'https://api.together.xyz/v1/embeddings',
                    'models' => [
                        'BAAI/bge-large-en-v1.5' => ['BGE Large EN v1.5'],
                        'togethercomputer/m2-bert-80M-8k-retrieval' => ['M2 BERT 80M 8K']
                    ]
                ]
            ],
            'models' => [
                'meta-llama/Llama-3.3-70B-Instruct-Turbo' => ['Llama 3.3 70B Turbo'],
                'deepseek-ai/DeepSeek-V4.1-Flash-1214' => ['DeepSeek V4.1 Flash 1214'],
                'stepfun-ai/Step-5' => ['Step 5'],
                'thinkingmachines/Inkling-2-Small' => ['Inkling 2 Small'],
                'moonshotai/Kimi-K3.1-Pro' => ['Kimi K3.1 Pro'],
                'MiniMaxAI/MiniMax-M3.1-Flash' => ['MiniMax M3.1 Flash'],
                'deepseek-ai/DeepSeek-R1' => ['DeepSeek R1'],
                'Qwen/Qwen3-235B-A22B' => ['Qwen3 235B'],
                'meta-llama/Llama-4-Maverick-17B-128E-Instruct-FP8' => ['Llama 4 Maverick']
            ]
        ],
        'venice' => [
            'name' => 'Venice AI',
            'color' => '#DC2626',
            'text' => 'VE',
            'website' => 'https://venice.ai',
            'key_url' => 'https://venice.ai/settings/api',
            'note' => 'OpenAI-compatible. Private inference + uncensored models (Venice Uncensored, GLM, Qwen, DeepSeek, Llama).',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.venice.ai/api/v1'],
            'thinking' => 'openai',
            'models_url' => 'https://api.venice.ai/api/v1/models',
            'media' => [
                'image' => [
                    'url' => 'https://api.venice.ai/api/v1/images/generations',
                    'models' => [
                        'venice-sd35' => ['Venice SD3.5'],
                        'flux-2-pro' => ['FLUX.2 Pro'],
                        'gpt-image-2' => ['GPT Image 2 (via Venice)']
                    ]
                ],
                'embedding' => [
                    'url' => 'https://api.venice.ai/api/v1/embeddings',
                    'models' => [
                        'text-embedding-3-large' => ['Text Embedding 3 Large'],
                        'text-embedding-bge-m3' => ['BGE-M3 Embedding'],
                        'text-embedding-qwen3-8b' => ['Qwen3 8B Embedding']
                    ]
                ]
            ],
            'models' => [
                'venice-uncensored-1-2' => ['Venice Uncensored 1.2'],
                'zai-org-glm-5' => ['GLM-5'],
                'qwen3-235b-a22b-instruct-2507' => ['Qwen3 235B A22B Instruct'],
                'qwen3-coder-480b-a35b-instruct-turbo' => ['Qwen3 Coder 480B A35B Turbo'],
                'qwen3-vl-235b-a22b' => ['Qwen3 VL 235B A22B'],
                'deepseek-v4-pro' => ['DeepSeek V4 Pro'],
                'llama-3.3-70b' => ['Llama 3.3 70B'],
                'hermes-3-llama-3.1-405b' => ['Hermes 3 Llama 3.1 405B'],
                'mistral-small-3-2-24b-instruct' => ['Mistral Small 3.2 24B']
            ]
        ],
        'vercel-ai-gateway' => [
            'name' => 'Vercel AI Gateway',
            'color' => '#111827',
            'text' => 'VG',
            'website' => 'https://vercel.com/ai-gateway',
            'key_url' => 'https://vercel.com/dashboard/~/ai-gateway',
            'note' => 'Unified OpenAI-compatible endpoint from Vercel. Use your AI Gateway API key, then pick models with provider/model IDs like anthropic/claude-sonnet-4.6 or openai/gpt-5.4.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://ai-gateway.vercel.sh/v1'],
            'thinking' => 'openai',
            'models_url' => 'https://ai-gateway.vercel.sh/v1/models',
            'media' => [
                'image' => [
                    'url' => 'https://ai-gateway.vercel.sh/v1/images/generations',
                    'models' => []
                ],
                'embedding' => [
                    'url' => 'https://ai-gateway.vercel.sh/v1/embeddings',
                    'models' => []
                ]
            ],
            'models' => []
        ],
        'vertex' => [
            'name' => 'Vertex AI',
            'color' => '#4285F4',
            'text' => 'VX',
            'website' => 'https://cloud.google.com/vertex-ai',
            'key_url' => 'https://console.cloud.google.com/iam-admin/serviceaccounts',
            'note' => 'Dán nguyên nội dung tệp JSON của Service Account vào ô khóa API. Muốn chọn vùng thì đổi Base URL, ví dụ https://us-central1-aiplatform.googleapis.com.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://aiplatform.googleapis.com'],
            'google' => true,
            'media' => [
                'video' => [
                    'id' => 'vertex',
                    'url' => 'https://aiplatform.googleapis.com',
                    'models' => [
                        'veo-3.1-generate-preview' => ['Veo 3.1'],
                        'veo-3.1-fast-generate-preview' => ['Veo 3.1 Fast'],
                        'veo-3.0-generate-001' => ['Veo 3.0'],
                        'veo-2.0-generate-001' => ['Veo 2.0']
                    ]
                ]
            ],
            'models' => [
                'gemini-4-argon' => ['Gemini 4 Argon (Vertex)'],
                'gemini-3.1-pro-preview' => ['Gemini 3.1 Pro Preview (Vertex)'],
                'gemini-3.1-flash-lite-preview' => ['Gemini 3.1 Flash Lite Preview (Vertex)'],
                'gemini-3-flash-preview' => ['Gemini 3 Flash Preview (Vertex)'],
                'gemini-2.5-flash' => ['Gemini 2.5 Flash (Vertex)']
            ]
        ],
        'vertex-partner' => [
            'name' => 'Vertex Partner',
            'color' => '#34A853',
            'text' => 'VP',
            'website' => 'https://cloud.google.com/vertex-ai',
            'key_url' => 'https://console.cloud.google.com/iam-admin/serviceaccounts',
            'note' => 'Dán nguyên nội dung tệp JSON của Service Account vào ô khóa API. Muốn chọn vùng thì đổi Base URL, ví dụ https://us-central1-aiplatform.googleapis.com.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://aiplatform.googleapis.com'],
            'google' => true,
            'models' => [
                'deepseek-ai/deepseek-v3.2-maas' => ['DeepSeek V3.2 (Vertex)'],
                'qwen/qwen3-next-80b-a3b-thinking-maas' => ['Qwen3 Next 80B Thinking (Vertex)'],
                'qwen/qwen3-next-80b-a3b-instruct-maas' => ['Qwen3 Next 80B Instruct (Vertex)'],
                'zai-org/glm-5-maas' => ['GLM-5 (Vertex)']
            ]
        ],
        'volcengine-ark' => [
            'name' => 'Volcengine Ark',
            'color' => '#1677FF',
            'text' => 'ARK',
            'website' => 'https://ark.cn-beijing.volces.com',
            'key_url' => 'https://console.volcengine.com/ark/region:ark+cn-beijing/apiKey',
            'default' => 'openai',
            'bases' => ['openai' => 'https://ark.cn-beijing.volces.com/api/coding/v3'],
            'models' => [
                'Doubao-Seed-2.0-Code' => ['Doubao-Seed-2.0-Code'],
                'doubao-seed-2.1-pro' => ['Doubao Seed 2.1 Pro'],
                'doubao-seed-2.1-lite' => ['Doubao Seed 2.1 Lite'],
                'glm-5.4' => ['GLM 5.4'],
                'deepseek-v4.1-flash-1214' => ['DeepSeek V4.1 Flash 1214'],
                'kimi-k3.1-pro' => ['Kimi K3.1 Pro'],
                'Doubao-Seed-2.0-pro' => ['Doubao-Seed-2.0-pro'],
                'Doubao-Seed-2.0-lite' => ['Doubao-Seed-2.0-lite'],
                'Doubao-Seed-Code' => ['Doubao-Seed-Code'],
                'DeepSeek-V4-Flash' => ['DeepSeek-V4-Flash'],
                'DeepSeek-V4-Pro' => ['DeepSeek-V4-Pro'],
                'GLM-5.1' => ['GLM-5.1'],
                'MiniMax-M2.7' => ['MiniMax-M2.7'],
                'Kimi-K2.6' => ['Kimi-K2.6']
            ]
        ],
        'voyage-ai' => [
            'name' => 'Voyage AI',
            'color' => '#0EA5E9',
            'text' => 'VG',
            'website' => 'https://www.voyageai.com',
            'key_url' => 'https://dash.voyageai.com/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.voyageai.com/v1'],
            'media_only' => true,
            'media' => [
                'embedding' => [
                    'url' => 'https://api.voyageai.com/v1/embeddings',
                    'models' => [
                        'voyage-3-large' => ['Voyage 3 Large'],
                        'voyage-3.5' => ['Voyage 3.5'],
                        'voyage-3.5-lite' => ['Voyage 3.5 Lite'],
                        'voyage-code-3' => ['Voyage Code 3'],
                        'voyage-finance-2' => ['Voyage Finance 2'],
                        'voyage-law-2' => ['Voyage Law 2'],
                        'voyage-multilingual-2' => ['Voyage Multilingual 2']
                    ]
                ]
            ],
            'models' => []
        ],
        'xai' => [
            'name' => 'xAI (Grok)',
            'color' => '#1DA1F2',
            'text' => 'XA',
            'website' => 'https://x.ai',
            'key_url' => 'https://console.x.ai',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.x.ai/v1'],
            'models_url' => 'https://api.x.ai/v1/models',
            'media' => [
                'image' => [
                    'url' => 'https://api.x.ai/v1/images/generations',
                    'fields' => ['model', 'prompt', 'n', 'response_format'],
                    'models' => [
                        'grok-2-image-1212' => ['Grok 2 Image']
                    ]
                ],
                'tts' => [
                    'url' => 'https://api.x.ai/v1/tts',
                    'format' => 'xai',
                    'models' => [
                        'grok-tts' => ['Grok Text to Speech']
                    ]
                ],
                'stt' => [
                    'url' => 'https://api.x.ai/v1/stt',
                    'format' => 'xai-stt',
                    'auth' => 'bearer',
                    'models' => [
                        'grok-voice-transcribe-2.0' => ['Grok Voice Transcribe 2.0']
                    ]
                ],
                'video' => [
                    'url' => 'https://api.x.ai/v1/videos',
                    'models' => [
                        'grok-imagine-video' => ['Grok Imagine Video']
                    ]
                ],
                'search' => [
                    'url' => 'https://api.x.ai/v1/responses',
                    'chat' => 'grok-4.20-reasoning',
                    'models' => [
                        'xai' => ['xAI (Grok) (tìm kiếm web)']
                    ]
                ]
            ],
            'models' => [
                'grok-4.7' => ['Grok 4.7'],
                'grok-4.6' => ['Grok 4.6'],
                'grok-4.5' => ['Grok 4.5'],
                'grok-4' => ['Grok 4'],
                'grok-4-fast-reasoning' => ['Grok 4 Fast Reasoning'],
                'grok-code-fast-1' => ['Grok Code Fast'],
                'grok-3' => ['Grok 3']
            ]
        ],
        'xiaomi-mimo' => [
            'name' => 'Xiaomi MiMo',
            'color' => '#FF6900',
            'text' => 'XM',
            'website' => 'https://xiaomimimo.com',
            'key_url' => 'https://platform.xiaomimimo.com/console/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.xiaomimimo.com/v1', 'anthropic' => 'https://api.xiaomimimo.com/anthropic'],
            'models_url' => 'https://api.xiaomimimo.com/v1/models',
            'media' => [
                'tts' => [
                    'url' => 'https://api.xiaomimimo.com/v1/chat/completions',
                    'format' => 'xiaomi-mimo-tts',
                    'models' => [
                        'mimo-v2.5-tts' => ['MiMo V2.5 TTS']
                    ]
                ]
            ],
            'models' => [
                'mimo-v2.6-pro' => ['MiMo V2.6 Pro', 'xiaomi/mimo-v2.6-pro', ['openai']],
                'mimo-v2.6-flash' => ['MiMo V2.6 Flash', 'xiaomi/mimo-v2.6-flash', ['openai']],
                'mimo-v2.6-pro-ultraspeed' => ['MiMo V2.6 Pro UltraSpeed', 'xiaomi/mimo-v2.6-pro-ultraspeed', ['openai']],
                'mimo-v2.5-pro' => ['MiMo V2.5 Pro'],
                'mimo-v2.5' => ['MiMo V2.5'],
                'mimo-v2-omni' => ['MiMo V2 Omni'],
                'mimo-v2-flash' => ['MiMo V2 Flash']
            ]
        ],
        'xiaomi-tokenplan' => [
            'name' => 'Xiaomi MiMo (Token Plan)',
            'color' => '#FF6700',
            'text' => 'XT',
            'website' => 'https://mimo.xiaomi.com',
            'key_url' => 'https://mimo.xiaomi.com',
            'note' => 'Xiaomi MiMo Token Plan subscription (API key starts with tp-). Token Plan keys are cluster-specific — select the region matching your subscription.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://token-plan-sgp.xiaomimimo.com/v1', 'anthropic' => 'https://token-plan-sgp.xiaomimimo.com/anthropic'],
            'models' => [
                'mimo-v2.6-pro' => ['MiMo V2.6 Pro'],
                'mimo-v2.6-flash' => ['MiMo V2.6 Flash']
            ]
        ],
        'xiaomi-tokenplan-cn' => [
            'name' => 'Xiaomi MiMo (Token Plan) - China',
            'color' => '#FF6700',
            'text' => 'XT',
            'website' => 'https://mimo.xiaomi.com',
            'key_url' => 'https://mimo.xiaomi.com',
            'note' => 'Xiaomi MiMo Token Plan subscription (API key starts with tp-). Token Plan keys are cluster-specific — select the region matching your subscription.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://token-plan-cn.xiaomimimo.com/v1', 'anthropic' => 'https://token-plan-cn.xiaomimimo.com/anthropic'],
            'models' => [
                'mimo-v2.6-pro' => ['MiMo V2.6 Pro'],
                'mimo-v2.6-flash' => ['MiMo V2.6 Flash']
            ]
        ],
        'xiaomi-tokenplan-ams' => [
            'name' => 'Xiaomi MiMo (Token Plan) - Amsterdam',
            'color' => '#FF6700',
            'text' => 'XT',
            'website' => 'https://mimo.xiaomi.com',
            'key_url' => 'https://mimo.xiaomi.com',
            'note' => 'Xiaomi MiMo Token Plan subscription (API key starts with tp-). Token Plan keys are cluster-specific — select the region matching your subscription.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://token-plan-ams.xiaomimimo.com/v1', 'anthropic' => 'https://token-plan-ams.xiaomimimo.com/anthropic'],
            'models' => [
                'mimo-v2.6-pro' => ['MiMo V2.6 Pro'],
                'mimo-v2.6-flash' => ['MiMo V2.6 Flash']
            ]
        ],
        'youcom' => [
            'name' => 'You.com Search',
            'color' => '#7C3AED',
            'text' => 'YC',
            'website' => 'https://you.com',
            'key_url' => 'https://api.you.com',
            'default' => 'openai',
            'bases' => ['openai' => 'https://ydc-index.io/v1/search'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://ydc-index.io/v1/search',
                    'cost' => 0.005,
                    'types' => ['web', 'news'],
                    'default' => 5,
                    'max' => 100,
                    'timeout' => 10,
                    'models' => [
                        'youcom' => ['You.com Search']
                    ]
                ]
            ],
            'models' => []
        ],
        'alims-intl' => [
            'name' => 'Alibaba Studio',
            'color' => '#FF6A00',
            'text' => 'ALi',
            'website' => 'https://modelstudio.console.alibabacloud.com',
            'key_url' => 'https://modelstudio.console.alibabacloud.com/?apiKey=1',
            'default' => 'openai',
            'bases' => ['openai' => 'https://dashscope-intl.aliyuncs.com/compatible-mode/v1'],
            'quirks' => ['preserveCacheControl' => true],
            'models' => [
                'qwen3.5-plus' => ['Qwen3.5 Plus'],
                'qwen4-max' => ['Qwen4 Max'],
                'glm-5.4' => ['GLM 5.4'],
                'kimi-k3.1-pro' => ['Kimi K3.1 Pro'],
                'deepseek-v4.1-flash-1214' => ['DeepSeek V4.1 Flash 1214'],
                'kimi-k2.5' => ['Kimi K2.5'],
                'glm-5' => ['GLM 5'],
                'MiniMax-M2.5' => ['MiniMax M2.5'],
                'qwen3-coder-next' => ['Qwen3 Coder Next'],
                'qwen3-coder-plus' => ['Qwen3 Coder Plus'],
                'glm-4.7' => ['GLM 4.7']
            ]
        ],
        'api-airforce' => [
            'name' => 'API.airforce',
            'color' => '#0EA5E9',
            'text' => 'AF',
            'website' => 'https://api.airforce',
            'key_url' => 'https://api.airforce',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.airforce/v1'],
            'force_stream' => true,
            'models_url' => 'https://api.airforce/v1/models',
            'models' => [
                'gpt-oss-120b' => ['GPT-OSS 120B (Free)'],
                'gpt-oss-20b' => ['GPT-OSS 20B (Free)'],
                'kimi-k2.7-code' => ['Kimi K2.7 Code (Free)']
            ]
        ],
        'baidu' => [
            'name' => 'Baidu Qianfan',
            'color' => '#2932E1',
            'text' => 'BD',
            'website' => 'https://cloud.baidu.com/product/qianfan.html',
            'key_url' => 'https://console.bce.baidu.com/qianfan/ais/console/applicationConsole/application',
            'default' => 'openai',
            'bases' => ['openai' => 'https://qianfan.baidubce.com/v2'],
            'models_url' => 'https://qianfan.baidubce.com/v2/models',
            'models' => [
                'deepseek-v4-pro' => ['DeepSeek V4 Pro'],
                'deepseek-v4-flash' => ['DeepSeek V4 Flash'],
                'glm-5.2' => ['GLM 5.2'],
                'glm-5.1' => ['GLM 5.1'],
                'kimi-k2.6' => ['Kimi K2.6'],
                'qwen3.5-397b-a17b' => ['Qwen 3.5 397B A17B'],
                'qwen3.5-27b' => ['Qwen 3.5 27B']
            ]
        ],
        'bazaarlink' => [
            'name' => 'Bazaarlink',
            'color' => '#DC2626',
            'text' => 'BZ',
            'website' => 'https://bazaarlink.ai',
            'key_url' => 'https://bazaarlink.ai',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://bazaarlink.ai/api/v1'],
            'models_url' => 'https://bazaarlink.ai/api/v1/models',
            'models' => [
                'auto:free' => ['Auto Free (Zero Cost)'],
                'deepseek-v4.1-flash-1214' => ['DeepSeek V4.1 Flash 1214'],
                'qwen4-35b-a3b' => ['Qwen4 35B A3B'],
                'qwen4-max' => ['Qwen4 Max'],
                'kimi-k3.1-pro' => ['Kimi K3.1 Pro'],
                'gpt-6.3-astra' => ['GPT-6.3 Astra'],
                'minimax-m3.1-flash' => ['MiniMax M3.1 Flash'],
                'claude-opus-4.7' => ['Claude Opus 4.7'],
                'claude-sonnet-4.6' => ['Claude Sonnet 4.6'],
                'claude-haiku-4.5' => ['Claude Haiku 4.5'],
                'gpt-5.5' => ['GPT-5.5'],
                'gpt-5.4' => ['GPT-5.4'],
                'gpt-5.4-mini' => ['GPT-5.4 Mini'],
                'gpt-5.4-nano' => ['GPT-5.4 Nano'],
                'grok-4.3' => ['Grok 4.3'],
                'grok-4.20' => ['Grok 4.20'],
                'gemini-3.1-pro-preview' => ['Gemini 3.1 Pro'],
                'gemini-3-flash-preview' => ['Gemini 3 Flash'],
                'gemini-3.1-flash-lite-preview' => ['Gemini 3.1 Flash Lite'],
                'kimi-k2.6' => ['Kimi K2.6'],
                'kimi-k2.5' => ['Kimi K2.5'],
                'glm-5.1' => ['GLM 5.1'],
                'glm-5' => ['GLM 5'],
                'mimo-v2.5-pro' => ['MiMo-V2.5-Pro'],
                'mimo-v2.5' => ['MiMo-V2.5'],
                'minimax-m3' => ['MiniMax M3'],
                'minimax-m2.7' => ['MiniMax M2.7'],
                'minimax-m2.5' => ['MiniMax M2.5'],
                'qwen3.6-plus' => ['Qwen 3.6 Plus'],
                'nemotron-3-super-120b-a12b' => ['Nemotron 3 Super']
            ]
        ],
        'kilo-gateway' => [
            'name' => 'Kilo Gateway',
            'color' => '#8B5CF6',
            'text' => 'KG',
            'website' => 'https://kilo.ai',
            'key_url' => 'https://kilo.ai/dashboard?tab=apiKeys',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.kilo.ai/api/gateway'],
            'models_url' => 'https://api.kilo.ai/api/gateway/models',
            'models' => [
                'kilo-auto/free' => ['Kilo Auto Free'],
                'prime-intellect/intellect-4:free' => ['INTELLECT-4 (Free)'],
                'recursive/flint-v1.1:free' => ['Flint v1.1 (Free)'],
                'nvidia/nemotron-3.5-super-vl:free' => ['Nemotron 3.5 Super VL (Free)'],
                'nvidia/nemotron-3.5-lightning:free' => ['Nemotron 3.5 Lightning (Free)'],
                'nvidia/nemotron-3-super-120b-a12b:free' => ['Nemotron 3 Super 120B (Free)'],
                'nvidia/nemotron-3-ultra-550b-a55b:free' => ['Nemotron 3 Ultra 550B (Free)'],
                'kwaipilot/kat-coder-pro-v2.5:free' => ['Kat Coder Pro v2.5 (Free)'],
                'kilo-auto/frontier' => ['Kilo Auto Frontier'],
                'kilo-auto/balanced' => ['Kilo Auto Balanced']
            ]
        ],
        'llm7' => [
            'name' => 'LLM7',
            'color' => '#7C3AED',
            'text' => 'L7',
            'website' => 'https://llm7.io',
            'key_url' => 'https://llm7.io',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.llm7.io/v1'],
            'models_url' => 'https://api.llm7.io/v1/models',
            'models' => [
                'gpt-5.5' => ['GPT-5.5 (LLM7)'],
                'ergo' => ['Amazon Ergo (LLM7)'],
                'glm-5.4' => ['GLM 5.4 (LLM7)'],
                'gpt-6.3-astra' => ['GPT-6.3 Astra (LLM7)'],
                'kimi-k3.1-pro' => ['Kimi K3.1 Pro (LLM7)'],
                'minimax-m3.1-flash' => ['MiniMax M3.1 Flash (LLM7)'],
                'claude-opus-5' => ['Claude Opus 5 (LLM7)'],
                'deepseek-v4-flash' => ['DeepSeek V4 Flash (LLM7)'],
                'grok-4.5' => ['Grok 4.5 (LLM7)'],
                'kimi-k3' => ['Kimi K3 (LLM7)']
            ]
        ],
        'tencent' => [
            'name' => 'Tencent Hunyuan',
            'color' => '#0052D9',
            'text' => 'HY',
            'website' => 'https://cloud.tencent.com/product/hunyuan',
            'key_url' => 'https://console.cloud.tencent.com/hunyuan/api-key',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.hunyuan.cloud.tencent.com/v1'],
            'models_url' => 'https://api.hunyuan.cloud.tencent.com/v1/models',
            'models' => [
                'hunyuan-turbos-latest' => ['Hunyuan TurboS Latest'],
                'hunyuan-t1-latest' => ['Hunyuan T1 Latest']
            ]
        ],
        'morph' => [
            'name' => 'Morph',
            'color' => '#14B8A6',
            'text' => 'MP',
            'website' => 'https://morphllm.com',
            'key_url' => 'https://morphllm.com',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.morphllm.com/v1'],
            'models_url' => 'https://api.morphllm.com/v1/models',
            'models' => [
                'morph-v3-large' => ['Morph v3 Large'],
                'morph-v3-fast' => ['Morph v3 Fast'],
                'morph-qwen35-397b' => ['Qwen 3.5 397B (Morph)'],
                'morph-minimax27-230b' => ['MiniMax M2.7 (Morph)'],
                'morph-qwen36-27b' => ['Qwen 3.6 27B (Morph)'],
                'morph-dsv4flash' => ['DeepSeek V4 Flash (Morph)'],
                'morph-ergo' => ['Amazon Ergo (Morph)'],
                'morph-dsv41flash-1214' => ['DeepSeek V4.1 Flash 1214 (Morph)'],
                'morph-kimik31' => ['Kimi K3.1 Pro (Morph)'],
                'morph-qwen4-35b-a3b' => ['Qwen4 35B A3B (Morph)']
            ]
        ],
        'poolside' => [
            'name' => 'Poolside',
            'color' => '#0EA5E9',
            'text' => 'PS',
            'website' => 'https://poolside.ai',
            'key_url' => 'https://platform.poolside.ai/api-keys',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://inference.poolside.ai/v1'],
            'models_url' => 'https://inference.poolside.ai/v1/models',
            'models' => [
                'poolside/laguna-s-2.1' => ['Laguna S 2.1'],
                'poolside/laguna-xs-2.1' => ['Laguna XS 2.1']
            ]
        ],
        'tokenrouter' => [
            'name' => 'TokenRouter',
            'color' => '#0EA5E9',
            'text' => 'TR',
            'website' => 'https://www.tokenrouter.com',
            'key_url' => 'https://www.tokenrouter.com',
            'note' => 'OpenAI-compatible gateway. 300+ models (OpenAI, Claude, Gemini, Qwen, DeepSeek, Kimi, GLM, dsb).',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.tokenrouter.com/v1'],
            'thinking' => 'tokenrouter',
            'models_url' => 'https://api.tokenrouter.com/v1/models',
            'media' => [
                'image' => [
                    'url' => 'https://api.tokenrouter.com/v1/images/generations',
                    'models' => []
                ],
                'embedding' => [
                    'url' => 'https://api.tokenrouter.com/v1/embeddings',
                    'models' => []
                ]
            ],
            'models' => [
                'anthropic/claude-haiku-4.5' => ['Claude Haiku 4.5'],
                'anthropic/claude-sonnet-4.6' => ['Claude Sonnet 4.6'],
                'anthropic/claude-opus-4.8' => ['Claude Opus 4.8'],
                'anthropic/claude-opus-4.8-fast' => ['Claude Opus 4.8 Fast'],
                'openai/gpt-5.4' => ['Gpt 5.4'],
                'openai/gpt-5.4-mini' => ['Gpt 5.4 Mini'],
                'openai/gpt-5.4-pro' => ['Gpt 5.4 Pro'],
                'openai/gpt-5.5' => ['Gpt 5.5'],
                'openai/gpt-5.6-sol' => ['Gpt 5.6 Sol'],
                'google/gemini-3.5-flash' => ['Gemini 3.5 Flash'],
                'google/gemini-3.6-flash' => ['Gemini 3.6 Flash'],
                'deepseek/deepseek-v4-flash' => ['Deepseek V4 Flash'],
                'deepseek/deepseek-v4-pro' => ['Deepseek V4 Pro'],
                'qwen/qwen3-coder-next' => ['Qwen3 Coder Next'],
                'qwen/qwen3.7-max' => ['Qwen3.7 Max'],
                'qwen/qwen3.8-max' => ['Qwen3.8 Max'],
                'moonshotai/kimi-k2.7-code' => ['Kimi K2.7 Code'],
                'moonshotai/kimi-k3-free' => ['Kimi K3 Free'],
                'z-ai/glm-5.3-free' => ['Glm 5.3 Free'],
                'z-ai/glm-5.2' => ['Glm 5.2'],
                'z-ai/glm-5-turbo' => ['Glm 5 Turbo'],
                'x-ai/grok-4.5' => ['Grok 4.5']
            ]
        ],
        'selfhosted-stt' => [
            'name' => 'Self-hosted STT',
            'color' => '#ffffff',
            'text' => 'ST',
            'website' => 'https://github.com/ggml-org/whisper.cpp',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'http://localhost:8080/v1'],
            'no_key' => true,
            'media_only' => true,
            'media' => [
                'stt' => [
                    'url' => 'http://localhost:8080/v1/audio/transcriptions',
                    'format' => 'openai',
                    'auth' => 'bearer',
                    'models' => [
                        'whisper-1' => ['Whisper (self-hosted)']
                    ]
                ]
            ],
            'models' => []
        ],
        'selfhosted-tts' => [
            'name' => 'Self-hosted TTS',
            'color' => '#ffffff',
            'text' => 'TT',
            'website' => 'https://github.com/remsky/Kokoro-FastAPI',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'http://localhost:8880/v1'],
            'no_key' => true,
            'media_only' => true,
            'media' => [
                'tts' => [
                    'url' => 'http://localhost:8880/v1/audio/speech',
                    'format' => 'openai-speech',
                    'models' => [
                        'kokoro' => ['Kokoro (self-hosted)']
                    ]
                ]
            ],
            'models' => []
        ],
        'fish-audio' => [
            'name' => 'Fish Audio',
            'color' => '#1E9BF0',
            'text' => 'FA',
            'website' => 'https://fish.audio',
            'key_url' => 'https://fish.audio/app/api-keys/',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.fish.audio/v1/tts'],
            'media_only' => true,
            'media' => [
                'tts' => [
                    'url' => 'https://api.fish.audio/v1/tts',
                    'format' => 'fish-audio',
                    'models' => [
                        's2.1-pro-free' => ['S2.1 Pro Free'],
                        's2.1-pro' => ['S2.1 Pro'],
                        's2-pro' => ['S2 Pro'],
                        's1' => ['S1']
                    ]
                ]
            ],
            'models' => []
        ],
        'alitp-intl' => [
            'name' => 'Alibaba Token Plan',
            'color' => '#FF6A00',
            'text' => 'ATP',
            'website' => 'https://www.alibabacloud.com/campaign/ai-landing-page-token',
            'key_url' => 'https://modelstudio.console.alibabacloud.com/?apiKey=1',
            'default' => 'openai',
            'bases' => ['anthropic' => 'https://token-plan.ap-southeast-1.maas.aliyuncs.com/apps/anthropic', 'openai' => 'https://token-plan.ap-southeast-1.maas.aliyuncs.com/compatible-mode/v1'],
            'bearer' => true,
            'thinking_by' => ['anthropic' => 'claude-adaptive'],
            'quirks' => ['preserveCacheControl' => true],
            'models' => [
                'auto' => ['Auto'],
                'qwen4-max' => ['Qwen4 Max'],
                'qwen4-max-preview' => ['Qwen4 Max Preview'],
                'qwen3.8-max' => ['Qwen3.8 Max'],
                'qwen3.8-max-preview' => ['Qwen3.8 Max Preview'],
                'qwen3.8-flash' => ['Qwen3.8 Flash'],
                'qwen3.7-max' => ['Qwen3.7 Max'],
                'qwen3.7-plus' => ['Qwen3.7 Plus'],
                'qwen3.6-flash' => ['Qwen3.6 Flash'],
                'glm-5.3' => ['GLM 5.3'],
                'glm-5.2' => ['GLM 5.2'],
                'deepseek-v4-pro' => ['DeepSeek V4 Pro'],
                'deepseek-v4-pro-0813' => ['DeepSeek V4 Pro 0813'],
                'deepseek-v4-flash-0731' => ['DeepSeek V4 Flash 0731'],
                'deepseek-v4.1-flash' => ['DeepSeek V4.1 Flash'],
                'deepseek-v4.1-flash-1017' => ['DeepSeek V4.1 Flash 1017']
            ]
        ],
        'xquik' => [
            'name' => 'Xquik',
            'color' => '#5C3327',
            'text' => 'XQ',
            'website' => 'https://docs.xquik.com/api-reference/x/search-tweets',
            'key_url' => 'https://xquik.com',
            'note' => 'Searches public X posts. Billing uses 1 Xquik credit per returned post.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://xquik.com/api/v1/x/tweets/search'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://xquik.com/api/v1/x/tweets/search',
                    'types' => ['x'],
                    'default' => 5,
                    'max' => 100,
                    'timeout' => 10,
                    'credits' => 1,
                    'models' => [
                        'xquik' => ['Xquik']
                    ]
                ]
            ],
            'models' => []
        ],
        'tokenharbor' => [
            'name' => 'Token Harbor',
            'color' => '#0F766E',
            'text' => 'TH',
            'website' => 'https://tokenharbor.ai',
            'key_url' => 'https://tokenharbor.ai/dashboard',
            'note' => 'OpenAI-compatible aggregator. One API key reaches every model, billed per-token from a prepaid wallet. Model ids are bare (e.g. claude-opus-5.5, gpt-6-astra, deepseek-v4.1-flash:free) and are fetched live from the provider.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://tokenharbor.ai/v1'],
            'models_url' => 'https://tokenharbor.ai/v1/models',
            'models' => [
                'claude-opus-5.5' => ['Claude Opus 5.5'],
                'claude-sonnet-5' => ['Claude Sonnet 5'],
                'gpt-6-astra' => ['GPT-6 Astra'],
                'gpt-6-sol' => ['GPT-6 Sol'],
                'deepseek-v4.1-flash:free' => ['DeepSeek V4.1 Flash (Free)'],
                'grok-4.7' => ['Grok 4.7']
            ]
        ],
        'dahl' => [
            'name' => 'Dahl Inference',
            'color' => '#1E40AF',
            'text' => 'DH',
            'website' => 'https://dahl.global',
            'key_url' => 'https://dahl.global/dashboard',
            'note' => 'OpenAI-compatible Gonka inference node. Small, fixed catalogue (GLM-5.3-Flash, DeepSeek-V4-Flash, MiniMax-M2.7) at a flat per-token rate.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://inference.dahl.global/v1'],
            'models_url' => 'https://inference.dahl.global/v1/models',
            'models' => [
                'zai-org/GLM-5.3-Flash' => ['GLM-5.3 Flash'],
                'deepseek-ai/DeepSeek-V4-Flash-0731' => ['DeepSeek V4 Flash 0731'],
                'MiniMaxAI/MiniMax-M2.7' => ['MiniMax M2.7']
            ]
        ],
        'atria' => [
            'name' => 'Atria Dawn',
            'color' => '#C2410C',
            'text' => 'AD',
            'website' => 'https://atria-asi.ai',
            'key_url' => 'https://api.atria-asi.ai/dashboard',
            'note' => 'OpenAI-compatible endpoint from Atria Dawn (AtomInnoLab). Currently a research preview offering a single text model, Atria-Dawn-Preview.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.atria-asi.ai/v1'],
            'models_url' => 'https://api.atria-asi.ai/v1/models',
            'models' => [
                'Atria-Dawn-Preview' => ['Atria Dawn Preview']
            ]
        ],
        'agnes' => [
            'name' => 'Agnes AI',
            'color' => '#7C3AED',
            'text' => 'AG',
            'website' => 'https://agnes-ai.com',
            'key_url' => 'https://platform.agnes-ai.com',
            'note' => 'OpenAI-compatible gateway from Agnes AI, offering free API credits on sign-up. Accepts a bearer token or an x-api-key header.',
            'free' => true,
            'default' => 'openai',
            'bases' => ['openai' => 'https://apihub.agnes-ai.com/v1'],
            'models_url' => 'https://apihub.agnes-ai.com/v1/models',
            'models' => [
                'agnes-2.5-flash' => ['Agnes 2.5 Flash'],
                'agnes-2.5-pro' => ['Agnes 2.5 Pro'],
                'agnes-2.5-pro-beta' => ['Agnes 2.5 Pro Beta'],
                'agnes-3.0-flash' => ['Agnes 3.0 Flash']
            ]
        ],
        'bai' => [
            'name' => 'B.AI',
            'color' => '#0369A1',
            'text' => 'BA',
            'website' => 'https://b.ai',
            'key_url' => 'https://b.ai',
            'note' => 'OpenAI-compatible gateway with one of the larger catalogues here. Accepts a bearer token or an x-api-key header. Model ids are fetched live from the provider.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.b.ai/v1'],
            'models_url' => 'https://api.b.ai/v1/models',
            'models' => []
        ],
        'tinyfish' => [
            'name' => 'TinyFish',
            'color' => '#FF6700',
            'text' => 'TF',
            'website' => 'https://www.tinyfish.ai/',
            'key_url' => 'https://agent.tinyfish.ai/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.search.tinyfish.ai'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://api.search.tinyfish.ai',
                    'cost' => 0,
                    'types' => ['web', 'news', 'research_paper'],
                    'default' => 5,
                    'max' => 10,
                    'timeout' => 10,
                    'models' => [
                        'tinyfish' => ['TinyFish']
                    ]
                ],
                'fetch' => [
                    'url' => 'https://api.fetch.tinyfish.ai',
                    'cost' => 0,
                    'formats' => ['markdown', 'html'],
                    'timeout' => 150,
                    'models' => [
                        'tinyfish' => ['TinyFish']
                    ]
                ]
            ],
            'models' => []
        ],
        'muse' => [
            'name' => 'Muse (Meta Model API)',
            'color' => '#0866FF',
            'text' => 'MU',
            'website' => 'https://muse.ai',
            'key_url' => 'https://dev.meta.ai',
            'note' => 'Sign in with your Meta account (Muse Code subscription) or paste a Model API key from dev.meta.ai. Subscription keys are minted per account; Meta may train on contributor-tier data.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.meta.ai/v1', 'responses' => 'https://api.meta.ai/v1'],
            'thinking_by' => ['responses' => 'openai-responses'],
            'models_url' => 'https://api.meta.ai/v1/models',
            'models' => [
                'muse-spark-1.3' => ['Muse Spark 1.3', '', ['responses']],
                'muse-ember-1.1' => ['Muse Ember 1.1', '', ['responses']],
                'muse-ember-1.0' => ['Muse Ember 1.0', '', ['responses']],
                'muse-wonder-1.0' => ['Muse Wonder 1.0', '', ['responses']],
                'muse-spark-1.2' => ['Muse Spark 1.2', '', ['responses']],
                'muse-spark-1.1' => ['Muse Spark 1.1', '', ['responses']],
                'muse-spark-1.3-contributor' => ['Muse Spark 1.3 Contributor', '', ['responses']],
                'muse-spark-1.2-contributor' => ['Muse Spark 1.2 Contributor', '', ['responses']]
            ]
        ],
        'runcrate' => [
            'name' => 'Runcrate',
            'color' => '#1A2B79',
            'text' => 'RC',
            'website' => 'https://www.runcrate.ai/inference/free?utm_source=9router&utm_medium=directory&utm_campaign=gpu_pricing',
            'key_url' => 'https://www.runcrate.ai/dashboard/api-keys',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.runcrate.ai/v1'],
            'models_url' => 'https://www.runcrate.ai/api/v1/billing/balance',
            'models' => [
                'deepseek-ai/DeepSeek-V4.1-Flash' => ['DeepSeek V4.1 Flash'],
                'deepseek-ai/DeepSeek-V4.1-Flash-1017' => ['DeepSeek V4.1 Flash 1017'],
                'deepseek-ai/DeepSeek-V4.1-Flash-1214' => ['DeepSeek V4.1 Flash 1214'],
                'Qwen/Qwen3.8-27B' => ['Qwen 3.8 27B'],
                'MiniMaxAI/minimax-m3-1-flash' => ['MiniMax M3.1 Flash'],
                'zai-org/GLM-5.3' => ['GLM 5.3'],
                'zai-org/GLM-5.3-Flash' => ['GLM 5.3 Flash'],
                'Qwen/Qwen3.8-Flash' => ['Qwen3.8 Flash'],
                'openai/gpt-oss-120b' => ['gpt-oss 120B']
            ]
        ],
        'sensenova-intl' => [
            'name' => 'SenseNova (Intl)',
            'color' => '#5B5CE2',
            'text' => 'SN',
            'website' => 'https://platform.sensenova.ai',
            'key_url' => 'https://platform.sensenova.ai',
            'note' => 'For international accounts (platform.sensenova.ai). China accounts (token.sensenova.cn) use the SenseNova provider.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://token.sensenova.ai/v1'],
            'quirks' => ['reasoningAliasFields' => true],
            'models_url' => 'https://token.sensenova.ai/v1/models',
            'media' => [
                'image' => [
                    'url' => 'https://token.sensenova.ai/v1/images/generations',
                    'fields' => ['model', 'prompt', 'n', 'size', 'output_format', 'response_format', 'watermark', 'prompt_extend'],
                    'models' => [
                        'sensenova-u1.5-lite' => ['SenseNova U1.5 Lite'],
                        'sensenova-u1-fast' => ['SenseNova U1 Fast']
                    ]
                ]
            ],
            'models' => [
                'sensenova-6.8-flash' => ['SenseNova 6.8 Flash'],
                'sensenova-6.8-flash-lite' => ['SenseNova 6.8 Flash Lite'],
                'sensenova-6.7-flash-lite' => ['SenseNova 6.7 Flash Lite']
            ]
        ],
        'synthetic' => [
            'name' => 'Synthetic',
            'color' => '#111827',
            'text' => 'SY',
            'website' => 'https://synthetic.new',
            'key_url' => 'https://synthetic.new/user-settings/api',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.synthetic.new/openai/v1'],
            'models_url' => 'https://api.synthetic.new/v2/quotas',
            'models' => [
                'hf:zai-org/GLM-5.3' => ['GLM 5.3'],
                'hf:Amazon-FMR/Ergo' => ['Amazon Ergo'],
                'hf:deepseek-ai/DeepSeek-V4.1-Flash-1214' => ['DeepSeek V4.1 Flash 1214'],
                'hf:moonshotai/Kimi-K3.1-Pro' => ['Kimi K3.1 Pro'],
                'hf:zai-org/GLM-5.3-Flash' => ['GLM 5.3 Flash'],
                'hf:zai-org/GLM-4.7-Flash' => ['GLM 4.7 Flash'],
                'hf:moonshotai/Kimi-K3' => ['Kimi K3'],
                'hf:deepseek-ai/DeepSeek-V4.1-Flash' => ['DeepSeek V4.1 Flash'],
                'hf:deepseek-ai/DeepSeek-V4.1-Flash-1017' => ['DeepSeek V4.1 Flash 1017'],
                'hf:Qwen/Qwen3.8-27B' => ['Qwen3.8 27B'],
                'hf:openai/gpt-oss-120b' => ['GPT-OSS 120B'],
                'hf:nvidia/NVIDIA-Nemotron-3-Super-120B-A12B-NVFP4' => ['Nemotron 3 Super 120B']
            ]
        ],
        'opendesign-go' => [
            'name' => 'OpenDesign Go',
            'color' => '#733CEB',
            'text' => 'OD',
            'website' => 'https://go.open-design.ai',
            'key_url' => 'https://open-design.ai/cloud/api-keys',
            'note' => 'OpenDesign Go subscription (Go: $8 first month, then $10/mo). Sign in once to get the runtime and quota keys, or paste an API key. One key reaches DeepSeek, GLM, Kimi, MiMo, Qwen, GPT, Claude, Gemini and Grok over the OpenAI, Anthropic and Responses wires.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://amr-link.open-design.ai/v1', 'anthropic' => 'https://amr-link.open-design.ai', 'responses' => 'https://amr-link.open-design.ai/v1'],
            'bearer' => true,
            'quirks' => ['reasoningAliasFields' => true],
            'models_url' => 'https://amr-link.open-design.ai/v1/models',
            'models' => [
                'deepseek-v4.1-flash' => ['DeepSeek V4.1 Flash'],
                'deepseek-v4-pro' => ['DeepSeek V4 Pro'],
                'deepseek-v4-flash' => ['DeepSeek V4 Flash'],
                'deepseek-v4-flash-vision-exp' => ['DeepSeek V4 Flash Vision (Exp)'],
                'glm-5.3-flashx' => ['GLM-5.3 Flash-X'],
                'glm-5.3-flash' => ['GLM-5.3 Flash'],
                'glm-5.2' => ['GLM-5.2'],
                'kimi-k3' => ['Kimi K3'],
                'kimi-k2.7-code' => ['Kimi K2.7 Code'],
                'mimo-v2.6-flash' => ['MiMo V2.6 Flash'],
                'mimo-v2.6-pro' => ['MiMo V2.6 Pro'],
                'qwen3.7-max' => ['Qwen3.7 Max'],
                'hy4-preview' => ['Hy4 Preview'],
                'gpt-6.1-sol' => ['GPT 6.1 Sol'],
                'gpt-6-sol' => ['GPT 6 Sol'],
                'gpt-6-astra' => ['GPT 6 Astra'],
                'gpt-6-luna' => ['GPT 6 Luna'],
                'gpt-5.6-terra' => ['GPT 5.6 Terra'],
                'gpt-5.6-sol' => ['GPT 5.6 Sol'],
                'gpt-5.6-luna' => ['GPT 5.6 Luna'],
                'claude-opus-5.5' => ['Claude Opus 5.5'],
                'claude-opus-5' => ['Claude Opus 5'],
                'claude-opus-4.8' => ['Claude Opus 4.8'],
                'claude-sonnet-5.5' => ['Claude Sonnet 5.5'],
                'claude-sonnet-5' => ['Claude Sonnet 5'],
                'claude-haiku-5.5' => ['Claude Haiku 5.5'],
                'claude-fable-5.1' => ['Claude Fable 5.1'],
                'claude-fable-5' => ['Claude Fable 5'],
                'gemini-3.8-flash' => ['Gemini 3.8 Flash'],
                'gemini-3.7-flash' => ['Gemini 3.7 Flash'],
                'grok-4.7' => ['Grok 4.7'],
                'grok-4.6' => ['Grok 4.6'],
                'grok-4.5' => ['Grok 4.5']
            ]
        ],
        'deeprelay' => [
            'name' => 'DeepRelay',
            'color' => '#4CC6F2',
            'text' => 'DR',
            'website' => 'https://deeprelay.ai',
            'key_url' => 'https://deeprelay.ai',
            'note' => 'DeepRelay gateway (deeprelay_* keys, api.deeprelay.ai): pay-per-token access to DeepSeek, Kimi, GLM, Qwen, MiniMax and more over the OpenAI, Anthropic and Responses wires. GET /v1/models lists exactly what your key can call.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.deeprelay.ai/v1', 'anthropic' => 'https://api.deeprelay.ai', 'responses' => 'https://api.deeprelay.ai/v1'],
            'bearer' => true,
            'models_url' => 'https://api.deeprelay.ai/v1/models',
            'models' => [
                'deepseek-v4.1-flash' => ['DeepSeek V4.1 Flash'],
                'glm-5.4' => ['GLM 5.4'],
                'deepseek-v4.1-flash-1214' => ['DeepSeek V4.1 Flash 1214'],
                'deepseek-v4-pro' => ['DeepSeek V4 Pro'],
                'kimi-k3.1-pro' => ['Kimi K3.1 Pro'],
                'kimi-k3' => ['Kimi K3'],
                'glm-5.3' => ['GLM 5.3'],
                'glm-5.3-flash' => ['GLM 5.3 Flash'],
                'glm-5.2' => ['GLM 5.2'],
                'qwen3.8-max' => ['Qwen 3.8 Max'],
                'qwen3.8-flash' => ['Qwen 3.8 Flash'],
                'qwen3.7-max' => ['Qwen 3.7 Max'],
                'qwen3.7-plus' => ['Qwen 3.7 Plus'],
                'qwen3.6-plus' => ['Qwen 3.6 Plus'],
                'qwen3.5-9b' => ['Qwen 3.5 9B'],
                'minimax-m3.1-flash' => ['MiniMax M3.1 Flash'],
                'muse-spark-open-816b-a42b' => ['Muse Spark Open 816B-A42B'],
                'muse-glimmer-30b' => ['Muse Glimmer 30B'],
                'gpt-oss-120b' => ['GPT-OSS 120B']
            ]
        ],
        'qwencloud' => [
            'name' => 'QwenCloud',
            'color' => '#8B3DFE',
            'text' => 'QC',
            'website' => 'https://www.qwencloud.com',
            'key_url' => 'https://home.qwencloud.com/api-keys',
            'note' => 'QwenCloud Token Plan subscription. Plan keys start with sk-sp- and only work on the token-plan endpoint; pay-as-you-go keys (sk-) belong to the regional QwenCloud endpoints.',
            'default' => 'openai',
            'bases' => ['openai' => 'https://token-plan.maas.qwencloudapi.com/compatible-mode/v1', 'anthropic' => 'https://token-plan.maas.qwencloudapi.com/apps/anthropic', 'responses' => 'https://token-plan.maas.qwencloudapi.com/compatible-mode/v1'],
            'thinking_by' => ['anthropic' => 'claude-adaptive'],
            'quirks' => ['preserveCacheControl' => true],
            'models_url' => 'https://token-plan.maas.qwencloudapi.com/compatible-mode/v1/models',
            'models' => [
                'auto' => ['Auto'],
                'qwen4-max' => ['Qwen4 Max'],
                'qwen4-max-preview' => ['Qwen4 Max Preview'],
                'qwen3.8-max' => ['Qwen3.8 Max'],
                'qwen3.8-flash' => ['Qwen3.8 Flash'],
                'qwen3.7-max' => ['Qwen3.7 Max'],
                'qwen3.7-plus' => ['Qwen3.7 Plus'],
                'qwen3.6-flash' => ['Qwen3.6 Flash'],
                'glm-5.3' => ['GLM 5.3'],
                'glm-5.2' => ['GLM 5.2'],
                'deepseek-v4-pro' => ['DeepSeek V4 Pro'],
                'deepseek-v4-pro-0813' => ['DeepSeek V4 Pro 0813'],
                'deepseek-v4-flash-0731' => ['DeepSeek V4 Flash 0731'],
                'deepseek-v4.1-flash' => ['DeepSeek V4.1 Flash'],
                'deepseek-v4.1-flash-1017' => ['DeepSeek V4.1 Flash 1017']
            ]
        ],
        'desearch' => [
            'name' => 'Desearch',
            'color' => '#1E4094',
            'text' => 'DS',
            'website' => 'https://desearch.ai',
            'key_url' => 'https://console.desearch.ai/',
            'default' => 'openai',
            'bases' => ['openai' => 'https://api.desearch.ai/web'],
            'media_only' => true,
            'media' => [
                'search' => [
                    'url' => 'https://api.desearch.ai/web',
                    'types' => ['web'],
                    'default' => 5,
                    'max' => 20,
                    'timeout' => 10,
                    'models' => [
                        'desearch' => ['Desearch']
                    ]
                ]
            ],
            'models' => []
        ]
    ];

    /**
     * Endpoint ngoài chat của upstream loại OpenAI và Gemini
     */
    public const NATIVE = [
        'gemini' => [
            'image' => [
                'url' => 'https://generativelanguage.googleapis.com/v1beta/models',
                'models' => [
                    'gemini-3.1-flash-image-preview' => ['Gemini 3.1 Flash Image (Nano Banana 2)'],
                    'gemini-3-pro-image-preview' => ['Gemini 3 Pro Image (Nano Banana Pro)'],
                    'gemini-2.5-flash-image' => ['Gemini 2.5 Flash Image (Nano Banana)']
                ]
            ],
            'tts' => [
                'url' => 'https://generativelanguage.googleapis.com/v1beta/models',
                'format' => 'gemini-tts',
                'models' => [
                    'gemini-3.1-flash-tts-preview' => ['Gemini 3.1 Flash TTS'],
                    'gemini-2.5-flash-preview-tts' => ['Gemini 2.5 Flash TTS'],
                    'gemini-2.5-pro-preview-tts' => ['Gemini 2.5 Pro TTS']
                ]
            ],
            'stt' => [
                'url' => 'https://generativelanguage.googleapis.com/v1beta/models',
                'format' => 'gemini-stt',
                'auth' => 'key',
                'models' => [
                    'gemini-2.5-pro' => ['Gemini 2.5 Pro (Best)'],
                    'gemini-2.5-flash' => ['Gemini 2.5 Flash'],
                    'gemini-2.5-flash-lite' => ['Gemini 2.5 Flash Lite (Cheapest)'],
                    'gemini-2.0-flash' => ['Gemini 2.0 Flash']
                ]
            ],
            'search' => [
                'url' => 'https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent',
                'chat' => 'gemini-2.5-flash',
                'models' => [
                    'gemini' => ['Gemini (AI Studio) (tìm kiếm web)']
                ]
            ]
        ],
        'openai' => [
            'image' => [
                'url' => 'https://api.openai.com/v1/images/generations',
                'models' => [
                    'gpt-image-2.5' => ['GPT Image 2.5'],
                    'gpt-image-2.5-flare' => ['GPT Image 2.5 Flare'],
                    'gpt-image-2.5-sunburst' => ['GPT Image 2.5 Sunburst'],
                    'gpt-image-1' => ['GPT Image 1'],
                    'dall-e-3' => ['DALL-E 3'],
                    'dall-e-2' => ['DALL-E 2']
                ]
            ],
            'tts' => [
                'url' => 'https://api.openai.com/v1/audio/speech',
                'format' => 'openai',
                'models' => [
                    'tts-1' => ['TTS-1'],
                    'tts-1-hd' => ['TTS-1 HD'],
                    'gpt-4o-mini-tts' => ['GPT-4o Mini TTS']
                ]
            ],
            'stt' => [
                'url' => 'https://api.openai.com/v1/audio/transcriptions',
                'format' => 'openai',
                'auth' => 'bearer',
                'models' => [
                    'whisper-1' => ['Whisper 1'],
                    'gpt-4o-transcribe' => ['GPT-4o Transcribe'],
                    'gpt-4o-mini-transcribe' => ['GPT-4o Mini Transcribe']
                ]
            ],
            'search' => [
                'url' => 'https://api.openai.com/v1/responses',
                'chat' => 'gpt-4o-mini',
                'models' => [
                    'openai' => ['OpenAI (tìm kiếm web)']
                ]
            ]
        ]
    ];
}
