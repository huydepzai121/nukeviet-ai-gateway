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


use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Shared\ProviderCatalog;

/**
 * Những gì cổng hỏi nhà cung cấp của một kênh ngoài câu trả lời: có model nào, còn bao nhiêu tiền, máy chủ tự dựng ra sao
 */
final class Upstream
{
    private const SECONDS = 30;
    /** Số trang danh sách model của Gemini đọc nhiều nhất */
    private const MOST_PAGES = 100;
    private const MOST_ENGINE_BYTES = 4194304;
    private const BAD_ADDRESS = 'The base URL or the key of the channel is not valid';
    private const NOT_JSON = "The provider's reply could not be read";
    /** Các loại kênh hỏi được số dư */
    private const WEIGHED = [1, 8, 10, 12, 13, 20, 25, 40, 43, 59, 60];
    /** Moonshot và DeepSeek báo số dư bằng nhân dân tệ. Tỷ giá của module là sang tiền của site nên không dùng ở đây được */
    private const CNY_PER_USD = 7.3;
    private const VLLM = 62;
    private const SGLANG = 63;

    public function __construct(private App $app)
    {
    }

    /**
     * Loại kênh không liệt kê được model
     */
    public static function listsNoModels(int $type): bool
    {
        return in_array($type, [57, 58, 61, 62, 63], true);
    }

    /**
     * Khóa không có dấu xuống dòng, nhiều dòng thì lấy dòng đầu
     */
    private static function firstKey(string $key): string
    {
        return trim(explode("\n", trim($key))[0]);
    }

    /**
     * Lời của nhà cung cấp, bỏ khóa ra khỏi đó
     */
    private static function withoutKey(string $text, string $key): string
    {
        return trim($key) === '' ? $text : str_replace(trim($key), '[REDACTED]', $text);
    }

    private static function get(string $url, string $key = ''): ?Call
    {
        return preg_match('#^https?://#', $url) && ($key === '' || Call::clean($key)) ? Call::get($url, $key) : null;
    }

    // Danh sách model

    /**
     * Các model mà nhà cung cấp của kênh có
     *
     * @return string[]|string Danh sách, hoặc lý do không lấy được
     */
    public function models(Channel $c): array|string
    {
        if (self::listsNoModels($c->type)) {
            return 'channels of this type cannot list their models yet';
        }
        $key = self::firstKey($c->key);
        $native = in_array($c->type, [4, 24], true);
        $url = $this->modelsUrl($c);
        if ($url === '') {
            return 'channels of this type cannot list their models yet';
        }
        $names = [];
        for ($page = 0; $page < self::MOST_PAGES; ++$page) {
            $call = match (true) {
                $c->type === 14 => self::get($url)?->with('x-api-key', $key)->with('anthropic-version', '2023-06-01'),
                $c->type === 24 => self::get($url)?->with('x-goog-api-key', $key),
                default => self::get($url, $key)
            };
            if ($call === null or (in_array($c->type, [14, 24], true) and !Call::clean($key))) {
                return 'the base URL or the key is not valid';
            }
            [$status, $reply] = $call->via($c)->send(self::SECONDS);
            if ($status !== 200) {
                return $native ? 'server returned error ' . ($status ?: 502) . ': ' . self::withoutKey($reply, $key) : 'status code: ' . ($status ?: 502);
            }
            $r = json_decode($reply, true);
            if (!is_array($r)) {
                return 'the reply is not a list of models';
            }
            // Vài nhà cung cấp trong danh mục trả thẳng một mảng
            $list = array_is_list($r) ? $r : ($r[$native ? 'models' : 'data'] ?? []);
            foreach (is_array($list) ? $list : [] as $m) {
                $name = trim((string) (is_string($m) ? $m : (is_array($m) ? ($m[$native ? 'name' : 'id'] ?? '') : '')));
                if ($c->type === 24 and str_starts_with($name, 'models/')) {
                    $name = substr($name, 7);
                }
                $name === '' || $names[$name] = true;
            }
            $more = $c->type === 24 ? (string) ($r['nextPageToken'] ?? '') : '';
            if ($more === '') {
                break;
            }
            $url = $c->origin() . '/v1beta/models?pageToken=' . rawurlencode($more);
        }

        return array_map('strval', array_keys($names));
    }

