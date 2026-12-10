<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Convert;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Gom số token từ response của upstream (theo định dạng gốc của upstream)
 */
class Usage
{
    public int $input = 0;
    public int $output = 0;
    public int $cacheWrite = 0;
    public int $cacheRead = 0;
    public bool $seen = false;

    /**
     * Usage OpenAI: prompt_tokens đã gồm cached_tokens
     */
    public static function fromOpenai(array $u): array
    {
        $cached = (int) ($u['prompt_tokens_details']['cached_tokens'] ?? ($u['input_tokens_details']['cached_tokens'] ?? 0));
        $prompt = (int) ($u['prompt_tokens'] ?? ($u['input_tokens'] ?? 0));

        return [
            'input' => max(0, $prompt - $cached),
            'output' => (int) ($u['completion_tokens'] ?? ($u['output_tokens'] ?? 0)),
            'cache_read' => $cached,
            'cache_write' => 0
        ];
    }

    public function addOpenai(array $u): void
    {
        if (empty($u)) {
            return;
        }
        $x = self::fromOpenai($u);
        $this->input = $x['input'];
        $this->output = $x['output'];
        $this->cacheRead = $x['cache_read'];
        $this->seen = true;
    }

    /**
     * Usage Anthropic (message hoặc message_start/message_delta). Giá trị mới ghi đè giá trị cũ nếu có
     */
    public function addAnthropic(array $u): void
    {
        if (empty($u)) {
            return;
        }
        isset($u['input_tokens']) && $this->input = max($this->input, (int) $u['input_tokens']);
        isset($u['output_tokens']) && $this->output = max($this->output, (int) $u['output_tokens']);
        isset($u['cache_creation_input_tokens']) && $this->cacheWrite = max($this->cacheWrite, (int) $u['cache_creation_input_tokens']);
        isset($u['cache_read_input_tokens']) && $this->cacheRead = max($this->cacheRead, (int) $u['cache_read_input_tokens']);
        $this->seen = true;
    }

    /**
     * Quan sát sự kiện stream Anthropic
     */
    public function observeAnthropicEvent(array $data): void
    {
        $type = $data['type'] ?? '';
        if ($type === 'message_start') {
            $this->addAnthropic($data['message']['usage'] ?? []);
        } elseif ($type === 'message_delta') {
            $this->addAnthropic($data['usage'] ?? []);
        }
    }

    /**
     * Quan sát sự kiện stream của Responses API
     */
    public function observeResponsesEvent(array $data): void
    {
        if (!empty($data['response']['usage'])) {
            $this->addOpenai($data['response']['usage']);
        }
    }

    public function toArray(): array
    {
        return ['input' => $this->input, 'output' => $this->output, 'cache_write' => $this->cacheWrite, 'cache_read' => $this->cacheRead];
    }

    public function total(): int
    {
        return $this->input + $this->output + $this->cacheWrite + $this->cacheRead;
    }
}
