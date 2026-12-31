<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Relay;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}


use NukeViet\Module\aigateway\Js\Override;
use NukeViet\Module\aigateway\Js\Unfit;
use NukeViet\Module\aigateway\Sieves\Sift;
use NukeViet\Module\aigateway\Sieves\Stopped;

/**
 * Các tùy chọn riêng của một kênh: ghi đè tham số và header, đổi mã trạng thái, lời nhắc hệ thống, proxy...
 */
final class Extras
{
    /** Header của bên gọi không bao giờ đi tiếp khi kênh cho chuyển tất cả */
    private const STAY = [
        'accept-encoding', 'authorization', 'api-key', 'connection', 'content-encoding', 'content-length', 'content-type', 'cookie', 'expect', 'forwarded', 'host', 'keep-alive',
        'proxy-authenticate', 'proxy-authorization', 'sec-websocket-extensions', 'sec-websocket-key', 'sec-websocket-protocol', 'sec-websocket-version', 'te', 'trailer',
        'transfer-encoding', 'upgrade', 'via', 'x-api-key', 'x-forwarded-for', 'x-forwarded-host', 'x-forwarded-port', 'x-forwarded-proto', 'x-goog-api-key', 'x-real-ip'
    ];
    /** Header mang khóa của người gọi, luật của kênh không đọc được */
    private const SECRET = ['authorization', 'api-key', 'cookie', 'proxy-authorization', 'x-api-key', 'x-goog-api-key'];
    private const NAME = '/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/D';
    private const PROXIES = '#^(https?|socks5h?)://[^\s/@]*(?::[^\s/@]*)?@?[^\s/@]+/?$#i';

    public string $proxy = '';
    public bool $http1 = false;
    /** Không kiểm tra chứng chỉ TLS của nhà cung cấp */
    public bool $lax = false;
    public string $prompt = '';
    /** Đặt lời nhắc của kênh trước lời nhắc của bên gọi, thay vì chỉ dùng khi bên gọi không có */
    public bool $joins = false;
    /** Gửi nguyên thân yêu cầu khi hai bên cùng định dạng */
    public bool $untouched = false;
    /** Câu trả lời không có chữ nào thì không tính tiền */
    public bool $freeEmpty = false;
    /** @var array<int, int> */
    private array $codes = [];
    private array $heads = [];
    private string $params = '';
    /** @var array<string, string> Header của yêu cầu đang phục vụ, tên viết thường */
    public array $asked = [];

    public static function of(string $setting, string $params, string $heads, string $codes): self
    {
        $x = new self();
        $s = json_decode($setting, true) ?: [];
        $x->proxy = is_string($s['proxy'] ?? null) ? trim($s['proxy']) : '';
        $x->http1 = ($s['http_protocol'] ?? '') === 'http1';
        $x->lax = ($s['tls_insecure_skip_verify'] ?? false) === true;
        $x->prompt = is_string($s['system_prompt'] ?? null) ? trim($s['system_prompt']) : '';
        $x->joins = ($s['system_prompt_override'] ?? false) === true;
        $x->untouched = ($s['pass_through_body_enabled'] ?? false) === true;
        $x->freeEmpty = ($s['no_charge_empty_failure'] ?? false) === true;
        $x->heads = json_decode($heads, true) ?: [];
        $x->params = in_array(trim($params), ['', '{}'], true) ? '' : $params;
        foreach (json_decode($codes, true) ?: [] as $from => $to) {
            $x->codes[(int) $from] = (int) $to;
        }

        return $x;
    }

    /**
     * Vì sao không lưu được các ô này, rỗng là được
     */
    public static function problem(string $setting, string $params, string $heads, string $codes): string
    {
        foreach (['Parameter Override' => $params, 'Request Header Override' => $heads, 'Status Code Mapping' => $codes] as $name => $text) {
            if (trim($text) !== '' and !json_decode($text) instanceof \stdClass) {
                return $name . ' must be a JSON object';
            }
        }
        foreach (json_decode($codes, true) ?: [] as $from => $to) {
            foreach ([$from, $to] as $n) {
                if ((!is_int($n) and !is_string($n)) or !preg_match('/^[1-5]\d\d$/', (string) $n)) {
                    return 'Status codes must be between 100 and 599';
                }
            }
            if ((int) $to < 400 or (int) $from === 200) {
                return 'Only failures can be mapped, and only to a code from 400 to 599';
            }
        }
        foreach (json_decode($heads, true) ?: [] as $name => $value) {
            $name = (string) $name;
            $rule = $name === '*' || str_starts_with($name, 're:');
            if ($rule ? (str_starts_with($name, 're:') and @preg_match(self::pattern($name), '') === false) : !preg_match(self::NAME, $name)) {
                return 'Invalid header name: ' . $name;
            }
            if (!$rule and !is_scalar($value)) {
                return 'The value of header ' . $name . ' must be text';
            }
        }
        $proxy = json_decode($setting, true)['proxy'] ?? '';

        return is_string($proxy) && (trim($proxy) === '' || preg_match(self::PROXIES, trim($proxy))) ? '' : 'Invalid proxy address';
    }

    private static function pattern(string $name): string
    {
        return "\x01" . str_replace("\x01", '', substr($name, 3)) . "\x01i";
    }

