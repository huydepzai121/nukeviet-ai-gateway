<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Media;

use NukeViet\Module\aigateway\Gateway\GoogleAuth;
use NukeViet\Module\aigateway\Gateway\Json;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Tạo video: /v1/videos/generations, edits, extensions và hỏi kết quả.
 * Chuyển từ 9Router v0.6.5 (open-sse/handlers/videoCore.js, videoProviders)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class Videos
{
    public const ACTIONS = ['generations', 'edits', 'extensions'];

    /**
     * Tạo công việc, thân request giữ nguyên trừ tên model
     */
    public static function create(Call $c, string $action, string $raw, string $idempotency): array
    {
        if ($c->id === 'vertex') {
            return self::veoCreate($c, $action, (array) json_decode($raw, true));
        }
        $url = $c->url . '/' . $action;
        if ($c->id === 'openrouter') {
            if ($action !== 'generations') {
                throw Call::invalid("OpenRouter video supports 'generations' only (got '" . $action . "')");
            }
            $url = $c->url;
        }
        $headers = ['Accept' => 'application/json', 'Content-Type' => 'application/json'] + ($c->cfg['headers'] ?? []) + $c->bearer();
        $idempotency !== '' && $headers['Idempotency-Key'] = $idempotency;

        return $c->check($c->request('POST', $url, $headers, Json::patchRaw($raw, ['model' => $c->model]), 120));
    }

    public static function get(Call $c, string $id): array
    {
        if ($c->id === 'vertex') {
            return self::veoGet($c, $id);
        }

        return $c->check($c->request('GET', $c->url . '/' . rawurlencode($id), ['Accept' => 'application/json'] + ($c->cfg['headers'] ?? []) + $c->bearer(), null, 120));
    }

    /**
     * Veo trên Vertex AI: đổi request sang predictLongRunning
     */
    private static function veoCreate(Call $c, string $action, array $req): array
    {
        if ($action !== 'generations') {
            throw Call::invalid("Vertex video supports 'generations' only (got '" . $action . "')");
        }
        if (!preg_match('/^(?!\.+$)[A-Za-z0-9._-]+$/', $c->model)) {
            throw Call::invalid('Invalid Vertex video model id');
        }
        $image = $req['image'] ?? ($req['image_url'] ?? null);
        if (empty($req['prompt']) and empty($image)) {
            throw Call::invalid('Vertex video requires a prompt or an image');
        }
        // Vertex AI đọc và ghi Cloud Storage bằng quyền của chủ site nên không nhận địa chỉ gs:// của khách
        if (!empty($req['storage_uri'])) {
            throw Call::invalid('storage_uri is not supported');
        }
        $instance = isset($req['prompt']) ? ['prompt' => $req['prompt']] : [];
        !empty($image) && $instance['image'] = self::veoFile($image, 'image');
        !empty($req['video']) && $instance['video'] = self::veoFile($req['video'], 'video');
        $params = [];
        // seconds() tính tiền theo cả ba tên trường nên phải gửi đúng số giây đó
        foreach (['duration', 'seconds', 'duration_seconds'] as $k) {
            is_numeric($req[$k] ?? null) && $req['duration'] = max($req['duration'] ?? 0, $req[$k] + 0);
        }
        foreach (['n' => 'sampleCount', 'duration' => 'durationSeconds', 'seed' => 'seed'] as $from => $to) {
            is_numeric($req[$from] ?? null) && $params[$to] = $req[$from] + 0;
        }
        foreach (['aspect_ratio' => 'aspectRatio', 'resolution' => 'resolution', 'negative_prompt' => 'negativePrompt'] as $from => $to) {
            !empty($req[$from]) && $params[$to] = $req[$from];
        }
        isset($req['generate_audio']) && $params['generateAudio'] = (bool) $req['generate_audio'];
        $body = ['instances' => [$instance]] + (empty($params) ? [] : ['parameters' => $params]);
        $path = 'projects/' . $c->project . '/locations/' . GoogleAuth::location($c->base, 'us-central1') . '/publishers/google/models/' . $c->model;

        return self::veoReply($c, $c->post($c->url . '/v1/' . $path . ':predictLongRunning', ['Accept' => 'application/json'] + $c->bearer(), $body, 120));
    }

    /**
     * Ảnh hoặc video gửi kèm, dạng data URL hoặc {bytesBase64Encoded, mimeType}
     *
     * @param mixed $file
     */
    private static function veoFile($file, string $kind): array
    {
        if (is_string($file) and preg_match('#^data:([^;,]+);base64,(.+)$#s', $file, $m)) {
            return ['bytesBase64Encoded' => $m[2], 'mimeType' => $m[1]];
        }
        if (is_array($file) and is_string($file['bytesBase64Encoded'] ?? null)) {
            return ['bytesBase64Encoded' => $file['bytesBase64Encoded'], 'mimeType' => (string) ($file['mimeType'] ?? ($kind === 'image' ? 'image/png' : 'video/mp4'))];
        }

        throw Call::invalid($kind . ' must be a base64 data URL');
    }

    private static function veoGet(Call $c, string $id): array
    {
        $name = (string) base64_decode(strtr($id, '-_', '+/'), true);
        if (!preg_match('#^(projects/[^/]+/locations/[^/]+/publishers/[^/]+/models/[^/]+)/operations/[^/]+$#D', $name, $m) or str_contains($name, '..')) {
            throw Call::invalid('Invalid Vertex video job id');
        }

        return self::veoReply($c, $c->post($c->url . '/v1/' . $m[1] . ':fetchPredictOperation', ['Accept' => 'application/json'] + $c->bearer(), ['operationName' => $name], 120));
    }

    /**
     * Operation của Vertex AI thành công việc video như các nhà cung cấp khác
     */
    private static function veoReply(Call $c, array $res): array
    {
        $json = $c->decode($res);
        if (!is_string($json['name'] ?? null) or $json['name'] === '') {
            throw Call::bad('Upstream returned an invalid response');
        }
        $id = rtrim(strtr(base64_encode($json['name']), '+/', '-_'), '=');
        $out = ['id' => $id, 'request_id' => $id, 'status' => 'pending'];
        if (!empty($json['error'])) {
            $out = ['status' => 'failed', 'error' => $json['error']] + $out;
        } elseif (!empty($json['done'])) {
            $videos = array_map(fn ($s) => [
                'url' => $s['gcsUri'] ?? ($s['video']['uri'] ?? ($s['uri'] ?? null)),
                'b64_json' => $s['bytesBase64Encoded'] ?? ($s['video']['bytesBase64Encoded'] ?? null),
                'mime_type' => $s['mimeType'] ?? ($s['video']['mimeType'] ?? 'video/mp4')
            ], $json['response']['videos'] ?? ($json['response']['generateVideoResponse']['generatedSamples'] ?? []));
            $out = ['status' => 'completed', 'video' => $videos[0] ?? null, 'videos' => $videos] + $out;
        }

        return ['body' => Call::encode($out)] + $res;
    }

    /**
     * Số giây video khách yêu cầu, nhân số bản. Không ghi thời lượng thì tính 8 giây
     */
    public static function seconds(array $req): float
    {
        $seconds = 0;
        foreach (['duration', 'seconds', 'duration_seconds'] as $k) {
            is_numeric($req[$k] ?? null) && $seconds = max($seconds, (float) $req[$k]);
        }

        return ($seconds > 0 ? $seconds : 8) * max(1, (int) ($req['n'] ?? 1));
    }
}
