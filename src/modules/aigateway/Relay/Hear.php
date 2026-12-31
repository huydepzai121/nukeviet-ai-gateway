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
 * Đọc câu trả lời ở ba định dạng chat thành các mẩu: ['start', id], ['text', chữ], ['thought', chữ], ['call', id, tên],
 * ['args', một đoạn tham số], ['stop', lý do theo cách nói của OpenAI], ['used', Usage]
 */
final class Hear
{
    /**
     * Đọc một tài liệu JSON: một sự kiện của luồng, hoặc cả câu trả lời
     */
    public static function pieces(string $way, string $json): array
    {
        $out = [];
        try {
            $c = Field::decode(trim($json));
            match ($way) {
                Ask::CLAUDE => self::claude($c, $out),
                Ask::GEMINI => self::gemini($c, $out),
                default => self::chat($c, $out)
            };
        } catch (BadBody) {
            // Sự kiện hỏng thì dùng phần đã đọc được trước chỗ hỏng
        }

        return $out;
    }

    private static function say(array &$out, string $text, bool $thought = false): void
    {
        if ($text !== '') {
            $out[] = [$thought ? 'thought' : 'text', $text];
        }
    }

    private static function chat(mixed $c, array &$out): void
    {
        $id = Field::str($c, 'id');
        if ($id !== '') {
            $out[] = ['start', $id];
        }
        $one = Field::items($c, 'choices')[0] ?? null;
        if ($one !== null) {
            $m = Field::get($one, 'delta') ?? Field::get($one, 'message');
            self::say($out, Field::str($m, 'reasoning_content'), true);
            self::say($out, Field::str($m, 'content'));
            foreach (Field::items($m, 'tool_calls') as $k) {
                $f = Field::get($k, 'function');
                $name = Field::str($f, 'name');
                if ($name !== '') {
                    $out[] = ['call', Field::str($k, 'id'), $name];
                }
                $args = Field::str($f, 'arguments');
                if ($args !== '') {
                    $out[] = ['args', $args];
                }
            }
            $why = Field::str($one, 'finish_reason');
            if ($why !== '') {
                $out[] = ['stop', $why];
            }
        }
        $used = Usage::fromOpenai($c);
        if ($used !== null) {
            $out[] = ['used', $used];
        }
    }

    private static function claudeReason(string $why): string
    {
        return match ($why) {
            'end_turn', 'stop_sequence' => 'stop',
            'max_tokens', 'pause_turn' => 'length',
            'tool_use' => 'tool_calls',
            'refusal' => 'content_filter',
            default => $why
        };
    }

    private static function claude(mixed $c, array &$out): void
    {
        $u = Field::get($c, 'usage');
        switch (Field::str($c, 'type')) {
            case 'message_start':
                $m = Field::get($c, 'message');
                $out[] = ['start', Field::str($m, 'id')];
                if (Field::get($m, 'usage') !== null) {
                    $out[] = ['used', Usage::fromClaude($m->usage)];
                }
                break;
            case 'content_block_start':
                self::block(Field::get($c, 'content_block'), false, $out);
                break;
            case 'content_block_delta':
                $d = Field::get($c, 'delta');
                self::say($out, Field::str($d, 'text'));
                self::say($out, Field::str($d, 'thinking'), true);
                $args = Field::str($d, 'partial_json');
                if ($args !== '') {
                    $out[] = ['args', $args];
                }
                break;
            case 'message_delta':
                $why = Field::str(Field::get($c, 'delta'), 'stop_reason');
                if ($u !== null) {
                    $out[] = ['used', Usage::fromClaude($u)];
                }
                if ($why !== '') {
                    $out[] = ['stop', self::claudeReason($why)];
                }
                break;
            case 'message':
                $out[] = ['start', Field::str($c, 'id')];
                foreach (Field::items($c, 'content') as $b) {
                    self::block($b, true, $out);
                }
                if ($u !== null) {
                    $out[] = ['used', Usage::fromClaude($u)];
                }
                $out[] = ['stop', self::claudeReason(Field::str($c, 'stop_reason', 'end_turn'))];
        }
    }

    /**
     * @param bool $whole false với sự kiện mở đầu của một khối, tham số của nó đến sau từng đoạn
     */
    private static function block(mixed $b, bool $whole, array &$out): void
    {
        switch (Field::str($b, 'type')) {
            case 'text':
                self::say($out, Field::str($b, 'text'));
                break;
            case 'thinking':
                self::say($out, Field::str($b, 'thinking'), true);
                break;
            case 'tool_use':
                $out[] = ['call', Field::str($b, 'id'), Field::str($b, 'name')];
                if ($whole and Field::has($b, 'input')) {
                    $out[] = ['args', Field::encode($b->input)];
                }
        }
    }

    private static function gemini(mixed $c, array &$out): void
    {
        $out[] = ['start', Field::str($c, 'responseId')];
        $u = Field::get($c, 'usageMetadata');
        if ($u !== null) {
            $out[] = ['used', new Usage(
                Field::count($u, 'promptTokenCount') + Field::count($u, 'toolUsePromptTokenCount'),
                Field::count($u, 'candidatesTokenCount') + Field::count($u, 'thoughtsTokenCount'),
                Field::count($u, 'cachedContentTokenCount')
            )];
        }
        $one = Field::items($c, 'candidates')[0] ?? null;
        if ($one === null) {
            return;
        }
        foreach (Field::items(Field::get($one, 'content'), 'parts') as $p) {
            self::say($out, Field::str($p, 'text'), Field::bool($p, 'thought'));
            $f = Field::get($p, 'functionCall');
            if ($f !== null) {
                $out[] = ['call', Field::str($f, 'id'), Field::str($f, 'name')];
                $out[] = ['args', Field::has($f, 'args') ? Field::encode($f->args) : '{}'];
            }
            $i = Field::get($p, 'inlineData');
            if ($i !== null) {
                $out[] = ['text', '![image](data:' . Field::str($i, 'mimeType', 'image/png') . ';base64,' . Field::str($i, 'data') . ')'];
            }
        }
        $why = Field::str($one, 'finishReason');
        if ($why !== '') {
            $out[] = ['stop', match ($why) {
                'STOP' => 'stop',
                'MAX_TOKENS' => 'length',
                default => 'content_filter'
            }];
        }
    }
}
