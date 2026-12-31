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


use NukeViet\Module\aigateway\Shared\ProviderCatalog;

/**
 * Một kênh: tài khoản ở nhà cung cấp mà yêu cầu được gửi tới
 */
final class Channel
{
    public const ENABLED = 1;
    public const DISABLED = 2;
    /** Cổng tự tắt vì tài khoản không còn dùng được */
    public const AUTO_OFF = 3;

    public const OPENROUTER = 20;

    /** Tên gói lập trình dùng thay địa chỉ, và địa chỉ thật của nó */
    private const PLANS = [
        'glm-coding-plan' => 'https://open.bigmodel.cn/api/coding/paas/v4',
        'glm-coding-plan-international' => 'https://api.z.ai/api/coding/paas/v4',
        'kimi-coding-plan' => 'https://api.kimi.com/coding/v1',
        'doubao-coding-plan' => 'https://ark.cn-beijing.volces.com/api/coding/v3'
    ];

    private const ORIGINS = [
        1 => 'https://api.openai.com', 2 => 'https://oa.api2d.net', 4 => 'http://localhost:11434', 5 => 'https://api.openai-sb.com',
        6 => 'https://api.openaimax.com', 7 => 'https://api.ohmygpt.com', 10 => 'https://aiproxy.io', 12 => 'https://api.api2gpt.com',
        13 => 'https://api.aigc2d.com', 14 => 'https://api.anthropic.com', 17 => 'https://dashscope.aliyuncs.com', 20 => 'https://openrouter.ai/api',
        24 => 'https://generativelanguage.googleapis.com', 25 => 'https://api.moonshot.cn', 26 => 'https://open.bigmodel.cn', 27 => 'https://api.perplexity.ai',
        31 => 'https://api.lingyiwanwu.com', 35 => 'https://api.minimax.chat', 40 => 'https://api.siliconflow.cn', 42 => 'https://api.mistral.ai',
        43 => 'https://api.deepseek.com', 45 => 'https://ark.cn-beijing.volces.com', 46 => 'https://qianfan.baidubce.com', 48 => 'https://api.x.ai',
        50 => 'https://api.klingai.com', 51 => 'https://visual.volcengineapi.com', 52 => 'https://api.vidu.cn', 53 => 'https://llm.submodel.ai',
        54 => 'https://ark.cn-beijing.volces.com', 55 => 'https://api.openai.com', 64 => 'https://opencode.ai/inference/openai'
    ];

    /** Các loại kênh nói định dạng của OpenAI */
    private const SPEAK_OPENAI = [1, 4, 6, 7, 8, 17, 20, 25, 26, 27, 31, 35, 40, 42, 43, 45, 46, 47, 48, 53, 55, 59, 60, 64];

    /** Loại kênh có endpoint ảnh, giọng nói hoặc video trong danh mục nhà cung cấp */
    private const MEDIA_CATALOG = [20 => 'openrouter', 35 => 'minimax-cn', 40 => 'siliconflow', 42 => 'mistral', 48 => 'xai'];

    public int $id = 0;
    public int $type = 1;
    /** Khóa đã giải mã */
    public string $key = '';
    /** Khóa như lưu trong cơ sở dữ liệu */
    public string $sealedKey = '';
    public int $status = self::ENABLED;
    public string $name = '';
    public int $weight = 0;
    public int $createdTime = 0;
    public int $testTime = 0;
    public int $responseTime = 0;
    public string $baseUrl = '';
    public string $models = '';
    public string $group = 'default';
    public int $usedQuota = 0;
    public ?string $mapping = null;
    public int $priority = 0;
    public int $autoBan = 1;
    public ?string $tag = null;
    public ?string $remark = null;
    public ?string $testModel = null;
    public ?string $organization = null;
    public float $balance = 0.0;
    public int $balanceTime = 0;
    public string $balanceError = '';
    public string $plugin = '';
    public string $settings = '';
    public string $setting = '';
    /** Phần khai báo của bản trước 5.0.09: provider, catalog, api_format, aws_*, extra_headers, max_concurrency, timeout, và tail là phần cuối địa chỉ đã cắt khỏi baseUrl */
    public array $legacy = [];
    public int $cooldownUntil = 0;
    public string $paramOverride = '';
    public string $headerOverride = '';
    public string $statusMapping = '';
    private ?Extras $extras = null;
    private array $row = [];

