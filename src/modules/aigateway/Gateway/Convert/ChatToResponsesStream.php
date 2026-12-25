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
 * Chunk OpenAI chat.completion.chunk -> sự kiện stream của Responses API.
 * Chuyển từ 9Router v0.6.5 (open-sse/translator/response/openai-responses.js). Khác bản gốc ở chỗ mỗi item có
 * output_index riêng, bản gốc dùng chung số 0 nên item sau đè item trước trong response.completed.
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class ChatToResponsesStream
{
    private string $id;
    private string $model;
    private int $created;
    private array $names;
    private Usage $usage;
    private ?array $counted = null;
    private bool $started = false;
    private bool $completed = false;
    private bool $thinking = false;
    private int $seq = 0;
    private int $nextIndex = 0;
    private ?string $finish = null;
    /** Phần suy nghĩ và tin nhắn đang mở: index, id, text */
    private ?array $reasoning = null;
    private ?array $message = null;
    /** Các lần gọi công cụ theo index của chunk: id, name, args, index, type, done */
    private array $calls = [];
    private array $output = [];
    private array $events = [];

    /**
     * @param array $names Kết quả của ResponsesRequests::toChat()
     */
    public function __construct(string $model, array $names, Usage $usage)
    {
        $this->id = 'resp_' . bin2hex(random_bytes(12));
        $this->model = $model;
        $this->created = time();
        $this->names = $names;
        $this->usage = $usage;
    }

    private function emit(string $type, array $data): void
    {
        $this->events[] = [$type, ['type' => $type] + $data + ['sequence_number' => ++$this->seq]];
    }

    private function take(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    private function response(string $status, array $more = []): array
    {
        return ['response' => ['id' => $this->id, 'object' => 'response', 'created_at' => $this->created, 'model' => $this->model, 'status' => $status] + $more];
    }

    private function start(string $chunkId = ''): void
    {
        if ($this->started) {
            return;
        }
        $this->started = true;
        $chunkId !== '' && $this->id = 'resp_' . $chunkId;
        $this->emit('response.created', $this->response('in_progress', ['background' => false, 'error' => null, 'output' => []]));
        $this->emit('response.in_progress', $this->response('in_progress'));
    }

    /**
     * @return array Danh sách [event, data]
     */
    public function feed(array $chunk): array
    {
        if (!empty($chunk['usage'])) {
            $this->usage->addOpenai($chunk['usage']);
            $this->counted = ResponsesReplies::usage($chunk['usage']) ?? $this->counted;
        }
        if (isset($chunk['error'])) {
            return $this->fail((string) ($chunk['error']['message'] ?? 'Upstream error'));
        }
        $choice = $chunk['choices'][0] ?? null;
        if ($choice === null or $this->completed) {
            return [];
        }
        $this->start((string) ($chunk['id'] ?? ''));
        $delta = (array) ($choice['delta'] ?? []);
        $this->think(Responses::reasoningText($delta));
        if (is_string($delta['content'] ?? null) and $delta['content'] !== '') {
            $this->content($delta['content']);
        }
        if (!empty($delta['tool_calls'])) {
            $this->closeReasoning();
            $this->closeMessage();
            foreach ($delta['tool_calls'] as $call) {
                $this->call($call);
            }
        }
        if (!empty($choice['finish_reason'])) {
            $this->finish = $choice['finish_reason'];
            $this->closeAll();
        }

        return $this->take();
    }

    /**
     * Đóng các item còn mở và gửi response.completed
     */
    public function finish(): array
    {
        if ($this->completed) {
            return [];
        }
        $this->start();
        $this->closeAll();
        $this->completed = true;
        ksort($this->output);
        $status = ResponsesReplies::status($this->finish);
        $usage = $this->counted;
        if ($usage === null and $this->usage->total() > 0) {
            // Upstream chuẩn Anthropic: số token đọc từ sự kiện gốc
            $in = $this->usage->input + $this->usage->cacheRead + $this->usage->cacheWrite;
            $usage = ['input_tokens' => $in, 'output_tokens' => $this->usage->output, 'total_tokens' => $in + $this->usage->output, 'input_tokens_details' => ['cached_tokens' => $this->usage->cacheRead]];
        }
        $this->emit('response.' . $status['status'], $this->response($status['status'], $status + [
            'background' => false,
            'error' => null,
            'output' => array_values($this->output)
        ] + ($usage === null ? [] : ['usage' => $usage])));

        return $this->take();
    }

    /**
     * Báo lỗi khi luồng đã bắt đầu
     */
    public function fail(string $message): array
    {
        if ($this->completed) {
            return [];
        }
        $this->start();
        $this->completed = true;
        $this->emit('response.failed', $this->response('failed', ['error' => ['code' => 'server_error', 'message' => $message], 'output' => array_values($this->output)]));

        return $this->take();
    }

    private function closeAll(): void
    {
        $this->closeMessage();
        $this->closeReasoning();
        foreach (array_keys($this->calls) as $i) {
            $this->closeCall($i);
        }
    }

    private function done(int $index, array $item): void
    {
        $this->emit('response.output_item.done', ['output_index' => $index, 'item' => $item]);
        $this->output[$index] = $item;
    }

    private function openReasoning(): void
    {
        if ($this->reasoning !== null) {
            return;
        }
        $index = $this->nextIndex++;
        $this->reasoning = ['index' => $index, 'id' => 'rs_' . $this->id . '_' . $index, 'text' => ''];
        $this->emit('response.output_item.added', ['output_index' => $index, 'item' => ['id' => $this->reasoning['id'], 'type' => 'reasoning', 'summary' => []]]);
        $this->emit('response.reasoning_summary_part.added', $this->reasoningAt() + ['part' => ['type' => 'summary_text', 'text' => '']]);
    }

    private function reasoningAt(): array
    {
        return ['item_id' => $this->reasoning['id'], 'output_index' => $this->reasoning['index'], 'summary_index' => 0];
    }

    private function think(string $text): void
    {
        if ($text === '') {
            return;
        }
        $this->closeMessage();
        $this->openReasoning();
        $this->reasoning['text'] .= $text;
        $this->emit('response.reasoning_summary_text.delta', $this->reasoningAt() + ['delta' => $text]);
    }

    private function closeReasoning(): void
    {
        if ($this->reasoning === null) {
            return;
        }
        $part = ['type' => 'summary_text', 'text' => $this->reasoning['text']];
        $this->emit('response.reasoning_summary_text.done', $this->reasoningAt() + ['text' => $part['text']]);
        $this->emit('response.reasoning_summary_part.done', $this->reasoningAt() + ['part' => $part]);
        $this->done($this->reasoning['index'], ['id' => $this->reasoning['id'], 'type' => 'reasoning', 'summary' => [$part]]);
        $this->reasoning = null;
    }

    /**
     * Nội dung chữ, tách phần nằm trong thẻ think của model không có trường suy nghĩ riêng
     */
    private function content(string $text): void
    {
        if (str_contains($text, '<think>')) {
            $this->thinking = true;
            $text = preg_replace('/<think>/', '', $text, 1);
            $this->openReasoning();
        }
        if (str_contains($text, '</think>')) {
            [$thought, $text] = explode('</think>', $text, 2);
            $this->think($thought);
            $this->closeReasoning();
            $this->thinking = false;
        }
        if ($this->thinking) {
            $this->think($text);
        } elseif ($text !== '') {
            $this->closeReasoning();
            if ($this->message === null) {
                $index = $this->nextIndex++;
                $this->message = ['index' => $index, 'id' => 'msg_' . $this->id . '_' . $index, 'text' => ''];
                $this->emit('response.output_item.added', ['output_index' => $index, 'item' => ['id' => $this->message['id'], 'type' => 'message', 'status' => 'in_progress', 'content' => [], 'role' => 'assistant']]);
                $this->emit('response.content_part.added', $this->messageAt() + ['part' => ['type' => 'output_text', 'annotations' => [], 'logprobs' => [], 'text' => '']]);
            }
            $this->message['text'] .= $text;
            $this->emit('response.output_text.delta', $this->messageAt() + ['delta' => $text, 'logprobs' => []]);
        }
    }

    private function messageAt(): array
    {
        return ['item_id' => $this->message['id'], 'output_index' => $this->message['index'], 'content_index' => 0];
    }

    private function closeMessage(): void
    {
        if ($this->message === null) {
            return;
        }
        $part = ['type' => 'output_text', 'annotations' => [], 'logprobs' => [], 'text' => $this->message['text']];
        $this->emit('response.output_text.done', $this->messageAt() + ['text' => $part['text'], 'logprobs' => []]);
        $this->emit('response.content_part.done', $this->messageAt() + ['part' => $part]);
        $this->done($this->message['index'], ['id' => $this->message['id'], 'type' => 'message', 'status' => 'completed', 'content' => [$part], 'role' => 'assistant']);
        $this->message = null;
    }

    private function call(array $tc): void
    {
        $i = (int) ($tc['index'] ?? 0);
        $this->calls[$i] ??= ['id' => '', 'name' => '', 'args' => '', 'index' => null, 'type' => '', 'done' => false];
        $call = &$this->calls[$i];
        $name = (string) ($tc['function']['name'] ?? '');
        $args = (string) ($tc['function']['arguments'] ?? '');
        $grouped = !empty($this->names['ns']);
        if ($name !== '' and $call['index'] === null) {
            $call['name'] = $grouped ? $call['name'] . $name : $name;
        }
        !empty($tc['id']) && $call['id'] = (string) $tc['id'];
        // Tên gọi của nhóm công cụ có thể đến thành nhiều mẩu: đợi đủ rồi mới báo cho client
        if (!$grouped or $args !== '' or $call['args'] !== '') {
            $this->openCall($i);
        }
        if ($args !== '') {
            // Công cụ nhận văn bản tự do chỉ gửi nội dung khi đã đủ, vì đang nằm trong vỏ JSON
            if ($call['type'] === 'function_call') {
                $this->emit('response.function_call_arguments.delta', ['item_id' => 'fc_' . $call['id'], 'output_index' => $call['index'], 'delta' => $args]);
            }
            $call['args'] .= $args;
        }
    }

    private function openCall(int $i): void
    {
        $call = &$this->calls[$i];
        if ($call['index'] !== null or $call['name'] === '') {
            return;
        }
        $call['id'] === '' && $call['id'] = 'call_' . bin2hex(random_bytes(12));
        $item = ResponsesReplies::toolItem($call['id'], $call['name'], '', $this->names);
        $call['type'] = $item['type'];
        $call['index'] = $this->nextIndex++;
        $this->emit('response.output_item.added', ['output_index' => $call['index'], 'item' => $item]);
        if ($call['args'] !== '' and $call['type'] === 'function_call') {
            $this->emit('response.function_call_arguments.delta', ['item_id' => $item['id'], 'output_index' => $call['index'], 'delta' => $call['args']]);
        }
    }

    private function closeCall(int $i): void
    {
        $this->openCall($i);
        $call = &$this->calls[$i];
        if ($call['done'] or $call['index'] === null) {
            return;
        }
        $call['done'] = true;
        $item = ResponsesReplies::toolItem($call['id'], $call['name'], $call['args'] ?: '{}', $this->names);
        $at = ['item_id' => $item['id'], 'output_index' => $call['index']];
        if ($item['type'] === 'custom_tool_call') {
            $this->emit('response.custom_tool_call_input.delta', $at + ['delta' => $item['input']]);
            $this->emit('response.custom_tool_call_input.done', $at + ['input' => $item['input']]);
        } else {
            $this->emit('response.function_call_arguments.done', $at + ['arguments' => $item['arguments']]);
        }
        $this->done($call['index'], $item);
    }
}