    private function modelsUrl(Channel $c): string
    {
        $origin = $c->origin();
        $plan = $c->plan();
        if (isset($c->legacy['provider'])) {
            // Kênh của bản trước: địa chỉ đã gồm phiên bản API
            $entry = ProviderCatalog::get((string) ($c->legacy['catalog'] ?? ''));
            $base = trim($c->baseUrl) !== '' ? rtrim($c->baseUrl, '/') . ($c->legacy['tail'] ?? '') : (string) ($entry['bases'][$entry['default'] ?? ''] ?? '');
            if ($c->legacy['provider'] === 'bedrock' or ($c->legacy['catalog'] ?? '') === 'azure' or !empty($entry['google']) or str_contains($base, '{')) {
                return '';
            }
            if (!empty($entry['models_url']) and in_array($base, $entry['bases'], true)) {
                return $entry['models_url'];
            }
            if ($base !== '' and $c->type !== 24) {
                return $base . ($c->type === 14 && !str_ends_with($base, '/v1') ? '/v1' : '') . '/models';
            }
        }

        return match ($c->type) {
            3, 33, 41 => '',
            4 => $origin . '/api/tags',
            24 => $origin . '/v1beta/models',
            17 => $origin . '/compatible-mode/v1/models',
            26 => $plan === '' ? $origin . '/api/paas/v4/models' : $plan . '/models',
            45 => $plan === '' ? $origin . '/api/v3/models' : $plan . '/v1/models',
            25 => $plan === '' ? $origin . '/v1/models' : $plan . '/models',
            default => $origin . '/v1/models'
        };
    }

    // Số dư

    public static function canWeigh(int $type): bool
    {
        return in_array($type, self::WEIGHED, true);
    }

    /**
     * Số đô la còn lại ở nhà cung cấp
     *
     * @return float|string Số tiền, hoặc lý do không hỏi được
     */
    public function balance(Channel $c): float|string
    {
        $origin = $c->origin();
        if ($origin === '') {
            return match ($c->type) {
                59 => 'Sub2API channel is missing base_url',
                60 => 'New API channel is missing base_url',
                default => 'The channel has no base URL'
            };
        }
        $key = self::firstKey($c->key);
        $ask = function (string $url, string $bearer) use ($c) {
            $call = self::get($url, $bearer);
            if ($call === null) {
                return self::BAD_ADDRESS;
            }

            return self::heard($call->via($c));
        };
        if ($c->type === 10) {
            $r = Call::clean(trim($c->key)) ? self::heard(Call::get($origin . '/api/report/getUserOverview')->with('Api-Key', trim($c->key))->via($c)) : self::BAD_ADDRESS;
        } else {
            $r = $ask($origin . match ($c->type) {
                12, 13 => '/dashboard/billing/credit_grants',
                20 => '/v1/credits',
                25 => '/v1/users/me/balance',
                40 => '/v1/user/info',
                43 => '/user/balance',
                59 => '/v1/usage',
                60 => '/api/usage/token/',
                default => '/v1/dashboard/billing/subscription'
            }, $key);
        }
        if (is_string($r)) {
            return $r;
        }
        $said = self::withoutKey((string) ($r['message'] ?? ''), $key);

        return match ($c->type) {
            10 => empty($r['success']) ? 'code: ' . (int) ($r['error_code'] ?? 0) . ', message: ' . $said : (float) ($r['data']['totalPoints'] ?? 0),
            12 => (float) ($r['total_remaining'] ?? 0),
            13 => (float) ($r['total_available'] ?? 0),
            20 => (float) ($r['data']['total_credits'] ?? 0) - (float) ($r['data']['total_usage'] ?? 0),
            25 => self::moonshot($r),
            40 => ($r['code'] ?? 0) !== 20000 ? 'code: ' . (int) ($r['code'] ?? 0) . ', message: ' . $said : (is_numeric($r['data']['totalBalance'] ?? null) ? (float) $r['data']['totalBalance'] : self::NOT_JSON),
            43 => self::deepseek((array) ($r['balance_infos'] ?? [])),
            59 => self::sub2api($r),
            60 => self::newApi($r, $said, fn () => $ask($origin . '/api/status', '')),
            default => self::openai($r, fn (string $range) => $ask($origin . '/v1/dashboard/billing/usage?' . $range, $key))
        };
    }

