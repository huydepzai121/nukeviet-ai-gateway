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
 * Yêu cầu chat ở ba định dạng mà ứng dụng và nhà cung cấp dùng: OpenAI chat completions, Claude messages và
 * Gemini generateContent. Đọc yêu cầu vào lớp này rồi viết lại theo định dạng khác.
 *
 * Mỗi phần của một lượt nói là một mảng: ['text', chữ], ['image', mime, base64], ['url', địa chỉ ảnh],
 * ['call', id, tên, tham số dạng JSON], ['answer', id, tên, kết quả]
 */
final class Ask
{
    public const OPENAI = 'openai';
    public const CLAUDE = 'claude';
    public const GEMINI = 'gemini';

    private const HARMS = ['HARM_CATEGORY_HARASSMENT', 'HARM_CATEGORY_HATE_SPEECH', 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'HARM_CATEGORY_DANGEROUS_CONTENT'];

    public string $system = '';
    /** @var array<int, array{model: bool, parts: array}> */
    public array $turns = [];
    /** @var array<int, array{name: string, about: string, schema: mixed}> */
    public array $tools = [];
    /** auto, none, any, =tên cho đúng một công cụ, hoặc rỗng khi người gọi không nói */
    public string $choice = '';
    public int $maxTokens = 0;
    public ?float $temperature = null;
    public ?float $topP = null;
    public array $stops = [];
    public Intent $think;
    /** Lý do yêu cầu không chuyển tiếp được, hoặc rỗng */
    public string $problem = '';

    public function __construct()
    {
        $this->think = new Intent();
    }

    /**
     * Tên mà nhật ký gọi một định dạng
     */
    public static function label(string $way): string
    {
        return match ($way) {
            self::CLAUDE => 'Claude Messages',
            self::GEMINI => 'Google Gemini',
            default => 'OpenAI Compatible'
        };
    }

    /**
     * @throws BadBody
     */
    public static function read(string $way, string $body): self
    {
        $c = Field::object($body);
        $a = new self();
        match ($way) {
            self::CLAUDE => $a->readClaude($c),
            self::GEMINI => $a->readGemini($c),
            default => $a->readChat($c)
        };

        return $a;
    }

    public function write(string $way, Manner $m): string
    {
        return Field::encode(match ($way) {
            self::CLAUDE => $this->writeClaude($m),
            self::GEMINI => $this->writeGemini($m),
            default => $this->writeChat($m)
        });
    }

    private static function line(string $to, string $text): string
    {
        return $text === '' ? $to : ($to === '' ? $text : $to . "\n" . $text);
    }

    /**
     * Nối vào lượt trước khi cùng một bên nói, vì Claude và Gemini muốn hai bên luân phiên
     */
    private function add(bool $model, array $parts): void
    {
        if (!$parts) {
            return;
        }
        $n = count($this->turns);
        if ($n > 0 and $this->turns[$n - 1]['model'] === $model) {
            array_push($this->turns[$n - 1]['parts'], ...$parts);
        } else {
            $this->turns[] = ['model' => $model, 'parts' => $parts];
        }
    }

    /**
     * Tên của lần gọi công cụ mang mã $id
     */
    private function callName(string $id): string
    {
        foreach ($this->turns as $t) {
            foreach ($t['parts'] as $p) {
                if ($p[0] === 'call' and $p[1] === $id) {
                    return $p[2];
                }
            }
        }

        return '';
    }

    /**
     * Đối tượng trong chuỗi JSON, đối tượng rỗng khi không phải
     */
    public static function objectOrEmpty(string $raw): \stdClass
    {
        $value = json_decode($raw);

        return $value instanceof \stdClass ? $value : new \stdClass();
    }

    private static function image(string $url): array
    {
        if (preg_match('/^data:([^;]*);base64,/', $url, $m)) {
            return ['image', $m[1], substr($url, strlen($m[0]))];
        }

        return ['url', $url];
    }

    private static function stops(mixed $c, string $name): array
    {
        $list = Field::get($c, $name);
        if (is_string($list)) {
            return [$list];
        }
        $out = Field::items($c, $name);
        foreach ($out as $one) {
            if (!is_string($one)) {
                throw new BadBody($name);
            }
        }

        return $out;
    }

    /**
     * Chữ của một nội dung là chuỗi hoặc danh sách các phần
     */
    private static function text(mixed $c): string
    {
        if (is_string($c) or $c === null) {
            return (string) $c;
        }
        if (is_array($c)) {
            $out = '';
            foreach ($c as $p) {
                $out = self::line($out, Field::str($p, 'text'));
            }

            return $out;
        }

        return Field::encode($c);
    }