    public static function fromRow(array $row, $crypt): self
    {
        $c = new self();
        $c->row = $row;
        $c->id = (int) $row['id'];
        $c->type = (int) $row['type'];
        $c->sealedKey = (string) $row['api_key'];
        $c->key = $c->sealedKey === '' ? '' : (string) $crypt->decrypt($c->sealedKey);
        $c->status = (int) $row['status'];
        $c->name = (string) $row['name'];
        $c->weight = (int) $row['weight'];
        $c->createdTime = (int) $row['created_time'];
        $c->testTime = (int) $row['test_time'];
        $c->responseTime = (int) $row['response_time'];
        $c->baseUrl = (string) $row['base_url'];
        $c->models = (string) $row['models'];
        $c->group = (string) $row['grp'];
        $c->usedQuota = (int) $row['used_quota'];
        $c->mapping = $row['model_mapping'];
        $c->priority = (int) $row['priority'];
        $c->autoBan = (int) $row['auto_ban'];
        $c->tag = $row['tag'];
        $c->remark = $row['remark'];
        $c->testModel = $row['test_model'];
        $c->organization = $row['openai_organization'];
        $c->balance = (float) $row['balance'];
        $c->balanceTime = (int) $row['balance_updated_time'];
        $c->balanceError = (string) $row['balance_error'];
        $c->plugin = (string) $row['plugin'];
        $c->settings = (string) $row['settings'];
        $c->setting = (string) $row['setting'];
        [$c->paramOverride, $c->headerOverride, $c->statusMapping] = [(string) $row['param_override'], (string) $row['header_override'], (string) $row['status_code_mapping']];
        $c->legacy = json_decode((string) $row['legacy'], true) ?: [];
        $c->cooldownUntil = (int) $row['cooldown_until'];

        return $c;
    }

    /**
     * Kênh chưa lưu, dùng để hỏi nhà cung cấp trước khi tạo
     */
    public static function blank(int $type, string $key, string $baseUrl): self
    {
        $c = new self();
        [$c->type, $c->key, $c->baseUrl] = [$type, $key, $baseUrl];

        return $c;
    }

    public function extras(): Extras
    {
        return $this->extras ??= Extras::of($this->setting, $this->paramOverride, $this->headerOverride, $this->statusMapping);
    }

    public static function isPlan(string $base): bool
    {
        return isset(self::PLANS[trim($base)]);
    }

    /**
     * Địa chỉ của gói lập trình mà ô địa chỉ nhắc tên, rỗng khi không phải
     */
    public function plan(): string
    {
        return self::PLANS[trim($this->baseUrl)] ?? '';
    }

    /**
     * Địa chỉ gốc: của riêng kênh, hoặc mặc định của nhà cung cấp
     */
    public function origin(): string
    {
        $own = trim($this->baseUrl);
        if ($own !== '' and !self::isPlan($own)) {
            return str_ends_with($own, '/') ? substr($own, 0, -1) : $own;
        }

        return self::ORIGINS[$this->type] ?? '';
    }

    public function speaksOpenai(): bool
    {
        return in_array($this->type, self::SPEAK_OPENAI, true);
    }

    /**
     * Định dạng mà API của kênh nói, null khi loại kênh này không thuộc ba định dạng của Ask
     */
    public function speech(): ?string
    {
        return $this->speaksOpenai() ? Ask::OPENAI : ([14 => Ask::CLAUDE, 24 => Ask::GEMINI][$this->type] ?? null);
    }

    /**
     * Kênh chỉ dùng những thứ New API biết. Kênh khai theo danh mục nhà cung cấp, Bedrock, Vertex, Azure
     * hoặc có giới hạn đồng thời thì phần Gateway gọi
     */
    public function isPlain(): bool
    {
        // Địa chỉ cũ không kết thúc bằng /v1 thì New API ghép sai đường dẫn
        $odd = ($this->legacy['api_format'] ?? '') === 'openai' && trim($this->baseUrl) !== '' && ($this->legacy['tail'] ?? '') === '';

        return $this->speech() !== null && !$odd && ($this->legacy['catalog'] ?? '') === '' && empty($this->legacy['max_concurrency']) && !in_array($this->legacy['api_format'] ?? '', ['responses'], true);
    }

    /**
     * Kênh gọi được bằng một trong hai cách
     */
    public function isUsable(): bool
    {
        return $this->speech() !== null || in_array($this->type, [3, 33, 41], true) || ($this->legacy['catalog'] ?? '') !== '';
    }