    /**
     * Đường đi của kết nối tới nhà cung cấp
     */
    public function tune(\CurlHandle $ch): void
    {
        if ($this->proxy !== '') {
            // Câu trả lời của chính proxy khi mở đường hầm không phải câu trả lời của nhà cung cấp
            curl_setopt_array($ch, [CURLOPT_PROXY => $this->proxy, CURLOPT_SUPPRESS_CONNECT_HEADERS => true]);
        }
        $this->http1 && curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        $this->lax && curl_setopt_array($ch, [CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);
    }

    /**
     * Mã trạng thái mà cổng hiểu thay cho mã của nhà cung cấp
     */
    public function code(int $status): int
    {
        return $status === 200 ? 200 : ($this->codes[$status] ?? $status);
    }

    /**
     * Header sau khi ghi đè. Luật riêng cho một header thắng luật chuyển hàng loạt
     *
     * @param array<string, string> $headers
     * @return array<string, string>
     */
    public function headers(array $headers, string $key): array
    {
        $asked = $this->asked;
        $put = function (string $name, string $value) use (&$headers) {
            if (!Call::clean($value)) {
                return;
            }
            $headers = array_filter($headers, fn ($k) => strcasecmp((string) $k, $name) !== 0, ARRAY_FILTER_USE_KEY);
            $headers[$name] = $value;
        };
        foreach ($this->heads as $rule => $_) {
            $rule = (string) $rule;
            if ($rule !== '*' and !str_starts_with($rule, 're:')) {
                continue;
            }
            foreach ($asked as $name => $value) {
                $name = (string) $name;
                in_array($name, self::STAY, true) || ($rule !== '*' && !@preg_match(self::pattern($rule), $name)) || $put($name, $value);
            }
        }
        foreach ($this->heads as $name => $value) {
            $name = (string) $name;
            if ($name === '*' or str_starts_with($name, 're:')) {
                continue;
            }
            if (preg_match('/^\{client_header:([^}]+)\}$/', trim((string) $value), $m)) {
                $put($name, $asked[strtolower(trim($m[1]))] ?? '');
            } else {
                $put($name, str_replace('{api_key}', $key, is_bool($value) ? ($value ? 'true' : 'false') : (string) $value));
            }
        }

        return $headers;
    }

    /**
     * Thêm lời nhắc hệ thống của kênh vào thân yêu cầu
     *
     * @param string $format openai, openai_responses, claude, gemini
     */
    public function prompted(string $body, string $format): string
    {
        $b = $this->prompt === '' ? null : json_decode($body);
        if (!$b instanceof \stdClass) {
            return $body;
        }
        $join = fn (string $theirs) => $this->prompt . "\n" . $theirs;
        if ($format === 'openai_responses') {
            $theirs = is_string($b->instructions ?? null) ? trim($b->instructions) : '';
            if ($theirs === '' or $this->joins) {
                $b->instructions = $theirs === '' ? $this->prompt : $join($b->instructions);
            }
        } elseif ($format === Ask::CLAUDE) {
            $theirs = $b->system ?? '';
            if ($theirs === '' or $theirs === [] or $theirs === null) {
                $b->system = $this->prompt;
            } elseif ($this->joins) {
                is_string($theirs) ? $b->system = $join($theirs) : array_unshift($b->system, (object) ['type' => 'text', 'text' => $this->prompt]);
            }
        } elseif ($format === Ask::GEMINI) {
            $name = isset($b->system_instruction) ? 'system_instruction' : 'systemInstruction';
            $parts = Field::items($b->$name ?? null, 'parts');
            if (!$parts or $this->joins) {
                $b->$name = (object) ['parts' => [(object) ['text' => $this->prompt], ...$parts]];
            }
        } elseif (is_array($b->messages ?? null)) {
            $at = null;
            foreach ($b->messages as $i => $m) {
                if (in_array($m->role ?? '', ['system', 'developer'], true)) {
                    $at = $i;
                    break;
                }
            }
            if ($at === null) {
                array_unshift($b->messages, (object) ['role' => 'system', 'content' => $this->prompt]);
            } elseif ($this->joins) {
                $m = $b->messages[$at];
                is_string($m->content ?? null) ? $m->content = $join($m->content) : (is_array($m->content ?? null) && array_unshift($m->content, (object) ['type' => 'text', 'text' => $this->prompt]));
            }
        } else {
            return $body;
        }

        return Field::encode($b);
    }

    /**
     * Sửa tham số theo luật của kênh
     *
     * @return array{0: string, 1: array<int, array{0: string, 1: string}>} Thân yêu cầu, và header mà luật đặt
     * @throws Stopped Luật từ chối yêu cầu, hoặc không chạy được
     */
    public function override(Sift $ask): array
    {
        if ($this->params === '') {
            return [$ask->body, []];
        }
        try {
            $done = Override::ofChannel($ask->body, $this->params, $ask->about(), array_diff_key($this->asked, array_flip(self::SECRET)));
        } catch (Unfit $e) {
            throw new Stopped('channel', 'param_override_invalid', $e->getMessage(), false, '', 500);
        }
        if ($done['refused'] !== null) {
            [$code, $words, $status] = $done['refused'];
            throw new Stopped('channel', $code, $words, false, '', $status);
        }
        $heads = array_filter($done['heads'], fn ($v, $k) => Call::clean($v) && preg_match(self::NAME, (string) $k), ARRAY_FILTER_USE_BOTH);

        return [$done['body'], array_map(null, array_map('strval', array_keys($heads)), array_values($heads))];
    }
}
