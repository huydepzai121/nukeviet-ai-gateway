<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Console;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}


use NukeViet\Module\aigateway\Relay\Ask;
use NukeViet\Module\aigateway\Relay\Books;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Price;

/**
 * Trang giá: đang có những model nào và giá bao nhiêu
 */
final class Square
{
    /** Phần tên cho biết ai làm ra model khi danh mục không ghi, dài trước ngắn sau, kèm biểu tượng của hãng */
    private const MAKERS = [
        ['deepseek', 'DeepSeek', 'DeepSeek.Color'], ['moonshot', 'Moonshot', 'Moonshot'], ['chatglm', '智谱', 'Zhipu.Color'],
        ['command', 'Cohere', 'Cohere.Color'], ['hunyuan', '腾讯', 'Hunyuan.Color'], ['minimax', 'MiniMax', 'Minimax.Color'],
        ['mistral', 'Mistral', 'Mistral.Color'], ['whisper', 'OpenAI', 'OpenAI'], ['claude', 'Anthropic', 'Claude.Color'],
        ['dall-e', 'OpenAI', 'OpenAI'], ['doubao', '字节跳动', 'Doubao.Color'], ['gemini', 'Google', 'Gemini.Color'],
        ['jimeng', '即梦', 'Jimeng.Color'], ['ernie', '百度', 'Wenxin.Color'], ['kling', '快手', 'Kling.Color'],
        ['llama', 'Meta', 'Ollama'], ['spark', '讯飞', 'Spark.Color'], ['@cf/', 'Cloudflare', 'Cloudflare.Color'],
        ['abab', 'MiniMax', 'Minimax.Color'], ['glm-', '智谱', 'Zhipu.Color'], ['grok', 'xAI', 'XAI'],
        ['jina', 'Jina', 'Jina'], ['kimi', 'Moonshot', 'Moonshot'], ['qwen', '阿里巴巴', 'Qwen.Color'],
        ['vidu', 'Vidu', 'Vidu'], ['360', '360', 'Ai360.Color'], ['gpt', 'OpenAI', 'OpenAI'],
        ['o1', 'OpenAI', 'OpenAI'], ['o3', 'OpenAI', 'OpenAI'], ['yi', '零一万物', 'Yi.Color']
    ];

    private const PATHS = [
        'openai' => '/v1/chat/completions', 'openai-response' => '/v1/responses', 'anthropic' => '/v1/messages', 'gemini' => '/v1beta/models/{model}:generateContent',
        'jina-rerank' => '/v1/rerank', 'image-generation' => '/v1/images/generations', 'embeddings' => '/v1/embeddings', 'openai-video' => '/v1/chat/completions'
    ];

    public function __construct(private App $app)
    {
    }

