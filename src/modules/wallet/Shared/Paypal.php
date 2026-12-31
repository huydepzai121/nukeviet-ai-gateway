<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

declare(strict_types=1);

namespace NukeViet\Module\wallet\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Gọi PayPal Orders API v2 bằng cURL, không cần cài thêm thư viện
 */
final class Paypal
{
    private string $base;
    private string $token = '';

    /**
     * @param string $mode live hoặc sandbox
     */
    public function __construct(private string $clientId, private string $secret, string $mode)
    {
        // Khai báo WALLET_PAYPAL_API trong config.php nếu muốn trỏ sang máy chủ giả lập khi thử
        $this->base = defined('WALLET_PAYPAL_API') ? WALLET_PAYPAL_API : ($mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com');
    }

    /**
     * Tạo đơn, trả về địa chỉ để khách xác nhận trả tiền
     */
    public function create(string $code, string $amount, string $description, string $brand, string $returnUrl, string $cancelUrl): string
    {
        $order = $this->call('/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'amount' => ['currency_code' => 'USD', 'value' => $amount],
                'description' => mb_substr($description, 0, 127),
                'custom_id' => $code,
                'invoice_id' => $code
            ]],
            'application_context' => [
                'brand_name' => mb_substr($brand, 0, 127),
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl
            ]
        ], $code);
        foreach ($order['links'] ?? [] as $link) {
            if (in_array($link['rel'] ?? '', ['approve', 'payer-action'], true)) {
                return (string) $link['href'];
            }
        }
        throw new \RuntimeException('PayPal: Error get approve link');
    }

    /**
     * Thu tiền đơn khách đã xác nhận. Đơn đã thu rồi thì đọc lại kết quả
     */
    public function capture(string $orderId): array
    {
        try {
            return $this->call('/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', new \stdClass(), $orderId);
        } catch (\RuntimeException $e) {
            if (!str_contains($e->getMessage(), 'ORDER_ALREADY_CAPTURED')) {
                throw $e;
            }

            return $this->call('/v2/checkout/orders/' . rawurlencode($orderId));
        }
    }

    private function call(string $path, array|object|null $body = null, string $requestId = ''): array
    {
        if ($this->token === '') {
            $login = $this->send('/v1/oauth2/token', 'grant_type=client_credentials', ['Content-Type: application/x-www-form-urlencoded'], $this->clientId . ':' . $this->secret);
            $this->token = (string) ($login['access_token'] ?? '');
            if ($this->token === '') {
                throw new \RuntimeException('PayPal: Error get access token');
            }
        }
        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $this->token, 'Prefer: return=representation'];
        if ($requestId !== '') {
            $headers[] = 'PayPal-Request-Id: ' . $requestId;
        }

        return $this->send($path, $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE), $headers);
    }

    private function send(string $path, ?string $body, array $headers, string $login = ''): array
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => $headers
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        if ($login !== '') {
            curl_setopt($ch, CURLOPT_USERPWD, $login);
        }
        $text = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        unset($ch);
        if ($text === false) {
            throw new \RuntimeException('PayPal: ' . $error);
        }
        $data = json_decode($text, true);
        if ($status >= 300 or !is_array($data)) {
            $issue = $data['details'][0]['issue'] ?? $data['name'] ?? $data['error'] ?? '';
            $message = $data['details'][0]['description'] ?? $data['message'] ?? $data['error_description'] ?? ('HTTP ' . $status);
            throw new \RuntimeException('PayPal: ' . trim($issue . ' ' . $message));
        }

        return $data;
    }
}
