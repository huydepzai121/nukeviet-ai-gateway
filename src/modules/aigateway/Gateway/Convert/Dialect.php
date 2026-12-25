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
 * Đổi câu trả lời Chat Completions sang định dạng riêng của client ngay trước khi gửi đi.
 * Mọi bước phía trước (combo, đổi upstream, tính tiền) vẫn làm việc với Chat Completions.
 */
abstract class Dialect
{
    /** Kiểu nội dung của luồng */
    public string $type = 'text/event-stream; charset=utf-8';

    protected string $model;
    protected ?string $finish = null;
    protected array $usage = [];
    protected bool $failed = false;
    /** Lần gọi công cụ được gửi từng mẩu, gộp lại rồi gửi một lần khi kết thúc */
    protected array $calls = [];
    private string $buffer = '';
    private bool $ended = false;

    public function __construct(string $model)
    {
        $this->model = $model;
    }

    /**
     * Đổi một đoạn luồng SSE của Chat Completions
     */
    public function stream(string $text): string
    {
        $this->buffer .= $text;
        $lines = explode("\n", $this->buffer);
        $this->buffer = (string) array_pop($lines);
        $out = '';
        foreach ($lines as $line) {
            if (!str_starts_with($line, 'data:')) {
                continue;
            }
            $data = json_decode(trim(substr($line, 5)), true);
            if (!is_array($data)) {
                continue;
            }
            if (isset($data['error'])) {
                $this->failed = true;
                $out .= $this->failure((string) (is_array($data['error']) ? ($data['error']['message'] ?? '') : $data['error']));
                continue;
            }
            if (is_array($data['usage'] ?? null)) {
                $this->usage = $data['usage'];
            }
            $choice = $data['choices'][0] ?? null;
            if (!is_array($choice)) {
                continue;
            }
            $delta = (array) ($choice['delta'] ?? []);
            foreach ((array) ($delta['tool_calls'] ?? []) as $tc) {
                $i = (int) ($tc['index'] ?? 0);
                $this->calls[$i] ??= ['name' => '', 'arguments' => ''];
                $this->calls[$i]['name'] .= $tc['function']['name'] ?? '';
                $this->calls[$i]['arguments'] .= $tc['function']['arguments'] ?? '';
            }
            $out .= $this->delta($delta);
            if (!empty($choice['finish_reason'])) {
                $this->finish = (string) $choice['finish_reason'];
            }
        }

        return $out;
    }

    /**
     * Phần cuối luồng. Gửi sau cùng vì số token tới sau lý do kết thúc
     */
    public function finish(): string
    {
        if ($this->ended or $this->failed) {
            return '';
        }
        $this->ended = true;

        return $this->last();
    }

    /**
     * Đổi câu trả lời không stream, hoặc lỗi khi $status từ 400
     */
    public function json(int $status, array $data): array
    {
        return $status >= 400 ? $data : $this->reply($data);
    }

    abstract protected function delta(array $delta): string;

    abstract protected function last(): string;

    abstract protected function failure(string $message): string;

    abstract protected function reply(array $data): array;

    /**
     * Tham số gọi công cụ thành object JSON
     */
    protected static function arguments($json)
    {
        $v = is_string($json) ? json_decode($json) : null;

        return is_object($v) ? $v : new \stdClass();
    }

    protected static function line(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Nội dung chữ của tin nhắn Chat Completions
     */
    protected static function text($content): string
    {
        if (is_array($content)) {
            return implode('', array_map(fn ($p) => is_array($p) && is_string($p['text'] ?? null) ? $p['text'] : '', $content));
        }

        return is_string($content) ? $content : '';
    }
}
