<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Media;

use NukeViet\Module\aigateway\Gateway\Convert\Usage;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Tạo ảnh: /v1/images/generations.
 * Chuyển từ 9Router v0.6.5 (open-sse/handlers/imageGenerationCore.js, imageProviders)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class Images
{
    private const RATIOS = ['1024x1024' => '1:1', '1024x1792' => '9:16', '1792x1024' => '16:9', '1024x1536' => '2:3', '1536x1024' => '3:2'];
    private const CLOUDFLARE_MULTIPART = ['@cf/black-forest-labs/flux-2-dev', '@cf/black-forest-labs/flux-2-klein-4b', '@cf/black-forest-labs/flux-2-klein-9b'];
    private const CLOUDFLARE_OPTIONS = ['negative_prompt', 'guidance', 'seed', 'num_steps', 'steps', 'strength'];

    /**
     * @return array [câu trả lời theo chuẩn OpenAI, số ảnh, usage]
     */
    public static function run(Call $c, array $req): array
    {
        $raw = match ($c->id) {
            'gemini' => self::gemini($c, $req),
            'cloudflare-ai' => self::cloudflare($c, $req),
            'huggingface' => self::huggingface($c, $req),
            'nanobanana' => self::nanobanana($c, $req),
            'fal-ai' => self::fal($c, $req),
            'stability-ai' => self::stability($c, $req),
            'black-forest-labs' => self::bfl($c, $req),
            'runwayml' => self::runway($c, $req),
            'sdwebui' => self::sdwebui($c, $req),
            default => self::openai($c, $req)
        };
        [$out, $source] = isset($raw['_from']) ? [$raw['out'], $raw['_from']] : [$raw, $raw];
        $usage = new Usage();
        $u = $source['usageMetadata'] ?? ($source['usage'] ?? null);
        if (is_array($u)) {
            isset($u['promptTokenCount']) && $u = ['input_tokens' => $u['promptTokenCount'], 'output_tokens' => (int) ($u['candidatesTokenCount'] ?? 0) + (int) ($u['thoughtsTokenCount'] ?? 0), 'input_tokens_details' => ['cached_tokens' => $u['cachedContentTokenCount'] ?? 0]];
            $usage->addOpenai($u);
        }

        return [$out, self::count($out, $req), $usage->toArray()];
    }

    /**
     * Số ảnh để tính tiền. Câu trả lời không theo chuẩn OpenAI thì tính theo số ảnh khách yêu cầu
     */
    private static function count(array $out, array $req): int
    {
        if (isset($out['data']) and is_array($out['data']) and array_is_list($out['data'])) {
            return count(array_filter($out['data'], fn ($x) => !empty($x['b64_json']) or !empty($x['url'])));
        }
        if (empty($out) or !empty($out['error']) or !empty($out['base_resp']['status_code'])) {
            return 0;
        }

        return max(1, (int) ($req['n'] ?? 1));
    }

    /**
     * Ảnh đầu tiên dưới dạng nhị phân, null nếu không có
     */
    public static function binary(Call $c, array $out): ?string
    {
        $first = $out['data'][0] ?? null;
        if (!empty($first['b64_json'])) {
            return base64_decode((string) $first['b64_json']) ?: null;
        }

        return !empty($first['url']) ? $c->download((string) $first['url']) : null;
    }

    private static function openai(Call $c, array $req): array
    {
        $body = ['model' => $c->model, 'prompt' => $req['prompt'], 'n' => $req['n'] ?? 1, 'size' => $req['size'] ?? '1024x1024'];
        isset($req['output_format']) && $body['output_format'] = $req['output_format'];
        foreach (['quality', 'style', 'response_format'] as $k) {
            !empty($req[$k]) && $body[$k] = $req[$k];
        }
        if (isset($c->cfg['fields'])) {
            foreach (['watermark', 'prompt_extend'] as $k) {
                isset($req[$k]) && $body[$k] = $req[$k];
            }
            $body = array_intersect_key($body, array_flip($c->cfg['fields']));
        }

        return $c->decode($c->post($c->url, ($c->cfg['headers'] ?? []) + $c->bearer(), $body));
    }

    private static function gemini(Call $c, array $req): array
    {
        $parts = [['text' => $req['prompt']]];
        $image = !empty($req['image']) ? $req['image'] : ($req['images'][0] ?? null);
        if (is_string($image)) {
            if (preg_match('#^data:(image/[^;]+);base64,(.+)$#s', $image, $m)) {
                array_unshift($parts, ['inlineData' => ['mimeType' => $m[1], 'data' => $m[2]]]);
            } elseif (preg_match('#^[A-Za-z0-9+/]#', $image) and strlen($image) > 100 and !str_starts_with($image, 'http')) {
                array_unshift($parts, ['inlineData' => ['mimeType' => 'image/png', 'data' => $image]]);
            }
        }
        $json = $c->decode($c->post($c->url . '/' . self::path(preg_replace('#^models/#', '', $c->model)) . ':generateContent', ['x-goog-api-key' => $c->key], [
            'contents' => [['parts' => $parts]],
            'generationConfig' => ['responseModalities' => ['TEXT', 'IMAGE']]
        ]));
        $images = [];
        foreach ($json['candidates'][0]['content']['parts'] ?? [] as $p) {
            !empty($p['inlineData']['data']) && $images[] = ['b64_json' => $p['inlineData']['data']];
        }

        return ['_from' => $json, 'out' => self::result($images ?: [['b64_json' => '', 'revised_prompt' => $req['prompt']]])];
    }

    private static function cloudflare(Call $c, array $req): array
    {
        $account = preg_match('#^(https?://.+/accounts/[^/{}]+)/ai(/v1)?$#', $c->base, $m) ? $m[1] : '';
        if ($account === '') {
            throw Call::bad('cloudflare-ai requires the account id in the Base URL');
        }
        $url = $account . '/ai/run/' . self::path($c->model, '@');
        $body = ['prompt' => $req['prompt']];
        if (preg_match('/^(\d+)x(\d+)$/', (string) ($req['size'] ?? ''), $m)) {
            $body['width'] = (int) $m[1];
            $body['height'] = (int) $m[2];
        }
        foreach (['width', 'height'] as $k) {
            isset($req[$k]) && is_numeric($req[$k]) && $body[$k] = $req[$k] + 0;
        }
        foreach (self::CLOUDFLARE_OPTIONS as $k) {
            isset($req[$k]) && $req[$k] !== '' && $body[$k] = $req[$k];
        }
        if (in_array($c->model, self::CLOUDFLARE_MULTIPART, true)) {
            [$raw, $type] = Call::multipart(array_map(fn ($k, $v) => [$k, is_scalar($v) ? $v : Call::encode($v)], array_keys($body), $body));
            $res = $c->request('POST', $url, ['Content-Type' => $type] + $c->bearer(), $raw);
        } else {
            $image = self::imageInput($c, $req['image'] ?? null);
            if ($image !== null) {
                $body['image_b64'] = base64_encode($image);
                $body['image'] = array_values(unpack('C*', $image));
            }
            $mask = self::imageInput($c, $req['mask_image'] ?? ($req['maskImage'] ?? ($req['mask'] ?? null)));
            if ($mask !== null) {
                $body['mask_b64'] = base64_encode($mask);
                $body['mask'] = $body['mask_image'] = array_values(unpack('C*', $mask));
            }
            $res = $c->post($url, $c->bearer(), $body);
        }
        $c->check($res);
        if (str_starts_with(strtolower($res['headers']['content-type'] ?? ''), 'image/')) {
            return self::result([['b64_json' => base64_encode($res['body'])]]);
        }

        return self::cloudflareReply($c->decode($res));
    }

    private static function cloudflareReply($json): array
    {
        if (!empty($json['created']) and is_array($json['data'] ?? null)) {
            return $json;
        }
        $result = is_array($json) ? $json['result'] ?? $json : $json;
        foreach (is_array($result) && is_array($result['responses'] ?? null) ? $result['responses'] : [] as $item) {
            if (($item['success'] ?? null) !== false) {
                if (!empty($item['result'])) {
                    return self::cloudflareReply($item['result']);
                }
                break;
            }
        }
        $image = is_string($result) ? $result : ($result['image'] ?? ($result['data'][0]['b64_json'] ?? ($result['data'][0]['url'] ?? '')));
        if (!is_string($image) or $image === '') {
            return self::result([]);
        }
        if (preg_match('#^https?://#i', $image)) {
            return self::result([['url' => $image]]);
        }

        return self::result([['b64_json' => preg_replace('#^data:image/[^;]+;base64,#i', '', $image)]]);
    }

    /**
     * Ảnh gốc khách gửi: mảng byte, địa chỉ, data URI hoặc base64
     */
    private static function imageInput(Call $c, $value): ?string
    {
        if (is_array($value) and !empty($value)) {
            return implode('', array_map(fn ($b) => chr((int) $b & 255), $value));
        }
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $value)) {
            return $c->download($value);
        }

        return (string) base64_decode((string) preg_replace('#^data:image/[^;]+;base64,#i', '', $value));
    }

    private static function fal(Call $c, array $req): array
    {
        $body = ['prompt' => $req['prompt'], 'num_images' => ($req['n'] ?? 0) ?: 1];
        !empty($req['size']) && $body['image_size'] = self::ratio($req['size']);
        !empty($req['image']) && $body['image_url'] = $req['image'];
        $headers = ['Authorization' => 'Key ' . $c->key];
        $job = $c->decode($c->post($c->url . '/' . self::path($c->model), $headers, $body));
        if (empty($job['status_url']) or empty($job['response_url'])) {
            throw Call::bad('Fal: no status_url returned');
        }
        $json = $c->poll(function () use ($c, $job, $headers) {
            $s = $c->decode($c->request('GET', (string) $job['status_url'], $headers));
            if (($s['status'] ?? '') === 'COMPLETED') {
                return $c->decode($c->request('GET', (string) $job['response_url'], $headers));
            }
            if (($s['status'] ?? '') === 'FAILED') {
                throw Call::bad(self::text($s['error'] ?? '') ?: 'Fal generation failed');
            }

            return null;
        }, 'Fal polling timeout');
        $images = is_array($json['images'] ?? null) ? $json['images'] : (empty($json['image']) ? [] : [$json['image']]);

        return self::result(array_map(fn ($i) => ['url' => $i['url'] ?? $i], $images));
    }

    private static function bfl(Call $c, array $req): array
    {
        $body = ['prompt' => $req['prompt']];
        if (!empty($req['size'])) {
            [$w, $h] = array_map('intval', explode('x', (string) $req['size'])) + [1 => 0];
            $w > 0 && $body['width'] = $w;
            $h > 0 && $body['height'] = $h;
        }
        !empty($req['image']) && $body['image_prompt'] = $req['image'];
        $job = $c->decode($c->post($c->url . '/' . self::path($c->model), ['x-key' => $c->key], $body));
        if (empty($job['polling_url'])) {
            throw Call::bad('BFL: no polling_url returned');
        }
        $json = $c->poll(function () use ($c, $job) {
            $s = $c->decode($c->request('GET', (string) $job['polling_url'], ['x-key' => $c->key, 'Accept' => 'application/json']));
            if (in_array($s['status'] ?? '', ['Error', 'Failed'], true)) {
                throw Call::bad(self::text($s['error'] ?? '') ?: 'BFL generation failed');
            }

            return ($s['status'] ?? '') === 'Ready' ? $s : null;
        }, 'BFL polling timeout');

        return self::result(empty($json['result']['sample']) ? [] : [['url' => $json['result']['sample']]]);
    }

    private static function nanobanana(Call $c, array $req): array
    {
        $urls = array_values(array_filter(is_array($req['images'] ?? null) ? $req['images'] : []));
        !empty($req['image']) && $urls[] = $req['image'];
        $body = [
            'prompt' => $req['prompt'],
            // Nhà cung cấp viết sai chính tả hai giá trị này trong API của họ
            'type' => $urls ? 'IMAGETOIAMGE' : 'TEXTTOIAMGE',
            'numImages' => ($req['n'] ?? 0) ?: 1,
            'image_size' => self::ratio($req['size'] ?? ''),
            // API bắt buộc có địa chỉ gọi lại, ở đây tự hỏi kết quả nên để địa chỉ giả
            'callBackUrl' => 'https://localhost/callback'
        ];
        $urls && $body['imageUrls'] = $urls;
        $job = $c->decode($c->post($c->url, $c->bearer(), $body));
        if ((int) ($job['code'] ?? 0) !== 200) {
            throw Call::bad(self::text($job['msg'] ?? '') ?: 'NanoBanana submit failed');
        }
        if (empty($job['data']['taskId'])) {
            throw Call::bad('NanoBanana: no taskId returned');
        }
        $url = preg_replace('#/generate$#', '/record-info', $c->url) . '?taskId=' . rawurlencode((string) $job['data']['taskId']);
        $json = $c->poll(function () use ($c, $url) {
            $s = $c->decode($c->request('GET', $url, $c->bearer()));
            $flag = $s['data']['successFlag'] ?? 0;
            if ($flag === 2 or $flag === 3) {
                throw Call::bad(self::text($s['data']['errorMessage'] ?? '') ?: 'NanoBanana generation failed');
            }

            return $flag === 1 ? $s['data'] : null;
        }, 'NanoBanana polling timeout');
        $image = ($json['response']['resultImageUrl'] ?? '') ?: ($json['response']['originImageUrl'] ?? '');

        return self::result($image ? [['url' => $image, 'revised_prompt' => $req['prompt']]] : []);
    }

    private static function runway(Call $c, array $req): array
    {
        $isImage = str_contains($c->model, 'image');
        $body = ['promptText' => $req['prompt'], 'model' => $c->model, 'ratio' => self::ratio($req['size'] ?? '')];
        if (!$isImage) {
            $body['duration'] = 5;
        }
        if (!empty($req['image'])) {
            $isImage ? $body['referenceImages'] = [['uri' => $req['image']]] : $body['promptImage'] = $req['image'];
        }
        $headers = $c->bearer() + ['X-Runway-Version' => '2024-11-06'];
        $job = $c->decode($c->post($c->url . '/' . ($isImage ? 'text_to_image' : 'image_to_video'), $headers, $body));
        if (empty($job['id'])) {
            throw Call::bad('Runway: no task id returned');
        }
        $json = $c->poll(function () use ($c, $job, $headers) {
            $s = $c->decode($c->request('GET', $c->url . '/tasks/' . rawurlencode((string) $job['id']), $headers));
            if (in_array($s['status'] ?? '', ['FAILED', 'CANCELLED'], true)) {
                throw Call::bad(self::text($s['failure'] ?? '') ?: 'Runway task failed');
            }

            return ($s['status'] ?? '') === 'SUCCEEDED' ? $s : null;
        }, 'Runway polling timeout');

        return self::result(array_map(fn ($url) => ['url' => $url], is_array($json['output'] ?? null) ? $json['output'] : []));
    }

    private static function sdwebui(Call $c, array $req): array
    {
        [$w, $h] = array_map('intval', explode('x', (string) ($req['size'] ?? '1024x1024'))) + [1 => 0];
        $json = $c->decode($c->post($c->url, $c->bearer(), ['prompt' => $req['prompt'], 'width' => $w ?: 512, 'height' => $h ?: 512, 'steps' => 20, 'batch_size' => $req['n'] ?? 1]));

        return self::result(array_map(fn ($i) => ['b64_json' => $i], is_array($json['images'] ?? null) ? $json['images'] : []));
    }

    private static function stability(Call $c, array $req): array
    {
        $kind = str_contains($c->model, 'ultra') ? 'ultra' : (str_contains($c->model, 'sd3') ? 'sd3' : 'core');
        $body = ['prompt' => $req['prompt'], 'output_format' => strtolower((string) ($req['output_format'] ?? '')) ?: 'png'];
        !empty($req['size']) && $body['aspect_ratio'] = self::ratio($req['size']);
        !empty($req['style']) && $body['style_preset'] = $req['style'];
        $kind === 'sd3' && $body['model'] = $c->model;
        // Stability chỉ nhận multipart/form-data
        [$raw, $type] = Call::multipart(array_map(fn ($k, $v) => [$k, (string) $v], array_keys($body), $body));
        $json = $c->decode($c->request('POST', $c->url . '/' . $kind, ['Content-Type' => $type, 'Accept' => 'application/json'] + $c->bearer(), $raw));

        return self::result(empty($json['image']) ? [] : [['b64_json' => $json['image']]]);
    }

    /**
     * HuggingFace: bộ định tuyến chuyển nguyên request tới fal-ai nên phải dùng dạng của fal.
     * Địa chỉ tự dựng (TGI) thì dùng dạng {"inputs": ...} cũ.
     */
    private static function huggingface(Call $c, array $req): array
    {
        $custom = !str_starts_with($c->url, 'https://router.huggingface.co');
        $entry = $c->cfg['map'][$c->model] ?? null;
        $path = is_array($entry) ? $entry['path'] : (string) $entry;
        $task = is_array($entry) ? ($entry['task'] ?? 'text-to-image') : 'text-to-image';
        if (!$custom and $path === '') {
            throw Call::invalid('HuggingFace: no router mapping for model "' . $c->model . '"');
        }
        $refs = [];
        foreach (array_merge([$req['image'] ?? null], is_array($req['images'] ?? null) ? $req['images'] : []) as $ref) {
            is_string($ref) && trim($ref) !== '' && $refs[] = trim($ref);
        }
        if ($task === 'image-to-image' and empty($refs)) {
            throw Call::invalid('HuggingFace: model "' . $c->model . '" requires a source image. Send it as "image" (or "images") in the request body.');
        }
        if ($custom or !str_starts_with($path, 'fal-ai/')) {
            $body = ['inputs' => $req['prompt']];
            if ($task === 'image-to-image') {
                $body = ['inputs' => base64_encode((string) self::imageInput($c, $refs[0])), 'parameters' => ['prompt' => $req['prompt']]];
            }
        } else {
            // sync_mode: trả ảnh ngay thay vì mã hàng đợi
            $body = ['prompt' => $req['prompt'], 'sync_mode' => true];
            is_numeric($req['n'] ?? null) && (int) $req['n'] > 1 && $body['num_images'] = (int) $req['n'];
            if (preg_match('/^(\d{2,5})x(\d{2,5})$/', trim((string) ($req['size'] ?? '')), $m)) {
                $body['image_size'] = ['width' => (int) $m[1], 'height' => (int) $m[2]];
            }
            if ($task === 'image-to-image') {
                $refs = array_map(fn ($r) => preg_match('#^(https?://|data:)#i', $r) ? $r : 'data:image/png;base64,' . $r, $refs);
                $field = $entry['imageField'] ?? 'image_urls';
                $body[$field] = $field === 'image_url' ? $refs[0] : $refs;
            }
        }
        $res = $c->check($c->post($c->url . '/' . self::path($custom ? $c->model : $path), $c->bearer(), $body));
        if (!str_contains($res['headers']['content-type'] ?? '', 'application/json')) {
            return self::result([['b64_json' => base64_encode($res['body'])]]);
        }
        $json = $c->decode($res);
        $data = [];
        foreach (is_array($json['images'] ?? null) ? $json['images'] : (empty($json['image']) ? [] : [$json['image']]) as $image) {
            $url = is_string($image) ? $image : (string) ($image['url'] ?? '');
            if (preg_match('/^data:[^;]+;base64,(.+)$/is', $url, $m)) {
                $data[] = ['b64_json' => $m[1]];
            } elseif (preg_match('#^https?://#i', $url)) {
                $data[] = ['b64_json' => base64_encode($c->download($url))];
            }
        }
        if (empty($data)) {
            throw Call::bad('HuggingFace: provider returned no image');
        }

        return self::result($data);
    }

    private static function ratio($size): string
    {
        return self::RATIOS[is_string($size) ? $size : ''] ?? '1:1';
    }

    /**
     * Tên model nằm trong đường dẫn nên không được chứa ký tự đổi địa chỉ
     */
    public static function path(string $model, string $also = ''): string
    {
        if (str_contains($model, '..') or str_contains($model, '//') or !preg_match('#^[A-Za-z0-9._:/' . $also . '-]+$#', $model)) {
            throw Call::invalid('Invalid model ID');
        }

        return $model;
    }

    private static function text($v): string
    {
        return is_string($v) ? $v : (empty($v) ? '' : Call::encode($v));
    }

    private static function result(array $data): array
    {
        return ['created' => time(), 'data' => $data];
    }
}