    private static function chatParts(mixed $c): array
    {
        if (!is_array($c)) {
            $text = self::text($c);

            return $text === '' ? [] : [['text', $text]];
        }
        $out = [];
        foreach ($c as $p) {
            if (Field::str($p, 'type', 'text') === 'image_url') {
                $holder = Field::get($p, 'image_url') ?? throw new BadBody('image_url');
                $out[] = self::image(is_string($holder) ? $holder : Field::str($holder, 'url'));
            } elseif (($text = Field::str($p, 'text')) !== '') {
                $out[] = ['text', $text];
            }
        }

        return $out;
    }

    private function readChat(\stdClass $c): void
    {
        $this->maxTokens = Field::int($c, 'max_completion_tokens', Field::int($c, 'max_tokens'));
        $this->temperature = Field::num($c, 'temperature');
        $this->topP = Field::num($c, 'top_p');
        $this->stops = self::stops($c, 'stop');
        $this->think = Intent::fromChat($c, $this->problem);
        if (!Field::has($c, 'messages')) {
            throw new BadBody('messages');
        }
        foreach (Field::items($c, 'messages') as $m) {
            $role = Field::str($m, 'role', 'user');
            $content = Field::get($m, 'content');
            if ($role === 'system' or $role === 'developer') {
                $this->system = self::line($this->system, self::text($content));
            } elseif ($role === 'tool' or $role === 'function') {
                $id = Field::str($m, 'tool_call_id');
                $this->add(false, [['answer', $id, $this->callName($id) ?: Field::str($m, 'name', 'tool'), self::text($content)]]);
            } else {
                $parts = self::chatParts($content);
                foreach (Field::items($m, 'tool_calls') as $one) {
                    $f = Field::get($one, 'function') ?? throw new BadBody('function');
                    $raw = trim(Field::str($f, 'arguments'));
                    $parts[] = ['call', Field::str($one, 'id'), Field::str($f, 'name'), json_decode($raw) instanceof \stdClass ? $raw : '{}'];
                }
                $this->add($role === 'assistant', $parts);
            }
        }
        foreach (Field::items($c, 'tools') as $t) {
            $f = Field::get($t, 'function');
            if ($f !== null) {
                $this->tools[] = ['name' => Field::str($f, 'name'), 'about' => Field::str($f, 'description'), 'schema' => Field::get($f, 'parameters')];
            }
        }
        $t = Field::get($c, 'tool_choice');
        if (is_string($t)) {
            $this->choice = $t === 'required' ? 'any' : $t;
        } elseif ($t !== null) {
            $this->choice = '=' . Field::str(Field::get($t, 'function') ?? throw new BadBody('tool_choice'), 'name');
        }
    }

    private function readClaude(\stdClass $c): void
    {
        $this->maxTokens = Field::int($c, 'max_tokens');
        $this->temperature = Field::num($c, 'temperature');
        $this->topP = Field::num($c, 'top_p');
        $this->stops = self::stops($c, 'stop_sequences');
        $this->think = Intent::fromClaude($c, $this->problem);
        $this->system = self::text(Field::get($c, 'system'));
        if (!Field::has($c, 'messages')) {
            throw new BadBody('messages');
        }
        foreach (Field::items($c, 'messages') as $m) {
            $content = Field::get($m, 'content') ?? throw new BadBody('content');
            if (is_string($content)) {
                $parts = [['text', $content]];
            } else {
                $parts = [];
                foreach (Field::items($m, 'content') as $p) {
                    $type = Field::str($p, 'type');
                    if ($type === 'text') {
                        $parts[] = ['text', Field::str($p, 'text')];
                    } elseif ($type === 'image') {
                        $from = Field::get($p, 'source') ?? throw new BadBody('source');
                        $parts[] = Field::str($from, 'type') === 'url' ? ['url', Field::str($from, 'url')] : ['image', Field::str($from, 'media_type', 'image/png'), Field::str($from, 'data')];
                    } elseif ($type === 'tool_use') {
                        $parts[] = ['call', Field::str($p, 'id'), Field::str($p, 'name'), Field::has($p, 'input') ? Field::encode($p->input) : '{}'];
                    } elseif ($type === 'tool_result') {
                        $id = Field::str($p, 'tool_use_id');
                        $parts[] = ['answer', $id, $this->callName($id), self::text(Field::get($p, 'content'))];
                    }
                    // Phần suy nghĩ chỉ có nghĩa với chính model đã nghĩ ra nó
                }
            }
            $this->add(Field::str($m, 'role', 'user') === 'assistant', $parts);
        }
        foreach (Field::items($c, 'tools') as $t) {
            if (Field::get($t, 'input_schema') !== null) {
                $this->tools[] = ['name' => Field::str($t, 'name'), 'about' => Field::str($t, 'description'), 'schema' => $t->input_schema];
            }
        }
        $t = Field::get($c, 'tool_choice');
        if ($t !== null) {
            $kind = Field::str($t, 'type', 'auto');
            $this->choice = $kind === 'tool' ? '=' . Field::str($t, 'name') : $kind;
        }
    }

