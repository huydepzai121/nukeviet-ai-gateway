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
 * Stream Anthropic (message_start, content_block_*, message_delta...) -> chunk OpenAI chat.completion.chunk
 */
class AnthropicToOpenaiStream
{
    private string $id;
    private string $model;
    private int $created;
    private bool $includeUsage;
    private array $toolIndex = [];
    private ?string $finish = null;
    private bool $finishSent = false;
    public Usage $usage;

    public function __construct(string $model, bool $includeUsage, Usage $usage)
    {
        $this->id = 'chatcmpl-' . bin2hex(random_bytes(12));
        $this->model = $model;
        $this->created = time();
        $this->includeUsage = $includeUsage;
        $this->usage = $usage;
    }

    private function chunk(array $delta, ?string $finish = null): array
    {
        return [
            'id' => $this->id,
            'object' => 'chat.completion.chunk',
            'created' => $this->created,
            'model' => $this->model,
            'choices' => [['index' => 0, 'delta' => empty($delta) ? new \stdClass() : $delta, 'finish_reason' => $finish]]
        ];
    }

    /**
     * @return array Danh sách chunk (mảng) cần gửi
     */
    public function feed(array $data): array
    {
        $type = $data['type'] ?? '';
        $out = [];
        switch ($type) {
            case 'message_start':
                if (!empty($data['message']['id'])) {
                    $this->id = 'chatcmpl-' . preg_replace('/^msg_/', '', (string) $data['message']['id']);
                }
                $out[] = $this->chunk(['role' => 'assistant', 'content' => '']);
                break;
            case 'content_block_start':
                $block = $data['content_block'] ?? [];
                if (($block['type'] ?? '') === 'tool_use') {
                    $idx = count($this->toolIndex);
                    $this->toolIndex[(int) ($data['index'] ?? 0)] = $idx;
                    $out[] = $this->chunk(['tool_calls' => [[
                        'index' => $idx,
                        'id' => (string) ($block['id'] ?? ''),
                        'type' => 'function',
                        'function' => ['name' => (string) ($block['name'] ?? ''), 'arguments' => '']
                    ]]]);
                } elseif (($block['type'] ?? '') === 'text' and ($block['text'] ?? '') !== '') {
                    $out[] = $this->chunk(['content' => $block['text']]);
                }
                break;
            case 'content_block_delta':
                $delta = $data['delta'] ?? [];
                $dt = $delta['type'] ?? '';
                if ($dt === 'text_delta') {
                    $out[] = $this->chunk(['content' => (string) ($delta['text'] ?? '')]);
                } elseif ($dt === 'input_json_delta') {
                    $idx = $this->toolIndex[(int) ($data['index'] ?? 0)] ?? 0;
                    $out[] = $this->chunk(['tool_calls' => [['index' => $idx, 'function' => ['arguments' => (string) ($delta['partial_json'] ?? '')]]]]);
                } elseif ($dt === 'thinking_delta') {
                    $out[] = $this->chunk(['reasoning_content' => (string) ($delta['thinking'] ?? '')]);
                }
                break;
            case 'message_delta':
                if (!empty($data['delta']['stop_reason'])) {
                    $this->finish = Responses::STOP_A2O[$data['delta']['stop_reason']] ?? 'stop';
                }
                break;
            case 'message_stop':
                $out = array_merge($out, $this->finish());
                break;
            case 'error':
                $out[] = ['error' => [
                    'message' => (string) ($data['error']['message'] ?? 'Upstream error'),
                    'type' => (string) ($data['error']['type'] ?? 'api_error')
                ]];
                break;
        }

        return $out;
    }

    /**
     * Gửi finish_reason và usage (nếu client yêu cầu)
     */
    public function finish(): array
    {
        if ($this->finishSent) {
            return [];
        }
        $this->finishSent = true;
        $out = [$this->chunk([], $this->finish ?? 'stop')];
        if ($this->includeUsage) {
            $prompt = $this->usage->input + $this->usage->cacheRead + $this->usage->cacheWrite;
            $out[] = [
                'id' => $this->id,
                'object' => 'chat.completion.chunk',
                'created' => $this->created,
                'model' => $this->model,
                'choices' => [],
                'usage' => [
                    'prompt_tokens' => $prompt,
                    'completion_tokens' => $this->usage->output,
                    'total_tokens' => $prompt + $this->usage->output,
                    'prompt_tokens_details' => ['cached_tokens' => $this->usage->cacheRead]
                ]
            ];
        }

        return $out;
    }
}