    /**
     * Nơi nhận yêu cầu dạng OpenAI. Mỗi nhà cung cấp đặt cùng một việc ở đường dẫn khác nhau
     */
    public function address(string $path, string $model): string
    {
        $origin = $this->origin();
        $tail = str_starts_with($path, '/v1/') ? substr($path, 3) : $path;
        $plan = $this->plan();

        return match ($this->type) {
            8 => str_replace('{model}', $model, $origin),
            17 => $origin . '/compatible-mode' . $path,
            25 => $plan === '' ? $origin . $path : $plan . $tail,
            26 => $path === '/v1/responses' ? $origin . '/api/v1/responses' : ($plan === '' ? $origin . '/api/paas/v4' . $tail : $plan . $tail),
            27 => $path === '/v1/responses' ? $origin . $path : $origin . $tail,
            35 => $path === '/v1/chat/completions' ? $origin . '/v1/text/chatcompletion_v2' : $origin . $path,
            43 => match ($path) {
                '/v1/completions' => str_ends_with($origin, '/beta') ? $origin . '/completions' : $origin . '/beta/completions',
                '/v1/responses' => $origin . '/responses',
                default => $origin . $path
            },
            45 => $tail === '/chat/completions' && $plan !== '' ? $plan . $tail : ($tail === '/chat/completions' && str_starts_with($model, 'bot') ? $origin . '/api/v3/bots' . $tail : $origin . '/api/v3' . $tail),
            46 => $origin . '/v2' . $tail,
            default => $origin . $path
        };
    }

    /**
     * @return string[]
     */
    public static function csv(string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', str_replace("\n", ',', $text))), 'strlen')));
    }

    public function serves(string $model): bool
    {
        return self::matches($this->models, $model);
    }

    /**
     * Model có trong danh sách, dấu * ở cuối là mọi tên bắt đầu như vậy
     */
    public static function matches(string $list, string $model): bool
    {
        foreach (explode(',', $list) as $one) {
            $one = trim($one);
            if ($one !== '' and ($one === $model or (str_ends_with($one, '*') and str_starts_with($model, substr($one, 0, -1))))) {
                return true;
            }
        }

        return false;
    }

    public function inGroup(string $group): bool
    {
        return in_array($group, self::csv($this->group), true);
    }

    /**
     * Tên gửi nhà cung cấp sau khi áp bảng đổi tên. Một lần đổi có thể dẫn tới lần khác, gặp vòng thì dừng ở chỗ khép
     */
    public function mapped(string $model, Names $names): string
    {
        $table = json_decode((string) $this->mapping, true);
        if (!is_array($table) or !$table) {
            return $model;
        }
        $seen = [$model];
        $now = $model;
        while (count($seen) < 20) {
            $next = $table[$now] ?? $table[$names->base($now)] ?? $this->wild($table, $now);
            if (!is_string($next) or $next === '' or in_array($next, $seen, true)) {
                break;
            }
            $seen[] = $now = $next;
        }

        return $now;
    }

    /**
     * Tên trong bảng đổi tên có dấu * ở cuối, các kênh chuyển từ bản trước dùng cách này
     */
    private function wild(array $table, string $model): ?string
    {
        foreach ($table as $from => $to) {
            $from = (string) $from;
            if (str_ends_with($from, '*') and str_starts_with($model, substr($from, 0, -1))) {
                return is_string($to) ? $to : null;
            }
        }

        return null;
    }