    /**
     * Gemini viết hoa tên kiểu dữ liệu, hai định dạng kia viết thường
     */
    private static function plainSchema(mixed $schema): mixed
    {
        if (is_array($schema)) {
            return array_map(self::plainSchema(...), $schema);
        }
        if ($schema instanceof \stdClass) {
            $out = new \stdClass();
            foreach (get_object_vars($schema) as $name => $value) {
                $out->{$name} = $name === 'type' && in_array($value, ['OBJECT', 'STRING', 'ARRAY', 'INTEGER', 'NUMBER', 'BOOLEAN'], true) ? strtolower($value) : self::plainSchema($value);
            }

            return $out;
        }

        return $schema;
    }

    private function readGemini(\stdClass $c): void
    {
        $this->system = self::text(Field::get(Field::either($c, 'systemInstruction', 'system_instruction'), 'parts'));
        if (!Field::has($c, 'contents')) {
            throw new BadBody('contents');
        }
        $calls = $answers = 0;
        foreach (Field::items($c, 'contents') as $m) {
            $parts = [];
            foreach (Field::items($m, 'parts') as $p) {
                if (Field::bool($p, 'thought')) {
                    continue;
                }
                if (Field::get($p, 'text') !== null) {
                    $parts[] = ['text', Field::str($p, 'text')];
                } elseif (($i = Field::either($p, 'inlineData', 'inline_data')) !== null) {
                    $parts[] = ['image', Field::str($i, 'mimeType', Field::str($i, 'mime_type', 'image/png')), Field::str($i, 'data')];
                } elseif (($i = Field::either($p, 'fileData', 'file_data')) !== null) {
                    $parts[] = ['url', Field::str($i, 'fileUri', Field::str($i, 'file_uri'))];
                } elseif (($f = Field::either($p, 'functionCall', 'function_call')) !== null) {
                    ++$calls;
                    $parts[] = ['call', Field::str($f, 'id', 'call_' . $calls), Field::str($f, 'name'), Field::has($f, 'args') ? Field::encode($f->args) : '{}'];
                } elseif (($f = Field::either($p, 'functionResponse', 'function_response')) !== null) {
                    ++$answers;
                    $parts[] = ['answer', Field::str($f, 'id', 'call_' . $answers), Field::str($f, 'name'), Field::has($f, 'response') ? Field::encode($f->response) : '{}'];
                }
            }
            $this->add(Field::str($m, 'role', 'user') === 'model', $parts);
        }
        $g = Field::either($c, 'generationConfig', 'generation_config');
        if ($g !== null) {
            $this->maxTokens = Field::int($g, 'maxOutputTokens');
            $this->temperature = Field::num($g, 'temperature');
            $this->topP = Field::num($g, 'topP');
            $this->stops = self::stops($g, 'stopSequences');
            $this->think = Intent::fromGemini($g, $this->problem);
        }
        foreach (Field::items($c, 'tools') as $t) {
            foreach (Field::either($t, 'functionDeclarations', 'function_declarations') ?? [] as $f) {
                $schema = Field::get($f, 'parametersJsonSchema') ?? self::plainSchema(Field::get($f, 'parameters'));
                $this->tools[] = ['name' => Field::str($f, 'name'), 'about' => Field::str($f, 'description'), 'schema' => $schema];
            }
        }
        $f = Field::either(Field::either($c, 'toolConfig', 'tool_config'), 'functionCallingConfig', 'function_calling_config');
        $this->choice = strtolower(Field::str($f, 'mode'));
    }

