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
 * Cổng thanh toán theo giao thức Epay, cổng mặc định của New API: trình duyệt gửi một biểu mẫu đã ký tới cổng, và cổng gọi về khi có tiền
 */
final class Epay
{
    /** Lời gọi ký bằng RSA chỉ có giá trị trong chừng này giây */
    private const AGE = 300;

    private string $address;
    private string $id;
    private string $key;
    private bool $rsa;

    public function __construct(private App $app)
    {
        $o = $app->options;
        $this->address = rtrim(trim($o->get('PayAddress')), '/');
        $this->id = trim($o->get('EpayId'));
        $this->key = trim($o->get('EpayKey'));
        $this->rsa = $o->get('payment_setting.epay_sign_type') === 'RSA';
    }

    public function ready(): bool
    {
        $o = $this->app->options;
        $keys = $this->rsa ? trim($o->get('payment_setting.epay_merchant_private_key')) !== '' && trim($o->get('payment_setting.epay_platform_public_key')) !== '' : $this->key !== '';

        return $this->address !== '' && $this->id !== '' && $keys;
    }

    /**
     * Mã của các cách trả tiền
     *
     * @return string[]
     */
    public function ways(): array
    {
        return array_values(array_filter(array_map(fn ($way) => is_array($way) ? (string) ($way['type'] ?? '') : '', $this->app->options->json('PayMethods'))));
    }

    /**
     * Các tham số có giá trị, xếp theo tên. Giá trị có dấu & có thể bị đọc thành hai tham số nên không được ký
     */
    private static function line(array $params): ?string
    {
        unset($params['sign'], $params['sign_type']);
        ksort($params, SORT_STRING);
        $out = [];
        foreach ($params as $name => $value) {
            if ((string) $value === '') {
                continue;
            }
            if (strpbrk((string) $name, '&=') !== false or str_contains((string) $value, '&')) {
                return null;
            }
            $out[] = $name . '=' . $value;
        }

        return implode('&', $out);
    }

    /**
     * Biểu mẫu đã ký, theo khuôn mà console gửi đi
     */
    public function form(string $name, string $money, string $tradeNo, string $method, string $notify, string $back): ?Reply
    {
        $params = [
            'device' => 'pc', 'money' => $money, 'name' => $name, 'notify_url' => $notify, 'out_trade_no' => $tradeNo, 'pid' => $this->id, 'return_url' => $back, 'type' => $method
        ] + ($this->rsa ? ['timestamp' => (string) time()] : []);
        $line = self::line($params);
        $mark = $line === null ? null : ($this->rsa ? Rsa::sign($line, $this->app->options->get('payment_setting.epay_merchant_private_key')) : md5($line . $this->key));
        if ($mark === null) {
            return null;
        }

        return Reply::json(200, [
            'message' => 'success',
            'data' => $params + ['sign' => $mark, 'sign_type' => $this->rsa ? 'RSA' : 'MD5'],
            'url' => $this->address . ($this->rsa ? '/api/pay/submit' : '/submit.php')
        ]);
    }

    /**
     * Lời gọi của cổng, chỉ khi đúng chữ ký
     *
     * @param string $query Các tham số, trên địa chỉ hoặc trong thân yêu cầu
     * @return array<string, string>|null
     */
    public function heard(string $query): ?array
    {
        if (strlen($query) > 8192 or !$this->ready()) {
            return null;
        }
        $params = [];
        foreach (explode('&', $query) as $pair) {
            [$name, $value] = explode('=', $pair, 2) + ['', ''];
            $name = urldecode($name);
            if ($name === '') {
                continue;
            }
            if (isset($params[$name])) {
                return null;
            }
            $params[$name] = urldecode($value);
        }
        $line = self::line($params);
        $mark = $params['sign'] ?? '';
        if ($line === null) {
            return null;
        }
        if (!$this->rsa) {
            return hash_equals(md5($line . $this->key), $mark) ? $params : null;
        }
        $sent = (int) ($params['timestamp'] ?? 0);
        if (!Rsa::signed($line, $mark, $this->app->options->get('payment_setting.epay_platform_public_key')) or ($params['pid'] ?? '') !== $this->id) {
            return null;
        }

        return abs($sent - time()) <= self::AGE ? $params : null;
    }
}