    private static function heard(Call $call): array|string
    {
        [$status, $reply] = $call->send(self::SECONDS);
        if ($status !== 200) {
            return 'status code: ' . ($status ?: 502);
        }
        $r = json_decode($reply, true);

        return is_array($r) ? $r : self::NOT_JSON;
    }

    private static function moonshot(array $r): float|string
    {
        if (empty($r['status']) or !empty($r['code'])) {
            return 'failed to update moonshot balance, status: ' . (empty($r['status']) ? 'false' : 'true') . ', code: ' . (int) ($r['code'] ?? 0) . ', scode: ' . (string) ($r['scode'] ?? '');
        }

        return (float) ($r['data']['available_balance'] ?? 0) / self::CNY_PER_USD;
    }

    /**
     * Ví của DeepSeek: tiền đô, hoặc nhân dân tệ theo tỷ giá khi không có đô
     */
    private static function deepseek(array $purses): float|string
    {
        $sum = [];
        foreach ($purses as $p) {
            if (!is_numeric($p['total_balance'] ?? null)) {
                return self::NOT_JSON;
            }
            $sum[(string) ($p['currency'] ?? '')] ??= (float) $p['total_balance'];
        }
        if (isset($sum['USD']) and $sum['USD'] < 0) {
            return 'USD balance must be non-negative';
        }
        if (!empty($sum['USD'])) {
            return $sum['USD'];
        }
        if (!isset($sum['CNY'])) {
            return isset($sum['USD']) ? 0.0 : 'currency USD or CNY not found';
        }

        return $sum['CNY'] < 0 ? 'CNY balance must be non-negative' : $sum['CNY'] / self::CNY_PER_USD;
    }

    private static function sub2api(array $r): float|string
    {
        if (($r['isValid'] ?? null) === false) {
            return 'Sub2API key is invalid (isValid=false)';
        }
        $left = $r['remaining'] ?? ($r['balance'] ?? null);
        if (!is_numeric($left)) {
            return 'Sub2API /v1/usage response is missing remaining and balance fields (the key may belong to a subscription group without an available balance)';
        }
        $plan = $r['subscription'] ?? null;
        if (is_array($plan) and !isset($plan['daily_limit_usd']) and !isset($plan['weekly_limit_usd']) and !isset($plan['monthly_limit_usd'])) {
            return 'Sub2API /v1/usage reports an unlimited subscription without a finite balance';
        }

        return (float) $left;
    }

    private static function newApi(array $r, string $said, callable $status): float|string
    {
        if (empty($r['code'])) {
            return 'New API usage query failed: ' . $said;
        }
        $own = $r['data']['user_quota']['total_available'] ?? null;
        $key = (float) ($r['data']['total_available'] ?? 0);
        if (!empty($r['data']['unlimited_quota'])) {
            if ($own === null) {
                return 'The upstream key has unlimited quota. Turn on "Allow querying user quota" for this key on the upstream to see the real balance.';
            }
            $held = (float) $own;
        } else {
            $held = $own === null ? $key : min($key, (float) $own);
        }
        $s = $status();
        if (is_string($s)) {
            return $s;
        }
        $unit = (float) ($s['data']['quota_per_unit'] ?? 0);

        return $unit <= 0 ? 'New API /api/status response is missing quota_per_unit' : $held / $unit;
    }

    private static function openai(array $r, callable $usage): float|string
    {
        $from = empty($r['has_payment_method']) ? gmdate('Y-m-d', time() - 100 * 86400) : gmdate('Y-m-01');
        $used = $usage('start_date=' . $from . '&end_date=' . gmdate('Y-m-d'));

        return is_string($used) ? $used : (float) ($r['hard_limit_usd'] ?? 0) - (float) ($used['total_usage'] ?? 0) / 100;
    }

    /**
     * Ghi lại kết quả hỏi số dư. Như bản gốc, lỗi chỉ được ghi cạnh số dư đã có từ trước
     */
    public function fileBalance(int $id, float|string $told): void
    {
        $table = $this->app->table . '_channels';
        if (is_string($told)) {
            $this->app->sql->exec('UPDATE ' . $table . ' SET balance_error=? WHERE id=? AND balance_updated_time>0', [mb_substr($told, 0, 500), $id]);
        } else {
            $this->app->sql->exec('UPDATE ' . $table . " SET balance=?, balance_updated_time=?, balance_error='' WHERE id=?", [sprintf('%.6F', $told), time(), $id]);
        }
    }

