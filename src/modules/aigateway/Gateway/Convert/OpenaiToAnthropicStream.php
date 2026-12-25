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
 * Chunk OpenAI chat.completion.chunk -> sự kiện stream Anthropic
 */
class OpenaiToAnthropicStream
{
    private string $id;
    private string $model;
    private bool $started = false;
    private bool $stopped = false;
    private int $index = -1;
    private ?string $open = null;
    private array $toolMap = [];
    private ?string $finish = null;
    public Usage $usage;

    public function __construct(string $model, Usage $usage)
    {
        $this->id = 'msg_' . bin2hex(random_bytes(12));
        $this->model = $model;
        $this->usage = $usage;
    }

    private function ev(array $data): array
    {
        return [$data['type'], $data];
    }

    private function start(): array
    {
        if ($this->started) {
            return [];
        }
        $this->started = true;

        return [$this->ev([
            'type' => 'message_start',
            'message' => [
                'id' => $this->id,
                'type' => 'message',
                'role' => 'assistant',
                'model' => $this->model,
                'content' => [],
                'stop_reason' => null,
                'stop_sequence' => null,
                'usage' => ['input_tokens' => 0, 'output_tokens' => 0]
            ]
        ])];
    }

    private function close(): array
    {
        if ($this->open === null) {
            return [];
        }
        $this->open = null;

        return [$this->ev(['type' => 'content_block_stop', 'index' => $this->index])];
    }

    private function open(string $kind, array $block): array
    {
        $out = $this->close();
        $this->index++;
        $this->open = $kind;
        $out[] = $this->ev(['type' => 'content_block_start', 'index' => $this->index, 'content_block' => $block]);

        return $out;
    }

    /**
     * @return array Danh sách [event, data]
     */
    public function feed(array $chunk): array
    {
        $out = $this->start();
        if (!empty($chunk['usage'])) {
            $this->usage->addOpenai($chunk['usage']);
        }
        if (isset($chunk['error'])) {
            $out[] = $this->ev(['type' => 'error', 'error' => ['type' => 'api_error', 'message' => (string) ($chunk['error']['message'] ?? 'Upstream error')]]);

            return $out;
        }
        $choice = $chunk['choices'][0] ?? null;
        if ($choice === null) {
            return $out;
        }
        $delta = (array) ($choice['delta'] ?? []);

        $reasoning = $delta['reasoning_content'] ?? ($delta['reasoning'] ?? null);
        if (is_string($reasoning) and $reasoning !== '') {
            if ($this->open !== 'thinking') {
                $out = array_merge($out, $this->open('thinking', ['type' => 'thinking', 'thinking' => '']));
            }
            $out[] = $this->ev(['type' => 'content_block_delta', 'index' => $this->index, 'delta' => ['type' => 'thinking_delta', 'thinking' => $reasoning]]);
        }

        $content = $delta['content'] ?? null;
        if (is_string($content) and $content !== '') {
            if ($this->open !== 'text') {
                $out = array_merge($out, $this->open('text', ['type' => 'text', 'text' => '']));
            }
            $out[] = $this->ev(['type' => 'content_block_delta', 'index' => $this->index, 'delta' => ['type' => 'text_delta', 'text' => $content]]);
        }

        foreach ((array) ($delta['tool_calls'] ?? []) as $tc) {
            $i = (int) ($tc['index'] ?? 0);
            if (!isset($this->toolMap[$i])) {
                $out = array_merge($out, $this->open('tool' . $i, [
                    'type' => 'tool_use',
                    'id' => (string) (!empty($tc['id']) ? $tc['id'] : ('toolu_' . bin2hex(random_bytes(8)))),
                    'name' => (string) ($tc['function']['name'] ?? ''),
                    'input' => new \stdClass()
                ]));
                $this->toolMap[$i] = $this->index;
            }
            $args = (string) ($tc['function']['arguments'] ?? '');
            if ($args !== '') {
                $out[] = $this->ev(['type' => 'content_block_delta', 'index' => $this->toolMap[$i], 'delta' => ['type' => 'input_json_delta', 'partial_json' => $args]]);
            }
        }

        if (!empty($choice['finish_reason'])) {
            $this->finish = Responses::STOP_O2A[$choice['finish_reason']] ?? 'end_turn';
        }

        return $out;
    }

    /**
     * Đóng block, gửi message_delta và message_stop
     */
    public function finish(): array
    {
        if ($this->stopped) {
            return [];
        }
        $this->stopped = true;
        $out = array_merge($this->start(), $this->close());
        $out[] = $this->ev([
            'type' => 'message_delta',
            'delta' => ['stop_reason' => $this->finish ?? 'end_turn', 'stop_sequence' => null],
            'usage' => [
                'input_tokens' => $this->usage->input,
                'output_tokens' => $this->usage->output,
                'cache_read_input_tokens' => $this->usage->cacheRead
            ]
        ]);
        $out[] = $this->ev(['type' => 'message_stop']);

        return $out;
    }
}