    private function writeChat(Manner $m): array
    {
        $effort = $this->think->asEffort();
        $can = ChatWords::can($m->model, $effort);
        $list = [];
        if ($this->system !== '') {
            $list[] = ['role' => $can['developer'] ? 'developer' : 'system', 'content' => $this->system];
        }
        foreach ($this->turns as $t) {
            $parts = $calls = [];
            $plain = '';
            $pictures = false;
            foreach ($t['parts'] as $p) {
                switch ($p[0]) {
                    case 'text':
                        $plain = self::line($plain, $p[1]);
                        $parts[] = ['type' => 'text', 'text' => $p[1]];
                        break;
                    case 'image':
                    case 'url':
                        $pictures = true;
                        $parts[] = ['type' => 'image_url', 'image_url' => ['url' => $p[0] === 'url' ? $p[1] : 'data:' . $p[1] . ';base64,' . $p[2]]];
                        break;
                    case 'call':
                        $calls[] = ['id' => $p[1], 'type' => 'function', 'function' => ['name' => $p[2], 'arguments' => $p[3]]];
                        break;
                    default:
                        $list[] = ['role' => 'tool', 'tool_call_id' => $p[1], 'content' => $p[3]];
                }
            }
            if ($parts or $calls) {
                $list[] = ['role' => $t['model'] ? 'assistant' : 'user', 'content' => $parts ? ($pictures ? $parts : $plain) : null] + ($calls ? ['tool_calls' => $calls] : []);
            }
        }
        $out = ['model' => $m->model, 'messages' => $list];
        if ($this->maxTokens > 0) {
            $out[$can['newLimit'] ? 'max_completion_tokens' : 'max_tokens'] = $this->maxTokens;
        }
        if ($can['temperature'] and $this->temperature !== null) {
            $out['temperature'] = $this->temperature;
        }
        if ($can['topP'] and $this->topP !== null) {
            $out['top_p'] = $this->topP;
        }
        if ($m->router) {
            $thought = ChatWords::router($this->think);
            if ($thought !== null) {
                $out['reasoning'] = $thought;
            }
        } elseif ($effort !== '') {
            $out['reasoning_effort'] = $effort;
        }
        if ($this->stops) {
            $out['stop'] = $this->stops;
        }
        if ($this->tools) {
            foreach ($this->tools as $t) {
                $out['tools'][] = ['type' => 'function', 'function' => ['name' => $t['name'], 'description' => $t['about'], 'parameters' => $t['schema'] ?? self::anySchema()]];
            }
            if (str_starts_with($this->choice, '=')) {
                $out['tool_choice'] = ['type' => 'function', 'function' => ['name' => substr($this->choice, 1)]];
            } elseif ($this->choice !== '') {
                $out['tool_choice'] = $this->choice === 'any' ? 'required' : ($this->choice === 'none' ? 'none' : 'auto');
            }
        }
        if ($m->stream) {
            $out['stream'] = true;
            $out['stream_options'] = ['include_usage' => true];
        }

        return $out;
    }

