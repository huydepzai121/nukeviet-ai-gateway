<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Bedrock;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Ký request AWS Signature Version 4 cho Bedrock Runtime
 */
class SigV4
{
    /**
     * @param string $path Đường dẫn đã mã hóa một lần, ví dụ /model/us.anthropic.x%3A0/invoke
     * @return array Header cần thêm
     */
    public static function sign(string $method, string $host, string $path, string $body, string $region, string $accessKey, string $secretKey, string $service = 'bedrock', ?int $time = null): array
    {
        $time = $time ?? time();
        $amzDate = gmdate('Ymd\THis\Z', $time);
        $date = gmdate('Ymd', $time);
        $payloadHash = hash('sha256', $body);

        // Dịch vụ không phải S3: mỗi đoạn đường dẫn được mã hóa thêm một lần trong canonical request
        $segments = explode('/', $path);
        $canonicalUri = implode('/', array_map('rawurlencode', $segments));

        $headers = [
            'content-type' => 'application/json',
            'host' => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate
        ];
        ksort($headers);
        $canonicalHeaders = '';
        foreach ($headers as $k => $v) {
            $canonicalHeaders .= $k . ':' . trim($v) . "\n";
        }
        $signedHeaders = implode(';', array_keys($headers));
        $canonicalRequest = $method . "\n" . $canonicalUri . "\n\n" . $canonicalHeaders . "\n" . $signedHeaders . "\n" . $payloadHash;
        $scope = $date . '/' . $region . '/' . $service . '/aws4_request';
        $stringToSign = "AWS4-HMAC-SHA256\n" . $amzDate . "\n" . $scope . "\n" . hash('sha256', $canonicalRequest);

        $kDate = hash_hmac('sha256', $date, 'AWS4' . $secretKey, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', $service, $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        return [
            'X-Amz-Date' => $amzDate,
            'X-Amz-Content-Sha256' => $payloadHash,
            'Authorization' => 'AWS4-HMAC-SHA256 Credential=' . $accessKey . '/' . $scope . ', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature
        ];
    }
}
