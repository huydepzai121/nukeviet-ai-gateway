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

/**
 * Các cài đặt quyết định cách viết một yêu cầu gửi nhà cung cấp
 */
final class Manner
{
    public int $claudeMax = 8192;
    /** Điều tên model nói về việc suy nghĩ */
    public Intent $think;
    /** Phần giới hạn câu trả lời dành để nghĩ khi chỉ được bảo là "nghĩ" */
    public float $share = 0.8;
    /** Kênh là OpenRouter, nơi có cách nói riêng về suy nghĩ */
    public bool $router = false;
    /** Model có vẽ, nên phải xin cả ảnh lẫn chữ */
    public bool $pictures = false;
    public array $safety = [];
    public bool $signCalls = true;
    public bool $keepAnswerIds = false;

    public function __construct(public string $model, public bool $stream = false)
    {
        $this->think = new Intent();
    }
}
