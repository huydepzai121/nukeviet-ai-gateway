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
 * Tìm kiếm web: /v1/search.
 * Chuyển từ 9Router v0.6.5 (open-sse/handlers/search)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class WebSearch
{
    private const TIMEOUT = 15;

    /**
     * @param array $req Body của khách
     * @return array [dữ liệu trả khách, usage dạng OpenAI]
     */
    public static function run(Call $c, array $req): array
    {
        $query = (string) $req['query'];
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $query)) {
            throw Call::invalid('Query contains invalid control characters');
        }
        $query = class_exists('Normalizer') ? (\Normalizer::normalize($query, \Normalizer::FORM_KC) ?: $query) : $query;
        $query = trim((string) preg_replace('/\s+/u', ' ', $query));
        if ($query === '') {
            throw Call::invalid('Query is empty after normalization');
        }

        return isset($c->cfg['chat']) ? ChatSearch::run($c, $query, (int) ($req['max_results'] ?? 0)) : self::dedicated($c, $query, $req);
    }

    private static function dedicated(Call $c, string $query, array $req): array
    {
        $started = microtime(true);
        $max = is_numeric($req['max_results'] ?? null) && $req['max_results'] > 0 ? (int) $req['max_results'] : (int) $c->cfg['default'];
        $text = fn ($k) => is_string($req[$k] ?? null) ? $req[$k] : '';
        $domains = array_values(array_filter(is_array($req['domain_filter'] ?? null) ? $req['domain_filter'] : [], 'is_string'));
        $p = [
            'query' => $query,
            'type' => $text('search_type') ?: ($c->cfg['types'][0] ?? 'web'),
            'max' => min($max, (int) $c->cfg['max']),
            'country' => $text('country'),
            'language' => $text('language'),
            'time' => $text('time_range') === 'any' ? '' : $text('time_range'),
            'offset' => is_numeric($req['offset'] ?? null) ? (int) $req['offset'] : null,
            'domains' => $domains,
            'includes' => array_values(array_filter($domains, fn ($d) => !str_starts_with($d, '-'))),
            'excludes' => array_values(array_map(fn ($d) => substr($d, 1), array_filter($domains, fn ($d) => str_starts_with($d, '-')))),
            'content' => is_array($req['content_options'] ?? null) ? $req['content_options'] : [],
            'options' => is_array($req['provider_options'] ?? null) ? $req['provider_options'] : []
        ];
        [$method, $url, $headers, $body] = self::request($c, $p);
        $body !== null && $headers += ['Content-Type' => 'application/json'];
        $res = $c->request($method, $url, $headers, $body === null ? null : Call::encode($body), min((int) $c->cfg['timeout'], self::TIMEOUT));
        $json = $c->decode($res);
        $ms = (int) round((microtime(true) - $started) * 1000);
        [$items, $total, $page] = self::normalize($c->id, $json, $p['type']) + [2 => null];
        // TinyFish chia trang cố định 10 kết quả nên phải tự cắt phần lẻ
        $skip = ($c->id === 'tinyfish' and $p['offset'] > 0) ? $p['offset'] % 10 : 0;
        $now = self::now();
        $results = [];
        foreach (array_slice($items, $skip, $p['max']) as $i => $item) {
            $results[] = self::result($c->id, $item, $i + $skip, $now);
        }
        $usage = ['queries_used' => 1, 'search_cost_usd' => $c->cfg['cost'] ?? null];
        isset($c->cfg['credits']) && $usage['provider_credits_used'] = count($results) * $c->cfg['credits'];
        $out = ['provider' => $c->id, 'query' => $query, 'results' => $results, 'answer' => null, 'usage' => $usage];
        $page !== null && $out['pagination'] = $page;

        return [$out + ['metrics' => ['response_time_ms' => $ms, 'upstream_latency_ms' => $ms, 'total_results_available' => $total], 'errors' => []], []];
    }

    public static function now(): string
    {
        return (new \DateTime('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * Tùy chọn riêng của nhà cung cấp. Không nhận baseUrl từ khách vì khóa của quản trị viên sẽ bị gửi tới đó
     */
    private static function option(array $p, string $name): string
    {
        $v = $p['options'][$name] ?? '';

        return is_string($v) ? trim($v) : '';
    }

    private static function filled(array $values): array
    {
        return array_filter($values, fn ($v) => $v !== '' and $v !== [] and $v !== null);
    }

    /**
     * @return array [phương thức, url, header, body hoặc null]
     */
    private static function request(Call $c, array $p): array
    {
        $url = rtrim($c->url, '/');
        $news = $p['type'] === 'news';
        $country = strtolower($p['country']);
        $get = fn (string $to, array $query, array $headers) => ['GET', $to . '?' . http_build_query(self::filled($query)), ['Accept' => 'application/json'] + $headers, null];
        $page = ($p['offset'] > 0 and $p['max'] > 0) ? intdiv($p['offset'], $p['max']) + 1 : null;

        switch ($c->id) {
            case 'serper':
                return ['POST', $url . ($news ? '/news' : '/search'), ['X-API-Key' => $c->key], self::filled(['q' => $p['query'], 'num' => $p['max'], 'gl' => $country, 'hl' => $p['language']])];
            case 'brave-search':
                return $get($url . ($news ? '/news/search' : '/web/search'), ['q' => $p['query'], 'count' => $p['max'], 'country' => $p['country'], 'search_lang' => $p['language']], ['X-Subscription-Token' => $c->key]);
            case 'jina-reader':
                $query = http_build_query(['num' => $p['max']]);
                foreach ($p['includes'] as $d) {
                    $query .= '&site=' . urlencode($d);
                }
                $more = http_build_query(self::filled(['type' => $news ? 'news' : '', 'gl' => $country, 'hl' => $p['language']]));

                // no-content: không tải nội dung từng trang kết quả
                return ['GET', $url . '/' . rawurlencode($p['query']) . '?' . $query . ($more === '' ? '' : '&' . $more), ['Accept' => 'application/json', 'X-Respond-With' => 'no-content'] + $c->bearer(), null];
            case 'desearch':
                if ($p['offset'] !== null and ($p['offset'] < 0 or $p['offset'] > 100)) {
                    throw Call::invalid('Desearch search offset must be an integer between 0 and 100');
                }

                return $get($url, ['query' => $p['query'], 'start' => $p['offset']], ['Authorization' => $c->key]);
            case 'exa':
                return ['POST', $url, ['x-api-key' => $c->key], self::filled(['query' => $p['query'], 'numResults' => $p['max'], 'type' => 'auto', 'text' => true, 'highlights' => true, 'includeDomains' => $p['includes'], 'excludeDomains' => $p['excludes'], 'category' => $news ? 'news' : ''])];
            case 'tavily':
                return ['POST', $url, $c->bearer(), self::filled(['query' => $p['query'], 'max_results' => $p['max'], 'topic' => $news ? 'news' : 'general', 'include_domains' => $p['includes'], 'exclude_domains' => $p['excludes'], 'country' => $p['country']])];
            case 'google-pse':
                parse_str((string) parse_url($c->base, PHP_URL_QUERY), $saved);
                $cx = self::option($p, 'cx') ?: (string) ($saved['cx'] ?? '');
                if ($cx === '' or $cx === '{cx}') {
                    throw Call::bad('Google Programmable Search requires both apiKey and cx');
                }

                return $get($url, [
                    'key' => $c->key,
                    'cx' => $cx,
                    'q' => $p['query'],
                    'num' => min($p['max'], 10),
                    'gl' => $country,
                    'hl' => $p['language'],
                    'dateRestrict' => ['day' => 'd1', 'week' => 'w1', 'month' => 'm1', 'year' => 'y1'][$p['time']] ?? '',
                    'start' => $p['offset'] > 0 ? min($p['offset'] + 1, 91) : null
                ], []);
            case 'linkup':
                $depth = self::option($p, 'depth');
                $body = self::filled(['q' => $p['query'], 'depth' => in_array($depth, ['fast', 'standard', 'deep'], true) ? $depth : 'standard', 'outputType' => 'searchResults', 'maxResults' => $p['max'], 'includeDomains' => $p['includes'], 'excludeDomains' => $p['excludes']]);
                if ($p['time'] !== '') {
                    $back = ['day' => '-1 day', 'week' => '-7 days', 'month' => '-1 month', 'year' => '-1 year'][$p['time']] ?? 'now';
                    $body += ['fromDate' => gmdate('Y-m-d', (int) strtotime($back)), 'toDate' => gmdate('Y-m-d')];
                }

                return ['POST', $url, $c->bearer(), $body];
            case 'searchapi':
                return $get($url, ['engine' => $news ? 'google_news' : 'google', 'q' => $p['query'], 'api_key' => $c->key, 'gl' => $country, 'hl' => $p['language'], 'page' => $page], []);
            case 'youcom':
                $full = !empty($p['content']['full_page']);

                return $get($url, [
                    'query' => $p['query'],
                    'count' => min($p['max'], 100),
                    'freshness' => $p['time'],
                    'offset' => $page === null ? null : (string) min($page - 1, 9),
                    'country' => $p['country'],
                    'language' => $p['language'],
                    'include_domains' => implode(',', $p['includes']),
                    'exclude_domains' => implode(',', $p['excludes']),
                    'livecrawl' => $full ? ($news ? 'news' : 'web') : '',
                    'livecrawl_formats' => $full ? (($p['content']['format'] ?? '') === 'markdown' ? 'markdown' : 'html') : ''
                ], ['X-API-Key' => $c->key]);
            case 'searxng':
                return $get(str_ends_with($url, '/search') ? $url : $url . '/search', ['q' => $p['query'], 'format' => 'json', 'categories' => $news ? 'news' : 'general', 'language' => $p['language'], 'time_range' => $p['time'], 'pageno' => $page], []);
            case 'xquik':
                $type = self::option($p, 'queryType');
                if ($type !== '' and !in_array($type, ['Latest', 'Top'], true)) {
                    throw Call::invalid('Xquik queryType must be Latest or Top');
                }

                return $get($url, ['q' => $p['query'], 'limit' => $p['max'], 'cursor' => self::option($p, 'cursor'), 'queryType' => $type, 'language' => $p['language']], ['x-api-key' => $c->key]);
            case 'tinyfish':
                if (!in_array($p['type'], ['web', 'news', 'research_paper'], true)) {
                    throw Call::invalid('Unsupported TinyFish search type');
                }
                if ($p['offset'] >= 110) {
                    throw Call::invalid('TinyFish search offset exceeds available pages');
                }
                if ($p['offset'] > 0 and $p['offset'] % 10 + $p['max'] > 10) {
                    throw Call::invalid('TinyFish search offset and max_results must fit within one page');
                }

                return $get($url, [
                    'query' => $p['query'],
                    'domain_type' => $p['type'] === 'web' ? '' : $p['type'],
                    'location' => $p['country'],
                    'language' => $p['language'],
                    'include_domains' => implode(',', $p['includes']),
                    'exclude_domains' => implode(',', $p['excludes']),
                    'page' => $p['offset'] > 0 ? (string) intdiv($p['offset'], 10) : null
                ], ['X-API-Key' => $c->key]);
            case 'ollama-search':
                return ['POST', $url, $c->bearer(), self::filled(['query' => $p['query'], 'max_results' => $p['max'], 'country' => $p['country'], 'language' => $p['language']])];
            case 'glm':
                return ['POST', $url, $c->bearer(), [
                    'jsonrpc' => '2.0',
                    'id' => '9r-' . (int) (microtime(true) * 1000),
                    'method' => 'tools/call',
                    'params' => ['name' => 'web_search_prime', 'arguments' => ['search_query' => $p['query'], 'count' => $p['max']]]
                ]];
        }

        return ['POST', $url, $c->bearer(), ['query' => $p['query'], 'max_results' => $p['max'], 'search_type' => $p['type']]];
    }

    /**
     * @return array [danh sách mục, tổng số kết quả hoặc null, phân trang (nếu có)]
     */
    private static function normalize(string $id, array $d, string $type): array
    {
        $news = $type === 'news';
        $list = fn ($v) => is_array($v) && array_is_list($v) ? array_values(array_filter($v, 'is_array')) : null;
        $total = null;
        $page = null;
        $map = null;

        switch ($id) {
            case 'serper':
                $items = $list($d[$news ? 'news' : 'organic'] ?? null);
                $total = $d['searchParameters']['totalResults'] ?? null;
                $total = ($items !== null and (is_int($total) or is_float($total))) ? $total : null;
                $map = fn ($i) => ['url' => $i['link'] ?? '', 'snippet' => ($i['snippet'] ?? '') ?: ($i['description'] ?? ''), 'published_at' => $i['date'] ?? null];
                break;
            case 'brave-search':
                $box = $news ? ($d['news'] ?? $d) : ($d['web'] ?? []);
                $items = $list($box['results'] ?? null);
                $total = $items === null ? null : ($box['totalCount'] ?? null);
                $map = fn ($i) => ['snippet' => $i['description'] ?? '', 'published_at' => ($i['page_age'] ?? '') ?: ($i['age'] ?? null), 'favicon_url' => ($i['meta_url']['favicon'] ?? '') ?: ($i['favicon'] ?? null)];
                break;
            case 'jina-reader':
                $items = $list($d['data'] ?? null);
                $map = fn ($i) => ['snippet' => $i['description'] ?? '', 'published_at' => $i['date'] ?? null];
                break;
            case 'desearch':
                $items = $list($d['data'] ?? null);
                $map = fn ($i) => ['url' => $i['link'] ?? ''];
                break;
            case 'exa':
                $items = $list($d['results'] ?? null);
                $map = fn ($i) => ['snippet' => ($i['highlights'][0] ?? '') ?: mb_substr((string) ($i['text'] ?? ''), 0, 300), 'published_at' => $i['publishedDate'] ?? null, 'favicon_url' => $i['favicon'] ?? null, 'image_url' => $i['image'] ?? null, 'full_text' => $i['text'] ?? '', 'score' => $i['score'] ?? null, 'author' => $i['author'] ?? null];
                break;
            case 'tavily':
                $items = $list($d['results'] ?? null);
                $map = fn ($i) => ['snippet' => $i['content'] ?? '', 'score' => $i['score'] ?? null, 'published_at' => $i['published_date'] ?? null, 'full_text' => $i['raw_content'] ?? ''];
                break;
            case 'tinyfish':
                $items = $list($d['results'] ?? null);
                $total = $d['total_results'] ?? null;
                $map = fn ($i) => ['published_at' => $i['date'] ?? null, 'source_type' => $i['publisher'] ?? null, 'author' => is_array($i['authors'] ?? null) ? implode(', ', $i['authors']) : null];
                break;
            case 'google-pse':
                $items = $list($d['items'] ?? null);
                $total = $d['searchInformation']['totalResults'] ?? ($d['queries']['request'][0]['totalResults'] ?? null);
                $total = is_numeric($total) ? $total + 0 : null;
                $map = fn ($i) => ['url' => $i['link'] ?? '', 'image_url' => ($i['pagemap']['cse_image'][0]['src'] ?? '') ?: (($i['pagemap']['cse_thumbnail'][0]['src'] ?? '') ?: ($i['pagemap']['metatags'][0]['og:image'] ?? null))];
                break;
            case 'linkup':
                $items = $list($d['results'] ?? null);
                $map = fn ($i) => ['title' => ($i['name'] ?? '') ?: ($i['title'] ?? ''), 'snippet' => ($i['content'] ?? '') ?: ($i['snippet'] ?? ''), 'source_type' => ($i['type'] ?? '') ?: 'web', 'image_url' => ($i['image_url'] ?? '') ?: ($i['imageUrl'] ?? null), 'full_text' => $i['content'] ?? ''];
                break;
            case 'searchapi':
                $items = $list($d['organic_results'] ?? null) ?? $list($d['top_stories'] ?? null);
                $total = $d['search_information']['total_results'] ?? null;
                $total = is_numeric($total) ? $total + 0 : count($items ?? []);
                $map = fn ($i) => ['url' => $i['link'] ?? '', 'snippet' => ($i['snippet'] ?? '') ?: ($i['description'] ?? ''), 'published_at' => ($i['date'] ?? '') ?: ($i['published_at'] ?? null), 'favicon_url' => $i['favicon'] ?? null, 'author' => $i['source'] ?? null, 'image_url' => $i['thumbnail'] ?? null];
                break;
            case 'youcom':
                $items = $list($d['results'][$news ? 'news' : 'web'] ?? null);
                $map = function ($i) use ($type) {
                    $snippets = array_values(array_filter(is_array($i['snippets'] ?? null) ? $i['snippets'] : [], 'is_string'));
                    $markdown = is_string($i['markdown'] ?? null);

                    return ['snippet' => $snippets[0] ?? (is_string($i['description'] ?? null) ? $i['description'] : ''), 'published_at' => $i['page_age'] ?? null, 'favicon_url' => $i['favicon_url'] ?? null, 'image_url' => $i['thumbnail_url'] ?? null, 'source_type' => $type, 'full_text' => $markdown ? $i['markdown'] : (is_string($i['html'] ?? null) ? $i['html'] : ''), 'format' => $markdown ? 'markdown' : 'html'];
                };
                break;
            case 'searxng':
                $items = $list($d['results'] ?? null);
                $map = fn ($i) => ['snippet' => ($i['content'] ?? '') ?: ($i['snippet'] ?? ''), 'published_at' => ($i['publishedDate'] ?? '') ?: ($i['published_date'] ?? null), 'source_type' => is_array($i['engines'] ?? null) ? implode(', ', $i['engines']) : (($i['engine'] ?? '') ?: ($i['category'] ?? null)), 'image_url' => ($i['thumbnail'] ?? '') ?: ($i['img_src'] ?? null)];
                break;
            case 'xquik':
                $items = $list($d['tweets'] ?? null);
                $page = ['has_more' => ($d['has_next_page'] ?? null) === true, 'next_cursor' => is_string($d['next_cursor'] ?? null) && $d['next_cursor'] !== '' ? $d['next_cursor'] : null];
                $map = [self::class, 'tweet'];
                break;
            case 'ollama-search':
                $items = $list($d['results'] ?? null) ?? $list($d);
                $map = fn ($i) => ['snippet' => ($i['content'] ?? '') ?: ($i['snippet'] ?? ''), 'full_text' => $i['content'] ?? '', 'published_at' => $i['published_at'] ?? null, 'source_type' => $i['source'] ?? null];
                break;
            case 'glm':
                $text = $d['result']['content'][0]['text'] ?? null;
                $payload = is_string($text) ? json_decode($text, true) : $d;
                $payload = is_array($payload) ? $payload : [];
                $items = $list($payload['results'] ?? null) ?? ($list($payload['news'] ?? null) ?? $list($payload));
                $map = fn ($i) => ['url' => ($i['link'] ?? '') ?: ($i['url'] ?? ''), 'snippet' => $i['content'] ?? '', 'published_at' => ($i['publish_date'] ?? '') ?: ($i['published_at'] ?? null), 'favicon_url' => $i['icon'] ?? null, 'source_type' => $i['media'] ?? null];
                break;
            default:
                return [[], null];
        }
        $out = array_map(fn ($i) => $map($i) + ['title' => $i['title'] ?? '', 'url' => $i['url'] ?? '', 'snippet' => $i['snippet'] ?? ''], $items ?? []);
        if (in_array($id, ['exa', 'tavily', 'linkup', 'youcom', 'searxng', 'ollama-search', 'glm', 'jina-reader'], true)) {
            // Exa, Tavily và Jina trả thiếu danh sách thì tổng là null, các nơi khác là 0
            $total = ($items === null and in_array($id, ['exa', 'tavily', 'jina-reader'], true)) ? null : count($out);
        }

        return [$out, $total, $page];
    }

    private static function tweet(array $i): array
    {
        $name = is_string($i['author']['username'] ?? null) ? $i['author']['username'] : '';
        $id = is_scalar($i['id'] ?? null) ? (string) $i['id'] : '';
        $author = $name !== '' ? '@' . $name : (($i['author']['name'] ?? '') ?: null);
        $image = null;
        foreach (is_array($i['media'] ?? null) ? $i['media'] : [] as $m) {
            if (is_string($m['mediaUrl'] ?? null)) {
                $image = $m['mediaUrl'];
                break;
            }
        }
        $text = is_string($i['text'] ?? null) ? $i['text'] : '';

        return [
            'title' => $author === null ? 'X post' : $author . ' on X',
            'url' => $id === '' ? '' : ($name !== '' ? 'https://x.com/' . rawurlencode($name) . '/status/' . rawurlencode($id) : 'https://x.com/i/web/status/' . rawurlencode($id)),
            'snippet' => $text,
            'published_at' => is_string($i['createdAt'] ?? null) ? $i['createdAt'] : null,
            'author' => $author,
            'image_url' => $image,
            'source_type' => 'x_post',
            'full_text' => $text
        ];
    }

    private static function result(string $id, array $item, int $i, string $now): array
    {
        $url = (string) ($item['url'] ?: '');
        $out = ['title' => $item['title'] ?: '', 'url' => $url];
        if ($url !== '') {
            $out['display_url'] = explode('?', (string) preg_replace('#^https?://(www\.)?#', '', $url))[0];
        }
        $full = (string) ($item['full_text'] ?? '');

        return $out + [
            'snippet' => $item['snippet'] ?: '',
            'position' => $i + 1,
            'score' => (is_int($item['score'] ?? null) or is_float($item['score'] ?? null)) ? min(1, max(0, $item['score'])) : null,
            'published_at' => ($item['published_at'] ?? '') ?: null,
            'favicon_url' => ($item['favicon_url'] ?? '') ?: null,
            'content' => $full === '' ? null : ['format' => $item['format'] ?? 'text', 'text' => $full, 'length' => mb_strlen($full)],
            'metadata' => ['author' => ($item['author'] ?? '') ?: null, 'language' => null, 'source_type' => ($item['source_type'] ?? '') ?: null, 'image_url' => ($item['image_url'] ?? '') ?: null],
            'citation' => ['provider' => $id, 'retrieved_at' => $now, 'rank' => $i + 1],
            'provider_raw' => null
        ];
    }
}
