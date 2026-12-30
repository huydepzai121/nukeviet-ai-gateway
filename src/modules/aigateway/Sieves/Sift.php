<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Sieves;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Relay\Field;

/**
 * Yêu cầu đang được xét, và những gì một hàm của plugin được biết về nó
 */
final class Sift
{
    public string $stage = '';
    /** Lượt ingress thứ hai, khi đã biết kênh */
    public bool $late = false;
    public string $upstream = '';
    /** Tên model bỏ phần nói về suy nghĩ */
    public string $base = '';
    public string $group = '';
    public int $userid = 0;
    public string $username = '';
    public int $tokenId = 0;
    public string $tokenName = '';
    public int $channelId = 0;
    public int $channelType = 0;
    /** @var string[] Các mục mà kênh gọi thêm */
    public array $bound = [];
    public int $attempt = 0;
    public string $effort = '';
    public ?array $summary = null;
    /** @var array<int, array{0: string, 1: string|null}> Header đã đặt, hoặc đã bỏ khi giá trị là null */
    public array $heads = [];

    /**
     * @param string $format openai, openai_responses, embedding, claude, gemini
     * @param string $body   Thân yêu cầu, viết bằng JSON
     */
    public function __construct(public string $format, public string $path, public string $model, public string $body = '')
    {
    }

    public function context(Worker $w): string
    {
        $out = ['stage' => $this->stage, 'format' => $this->format, 'path' => $this->path, 'model' => $this->model, 'attempt' => $this->attempt, 'instance' => ['id' => $w->sieve->id, 'name' => $w->sieve->name]];
        $this->group === '' || $out['group'] = $this->group;
        $this->userid > 0 && $out['user'] = ['id' => $this->userid, 'username' => $this->username];
        $this->tokenId > 0 && $out['token'] = ['id' => $this->tokenId, 'name' => $this->tokenName];
        $this->upstream === '' || $out['upstreamModel'] = $this->upstream;
        $this->channelId > 0 && $out['channel'] = ['id' => $this->channelId, 'type' => $this->channelType];

        return substr(Field::encode($out), 0, -1) . ',"config":' . $w->view . '}';
    }

    /**
     * Những gì luật của utils.paramOverride hỏi tới được
     */
    public function about(): string
    {
        $model = $this->upstream ?: $this->model;
        $again = $this->attempt > 0;

        return Field::encode([
            'model' => $model, 'upstream_model' => $model, 'original_model' => $this->model, 'using_group' => $this->group, 'request_path' => $this->path, 'format' => $this->format,
            'retry_index' => $this->attempt, 'is_retry' => $again, 'retry' => ['index' => $this->attempt, 'is_retry' => $again]
        ] + ($this->channelId > 0 ? ['channel_id' => $this->channelId, 'channel_type' => $this->channelType] : []));
    }

    /**
     * Thứ đưa cho hàm của giai đoạn này
     */
    public function input(): string
    {
        $out = '{"body":' . $this->body;
        if ($this->stage === 'outbound' or $this->stage === 'egress') {
            $out .= ',"headers":' . Field::encode((object) array_filter(array_column($this->heads, 1, 0), 'is_string'));
        }

        return $out . ($this->summary === null ? '' : ',"summary":' . Field::encode($this->summary)) . '}';
    }
}
