<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Media;

use NukeViet\Module\aigateway\Gateway\ApiError;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Chỉ cho phép địa chỉ do khách gửi trỏ tới Internet công khai, tránh bị lợi dụng để đọc mạng nội bộ
 */
class PublicUrl
{
    /**
     * @return array IP đã kiểm tra theo dạng CURLOPT_RESOLVE, để lúc tải không phân giải lại tên miền
     * @throws ApiError
     */
    public static function check(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim(strtolower((string) ($parts['host'] ?? '')), '[]');
        if (!is_array($parts) or $host === '' or !in_array($scheme, ['http', 'https'], true)) {
            throw Call::invalid('Invalid URL format');
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $literal = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $ips = $literal ? [$host] : self::resolve($host);
        if (isset($parts['user']) or empty($ips)) {
            throw Call::invalid('Blocked URL: host is not public');
        }
        foreach ($ips as $ip) {
            if (!self::isPublic($ip)) {
                throw Call::invalid('Blocked URL: host is not public');
            }
        }

        return $literal ? [] : [$host . ':' . $port . ':' . implode(',', array_map(fn ($ip) => str_contains($ip, ':') ? '[' . $ip . ']' : $ip, $ips))];
    }

    private static function resolve(string $host): array
    {
        // Tên không có dấu chấm và dạng số rút gọn (127.1, 0x7f000001) đều không phải tên miền công khai
        if (!str_contains($host, '.') or preg_match('/\.(localhost|local|internal|lan|home|arpa)\.?$/', $host) or preg_match('/^[0-9.]+$|^0x/', $host)) {
            return [];
        }
        $ips = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $row) {
            isset($row['ipv6']) && $ips[] = $row['ipv6'];
        }

        return $ips;
    }

    private static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        $bin = (string) inet_pton($ip);
        if (strlen($bin) === 4) {
            $long = (int) sprintf('%u', ip2long($ip));

            // 100.64.0.0/10 (mạng nội bộ nhà mạng), 192.0.0.0/24, 198.18.0.0/15, từ 224.0.0.0 trở lên
            return !(($long >> 22) === (0x64400000 >> 22) or ($long >> 8) === (0xC0000000 >> 8) or ($long >> 17) === (0xC6120000 >> 17) or $long >= 0xE0000000);
        }

        // Chỉ nhận dải IPv6 công khai 2000::/3, trừ 6to4 và Teredo vì có thể bọc IPv4 nội bộ
        return (ord($bin[0]) & 0xE0) === 0x20 and !str_starts_with($bin, "\x20\x02") and !str_starts_with($bin, "\x20\x01\x00\x00");
    }
}
