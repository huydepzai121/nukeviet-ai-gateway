<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Console;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}


use NukeViet\Module\aigateway\Gateway\Kernel;
use NukeViet\Module\aigateway\Relay\Ask;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Field;
use NukeViet\Module\aigateway\Relay\Flight;
use NukeViet\Module\aigateway\Relay\Hear;
use NukeViet\Module\aigateway\Relay\Relay;
use NukeViet\Module\aigateway\Relay\Token;
use NukeViet\Module\aigateway\Relay\Voice;

/**
 * Hỏi thử một kênh vài token
 */
final class ChannelTest
{
    public int $ms = 0;
    public int $status = 0;
    public string $reply = '';

    public function __construct(private Core $core)
    {
    }

    /**
     * Đường dẫn để thử một model, hoặc lý do không thử được. Không chọn endpoint thì tên model quyết định
     *
     * @return array{0: string, 1: string}
     */
    private static function path(string $kind, string $model): array
    {
        $low = strtolower($model);
        $embeds = str_contains($low, 'embed') || str_starts_with($model, 'm3e') || str_contains($model, 'bge-');

        return match ($kind) {
            '' => match (true) {
                str_contains($low, 'codex') => ['/v1/responses', ''],
                $embeds => ['/v1/embeddings', ''],
                str_contains($low, 'rerank') => ['', 'Reranking models cannot be tested yet'],
                default => ['/v1/chat/completions', '']
            },
            'openai' => ['/v1/chat/completions', ''],
            'openai-response' => ['/v1/responses', ''],
            'anthropic' => ['/v1/messages', ''],
            'gemini' => ['/v1beta/models/' . $model . ':generateContent', ''],
            'embeddings' => ['/v1/embeddings', ''],
            default => ['', 'This endpoint cannot be tested yet']
        };
    }

    private static function body(string $path, string $model, bool $stream): array
    {
        $says = [['role' => 'user', 'content' => 'hi']];
        $flows = $stream ? ['stream' => true] : [];
        // Model suy luận của OpenAI gọi giới hạn bằng tên khác
        $limit = preg_match('/^(o1|o3|o4|gpt-5)/', $model) ? 'max_completion_tokens' : 'max_tokens';

        return match ($path) {
            '/v1/embeddings' => ['model' => $model, 'input' => ['hello world']],
            '/v1/responses' => ['model' => $model, 'input' => $says] + $flows,
            '/v1/messages' => ['model' => $model, 'max_tokens' => 16, 'messages' => $says] + $flows,
            '/v1/chat/completions' => ['model' => $model, 'messages' => $says, $limit => str_contains($model, 'gemini') ? 3000 : (str_contains($model, 'thinking') ? 50 : 16)] + $flows,
            default => ['contents' => [['role' => 'user', 'parts' => [['text' => 'hi']]]], 'generationConfig' => ['maxOutputTokens' => 3000]]
        };
    }

    /**
     * @param string $asked Model muốn thử, trống là model thử của kênh hoặc model đầu tiên
     * @return string Lý do kênh không đạt, rỗng khi đạt. ms là 0 khi chưa hỏi được
     */
    public function run(Channel $c, string $asked = '', string $kind = '', bool $stream = false): string
    {
        [$this->ms, $this->status, $this->reply] = [0, 0, ''];
        $listed = array_filter(Channel::csv($c->models), fn ($m) => !str_ends_with($m, '*'));
        $model = $asked ?: ((string) $c->testModel ?: (string) reset($listed));
        if ($model === '') {
            return 'The channel has no model to test with';
        }
        if (!$c->isUsable()) {
            return 'Channels of this type cannot be tested yet';
        }
        [$path, $why] = self::path($kind, $model);
        if ($why !== '') {
            return $why;
        }
        $from = microtime(true);
        if (!$c->isPlain()) {
            $format = ['/v1/messages' => 'anthropic', '/v1/responses' => 'responses', '/v1/chat/completions' => 'openai'][$path] ?? '';
            if ($format === '') {
                return 'Channels of this type cannot be tested on this endpoint yet';
            }
            $why = (new Kernel($this->core->sql->db(), $this->core))->probe($c, $model, $format);
            $this->ms = max((int) ((microtime(true) - $from) * 1000), 1);
            $this->status = $why === '' ? 200 : (preg_match('/\(status (\d+)\)$/', $why, $m) ? (int) $m[1] : 502);
            $this->reply = Field::encode(['error' => ['message' => $why]]);

            return $why;
        }
        if (($path === '/v1/embeddings' and !$c->speaksOpenai() and $c->speech() !== Ask::GEMINI) or ($path === '/v1/responses' and !$c->speaksOpenai())) {
            return 'Channels of this type cannot be tested on this endpoint yet';
        }
        $stream = $stream && $path !== '/v1/embeddings';
        $body = self::body($path, $model, $stream);
        $raw = Field::encode($body);
        $way = Relay::speechOf($path);
        $flight = new Flight($this->core, new Token(), $way, $path, $model, '', Core::requestId(), $raw, json_decode($raw));
        $flight->isTest = true;
        $flight->stream = $stream;
        $flight->rest = [$c];
        $why = $flight->fly();
        if ($why !== '') {
            return $why;
        }
        $this->ms = max((int) ((microtime(true) - $from) * 1000), 1);
        [$this->status, $this->reply] = [$flight->status, $flight->kept];

        return self::problem($flight, $path);
    }