    /**
     * Yêu cầu chat của model này gửi tới kênh bằng Responses API, theo quy định "ChatCompletions -> Responses" ở trang Global
     *
     * @param array $rules enabled, all_channels, channel_ids, channel_types, model_patterns
     */
    public function wantsResponses(string $model, array $rules): bool
    {
        if (empty($rules['enabled']) or !$this->speaksOpenai()) {
            return false;
        }
        if (empty($rules['all_channels']) and !in_array($this->id, (array) ($rules['channel_ids'] ?? [])) and !in_array($this->type, (array) ($rules['channel_types'] ?? []))) {
            return false;
        }
        foreach ((array) ($rules['model_patterns'] ?? []) as $pattern) {
            if (is_string($pattern) and $pattern !== '' and @preg_match("\x01" . str_replace("\x01", '', $pattern) . "\x01u", $model) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kênh viết theo khuôn upstream của phần Gateway (combo, ảnh, giọng nói, video, Bedrock, Vertex, Azure)
     */
    public function seat(string $model, string $upstreamModel): array
    {
        $old = $this->legacy;
        $origin = $this->origin();
        $seat = [
            'id' => $this->id, 'name' => $this->name, 'provider' => 'openai_compat', 'catalog' => '', 'api_format' => 'openai', 'base_url' => '',
            'api_key' => $this->sealedKey, 'models' => str_replace(',', "\n", $this->models), 'priority' => $this->priority, 'weight' => $this->weight + 1,
            'aws_region' => '', 'aws_access_key' => '', 'aws_secret_key' => '', 'extra_headers' => '', 'max_concurrency' => 0, 'timeout' => 600,
            'cooldown_until' => $this->cooldownUntil, 'access_token' => $this->row['access_token'] ?? null, 'upstream_model' => $upstreamModel, 'client_model' => $model,
            'extras' => $this->extras()
        ];
        if (isset($old['provider'])) {
            foreach ($seat as $name => $_) {
                if (isset($old[$name])) {
                    $seat[$name] = $old[$name];
                }
            }
            $seat['base_url'] = trim($this->baseUrl) === '' ? '' : rtrim($this->baseUrl, '/') . ($old['tail'] ?? '');

            return $seat;
        }
        $chat = $this->type === 8 ? $origin : $this->address('/v1/chat/completions', $upstreamModel);
        $seat['base_url'] = preg_replace('#/(chat/completions|text/chatcompletion_v2)$#', '', $chat);

        return match ($this->type) {
            1 => ['provider' => 'openai'],
            3 => ['catalog' => 'azure', 'base_url' => str_contains($origin, '/openai') ? $origin : $origin . '/openai/v1'],
            14 => ['provider' => 'anthropic', 'api_format' => 'anthropic', 'base_url' => $origin],
            24 => ['provider' => 'gemini', 'base_url' => $origin . '/v1beta/openai'],
            33 => $this->bedrock(),
            41 => ['catalog' => 'vertex', 'base_url' => ''],
            default => isset(self::MEDIA_CATALOG[$this->type]) && trim($this->baseUrl) === '' && ProviderCatalog::get(self::MEDIA_CATALOG[$this->type]) !== null ? ['catalog' => self::MEDIA_CATALOG[$this->type], 'base_url' => ''] : []
        } + $seat;
    }

    /**
     * Khóa AWS viết như New API: access_key|secret_key|vùng, hoặc khóa_API|vùng
     */
    private function bedrock(): array
    {
        $parts = array_map('trim', explode('|', $this->key));
        $seat = ['provider' => 'bedrock', 'api_format' => 'anthropic', 'base_url' => '', 'aws_region' => count($parts) > 1 ? (string) end($parts) : ''];

        return count($parts) >= 3 ? ['plain_key' => '', 'aws_access_key' => $parts[0], 'plain_secret' => $parts[1]] + $seat : ['plain_key' => $parts[0]] + $seat;
    }

    /**
     * Kênh như console đọc. Khóa luôn để trống
     */
    public function json(): array
    {
        return [
            'id' => $this->id, 'type' => $this->type, 'key' => '', 'openai_organization' => $this->organization, 'test_model' => $this->testModel,
            'status' => $this->status, 'name' => $this->name, 'weight' => $this->weight, 'created_time' => $this->createdTime, 'test_time' => $this->testTime,
            'response_time' => $this->responseTime, 'base_url' => $this->baseUrl, 'other' => '', 'balance' => $this->balance,
            'balance_updated_time' => $this->balanceTime, 'balance_detail' => $this->detail(), 'models' => $this->models, 'group' => $this->group,
            'used_quota' => $this->usedQuota, 'model_mapping' => $this->mapping, 'status_code_mapping' => $this->statusMapping, 'priority' => $this->priority,
            'auto_ban' => $this->autoBan, 'other_info' => '', 'tag' => $this->tag, 'setting' => $this->setting === '' ? null : $this->setting,
            'param_override' => $this->paramOverride ?: null, 'header_override' => $this->headerOverride ?: null, 'remark' => $this->remark,
            'channel_info' => ['is_multi_key' => false, 'multi_key_size' => 0, 'multi_key_status_list' => null, 'multi_key_polling_index' => 0, 'multi_key_mode' => ''],
            'settings' => $this->settings
        ];
    }

    /**
     * Lần hỏi số dư gần nhất, theo tiền của nhà cung cấp
     */
    public function detail(): ?array
    {
        return $this->balanceTime <= 0 ? null : ['amount' => $this->balance, 'currency' => 'USD', 'windows' => []] + ($this->balanceError === '' ? [] : ['error' => $this->balanceError]);
    }
}
