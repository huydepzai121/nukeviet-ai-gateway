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

/**
 * Chữ ký RSA (SHA-256, PKCS #1 v1.5) mà Waffo và một số cổng Epay dùng. Khóa là PEM hoặc chỉ phần Base64
 */
final class Rsa
{
    private static function pem(string $key, string $kind): string
    {
        return str_contains($key, '-----') ? trim($key) . "\n" : "-----BEGIN $kind KEY-----\n" . chunk_split((string) preg_replace('/\s+/', '', $key), 64, "\n") . "-----END $kind KEY-----\n";
    }

    public static function own(string $text): ?\OpenSSLAsymmetricKey
    {
        return trim($text) === '' ? null : (openssl_pkey_get_private(self::pem($text, 'PRIVATE')) ?: openssl_pkey_get_private(self::pem($text, 'RSA PRIVATE')) ?: null);
    }

    public static function theirs(string $text): ?\OpenSSLAsymmetricKey
    {
        return trim($text) === '' ? null : (openssl_pkey_get_public(self::pem($text, 'PUBLIC')) ?: openssl_pkey_get_public(self::pem($text, 'RSA PUBLIC')) ?: null);
    }

    /**
     * @return string|null Chữ ký dạng Base64, null khi khóa không dùng được
     */
    public static function sign(string $message, string $key): ?string
    {
        $k = self::own($key);

        return $k !== null && openssl_sign($message, $mark, $k, OPENSSL_ALGO_SHA256) ? base64_encode($mark) : null;
    }

    public static function signed(string $message, string $mark, string $key): bool
    {
        $k = self::theirs($key);
        $raw = base64_decode($mark, true);

        return $k !== null && $raw !== false && $raw !== '' && openssl_verify($message, $raw, $k, OPENSSL_ALGO_SHA256) === 1;
    }
}