    private static function problem(Flight $f, string $path): string
    {
        $reply = $f->kept;
        if ($f->status !== 200) {
            $why = Voice::failure($reply);

            return $why === '' ? 'The channel answered with status ' . $f->status : $why . ' (status ' . $f->status . ')';
        }
        if ($path === '/v1/embeddings') {
            return str_contains($reply, '"embedding') ? '' : 'The channel answered, but not with embeddings';
        }
        if ($path === '/v1/responses') {
            return str_contains($reply, '"output"') ? '' : 'The channel answered, but not with a response';
        }
        $says = fn (string $json, array $kinds) => (bool) array_filter(Hear::pieces($f->heard, $json), fn ($p) => in_array($p[0], $kinds, true));
        foreach ($f->stream ? explode("\n", $reply) : [] as $line) {
            if (str_starts_with($line, 'data:') and $says(trim(substr($line, 5)), ['stop', 'text', 'thought'])) {
                return '';
            }
        }

        return $says($reply, ['stop']) ? '' : 'The channel answered, but not with a chat completion';
    }

    /**
     * Ghi lại kết quả, và tắt hoặc bật kênh theo cài đặt
     *
     * @param string|null $mode Cách thử theo lịch, null khi quản trị bấm nút thử
     * @return string fine, bad, off, on
     */
    public function file(Channel $c, string $problem, ?string $mode): string
    {
        $table = $this->core->table . '_channels';
        $this->core->sql->exec('UPDATE ' . $table . ' SET test_time=?, response_time=? WHERE id=?', [time(), $this->ms, $c->id]);
        if ($mode === null) {
            return $problem === '' ? 'fine' : 'bad';
        }
        $status = fn () => (int) $this->core->sql->val('SELECT status FROM ' . $table . ' WHERE id=?', [$c->id]);
        $mayBan = $mode !== 'passive_recovery';
        $was = $status();
        if ($problem !== '') {
            $mayBan && $this->core->channels->ban($c->id, $this->status, $this->reply);

            return $was === Channel::ENABLED && $status() !== Channel::ENABLED ? 'off' : 'bad';
        }
        $o = $this->core->options;
        if ($was === Channel::AUTO_OFF) {
            if ($o->on('AutomaticEnableChannelEnabled') and $this->core->sql->exec('UPDATE ' . $table . ' SET status=1 WHERE id=? AND status=3', [$c->id])) {
                $this->core->tell('channel_on', ['id' => $c->id]);

                return 'on';
            }

            return 'fine';
        }
        $most = $o->int('ChannelDisableThreshold');
        if ($mayBan and $most > 0 and $this->ms > $most * 1000 and $o->on('AutomaticDisableChannelEnabled')
            and $this->core->sql->exec('UPDATE ' . $table . ' SET status=3 WHERE id=? AND auto_ban=1 AND status=1', [$c->id])) {
            $this->core->tell('channel_off', ['id' => $c->id, 'why' => sprintf('The answer took %.6f seconds, more than the limit of %d', $this->ms / 1000, $most)]);

            return 'off';
        }

        return 'fine';
    }
}
