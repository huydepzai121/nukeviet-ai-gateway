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
 * Số token của một lượt gọi. prompt đã gồm phần đọc từ cache và phần ghi vào cache
 */
final class Usage
{
    public function __construct(public int $prompt = 0, public int $completion = 0, public int $cached = 0, public int $written = 0, public int $writtenLong = 0)
    {
    }

    /**
     * Nhà cung cấp báo từng bước, mỗi con số chỉ tăng
     */
    public function grow(self $more): void
    {
        foreach (get_object_vars($more) as $name => $value) {
            $this->{$name} = max($this->{$name}, $value);
        }
    }

    /**
     * Đối tượng usage kiểu OpenAI trong một câu trả lời hoặc một sự kiện, null khi không có
     */
    public static function fromOpenai(mixed $root): ?self
    {
        // Responses API đặt usage bên trong đối tượng response
        $u = Field::get(Field::get($root, 'response') ?? $root, 'usage');
        if (!($u instanceof \stdClass)) {
            return null;
        }
        $d = Field::get($u, 'prompt_tokens_details') ?? (Field::get($u, 'input_tokens_details') ?? $u);
        $written = max(Field::count($d, 'cache_write_tokens'), Field::count($d, 'cached_creation_tokens'), Field::count($d, 'cache_creation_input_tokens'));

        return new self(
            Field::count($u, 'prompt_tokens', Field::count($u, 'input_tokens')),
            Field::count($u, 'completion_tokens', Field::count($u, 'output_tokens')),
            Field::count($d, 'cached_tokens'),
            $written,
            min(Field::count(Field::get($d, 'cache_write_tokens_details'), 'ttl_12h_tokens'), $written)
        );
    }

    public static function fromClaude(mixed $u): self
    {
        $cached = Field::count($u, 'cache_read_input_tokens');
        $w = Field::get($u, 'cache_creation');
        $long = Field::count($w, 'ephemeral_1h_input_tokens');
        $written = max(Field::count($u, 'cache_creation_input_tokens'), Field::count($w, 'ephemeral_5m_input_tokens') + $long);

        return new self(Field::count($u, 'input_tokens') + $cached + $written, Field::count($u, 'output_tokens'), $cached, $written, $long);
    }
}
