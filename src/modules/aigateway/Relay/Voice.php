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
 * Nói lại câu trả lời theo định dạng mà người gọi dùng, cả câu hoặc thành luồng sự kiện
 */
final class Voice
{
    public Usage $usage;
    private string $text = '';
    private string $thought = '';
    /** @var array<int, array{id: string, name: string, args: string}> */
    private array $calls = [];
    private string $reason = '';
    private bool $started = false;
    /** Khối nội dung Claude đang mở: text, thought, call hoặc rỗng */
    private string $open = '';
    private int $index = 0;

    /**
     * @param int    $created   Giờ của yêu cầu
     * @param string $id        Mã dùng khi nhà cung cấp không gửi mã
     * @param bool   $tellUsage Luồng kiểu OpenAI có kết thúc bằng số token hay không
     */
    public function __construct(private string $way, private bool $stream, private string $model, private int $created = 0, private string $id = '', private bool $tellUsage = false)
    {
        $this->usage = new Usage();
    }

    /**
     * @return string Phần gửi ngay cho người gọi, chỉ có khi trả lời thành luồng
     */
    public function say(array $pieces): string
    {
        $out = '';
        foreach ($pieces as $p) {
            switch ($p[0]) {
                case 'start':
                    if ($p[1] !== '' and !$this->started) {
                        $this->id = $p[1];
                    }
                    if ($this->stream and !$this->started) {
                        $out .= $this->begin();
                    }
                    $this->started = true;
                    break;
                case 'text':
                case 'thought':
                    if ($this->stream) {
                        $out .= $this->streamText($p[1], $p[0] === 'thought');
                    } else {
                        $this->{$p[0]} .= $p[1];
                    }
                    break;
                case 'call':
                    $this->calls[] = ['id' => $p[1] !== '' ? $p[1] : 'call_' . $this->id . '_' . count($this->calls), 'name' => $p[2], 'args' => ''];
                    if ($this->stream) {
                        $out .= $this->streamCall();
                    }
                    break;
                case 'args':
                    if ($this->calls) {
                        $this->calls[count($this->calls) - 1]['args'] .= $p[1];
                        if ($this->stream) {
                            $out .= $this->streamArgs($p[1]);
                        }
                    }
                    break;
                case 'stop':
                    $this->reason = $p[1];
                    break;
                default:
                    $this->usage->grow($p[1]);
            }
        }

        return $out;
    }

    private function event(string $name, array $data): string
    {
        return ($this->way === Ask::CLAUDE ? 'event: ' . $name . "\n" : '') . 'data: ' . Field::encode($data) . "\n\n";
    }

    private function chunk(array $delta, ?string $why = null): string
    {
        return $this->event('', ['id' => $this->id, 'object' => 'chat.completion.chunk', 'created' => $this->created, 'model' => $this->model, 'choices' => [['index' => 0, 'delta' => (object) $delta, 'finish_reason' => $why]]]);
    }

    private function begin(): string
    {
        return match ($this->way) {
            Ask::OPENAI => $this->chunk(['role' => 'assistant', 'content' => '']),
            Ask::CLAUDE => $this->event('message_start', ['type' => 'message_start', 'message' => ['id' => $this->id, 'type' => 'message', 'role' => 'assistant', 'model' => $this->model, 'content' => [], 'stop_reason' => null, 'stop_sequence' => null, 'usage' => ['input_tokens' => $this->usage->prompt, 'output_tokens' => 0]]]),
            default => ''
        };
    }

    private function turnTo(string $kind, array $opening): string
    {
        if ($this->open === $kind and $kind !== 'call') {
            return '';
        }
        $out = $this->shut();
        $this->open = $kind;

        return $out . $this->event('content_block_start', ['type' => 'content_block_start', 'index' => $this->index, 'content_block' => $opening]);
    }

    private function shut(): string
    {
        if ($this->open === '') {
            return '';
        }
        $this->open = '';

        return $this->event('content_block_stop', ['type' => 'content_block_stop', 'index' => $this->index++]);
    }

    private function blockDelta(array $delta): string
    {
        return $this->event('content_block_delta', ['type' => 'content_block_delta', 'index' => $this->index, 'delta' => $delta]);
    }

