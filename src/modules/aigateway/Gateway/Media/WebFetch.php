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
 * Đọc nội dung một trang web: /v1/web/fetch.
 * Chuyển từ 9Router v0.6.5 (open-sse/handlers/fetch)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class WebFetch
{
    public static function run(Call $c, array $req): array
    {
        $started = microtime(true);
        $url = (string) $req['url'];
        $format = is_string($req['format'] ?? null) && $req['format'] !== '' ? $req['format'] : 'markdown';
        $formats = $c->cfg['formats'] ?? [];
        if ($formats and !in_array($format, $formats, true)) {
            throw Call::invalid('Unsupported format for ' . $c->id . '. Supported: ' . implode(', ', $formats));
        }
        $json = [];
        $headers = $c->bearer();
        switch ($c->id) {
            case 'firecrawl':
                $body = ['url' => $url, 'formats' => [$format]];
                break;
            case 'jina-reader':
                $headers += ['x-respond-with' => $format];
                $body = ['url' => $url];
                break;
            case 'tavily':
                $body = ['urls' => [$url], 'extract_depth' => 'basic', 'format' => $format];
                break;
            case 'exa':
                $headers = ['x-api-key' => $c->key];
                $body = ['ids' => [$url], 'text' => true];
                break;
            case 'tinyfish':
                $headers = ['X-API-Key' => $c->key];
                $body = ['urls' => [$url], 'format' => $format];
                break;
            default:
                $body = ['url' => $url];
        }
        $res = $c->check($c->post($c->id === 'jina-reader' ? $c->url . '/' : $c->url, $headers, $body, (int) ($c->cfg['timeout'] ?? 15)));
        $latency = (int) round((microtime(true) - $started) * 1000);
        $title = $links = null;
        $meta = ['author' => null, 'published_at' => null, 'language' => null];
        if ($c->id === 'jina-reader') {
            $text = $res['body'];
            if (preg_match('/^\s*Title:\s*(.+)$/mi', $text, $m) or preg_match('/^\s*#\s+(.+)$/m', $text, $m)) {
                $title = trim($m[1]);
            }
        } else {
            $json = json_decode($res['body'], true);
            $json = is_array($json) ? $json : [];
            $page = $json['results'][0] ?? [];
            switch ($c->id) {
                case 'firecrawl':
                    $text = $json['data'][$format] ?? '';
                    $title = $json['data']['metadata']['title'] ?? null;
                    break;
                case 'tavily':
                    $text = $page['raw_content'] ?? '';
                    break;
                case 'exa':
                    $text = $page['text'] ?? '';
                    $title = $page['title'] ?? null;
                    break;
                case 'tinyfish':
                    if (!empty($json['errors'][0])) {
                        $e = $json['errors'][0];
                        throw new \NukeViet\Module\aigateway\Gateway\ApiError((int) ($e['status'] ?? 0) ?: 502, 'api_error', $c->hide('TinyFish fetch failed: ' . (is_string($e['error'] ?? null) ? $e['error'] : 'unknown error')));
                    }
                    if (!is_string($page['text'] ?? null)) {
                        throw Call::bad('TinyFish returned no extractable content');
                    }
                    $text = $page['text'];
                    $title = $page['title'] ?? null;
                    $links = $page['links'] ?? null;
                    $meta = ['author' => ($page['author'] ?? '') ?: null, 'published_at' => ($page['published_date'] ?? '') ?: null, 'language' => ($page['language'] ?? '') ?: null];
                    break;
                default:
                    if (!is_string($json['content'] ?? null)) {
                        throw Call::bad('Ollama returned an empty or invalid web fetch response');
                    }
                    $text = $json['content'];
                    $title = $json['title'] ?? null;
                    $links = $json['links'] ?? null;
            }
        }
        $text = is_string($text) ? $text : '';
        $max = is_numeric($req['max_characters'] ?? null) ? (int) $req['max_characters'] : 0;
        $max > 0 && $text = mb_substr($text, 0, $max);
        $out = [
            'provider' => $c->id,
            'url' => $url,
            'title' => $title ?: null,
            'content' => ['format' => $format, 'text' => $text, 'length' => mb_strlen($text)],
            'metadata' => $meta,
            'usage' => ['fetch_cost_usd' => $c->cfg['cost'] ?? null],
            'metrics' => ['response_time_ms' => (int) round((microtime(true) - $started) * 1000), 'upstream_latency_ms' => $latency]
        ];
        is_array($links) && array_is_list($links) && $out['links'] = $links;

        return $out;
    }
}
