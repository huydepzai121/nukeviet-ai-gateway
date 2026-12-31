<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Media;

use NukeViet\Module\aigateway\Gateway\ApiError;
use NukeViet\Module\aigateway\Gateway\ComboRunner;
use NukeViet\Module\aigateway\Gateway\Convert\Usage;
use NukeViet\Module\aigateway\Gateway\GoogleAuth;
use NukeViet\Module\aigateway\Gateway\Json;
use NukeViet\Module\aigateway\Gateway\Limiter;
use NukeViet\Module\aigateway\Gateway\Router;
use NukeViet\Module\aigateway\Relay\Price;
use NukeViet\Module\aigateway\Relay\Relay;
use NukeViet\Module\aigateway\Shared\Combos;
use NukeViet\Module\aigateway\Shared\Keys;
use NukeViet\Module\aigateway\Shared\ModelCaps;
use NukeViet\Module\aigateway\Shared\Pricing;
use NukeViet\Module\aigateway\Shared\ProviderCatalog;
use NukeViet\Module\aigateway\Shared\ProviderData;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Các endpoint ảnh, giọng nói, video, tìm kiếm web và tra cứu model của Kernel.
 * Luồng xử lý chuyển từ 9Router v0.6.5 (src/sse/handlers/{imageGeneration,tts,stt,videoGeneration,search,fetch}.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
trait Endpoints
{
    /** Phần sau /v1/models/ => loại model trong bảng giá */
    private const MODEL_KINDS = ['image' => 'image', 'tts' => 'tts', 'stt' => 'stt', 'embedding' => 'embedding', 'image-to-text' => 'vision', 'web' => 'web'];

    private const KIND_ENDPOINT = ['' => '/v1/chat/completions', 'embedding' => '/v1/embeddings', 'image' => '/v1/images/generations', 'tts' => '/v1/audio/speech', 'stt' => '/v1/audio/transcriptions', 'video' => '/v1/videos/generations'];

    /** Job video được hỏi kết quả trong bao lâu, tính bằng giây */
    private const VIDEO_TTL = 604800;

    /**
     * Định tuyến các endpoint trong trait này
     *
     * @return bool false khi đường dẫn không thuộc nhóm này
     * @throws ApiError
     */
    private function mediaRoute(string $path, string $method): bool
    {
        if ($method === 'GET') {
            if ($path === 'v1/audio/voices') {
                $this->voices();
            } elseif ($path === 'v1/models/info') {
                $this->modelInfo();
            } elseif (preg_match('#^v1/videos/([A-Za-z0-9._:@-]+)$#', $path, $m)) {
                $this->videoStatus($m[1]);
            } elseif (str_starts_with($path, 'v1/models/')) {
                $this->modelLookup(substr($path, 10));
            } else {
                return false;
            }

            return true;
        }
        if ($method !== 'POST') {
            return false;
        }
        if (preg_match('#^v1/videos/(' . implode('|', Videos::ACTIONS) . ')$#', $path, $m)) {
            $this->videoCreate($m[1]);

            return true;
        }
        match ($path) {
            'v1/images/generations' => $this->images(),
            'v1/audio/speech' => $this->speech(),
            'v1/audio/transcriptions' => $this->transcribe(),
            'v1/search' => $this->search(),
            'v1/web/fetch' => $this->webFetch(),
            default => $path = ''
        };

        return $path !== '';
    }

    private function query(string $name): string
    {
        return $this->request === null ? '' : trim($this->request->get_string($name, 'get', '', false, false));
    }

    /**
     * Trường bắt buộc là chuỗi không rỗng
     *
     * @throws ApiError
     */
    private static function required(array $req, string $name): string
    {
        $v = $req[$name] ?? '';
        if (!is_string($v) or trim($v) === '') {
            throw Call::invalid('Missing required field: ' . $name);
        }

        return trim($v);
    }

    private function images(): void
    {
        $started = microtime(true);
        $key = $this->enter();
        [$req] = $this->body();
        $model = self::required($req, 'model');
        self::required($req, 'prompt');
        [$req] = $this->screen($key, $model, 'openai', $req, Json::encode($req));
        $binary = $this->query('response_format') === 'binary';
        $this->media($key, 'image', 'images', $model, $req, $started, function (Call $c, string $voice, array $price) use ($req, $binary): array {
            [$out, $count, $usage] = Images::run($c, $req);
            if ($usage['input'] + $usage['output'] === 0) {
                // Nhà cung cấp không báo token: ước lượng theo ảnh 1024x1024 chất lượng thường của gpt-image-1
                $usage = self::estimate($price, self::roughTokens($req['prompt']), $count * 1056);
            }
            $usage['units'] = $count;
            try {
                $data = $binary ? Images::binary($c, $out) : null;
            } catch (ApiError $e) {
                // Ảnh đã tạo xong và đã tính tiền, không tải được thì trả địa chỉ ảnh cho khách
                $data = null;
            }
            if ($data === null) {
                return ['body' => Json::encode($out), 'usage' => $usage];
            }
            $type = match (true) {
                str_starts_with($data, "\xFF\xD8") => 'image/jpeg',
                substr($data, 8, 4) === 'WEBP' => 'image/webp',
                default => 'image/png'
            };

            return ['body' => $data, 'type' => $type, 'usage' => $usage];
        });
    }

    private function speech(): void
    {
        $started = microtime(true);
        $key = $this->enter();
        [$req] = $this->body();
        $model = self::required($req, 'model');
        self::required($req, 'input');
        [$req] = $this->screen($key, $model, 'openai', $req, Json::encode($req));
        $text = self::required($req, 'input');
        $format = $this->query('response_format') ?: ($req['response_format'] ?? 'mp3');
        $format = is_string($format) && $format !== '' ? strtolower($format) : 'mp3';
        $chosen = is_string($req['voice'] ?? null) ? trim($req['voice']) : (is_string($req['voice']['id'] ?? null) ? $req['voice']['id'] : '');
        $this->media($key, 'tts', 'speech', $model, $req, $started, function (Call $c, string $voice, array $price) use ($req, $text, $format, $chosen): array {
            $out = Speech::run($c, $req, $voice ?: $chosen, $format);
            // Giá token đầu vào của model giọng nói tính trên số ký tự, model chat thì phải đổi ra token
            $usage = $price['kind'] === 'tts' ? ['input' => mb_strlen($text)] : self::estimate($price, self::roughTokens($text), mb_strlen($text) * 2);
            $usage['units'] = 1;
            if (isset($out['raw'])) {
                return ['body' => is_string($out['raw']) ? $out['raw'] : Json::encode($out['raw']), 'usage' => $usage];
            }
            if ($format === 'json') {
                return ['body' => Json::encode(['audio' => base64_encode($out['audio']), 'format' => $out['format']]), 'usage' => $usage];
            }

            return ['body' => $out['audio'], 'type' => Speech::MIME[$out['format']] ?? 'audio/' . $out['format'], 'usage' => $usage];
        });
    }

    /**
     * Đọc văn bản theo chuẩn Gemini: chuyển nguyên request tới Gemini và trả nguyên câu trả lời
     */
    private function geminiSpeech(string $model, array $req, string $raw, bool $stream): void
    {
        $started = microtime(true);
        $key = $this->enter();
        [$req, $raw] = $this->screen($key, $model, 'gemini', $req, $raw);
        $text = '';
        $contents = (array) ($req['contents'] ?? []);
        array_walk_recursive($contents, function ($v, $k) use (&$text) {
            $k === 'text' && is_string($v) && $text .= $v;
        });
        $this->media($key, 'tts', 'speech', $model, $req, $started, function (Call $c, string $voice, array $price) use ($raw, $stream, $text): array {
            if ($c->id !== 'gemini') {
                throw Call::invalid('This model is not served by Gemini, use /v1/audio/speech instead');
            }
            $url = $c->url . '/' . Images::path($c->model) . ($stream ? ':streamGenerateContent' : ':generateContent');
            $stream && $this->query('alt') !== '' && $url .= '?alt=' . rawurlencode($this->query('alt'));
            $res = $c->check($c->request('POST', $url, ['Content-Type' => 'application/json', 'x-goog-api-key' => $c->key], $raw));
            $usage = $price['kind'] === 'tts' ? ['input' => mb_strlen($text)] : self::estimate($price, self::roughTokens($text), mb_strlen($text) * 2);
            $usage['units'] = 1;
            $type = $res['headers']['content-type'] ?? 'application/json; charset=utf-8';

            return ['body' => $res['body'], 'type' => is_array($type) ? (string) end($type) : $type, 'usage' => $usage];
        });
    }

    private function transcribe(): void
    {
        $started = microtime(true);
        $key = $this->enter();
        $upload = $_FILES['file'] ?? null;
        if (!is_array($upload) or is_array($upload['error']) or $upload['error'] === UPLOAD_ERR_NO_FILE) {
            $limit = nv_converttoBytes((string) ini_get('post_max_size'));
            if ($limit > 0 and (int) ($this->headers['content-length'] ?? 0) > $limit) {
                throw new ApiError(413, 'invalid_request_error', 'Audio file is larger than this server accepts');
            }

            throw Call::invalid('Missing required field: file');
        }
        if (in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ApiError(413, 'invalid_request_error', 'Audio file is larger than this server accepts');
        }
        if ($upload['error'] !== UPLOAD_ERR_OK or !is_uploaded_file($upload['tmp_name']) or (int) $upload['size'] === 0) {
            throw Call::invalid('Uploaded file is empty or incomplete');
        }
        $form = [];
        foreach (['model', 'language', 'prompt', 'response_format', 'temperature', 'timestamps_granularity', 'tag_audio_events', 'num_speakers', 'diarize', 'stream', 'format', 'multichannel', 'channels', 'filler_words', 'vad_threshold', 'show_redacted_text'] as $name) {
            if ($this->request->isset_request($name, 'post')) {
                $form[$name] = $this->request->get_string($name, 'post', '', false, false);
            }
        }
        foreach (['timestamp_granularities', 'keyterm', 'redact'] as $name) {
            if ($this->request->isset_request($name, 'post')) {
                $form[$name] = array_values(array_map('strval', (array) $this->request->get_array($name, 'post', [], false, false)));
            }
        }
        $model = self::required($form, 'model');
        $file = ['name' => (string) $upload['name'], 'type' => (string) $upload['type'], 'data' => (string) file_get_contents($upload['tmp_name'])];
        $this->media($key, 'stt', 'transcriptions', $model, $form, $started, function (Call $c, string $voice, array $price) use ($file, $form): array {
            $out = Transcribe::run($c, $file, $form);
            $seconds = max($out['seconds'], Transcribe::seconds($file['data']));
            $usage = self::tokens($out['usage']) ?: self::estimate($price, (int) ceil($seconds * 32), self::roughTokens($out['body']));

            return ['body' => $out['body'], 'type' => $out['type'], 'usage' => ['units' => $seconds / 60] + $usage];
        });
    }

    private function search(): void
    {
        $started = microtime(true);
        $key = $this->enter();
        [$req] = $this->body();
        $model = self::provider($req);
        self::required($req, 'query');
        $this->media($key, 'search', 'search', $model, $req, $started, function (Call $c) use ($req): array {
            [$out, $usage] = WebSearch::run($c, $req);

            return ['body' => Json::encode($out), 'usage' => ['units' => 1] + self::tokens($usage)];
        });
    }

    private function webFetch(): void
    {
        $started = microtime(true);
        $key = $this->enter();
        [$req] = $this->body();
        $model = self::provider($req);
        $req['url'] = self::required($req, 'url');
        PublicUrl::check($req['url']);
        $this->media($key, 'fetch', 'web_fetch', $model, $req, $started, fn (Call $c): array => ['body' => Json::encode(WebFetch::run($c, $req)), 'usage' => ['units' => 1]]);
    }

    /**
     * Tìm kiếm và đọc trang nhận tên nhà cung cấp trong provider hoặc model
     */
    private static function provider(array $req): string
    {
        $v = !empty($req['provider']) ? $req['provider'] : ($req['model'] ?? '');
        if (!is_string($v) or trim($v) === '') {
            throw Call::invalid('Missing required field: provider (or model)');
        }

        return trim($v);
    }

    /**
     * Tạo công việc video. Chỉ thử upstream khác khi chắc chắn công việc chưa được tạo
     */
    private function videoCreate(string $action): void
    {
        $started = microtime(true);
        $key = $this->enter();
        [$req, $raw] = $this->body();
        $model = self::required($req, 'model');
        if (isset(Combos::all($this->db, $this->table)[$model])) {
            throw Call::invalid('Combos are not supported for video generation');
        }
        [$req, $raw] = $this->screen($key, $model, 'openai', $req, $raw);
        $idempotency = mb_substr($this->headers['idempotency-key'] ?? '', 0, 200);
        $this->media($key, 'video', 'videos', $model, $req, $started, function (Call $c, string $voice, array $price, array $up) use ($req, $raw, $action, $idempotency, $key): array {
            $res = Videos::create($c, $action, $raw, $idempotency);
            $json = json_decode($res['body'], true);
            foreach (['id', 'request_id', 'generation_id'] as $k) {
                if (is_scalar($json[$k] ?? null) and (string) $json[$k] !== '') {
                    $this->router->stickySet(self::videoHash($key, (string) $json[$k]), (int) $up['id'], self::VIDEO_TTL);
                }
            }

            return ['body' => $res['body'], 'usage' => ['units' => Videos::seconds($req)]];
        }, fn (array $res): bool => in_array((int) $res['status'], [401, 403, 429], true));
    }

    /**
     * Công việc gắn với người tạo nên khách khác không đọc được video của nhau
     */
    private static function videoHash(array $key, string $id): string
    {
        return sha1('video|' . $key['userid'] . '|' . $id);
    }

    private function videoStatus(string $id): void
    {
        $key = $this->enter();
        $this->limiter->checkRpm($key);
        $upId = $this->router->stickyGet(self::videoHash($key, $id));
        $up = $upId > 0 ? $this->router->upstream($upId, 'video') : null;
        if ($up === null) {
            throw new ApiError(404, 'not_found_error', 'Video job ' . $id . ' was not found');
        }
        $this->out->json(200, Videos::get($this->mediaCall($up), $id)['body']);
    }

    /**
     * GET /v1/audio/voices?provider=...&lang=...
     */
    private function voices(): void
    {
        $key = $this->enter();
        $this->limiter->checkRpm($key);
        $provider = $this->query('provider');
        if (!in_array($provider, ['elevenlabs', 'inworld', 'gemini'], true)) {
            throw Call::invalid('provider must be one of: elevenlabs, inworld, gemini');
        }
        $up = $this->router->byProvider($provider, 'tts');
        if ($up === null) {
            throw new ApiError(404, 'not_found_error', 'No upstream is configured for provider ' . $provider);
        }
        // Model đầu tiên bán được của upstream này, để khách ghép thành "model/giọng"
        $model = '';
        foreach ($this->core->prices->own() as $name => $row) {
            if ($row['kind'] === 'tts' and Keys::modelAllowed((string) $up['models'], (string) $name) and Keys::modelAllowed((string) $key['allowed_models'], (string) $name)) {
                $model = (string) $name;
                break;
            }
        }
        $data = array_map(fn ($v) => ['id' => $v['id'], 'name' => $v['name'], 'lang' => $v['lang'], 'gender' => $v['gender'], 'model' => $model === '' ? '' : $model . '/' . $v['id']], Speech::voices($this->mediaCall($up), $this->query('lang')));
        $this->out->json(200, ['object' => 'list', 'data' => $data]);
    }

    /**
     * GET /v1/models/{loại} hoặc GET /v1/models/{model}
     */
    private function modelLookup(string $name): void
    {
        $kind = self::MODEL_KINDS[$name] ?? null;
        if ($kind !== null) {
            $this->models($kind);

            return;
        }
        $key = $this->enter();
        foreach ($this->visibleModels($key, null) as $row) {
            if ($row['model'] === $name) {
                $this->out->json(200, isset($this->headers['anthropic-version']) ? self::anthropicModel($row) : self::openaiModel($row));

                return;
            }
        }

        throw new ApiError(404, 'not_found_error', "The model '" . $name . "' does not exist or you do not have access to it.");
    }

    /**
     * GET /v1/models/info?id=...
     */
    private function modelInfo(): void
    {
        $key = $this->enter();
        $id = $this->query('id');
        if ($id === '') {
            throw Call::invalid('Missing required query param: id');
        }
        foreach ($this->visibleModels($key, null) as $row) {
            if ($row['model'] !== $id) {
                continue;
            }
            $kind = self::kindOf($row);
            $out = ['id' => $id, 'name' => $row['title'] ?: $id, 'kind' => $kind ?: 'llm', 'owned_by' => $row['vendor'] ?: 'system', 'endpoint' => self::KIND_ENDPOINT[$kind] ?? null];
            if ($kind === 'web') {
                $media = ProviderData::ALL[$id]['media'] ?? (ProviderData::NATIVE[$id] ?? []);
                $out['kind'] = isset($media['search']) || !isset($media['fetch']) ? 'webSearch' : 'webFetch';
                $out['endpoint'] = $out['kind'] === 'webSearch' ? '/v1/search' : '/v1/web/fetch';
                isset($media['search']['types']) && $out['searchTypes'] = $media['search']['types'];
                isset($media['search']['max']) && $out['maxResults'] = $media['search']['max'];
                isset($media['fetch']['formats']) && $out['formats'] = $media['fetch']['formats'];
            }
            !empty($row['context_window']) && $out['contextWindow'] = (int) $row['context_window'];
            $this->out->json(200, $out);

            return;
        }

        throw new ApiError(404, 'not_found_error', 'Model not found: ' . $id);
    }

    /**
     * Loại model để liệt kê, bảng giá không tách riêng model embeddings
     */
    private static function kindOf(array $row): string
    {
        return $row['kind'] === '' && preg_match('/embed|(^|[\/_-])(bge|e5|gte|voyage)([-_.]|$)/i', $row['model']) ? 'embedding' : $row['kind'];
    }

    /**
     * Combo và model khách nhìn thấy
     *
     * @param string|null $kind null là mọi loại, vision là model chat đọc được ảnh
     */
    private function visibleModels(array $key, ?string $kind): array
    {
        $combos = Combos::all($this->db, $this->table);
        $list = [];
        foreach ($combos as $combo) {
            if ((int) $combo['is_public'] !== 1) {
                continue;
            }
            // Loại của combo là loại của model đầu tiên trong đó
            $first = Pricing::find($this->core, ComboRunner::leaves($combos, $combo['name'])[0] ?? '', null);
            $list[] = ['model' => $combo['name'], 'title' => $combo['title'], 'vendor' => 'combo', 'add_time' => $combo['add_time'], 'kind' => $first === null ? '' : self::kindOf($first)];
        }
        foreach ((new Relay($this->core, $this->db, $this->limiter))->models($key['token'], $key['user']) as $name) {
            isset($combos[$name]) || $list[] = Pricing::find($this->core, $name, null) ?? Price::unknown()->row($name);
        }

        return array_values(array_filter($list, function ($row) use ($key, $kind) {
            if (!Keys::modelAllowed((string) $key['allowed_models'], $row['model'])) {
                return false;
            }

            return match ($kind) {
                null => true,
                // Danh sách mặc định gồm model chat và embeddings
                '' => $row['kind'] === '' || self::kindOf($row) === 'embedding',
                'vision' => self::kindOf($row) === '' && ModelCaps::supports($row['model'], ['vision']),
                default => self::kindOf($row) === $kind
            };
        }));
    }

    private static function openaiModel(array $row): array
    {
        // Như New API: thời điểm cố định và một chủ chung khi không biết ai làm ra model
        return ['id' => $row['model'], 'object' => 'model', 'created' => (int) $row['add_time'] ?: 1626777600, 'owned_by' => $row['vendor'] ?: 'openai', 'supported_endpoint_types' => ['openai']];
    }

    private static function anthropicModel(array $row): array
    {
        return ['type' => 'model', 'id' => $row['model'], 'display_name' => $row['title'] ?: $row['model'], 'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $row['add_time'])];
    }

    /**
     * Usage dạng OpenAI thành mảng token, rỗng khi nhà cung cấp không báo
     */
    private static function tokens(array $usage): array
    {
        $out = Usage::fromOpenai($usage);

        return array_sum($out) > 0 ? $out : [];
    }

    /**
     * Ước lượng token cho model bán theo token mà nhà cung cấp không báo số đã dùng, để request không thành miễn phí
     */
    private static function estimate(array $price, int $input, int $output): array
    {
        if ($price['price_input'] + $price['price_output'] <= 0) {
            return [];
        }

        return ['input' => max(1, $input), 'output' => max(1, $output)];
    }

    private static function roughTokens(string $text): int
    {
        return (int) ceil(mb_strlen($text) / 4);
    }

    private function mediaCall(array $up): Call
    {
        $key = $this->secret((string) $up['api_key']);
        $project = '';
        if (GoogleAuth::uses($up)) {
            [$key, $project] = GoogleAuth::token($this->db, $this->table, $this->crypt, $up, $key);
        }
        isset($up['extras']) && $up['extras']->asked = $this->headers;
        $call = new Call($up, $key, $this->extraHeaders($up));
        $call->project = $project;

        return $call;
    }

    /**
     * Chạy một request qua model hoặc combo, trả kết quả cho khách rồi tính tiền
     *
     * @param string $kind image|tts|stt|video|search|fetch
     * @param callable $call fn(Call, giọng đọc ghi trong tên model, dòng giá, upstream): array body, type, usage
     * @param callable|null $retry fn(outcome lỗi): bool có được thử upstream khác không
     * @throws ApiError
     */
    private function media(array $key, string $kind, string $endpoint, string $model, array $req, float $started, callable $call, ?callable $retry = null): void
    {
        $combos = Combos::all($this->db, $this->table);
        $isCombo = isset($combos[$model]);
        [$name] = $isCombo ? [$model] : $this->mediaModel($kind, $model);
        if (!Keys::modelAllowed((string) $key['allowed_models'], $name)) {
            throw new ApiError(403, 'permission_error', 'This API key is not allowed to use model ' . $name);
        }
        if (!$isCombo) {
            $this->price($name, self::priceKind($kind));
        }
        $inflight = $this->admit($key, $isCombo ? ComboRunner::leaves($combos, $model) : [$name]);
        $retry ??= fn (array $res): bool => Router::retryable((int) $res['status'], 0, (string) $res['message']);
        $single = function (string $m) use ($kind, $inflight, $call, $retry, $isCombo): array {
            try {
                return $this->runMedia($kind, $m, $inflight, $isCombo, $call, $retry);
            } catch (ApiError $e) {
                return ['type' => $e->type] + ComboRunner::fail($e->status, $e->getMessage());
            }
        };
        if ($isCombo) {
            // Fusion và Smart Router chỉ có nghĩa với chat, ở đây chạy theo thứ tự khai báo
            foreach ($combos as &$combo) {
                in_array($combo['strategy'], ['fusion', 'smart'], true) && $combo['strategy'] = 'fallback';
            }
            unset($combo);
            $runner = new ComboRunner($this->db, $this->table, $combos, (int) $this->config['combo_sticky_limit'], fn (array $q, string $r, string $m) => $single($m), fn () => []);
            $result = $runner->run($model, ['model' => $model], '{}');
        } else {
            $result = $single($model);
        }
        $status = $result['ok'] ? 200 : ((int) $result['status'] ?: 502);
        if ($result['ok']) {
            $this->out->send($result['type'] ?? 'application/json; charset=utf-8', $result['body']);
        } else {
            !empty($result['retry_at']) && header('Retry-After: ' . max(1, (int) $result['retry_at'] - time()));
            $this->out->error('openai', $status, $result['type'] ?? self::errorType($status), (string) $result['message']);
        }
        $this->settle($key, $endpoint, $isCombo ? $model : $name, $isCombo, false, $started, $result, $status);
        $this->limiter->release($inflight);
    }

    private static function priceKind(string $kind): string
    {
        return in_array($kind, ['search', 'fetch'], true) ? 'web' : $kind;
    }

    /**
     * Tên model và giọng đọc. Khách được ghi giọng sau tên model: "gemini-2.5-flash-preview-tts/Kore"
     *
     * @return array [model, giọng đọc]
     */
    private function mediaModel(string $kind, string $model): array
    {
        $name = $model;
        while ($kind === 'tts' and !Pricing::named($this->core, $name) and ($p = strrpos($name, '/')) !== false) {
            $name = substr($name, 0, $p);
        }

        return $name !== $model && Pricing::named($this->core, $name) ? [$name, substr($model, strlen($name) + 1)] : [$model, ''];
    }

    private function runMedia(string $kind, string $model, int $inflight, bool $inCombo, callable $call, callable $retry): array
    {
        [$model, $voice] = $this->mediaModel($kind, $model);
        $price = $this->price($model, self::priceKind($kind));
        $seats = $this->router->candidates($model, $kind, null);
        if (empty($seats)) {
            throw new ApiError(404, 'not_found_error', 'No upstream is configured for model ' . $model);
        }
        if ($inCombo) {
            [$seats, $resting] = self::splitReady($seats);
            if (empty($seats)) {
                return $resting;
            }
        }
        $last = ComboRunner::fail(503, 'All upstreams are unavailable');
        foreach (array_slice($seats, 0, max(1, (int) $this->config['max_attempts'])) as $up) {
            $this->attempts++;
            $this->lastUpstream = $up;
            $this->limiter->setUpstream($inflight, (int) $up['id']);
            try {
                $out = $call($this->mediaCall($up), $voice, $price, $up);
                $this->router->markSuccess((int) $up['id']);

                return ['ok' => true, 'status' => 200, 'model' => $model, 'upstream' => $up, 'spent' => [['price' => $price, 'usage' => $out['usage']]]] + $out;
            } catch (ApiError $e) {
                $last = ['type' => $e->type === 'api_error' ? self::errorType($e->status) : $e->type] + ComboRunner::fail($e->status, $e->getMessage());
            }
            if ($last['type'] === 'invalid_request_error' or !$retry($last)) {
                Router::retryable((int) $last['status'], 0, (string) $last['message']) && $this->router->markFailure((int) $up['id'], (int) $last['status'], (string) $last['message']);
                break;
            }
            $this->router->markFailure((int) $up['id'], (int) $last['status'], (string) $last['message']);
        }

        return $last;
    }
}