    private function streamText(string $text, bool $thought): string
    {
        return match ($this->way) {
            Ask::OPENAI => $this->chunk([$thought ? 'reasoning_content' : 'content' => $text]),
            Ask::CLAUDE => $thought
                ? $this->turnTo('thought', ['type' => 'thinking', 'thinking' => '', 'signature' => '']) . $this->blockDelta(['type' => 'thinking_delta', 'thinking' => $text])
                : $this->turnTo('text', ['type' => 'text', 'text' => '']) . $this->blockDelta(['type' => 'text_delta', 'text' => $text]),
            default => $this->event('', ['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => $text] + ($thought ? ['thought' => true] : [])]], 'index' => 0]], 'modelVersion' => $this->model])
        };
    }

    private function streamCall(): string
    {
        $at = count($this->calls) - 1;
        $call = $this->calls[$at];

        return match ($this->way) {
            Ask::OPENAI => $this->chunk(['tool_calls' => [['index' => $at, 'id' => $call['id'], 'type' => 'function', 'function' => ['name' => $call['name'], 'arguments' => '']]]]),
            Ask::CLAUDE => $this->turnTo('call', ['type' => 'tool_use', 'id' => $call['id'], 'name' => $call['name'], 'input' => new \stdClass()]),
            // Gemini gửi lần gọi công cụ trọn một lần nên phải chờ tới cuối
            default => ''
        };
    }

    private function streamArgs(string $text): string
    {
        return match ($this->way) {
            Ask::OPENAI => $this->chunk(['tool_calls' => [['index' => count($this->calls) - 1, 'function' => ['arguments' => $text]]]]),
            Ask::CLAUDE => $this->blockDelta(['type' => 'input_json_delta', 'partial_json' => $text]),
            default => ''
        };
    }

    /**
     * Lý do dừng theo cách nói của OpenAI. Gemini nói stop cả sau khi gọi công cụ nên phải xét thêm các lần gọi
     */
    private function why(): string
    {
        return $this->calls && ($this->reason === '' || $this->reason === 'stop') ? 'tool_calls' : ($this->reason ?: 'stop');
    }

    private function claudeWhy(): string
    {
        return match ($this->why()) {
            'length' => 'max_tokens',
            'tool_calls' => 'tool_use',
            'content_filter' => 'refusal',
            default => 'end_turn'
        };
    }

    private function chatUsage(): array
    {
        $u = $this->usage;

        return ['prompt_tokens' => $u->prompt, 'completion_tokens' => $u->completion, 'total_tokens' => $u->prompt + $u->completion, 'prompt_tokens_details' => ['cached_tokens' => $u->cached] + ($u->written > 0 ? ['cached_creation_tokens' => $u->written] : [])];
    }

    private function claudeCounts(): array
    {
        $u = $this->usage;
        $wrote = $u->written > 0 ? ['cache_creation_input_tokens' => $u->written, 'cache_creation' => ['ephemeral_5m_input_tokens' => $u->written - min($u->writtenLong, $u->written), 'ephemeral_1h_input_tokens' => $u->writtenLong]] : [];

        return ['input_tokens' => max($u->prompt - $u->cached - $u->written, 0), 'cache_read_input_tokens' => $u->cached] + $wrote + ['output_tokens' => $u->completion];
    }

    private function geminiEnd(array $parts): array
    {
        $u = $this->usage;
        $why = match ($this->why()) {
            'length' => 'MAX_TOKENS',
            'content_filter' => 'SAFETY',
            default => 'STOP'
        };

        return ['candidates' => [['content' => ['role' => 'model', 'parts' => $parts], 'finishReason' => $why, 'index' => 0]], 'usageMetadata' => ['promptTokenCount' => $u->prompt, 'candidatesTokenCount' => $u->completion, 'totalTokenCount' => $u->prompt + $u->completion, 'cachedContentTokenCount' => $u->cached], 'modelVersion' => $this->model, 'responseId' => $this->id];
    }

    private function geminiCalls(): array
    {
        return array_map(fn ($c) => ['functionCall' => ['id' => $c['id'], 'name' => $c['name'], 'args' => Ask::objectOrEmpty($c['args'])]], $this->calls);
    }

    /**
     * Kết thúc luồng, hoặc viết cả câu trả lời
     */
    public function finish(): string
    {
        if ($this->stream) {
            $out = $this->started ? '' : $this->begin();
            $this->started = true;
            if ($this->way === Ask::OPENAI) {
                $out .= $this->chunk([], $this->why());
                if ($this->tellUsage) {
                    $out .= $this->event('', ['id' => $this->id, 'object' => 'chat.completion.chunk', 'created' => $this->created, 'model' => $this->model, 'choices' => [], 'usage' => $this->chatUsage()]);
                }

                return $out . "data: [DONE]\n\n";
            }
            if ($this->way === Ask::CLAUDE) {
                return $out . $this->shut()
                    . $this->event('message_delta', ['type' => 'message_delta', 'delta' => ['stop_reason' => $this->claudeWhy(), 'stop_sequence' => null], 'usage' => $this->claudeCounts()])
                    . $this->event('message_stop', ['type' => 'message_stop']);
            }

            return $out . $this->event('', $this->geminiEnd($this->geminiCalls()));
        }

        if ($this->way === Ask::OPENAI) {
            $calls = array_map(fn ($c) => ['id' => $c['id'], 'type' => 'function', 'function' => ['name' => $c['name'], 'arguments' => $c['args'] === '' ? '{}' : $c['args']]], $this->calls);
            $said = ['role' => 'assistant', 'content' => $this->text === '' && $calls ? null : $this->text];
            if ($this->thought !== '') {
                $said['reasoning_content'] = $this->thought;
            }
            if ($calls) {
                $said['tool_calls'] = $calls;
            }

            return Field::encode(['id' => $this->id, 'object' => 'chat.completion', 'created' => $this->created, 'model' => $this->model, 'choices' => [['index' => 0, 'message' => $said, 'finish_reason' => $this->why()]], 'usage' => $this->chatUsage()]);
        }
        $claude = $this->way === Ask::CLAUDE;
        $parts = [];
        if ($this->thought !== '') {
            $parts[] = $claude ? ['type' => 'thinking', 'thinking' => $this->thought, 'signature' => ''] : ['text' => $this->thought, 'thought' => true];
        }
        if ($this->text !== '') {
            $parts[] = $claude ? ['type' => 'text', 'text' => $this->text] : ['text' => $this->text];
        }
        if (!$claude) {
            return Field::encode($this->geminiEnd([...$parts, ...$this->geminiCalls()]));
        }
        foreach ($this->calls as $c) {
            $parts[] = ['type' => 'tool_use', 'id' => $c['id'], 'name' => $c['name'], 'input' => Ask::objectOrEmpty($c['args'])];
        }

        return Field::encode(['id' => $this->id, 'type' => 'message', 'role' => 'assistant', 'model' => $this->model, 'content' => $parts, 'stop_reason' => $this->claudeWhy(), 'stop_sequence' => null, 'usage' => $this->claudeCounts()]);
    }

    /**
     * Lỗi viết theo định dạng của người gọi
     */
    public static function error(string $way, int $status, string $code, string $message): string
    {
        return Field::encode(match ($way) {
            Ask::CLAUDE => ['type' => 'error', 'error' => ['type' => 'new_api_error', 'message' => $message]],
            Ask::GEMINI => ['error' => ['code' => $status, 'message' => $message, 'status' => match (true) {
                $status === 401 => 'UNAUTHENTICATED',
                $status === 429 => 'RESOURCE_EXHAUSTED',
                $status < 500 => 'INVALID_ARGUMENT',
                default => 'INTERNAL'
            }]],
            default => ['error' => ['code' => $code, 'message' => $message, 'type' => 'new_api_error']]
        });
    }

    /**
     * error.message trong câu trả lời lỗi kiểu OpenAI, hoặc rỗng
     */
    public static function failure(string $reply): string
    {
        $message = Field::get(Field::get(json_decode($reply), 'error'), 'message');

        return is_string($message) ? $message : '';
    }
}
