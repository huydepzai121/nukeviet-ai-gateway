<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Media;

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
        return $c->check($c->request('GET', $c->url . '/' . rawurlencode($id), ['Accept' => 'application/json'] + ($c->cfg['headers'] ?? []) + $c->bearer(), null, 120));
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