    /**
     * Model mà các kênh đang bật cung cấp, kèm nhóm và định dạng gọi được
     *
     * @param array<string, array> $open Các nhóm được chọn
     * @return array<string, array{0: array<string, bool>, 1: array<string, bool>}>
     */
    private function offers(array $open): array
    {
        $out = [];
        foreach ($this->app->core->channels->select('WHERE status=1 ORDER BY id') as $c) {
            $mine = array_fill_keys(array_filter(Channel::csv($c->group), fn ($g) => isset($open[$g])), true);
            if (!$mine) {
                continue;
            }
            $ends = match ($c->speech() ?? (($c->seat('', '')['api_format'] ?? '') === 'anthropic' ? Ask::CLAUDE : Ask::OPENAI)) {
                Ask::CLAUDE => ['anthropic' => true, 'openai' => true],
                Ask::GEMINI => ['gemini' => true, 'openai' => true],
                default => ['openai' => true]
            };
            foreach ($this->app->core->channels->namesOf($c) as $name) {
                $out[$name] = [($out[$name][0] ?? []) + $mine, ($out[$name][1] ?? []) + $ends];
            }
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /**
     * Các model đang liệt kê, dùng nhiều nhất trước
     *
     * @param array<string, bool> $listed
     * @return string[]
     */
    private function byUsage(array $listed, int $days, string $by): array
    {
        $rows = $this->app->sql->all('SELECT model_name, COUNT(*) AS requests, COALESCE(SUM(prompt_tokens + completion_tokens), 0) AS tokens FROM ' . $this->app->table . '_usage_logs WHERE type=' . Books::CONSUME . ' AND created_at >= ? GROUP BY model_name ORDER BY ' . $by . ' DESC, model_name', [time() - $days * 86400]);

        return array_column(array_filter($rows, fn ($r) => isset($listed[$r['model_name']]) && $r[$by] > 0), 'model_name');
    }

    /**
     * Đoán hãng làm ra model từ tên
     *
     * @return array{0: string, 1: string}|null Tên hãng và biểu tượng
     */
    public static function makerOf(string $name): ?array
    {
        $low = strtolower($name);
        foreach (self::MAKERS as [$part, $maker, $icon]) {
            if (str_contains($low, $part)) {
                return [$maker, $icon];
            }
        }

        return null;
    }

    private function maker(string $name, array $vendors, array &$guessed): int
    {
        $found = self::makerOf($name);
        if ($found === null) {
            return 0;
        }
        foreach ($vendors as $v) {
            if ($v['name'] === $found[0]) {
                return (int) $v['id'];
            }
        }
        // Dòng đầu tiên của một hãng đại diện cho mọi dòng của hãng đó
        $id = -1001 - array_search($found[0], array_column(self::MAKERS, 1), true);
        $guessed[$id] = ['id' => $id, 'name' => $found[0], 'icon' => $found[1]];

        return $id;
    }

    public function prices(?Member $user): Reply
    {
        $core = $this->app->core;
        $own = $user?->group ?? '';
        $open = $core->groups->usable($own);
        $catalogue = new Catalogue($this->app);
        $vendors = $catalogue->allVendors();
        $guessed = $listed = $items = $formats = [];
        foreach ($this->offers($open) as $name => [$groups, $ends]) {
            $name = (string) $name;
            $m = $catalogue->entryFor($name);
            if ($m !== null and $m['status'] !== 1) {
                continue;
            }
            $ends = array_keys($ends);
            if ($m !== null) {
                // Danh mục ghi các định dạng dạng danh sách JSON hoặc tên trong một đối tượng JSON
                $set = array_values(array_filter(array_keys(self::PATHS), fn ($k) => str_contains($m['endpoints'], '"' . $k . '"')));
                $ends = $set ?: $ends;
            }
            $maker = $m === null ? $this->maker($name, $vendors, $guessed) : $m['vendor_id'];
            $formats += array_fill_keys($ends, true);
            $listed[$name] = true;
            $p = $core->prices->find($name) ?? Price::unknown();
            $call = $p->perCall >= 0 ? $p->perCall : ($p->unit > 0 && $p->model == 0.0 ? $p->unit : -1.0);
            $items[] = [
                'model_name' => $name, 'description' => $m['description'] ?? '', 'icon' => $m['icon'] ?? '', 'tags' => $m['tags'] ?? '', 'vendor_id' => $maker, 'quota_type' => $call >= 0 ? 1 : 0,
                'model_ratio' => $p->model, 'model_price' => max($call, 0), 'completion_ratio' => $p->completion
            ] + ($p->cache != 1.0 ? ['cache_ratio' => $p->cache] : []) + ($p->write != Price::CACHE_WRITE ? ['create_cache_ratio' => $p->write] : [])
                + ['owner_by' => '', 'enable_groups' => array_map('strval', array_keys($groups)), 'supported_endpoint_types' => $ends];
        }
        $ratios = $usable = $paths = [];
        foreach ($open as $name => $g) {
            $ratios[$name] = $core->groups->factorFor($own, (string) $name);
            $usable[$name] = $g['description'] === '' ? (string) $name : $g['description'];
        }
        foreach ($formats as $e => $_) {
            $paths[$e] = ['path' => self::PATHS[$e] ?? self::PATHS['openai'], 'method' => 'POST'];
        }

        return Reply::json(200, [
            'success' => true, 'auto_groups' => $core->groups->auto($own), 'data' => $items,
            'vendors' => [...array_map(fn ($v) => ['id' => (int) $v['id'], 'name' => $v['name'], 'description' => $v['description'], 'icon' => $v['icon']], $vendors), ...array_values($guessed)],
            'group_ratio' => (object) $ratios, 'usable_group' => (object) $usable, 'supported_endpoint' => (object) $paths, 'model_order' => $this->order($listed)
        ]);
    }

    private function order(array $listed): array
    {
        $o = $this->app->options;
        $days = $o->int('model_square_setting.sort_days');
        $requests = $this->byUsage($listed, $days, 'requests');
        $tokens = $this->byUsage($listed, $days, 'tokens');
        $mode = $o->get('model_square_setting.sort_mode');
        $chosen = $mode === 'usage' ? [] : array_filter(Channel::csv($o->get('model_square_setting.sort_models')), fn ($n) => isset($listed[$n]));
        $used = $mode === 'manual' ? [] : ($o->get('model_square_setting.sort_metric') === 'requests' ? $requests : $tokens);

        return ['recommended' => array_values(array_unique([...$chosen, ...$used])), 'requests' => $requests, 'tokens' => $tokens];
    }
}