    // vLLM và SGLang

    public function engine(int $id, bool $sglang): Reply
    {
        if ($id <= 0) {
            return Reply::refuse('Invalid channel id', 400);
        }
        $c = $this->app->core->channels->find($id);
        if ($c === null) {
            return Reply::refuse('Channel not found', 404);
        }
        if ($c->type !== ($sglang ? self::SGLANG : self::VLLM)) {
            return Reply::refuse('Channel type does not match the status endpoint');
        }
        $base = rtrim($c->origin(), '/');
        if (!preg_match('#^https?://[^@?\#]+$#', $base)) {
            return Reply::refuse('Invalid inference server address');
        }
        $key = self::firstKey($c->key);
        $out = ['sampled_at' => 0, 'endpoints' => [], 'version' => '', 'models' => [], 'metrics' => [], 'raw_metrics' => ''];
        foreach (['/health', $sglang ? '/server_info' : '/version', '/v1/models', '/metrics'] as $at => $place) {
            $call = self::get($base . $place, $key === 'EMPTY' ? '' : $key);
            [$status, $reply] = $call === null ? [0, ''] : $call->send(5, self::MOST_ENGINE_BYTES + 1);
            $problem = '';
            if ($status !== 200) {
                $problem = $status === 0 && strlen($reply) > self::MOST_ENGINE_BYTES ? 'response_too_large' : ($status === 0 ? 'request_failed' : 'http_error');
            } elseif ($at === 1) {
                // SGLang kể cả dòng lệnh khởi động có khóa trong đó, nên chỉ giữ phiên bản
                $version = json_decode($reply, true)['version'] ?? '';
                $out['version'] = is_string($version) ? $version : '';
                $problem = $out['version'] === '' ? 'invalid_response' : '';
            } elseif ($at === 2) {
                $list = json_decode($reply, true)['data'] ?? null;
                foreach (is_array($list) ? $list : [] as $m) {
                    $out['models'][] = ['id' => (string) ($m['id'] ?? ''), 'root' => (string) ($m['root'] ?? ''), 'max_model_len' => isset($m['max_model_len']) ? (int) $m['max_model_len'] : null];
                }
                $problem = is_array($list) ? '' : 'invalid_response';
            } elseif ($at === 3) {
                $found = self::samples($reply, $sglang ? 'sglang:' : 'vllm:');
                if ($found === null) {
                    $problem = 'invalid_response';
                } else {
                    [$out['metrics'], $out['raw_metrics'], $out['sampled_at']] = [$found, $reply, (int) (microtime(true) * 1000)];
                }
            }
            $out['endpoints'][$place] = ['status' => $status] + ($problem === '' ? [] : ['error' => $problem]);
        }
        ksort($out['endpoints']);
        $out['sampled_at'] = $out['sampled_at'] ?: (int) (microtime(true) * 1000);

        return Reply::data($out);
    }

    /**
     * Các số đo của máy chủ trong văn bản dạng Prometheus, null khi có dòng không đọc được
     */
    public static function samples(string $text, string $head): ?array
    {
        $out = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line === '' or $line[0] === '#') {
                continue;
            }
            if (!preg_match('/^([^\s{]+)\s*(\{((?:[^"}]|"(?:[^"\\\\]|\\\\.)*")*)\})?\s*(\S+)/', $line, $m)) {
                return null;
            }
            $word = strtolower($m[4]);
            if (str_ends_with($word, 'nan') or str_ends_with($word, 'inf')) {
                continue;
            }
            if (!is_numeric($word)) {
                return null;
            }
            [$name, $value] = [$m[1], (float) $word];
            if ($value < 0 or str_ends_with($name, '_bucket') or (!str_starts_with($name, $head) and $name !== 'process_start_time_seconds')) {
                continue;
            }
            $labels = [];
            preg_match_all('/([^\s,={"]+)\s*=\s*"((?:[^"\\\\]|\\\\.)*)"/', $m[3], $pairs, PREG_SET_ORDER);
            foreach ($pairs as $p) {
                $labels[$p[1]] = strtr($p[2], ['\\\\' => '\\', '\\"' => '"', '\\n' => "\n"]);
            }
            ksort($labels);
            $out[] = ['name' => $name, 'labels' => (object) $labels, 'value' => $value];
        }

        return $out;
    }
}
