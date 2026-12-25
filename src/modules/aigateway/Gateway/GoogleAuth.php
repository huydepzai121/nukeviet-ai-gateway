<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Shared\ProviderCatalog;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Đổi khóa Google Cloud (tài khoản dịch vụ hoặc tệp ADC) thành token gọi Vertex AI.
 * Chuyển từ 9Router v0.6.5 (open-sse/services/tokenRefresh.js, open-sse/executors/vertex.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class GoogleAuth
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

    /** Token còn dưới 5 phút thì lấy token mới */
    private const MARGIN = 300;

    /**
     * Đọc khóa JSON, null khi không phải khóa Google Cloud hoặc thiếu mã dự án
     */
    public static function parse(string $key): ?array
    {
        $json = json_decode($key, true);
        if (!is_array($json)) {
            return null;
        }
        $need = match ($json['type'] ?? '') {
            'service_account' => ['client_email', 'private_key', 'project_id'],
            'authorized_user' => ['client_id', 'client_secret', 'refresh_token', 'quota_project_id'],
            default => null
        };
        foreach ($need ?? ['type'] as $field) {
            if ($need === null or !is_string($json[$field] ?? null) or $json[$field] === '') {
                return null;
            }
        }
        $json['project'] = $json['project_id'] ?? $json['quota_project_id'];

        return preg_match('/^[a-z0-9.:-]+$/i', $json['project']) ? $json : null;
    }

    /**
     * Upstream dùng khóa Google Cloud
     */
    public static function uses(array $up): bool
    {
        return !empty(ProviderCatalog::get((string) ($up['catalog'] ?? ''))['google']);
    }

    /**
     * Vùng ghi trong địa chỉ dạng https://us-central1-aiplatform.googleapis.com
     */
    public static function location(string $base, string $default): string
    {
        return preg_match('#^https?://([a-z0-9-]+)-aiplatform\.googleapis\.com#i', $base, $m) ? strtolower($m[1]) : $default;
    }

    /**
     * Địa chỉ tương thích OpenAI của Vertex AI
     */
    public static function chatBase(string $base, string $project): string
    {
        return rtrim($base, '/') . '/v1/projects/' . $project . '/locations/' . self::location($base, 'global') . '/endpoints/openapi';
    }

    /**
     * Request có trỏ tới tệp trên Cloud Storage không. Vertex AI đọc các tệp này bằng quyền của
     * tài khoản dịch vụ nên khách không được dùng, nếu không khách đọc được dữ liệu của chủ site
     */
    public static function readsBucket(array $req): bool
    {
        $found = false;
        foreach (['messages', 'input'] as $field) {
            $items = $req[$field] ?? null;
            is_array($items) && array_walk_recursive($items, function ($v, $k) use (&$found) {
                $found = $found || (is_string($v) && !in_array($k, ['text', 'content', 'arguments', 'output'], true) && preg_match('#^\s*gs://#i', $v));
            });
        }

        return $found;
    }

    /**
     * Bỏ token đã lưu, dùng khi Google không nhận token đó nữa
     */
    public static function forget($db, string $table, int $id): void
    {
        $db->exec('UPDATE ' . $table . '_upstreams SET access_token=NULL WHERE id=' . $id);
    }

    /**
     * Token và mã dự án của upstream, token được mã hóa và lưu lại tới khi gần hết hạn
     *
     * @param object $crypt Bộ mã hóa của NukeViet
     * @return array [token, mã dự án]
     * @throws ApiError
     */
    public static function token($db, string $table, $crypt, array $up, string $key): array
    {
        $json = self::parse($key);
        if ($json === null) {
            throw new ApiError(502, 'api_error', 'Vertex AI needs a service account JSON key');
        }
        $print = sha1($key);
        $saved = null;
        if (!empty($up['access_token'])) {
            try {
                $saved = json_decode((string) $crypt->decrypt((string) $up['access_token']), true);
            } catch (\Throwable $e) {
                // Token lưu bằng sitekey cũ, lấy token mới
            }
        }
        if (is_array($saved) and ($saved['key'] ?? '') === $print and (int) $saved['expire'] - time() > self::MARGIN) {
            return [(string) $saved['token'], $json['project']];
        }
        [$token, $expire] = self::fetch($json);
        $sth = $db->prepare('UPDATE ' . $table . '_upstreams SET access_token=:t WHERE id=' . (int) $up['id']);
        $sth->bindValue(':t', $crypt->encrypt((string) json_encode(['key' => $print, 'token' => $token, 'expire' => $expire])), \PDO::PARAM_STR);
        $sth->execute();

        return [$token, $json['project']];
    }

    /**
     * Xin token mới từ Google
     *
     * @return array [token, thời điểm hết hạn]
     * @throws ApiError
     */
    public static function fetch(array $json): array
    {
        if ($json['type'] === 'service_account') {
            $form = ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => self::jwt($json)];
        } else {
            $form = ['grant_type' => 'refresh_token', 'client_id' => $json['client_id'], 'client_secret' => $json['client_secret'], 'refresh_token' => $json['refresh_token']];
        }
        $res = UpstreamClient::request('POST', self::url($json), ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query($form), 20);
        $out = json_decode((string) $res['body'], true);
        if ($res['errno'] !== 0 or $res['status'] !== 200 or !is_string($out['access_token'] ?? null)) {
            $why = $res['errno'] !== 0 ? $res['error'] : (string) ($out['error_description'] ?? ($out['error'] ?? 'HTTP ' . $res['status']));

            throw new ApiError(502, 'api_error', 'Google did not issue an access token: ' . mb_substr($why, 0, 200));
        }

        return [$out['access_token'], time() + (int) ($out['expires_in'] ?? 3600)];
    }

    private static function url(array $json): string
    {
        return is_string($json['token_uri'] ?? null) && preg_match('#^https?://#', $json['token_uri']) ? $json['token_uri'] : self::TOKEN_URL;
    }

    /**
     * @throws ApiError
     */
    private static function jwt(array $json): string
    {
        $encode = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $claims = ['scope' => self::SCOPE, 'iss' => $json['client_email'], 'aud' => self::url($json), 'iat' => time(), 'exp' => time() + 3600];
        $text = $encode('{"alg":"RS256","typ":"JWT"}') . '.' . $encode((string) json_encode($claims, JSON_UNESCAPED_SLASHES));
        $key = openssl_pkey_get_private(str_replace('\n', "\n", $json['private_key']));
        if ($key === false or !openssl_sign($text, $sign, $key, OPENSSL_ALGO_SHA256)) {
            throw new ApiError(502, 'api_error', 'The private key of the service account is not valid');
        }

        return $text . '.' . $encode($sign);
    }
}
