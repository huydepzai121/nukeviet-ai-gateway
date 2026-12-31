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

use NukeViet\Module\aigateway\Js\Tree;
use NukeViet\Module\aigateway\Js\Unfit;
use NukeViet\Module\aigateway\Relay\Ask;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Field;

/**
 * Các mục của danh sách sẽ làm gì với một yêu cầu, không gửi đi đâu cả
 */
final class DryRun
{
    private static function canonical(string $name): string
    {
        return implode('-', array_map(fn (string $p) => ucfirst(strtolower($p)), explode('-', $name)));
    }

    /**
     * @param Sieve[] $list
     */
    public static function run(Core $core, array $list, Sift $ask, ?Channel $channel, ?string $reply): array
    {
        $s = new Sieves($core, $list);
        $named = ($core->names->split($ask->model)[1] ?? null)?->asEffort() ?? '';
        $before = $named ?: Weigh::effort($ask->format, $ask->body);
        $effort = '';
        $stop = null;
        try {
            foreach ([['ingress', false], ['request', false], ['ingress', true], ['outbound', false], ['egress', false]] as [$stage, $late]) {
                [$ask->stage, $ask->late, $ask->summary, $ask->effort] = [$stage, $late, null, ''];
                if ($channel !== null and ($stage !== 'ingress' or $late)) {
                    [$ask->channelId, $ask->channelType, $ask->bound] = [$channel->id, $channel->type, Sieve::bound($channel->setting)];
                }
                if ($stage === 'request') {
                    $ask->effort = $named ?: Weigh::effort($ask->format, $ask->body);
                    $ask->summary = Weigh::summary($ask->body, $ask->effort);
                }
                $effort = $s->run($ask) ?: $effort;
            }
        } catch (Stopped $e) {
            $stop = $e;
        }
        $answer = [];
        if ($reply !== null) {
            $answer = ['reply' => null];
            if ($stop === null) {
                [$text, $halted] = [$reply, null];
                [$ask->stage, $ask->summary] = ['reply', null];
                if ($s->listen($ask, false)) {
                    $whole = $s->ear->all(self::answer($ask->format, $ask->model, $reply));
                    $x = $s->ear->stop;
                    if ($x !== null) {
                        $x->failed ? $stop = $x : $halted = $x->shown();
                        $text = $s->ear->atStop;
                    }
                    $whole === null || $text = self::textOf($ask->format, $whole);
                    $s->closeEar();
                }
                $answer = ['reply' => ['text' => $text, 'stopped' => $halted]];
            }
        }
        $heads = array_column($ask->heads, 1, 0);
        $set = [];
        foreach (array_filter($heads, 'is_string') as $name => $value) {
            $set[self::canonical((string) $name)] = $value;
        }

        return [
            'rejected' => $stop !== null && !$stop->failed ? $stop->shown() : null, 'failed' => $stop?->failed ? $stop->shown() : null, 'steps' => $s->steps, 'record' => $s->publicRecord(), 'body' => json_decode($ask->body),
            'headers' => ['set' => (object) $set, 'remove' => array_map(fn ($n) => self::canonical((string) $n), array_keys(array_filter($heads, 'is_null')))]
        ] + ($effort === '' ? [] : ['reasoning_effort' => $effort]) + ['reasoning_effort_before' => $before] + $answer;
    }

    /**
     * Một câu trả lời chứa đoạn chữ này, theo định dạng của bên gọi
     */
    private static function answer(string $format, string $model, string $text): string
    {
        return Field::encode(match ($format) {
            'openai' => ['id' => 'chatcmpl-dry-run', 'object' => 'chat.completion', 'created' => 0, 'model' => $model, 'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $text], 'finish_reason' => 'stop']]],
            'openai_responses' => ['id' => 'resp_dry_run', 'object' => 'response', 'status' => 'completed', 'model' => $model, 'output' => [['type' => 'message', 'id' => 'msg_dry_run', 'status' => 'completed', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text, 'annotations' => []]]]]],
            Ask::CLAUDE => ['id' => 'msg_dry_run', 'type' => 'message', 'role' => 'assistant', 'model' => $model, 'content' => [['type' => 'text', 'text' => $text]], 'stop_reason' => 'end_turn'],
            Ask::GEMINI => ['candidates' => [['index' => 0, 'content' => ['role' => 'model', 'parts' => [['text' => $text]]], 'finishReason' => 'STOP']], 'modelVersion' => $model],
            default => new \stdClass()
        });
    }

    private static function textOf(string $format, string $body): string
    {
        $path = match ($format) {
            'openai' => 'choices.0.message.content',
            'openai_responses' => 'output.0.content.0.text',
            Ask::CLAUDE => 'content.0.text',
            default => 'candidates.0.content.parts.0.text'
        };
        try {
            return Tree::read($body)->dig($path)?->shown() ?? '';
        } catch (Unfit) {
            return '';
        }
    }
}
