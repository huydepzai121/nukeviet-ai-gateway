<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Media;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Tìm kiếm web qua model có công cụ tìm kiếm dựng sẵn (Gemini, OpenAI, xAI, MiniMax, Perplexity).
 * Chuyển từ 9Router v0.6.5 (open-sse/handlers/search/chatSearch.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class ChatSearch
{
    public static function run(Call $c, string $query, int $max): array
    {
        $started = microtime(true);
        // Quản trị viên chọn model khác bằng dòng "gemini=tên-model" trong danh sách model của upstream
        $model = ($c->model === $c->id or $c->model === '') ? (string) $c->cfg['chat'] : $c->model;
        $url = str_replace('{model}', Images::path($model), $c->url);
        $ask = [['role' => 'user', 'content' => $query]];
        $headers = $c->bearer();
        switch ($c->id) {
            case 'gemini':
                $headers = ['x-goog-api-key' => $c->key];
                $body = ['contents' => [['role' => 'user', 'parts' => [['text' => $query]]]], 'tools' => [['google_search' => new \stdClass()]]];
                break;
            case 'openai':
            case 'xai':
                $body = ['model' => $model, 'input' => $ask, 'tools' => [['type' => 'web_search']]];
                break;
            case 'perplexity-agent':
                $body = ['model' => $model, 'input' => $query, 'tools' => [['type' => 'web_search']]];
                break;
            case 'minimax':
                $body = ['model' => $model, 'messages' => $ask, 'tools' => [['type' => 'web_search']]];
                break;
            default:
                $body = ['model' => $model, 'messages' => $ask];
        }
        // 9Router chờ 15 giây, model suy luận kèm tìm kiếm thường lâu hơn
        $sent = microtime(true);
        $json = $c->decode($c->post($url, $headers, $body, 60));
        $latency = (int) round((microtime(true) - $sent) * 1000);
        [$text, $citations, $usage] = match ($c->id) {
            'gemini' => self::gemini($json),
            'openai', 'xai', 'perplexity-agent' => self::responses($json),
            default => self::chat($json, $c->id === 'minimax')
        };
        $now = WebSearch::now();
        $results = [];
        foreach (array_slice($citations, 0, $max > 0 ? $max : 10) as $i => $x) {
            $results[] = [
                'title' => ($x['title'] ?? '') ?: '',
                'url' => $x['url'],
                'snippet' => ($x['snippet'] ?? '') ?: '',
                'position' => $i + 1,
                'score' => null,
                'published_at' => null,
                'favicon_url' => null,
                'content' => null,
                'metadata' => new \stdClass(),
                'citation' => ['provider' => $c->id, 'retrieved_at' => $now, 'rank' => $i + 1],
                'provider_raw' => null
            ];
        }

        return [[
            'provider' => $c->id,
            'query' => $query,
            'results' => $results,
            'answer' => ['source' => $c->id, 'text' => $text, 'model' => $model],
            'usage' => ['queries_used' => 1, 'search_cost_usd' => 0, 'llm_tokens' => (int) ($usage['total_tokens'] ?? 0)],
            'metrics' => ['response_time_ms' => (int) round((microtime(true) - $started) * 1000), 'upstream_latency_ms' => $latency, 'total_results_available' => null],
            'errors' => []
        ], $usage];
    }

    private static function gemini(array $d): array
    {
        $candidate = $d['candidates'][0] ?? [];
        $text = implode('', array_map(fn ($p) => (string) ($p['text'] ?? ''), $candidate['content']['parts'] ?? []));
        $citations = [];
        foreach ($candidate['groundingMetadata']['groundingChunks'] ?? [] as $chunk) {
            $url = ($chunk['web']['uri'] ?? '') ?: ($chunk['web']['url'] ?? '');
            $url !== '' && $citations[] = ['url' => $url, 'title' => $chunk['web']['title'] ?? ''];
        }
        $u = $d['usageMetadata'] ?? [];

        return [$text, $citations, ['input_tokens' => $u['promptTokenCount'] ?? 0, 'output_tokens' => max(0, (int) ($u['totalTokenCount'] ?? 0) - (int) ($u['promptTokenCount'] ?? 0)), 'total_tokens' => $u['totalTokenCount'] ?? 0]];
    }

    /**
     * Câu trả lời dạng Responses API
     */
    private static function responses(array $d): array
    {
        $text = '';
        $citations = [];
        foreach ($d['output'] ?? [] as $item) {
            foreach (is_array($item['content'] ?? null) ? $item['content'] : [] as $p) {
                is_string($p['text'] ?? null) && $text .= $p['text'];
                foreach (is_array($p['annotations'] ?? null) ? $p['annotations'] : [] as $a) {
                    $citations[] = self::citation(!empty($a['url']) ? $a : ($a['url_citation'] ?? null));
                }
            }
            foreach (is_array($item['results'] ?? null) ? $item['results'] : [] as $r) {
                $citations[] = self::link($r);
            }
        }
        $citations = array_values(array_filter($citations)) ?: self::top($d);

        return [$text, $citations, $d['usage'] ?? []];
    }

    private static function chat(array $d, bool $tools): array
    {
        $msg = $d['choices'][0]['message'] ?? [];
        $citations = array_map([self::class, 'link'], is_array($d['web_search_results'] ?? null) ? $d['web_search_results'] : []);
        $citations = array_values(array_filter($citations));
        foreach (!$tools || $citations ? [] : ($msg['tool_calls'] ?? []) as $call) {
            $args = $call['function']['arguments'] ?? '';
            $args = is_string($args) ? json_decode($args, true) : $args;
            foreach (($args['results'] ?? []) ?: ($args['search_results'] ?? []) as $r) {
                $citations[] = self::link($r);
            }
        }

        return [(string) ($msg['content'] ?? ''), array_values(array_filter($citations)) ?: self::top($d), $d['usage'] ?? []];
    }

    private static function top(array $d): array
    {
        return array_values(array_filter(array_map([self::class, 'citation'], is_array($d['citations'] ?? null) ? $d['citations'] : [])));
    }

    private static function citation($c): ?array
    {
        if (is_string($c) and $c !== '') {
            return ['url' => $c];
        }

        return is_array($c) && !empty($c['url']) ? ['url' => $c['url'], 'title' => $c['title'] ?? '', 'snippet' => $c['snippet'] ?? ''] : null;
    }

    private static function link($r): ?array
    {
        $url = is_array($r) ? (($r['url'] ?? '') ?: ($r['link'] ?? '')) : '';

        return $url === '' ? null : ['url' => $url, 'title' => $r['title'] ?? '', 'snippet' => ($r['snippet'] ?? '') ?: ($r['summary'] ?? '')];
    }
}