    private static function anySchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass()];
    }

    private function writeClaude(Manner $m): array
    {
        $list = [];
        if (!$this->turns or $this->turns[0]['model']) {
            $list[] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => '...']]];
        }
        foreach ($this->turns as $t) {
            $answers = $parts = [];
            foreach ($t['parts'] as $p) {
                switch ($p[0]) {
                    case 'text':
                        if (trim($p[1]) !== '') {
                            $parts[] = ['type' => 'text', 'text' => $p[1]];
                        }
                        break;
                    case 'image':
                        $parts[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $p[1], 'data' => $p[2]]];
                        break;
                    case 'url':
                        $parts[] = ['type' => 'image', 'source' => ['type' => 'url', 'url' => $p[1]]];
                        break;
                    case 'call':
                        $parts[] = ['type' => 'tool_use', 'id' => $p[1], 'name' => $p[2], 'input' => self::objectOrEmpty($p[3])];
                        break;
                    default:
                        $answers[] = ['type' => 'tool_result', 'tool_use_id' => $p[1], 'content' => $p[3]];
                }
            }
            // Claude muốn kết quả công cụ đứng trước mọi thứ khác mà người dùng nói
            if ($answers or $parts) {
                $list[] = ['role' => $t['model'] ? 'assistant' : 'user', 'content' => [...$answers, ...$parts]];
            }
        }
        $chosen = $this->maxTokens > 0;
        $thought = ClaudeWords::thought($m->model, $this->think, $chosen ? $this->maxTokens : $m->claudeMax, $chosen, $m->share);
        $out = ['model' => $m->model, 'max_tokens' => $thought['most'], 'messages' => $list];
        if ($this->system !== '') {
            $out['system'] = $this->system;
        }
        if ($thought['thinking'] !== null) {
            $out['thinking'] = $thought['thinking'];
        }
        if ($thought['effort'] !== '') {
            $out['output_config'] = ['effort' => $thought['effort']];
        }
        if (!$thought['strict']) {
            // OpenAI cho tới 2, Claude chỉ tới 1. Các model Claude mới chỉ nhận một trong hai cài đặt
            if (!$thought['narrow'] and $this->temperature !== null) {
                $out['temperature'] = min($this->temperature, 1.0);
            } elseif ($this->topP !== null and (!$thought['narrow'] or ($this->topP >= 0.95 and $this->topP <= 1.0))) {
                $out['top_p'] = $this->topP;
            }
        }
        if ($this->stops) {
            $out['stop_sequences'] = $this->stops;
        }
        if ($this->tools) {
            foreach ($this->tools as $t) {
                $out['tools'][] = ['name' => $t['name'], 'description' => $t['about'], 'input_schema' => $t['schema'] ?? self::anySchema()];
            }
            if (str_starts_with($this->choice, '=')) {
                $out['tool_choice'] = ['type' => 'tool', 'name' => substr($this->choice, 1)];
            } elseif ($this->choice !== '') {
                $out['tool_choice'] = ['type' => $this->choice];
            }
        }
        if ($m->stream) {
            $out['stream'] = true;
        }

        return $out;
    }

    /**
     * Giá trị của $key trong một bảng chữ, hoặc của default, hoặc $fallback
     */
    public static function picked(array $map, string $key, string $fallback): string
    {
        $value = $map[$key] ?? ($map['default'] ?? $fallback);

        return is_string($value) ? $value : $fallback;
    }

    private function writeGemini(Manner $m): array
    {
        $list = [];
        foreach ($this->turns as $t) {
            $parts = [];
            foreach ($t['parts'] as $p) {
                $parts[] = match ($p[0]) {
                    'text' => ['text' => $p[1]],
                    'image' => ['inlineData' => ['mimeType' => $p[1], 'data' => $p[2]]],
                    'url' => ['fileData' => ['mimeType' => self::mimeOf($p[1]), 'fileUri' => $p[1]]],
                    'call' => ['functionCall' => ['name' => $p[2], 'args' => self::objectOrEmpty($p[3])]] + ($m->signCalls ? ['thoughtSignature' => 'context_engineering_is_the_way_to_go'] : []),
                    default => ['functionResponse' => ($m->keepAnswerIds ? ['id' => $p[1]] : []) + ['name' => $p[2], 'response' => get_object_vars(self::objectOrEmpty($p[3])) ? self::objectOrEmpty($p[3]) : ['result' => $p[3]]]]
                };
            }
            $list[] = ['role' => $t['model'] ? 'model' : 'user', 'parts' => $parts];
        }
        $config = [];
        if ($this->maxTokens > 0) {
            $config['maxOutputTokens'] = $this->maxTokens;
        }
        if ($this->temperature !== null) {
            $config['temperature'] = $this->temperature;
        }
        if ($this->topP !== null) {
            $config['topP'] = $this->topP;
        }
        if ($this->stops) {
            $config['stopSequences'] = $this->stops;
        }
        if ($m->pictures) {
            $config['responseModalities'] = ['TEXT', 'IMAGE'];
        }
        $thought = GeminiWords::thought($m->model, $this->think, $this->maxTokens, $m->share);
        if ($thought !== null) {
            $config['thinkingConfig'] = $thought;
        }
        $guards = [];
        foreach (self::HARMS as $h) {
            $guards[] = ['category' => $h, 'threshold' => self::picked($m->safety, $h, 'OFF')];
        }
        $out = ['contents' => $list, 'safetySettings' => $guards, 'generationConfig' => (object) $config];
        if ($this->system !== '') {
            $out['systemInstruction'] = ['parts' => [['text' => $this->system]]];
        }
        if ($this->tools) {
            $tools = [];
            foreach ($this->tools as $t) {
                $tools[] = ['name' => $t['name'], 'description' => $t['about']] + ($t['schema'] === null ? [] : ['parametersJsonSchema' => $t['schema']]);
            }
            $out['tools'] = [['functionDeclarations' => $tools]];
            if (str_starts_with($this->choice, '=')) {
                $out['toolConfig'] = ['functionCallingConfig' => ['mode' => 'ANY', 'allowedFunctionNames' => [substr($this->choice, 1)]]];
            } elseif ($this->choice !== '') {
                $out['toolConfig'] = ['functionCallingConfig' => ['mode' => $this->choice === 'any' ? 'ANY' : ($this->choice === 'none' ? 'NONE' : 'AUTO')]];
            }
        }

        return $out;
    }

    /**
     * Loại ảnh đoán theo đuôi của địa chỉ
     */
    private static function mimeOf(string $url): string
    {
        return match (strtolower(pathinfo(explode('?', $url, 2)[0], PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/jpeg'
        };
    }
}
