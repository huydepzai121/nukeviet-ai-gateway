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

use NukeViet\Module\aigateway\Gateway\Modality;
use NukeViet\Module\aigateway\Gateway\TokenSaver;
use NukeViet\Module\aigateway\Sieves\Sieve;
use NukeViet\Module\aigateway\Sieves\Sieves;
use NukeViet\Module\aigateway\Sieves\Sift;
use NukeViet\Module\aigateway\Sieves\Stopped;
use NukeViet\Module\aigateway\Sieves\Weigh;

/**
 * Một yêu cầu trên đường đi: hỏi kênh, kênh hỏng thì sang kênh khác, dịch câu trả lời cho bên gọi và ghi lại mức dùng
 */
final class Flight
{
    /** Giữ luồng im lặng khỏi bị ngắt. Dòng bắt đầu bằng dấu hai chấm là lời ghi chú với mọi client */
    private const PING = ": PING\n\n";
    /** Câu trả lời không theo luồng lớn hơn mức này vẫn đi qua nhưng không đọc được mức dùng */
    private const MAX_KEPT = 33554432;
    private const MAX_FAILURE = 65536;

    public string $username = '';
    public string $ownGroup = '';
    public bool $stream = false;
    public string $beta = '';
    public string $session = '';
    public int $guess = 0;
    /** @var Channel[] Các kênh chưa hỏi, ưu tiên cao trước */
    public array $rest = [];
    /** @var array<int, array{0: string, 1: Channel[]}> Các nhóm đi tiếp khi nhóm này hỏng */
    public array $later = [];
    /** Còn được hỏi bao nhiêu kênh nữa */
    public int $tries = 1;
    public string $retryOn = '';
    /** Thử kênh từ console: câu trả lời được xét, không chuyển đi và không tính tiền */
    public bool $isTest = false;
    public Hold $hold;
    public Voice $voice;
    public bool $savers = true;
    /** @var array<string, string> Header của bên gọi, tên viết thường */
    public array $asked = [];
    /** Các plugin xét yêu cầu và câu trả lời, null khi site không dùng */
    public ?Sieves $sieves = null;

    /** Các kênh đã hỏi */
    public array $tried = [];
    public ?Channel $channel = null;
    public string $heard;
    public int $status = 0;
    /** Câu trả lời đã đọc: thân câu báo lỗi, hoặc cả câu trả lời khi thử kênh */
    public string $kept = '';
    public int $events = 0;
    public float $startedAt;
    private float $firstAt = 0.0;
    private string $pending = '';
    private bool $between = false;
    private bool $sent = false;
    private float $lastOut = 0.0;
    private bool $hungUp = false;
    private string $type = '';
    /** Câu trả lời đang chờ plugin đọc xong */
    private bool $waits = false;
    private string $whole = '';

    public function __construct(private Core $core, public Token $token, public string $way, public string $path, public string $model, public string $group, public string $rid, private string $raw, private \stdClass $body)
    {
        $this->startedAt = microtime(true);
        $this->heard = $way;
        $this->hold = new Hold();
        $this->voice = new Voice($way, false, $model);
    }

    /**
     * Cuộc gọi tới kênh $c
     *
     * @return Call|string Lý do khi không gọi được
     */
    private function callTo(Channel $c): Call|string
    {
        $origin = $c->origin();
        if ($origin === '') {
            return 'Channel #' . $c->id . ' has no base URL';
        }
        $to = $c->speech();
        if ($to === null) {
            return 'Channels of this type are not supported yet';
        }
        $key = trim($c->key);
        if (!Call::clean($key)) {
            return 'Channel #' . $c->id . ' has an invalid key';
        }
        $o = $this->core->options;
        $model = $c->mapped($this->model, $this->core->names);
        $c->extras()->asked = $this->asked;
        $asSent = $this->token->id > 0 && $to === $this->way && ($o->on('global.pass_through_request_enabled') || $c->extras()->untouched);
        $manner = Bodies::manner($this->core, $to, $model, $this->stream);
        $manner->router = $c->type === Channel::OPENROUTER;
        // Kênh biết model bằng tên khác thì tên mà bên gọi dùng cũng tính
        if (!$manner->think->isStrong() and $model !== $this->model) {
            $manner->think = $this->core->names->split($this->model)[1] ?? $manner->think;
        }
        $effort = $this->newEffort($c, $model);
        if ($effort !== '') {
            $manner->think = Intent::ofEffort($effort);
            $manner->think->named = true;
        }
        $problem = '';
        $seal = fn (Call $call) => $this->sifted($this->dressed($call, $c, $to, $asSent), $c, $manner->model, $to, $asSent);
        if ($to === Ask::OPENAI and $this->way === Ask::OPENAI) {
            if ($asSent) {
                $text = $this->raw;
            } elseif ($this->path === '/v1/chat/completions' or $this->path === '/v1/responses') {
                $text = Bodies::reasoned($this->body, $this->path, $manner, $c->type, $problem);
                if ($problem !== '') {
                    return $problem;
                }
            } else {
                $manner->model = $model;
                $text = Bodies::renamed($this->body, $model, $this->stream && str_ends_with($this->path, '/completions'), $this->token->id === 0);
            }

            return $seal((new Call($c->address($this->path, $manner->model), $text))->with('Authorization', 'Bearer ' . $key));
        }
        if ($this->path === '/v1/embeddings') {
            // Chỉ embeddings của Gemini hỏi được bằng lời của OpenAI
            $text = Embed::request($this->raw, $model, $problem);
            if ($problem !== '') {
                return $problem;
            }

            return $seal((new Call($origin . '/' . Ask::picked($o->json('gemini.version_settings'), $model, 'v1beta') . '/models/' . $model . ':batchEmbedContents', $text))->with('x-goog-api-key', $key));
        }
        if ($to !== $this->way) {
            $ask = Ask::read($this->way, $this->raw);
            if ($ask->problem !== '') {
                return $ask->problem;
            }
            $ask->think = $ask->think->withName($manner->think);
            // Model tự nghĩ không cần nhắc được thay bằng model phải nhắc
            $ask->think = match ($this->way) {
                Ask::CLAUDE => ClaudeWords::like($this->model, $ask->think),
                Ask::GEMINI => GeminiWords::like($this->model, $ask->think),
                default => $ask->think
            };
            $text = $ask->write($to, $manner);
        } elseif ($asSent) {
            $text = $this->raw;
        } else {
            $text = $to === Ask::CLAUDE ? Bodies::claude($this->body, $manner) : Bodies::gemini($this->body, $this->raw, $manner);
        }
        if ($to === Ask::OPENAI) {
            return $seal((new Call($c->address('/v1/chat/completions', $manner->model), $text))->with('Authorization', 'Bearer ' . $key));
        }
        if ($to === Ask::GEMINI) {
            $action = $this->stream ? 'streamGenerateContent?alt=sse' : 'generateContent';

            return $seal((new Call($origin . '/' . Ask::picked($o->json('gemini.version_settings'), $manner->model, 'v1beta') . '/models/' . $manner->model . ':' . $action, $text))->with('x-goog-api-key', $key));
        }
        $call = (new Call($origin . '/v1/messages', $text))->with('anthropic-version', '2023-06-01')->with('x-api-key', $key);
        if ($this->beta !== '') {
            if (!Call::clean($this->beta)) {
                return 'Invalid anthropic-beta header';
            }
            $call->with('anthropic-beta', $this->beta);
        }
        foreach ((array) ($o->json('claude.model_headers_settings')[$this->model] ?? []) as $name => $values) {
            // Gộp với giá trị của bên gọi, không lặp
            $parts = Channel::csv(implode(',', [$call->headers[$name] ?? '', ...array_filter((array) $values, 'is_string')]));
            if ($parts and preg_match('/^[A-Za-z0-9-]+$/', (string) $name) and Call::clean(implode(',', $parts))) {
                $call->with((string) $name, implode(',', $parts));
            }
        }

        return $seal($call);
    }

    /**
     * Header riêng của kênh và các cách tiết kiệm token của site
     */
    private function dressed(Call $call, Channel $c, string $to, bool $asSent): Call
    {
        foreach (json_decode((string) ($c->legacy['extra_headers'] ?? ''), true) ?: [] as $name => $value) {
            if (is_scalar($value) and preg_match('/^[A-Za-z0-9-]+$/', (string) $name) and Call::clean((string) $value)) {
                $call->with((string) $name, (string) $value);
            }
        }
        if ($c->type === 1 and Call::clean((string) $c->organization)) {
            $call->with('OpenAI-Organization', (string) $c->organization);
        }
        if (!$asSent and !$this->isTest and $to !== Ask::GEMINI and $this->path !== '/v1/embeddings' and $this->path !== '/v1/completions' and $this->path !== '/v1/moderations') {
            $format = $to === Ask::CLAUDE ? 'anthropic' : ($this->path === '/v1/responses' ? 'responses' : 'openai');
            // Model không đọc được ảnh, âm thanh hoặc tệp thì nhận một dòng chữ thay cho phần đó
            $call->body = Modality::strip($call->body, $format, $c->mapped($this->model, $this->core->names))[1] ?? $call->body;
            $call->body = TokenSaver::apply($call->body, $format, $this->core->config, $this->savers);
        }
        if (!$asSent) {
            $call->body = $c->extras()->prompted($call->body, self::format($to, $to === $this->way ? $this->path : ''));
        }

        return $call;
    }

    /**
     * Những gì plugin được biết về yêu cầu này trên đường tới kênh $c
     */
    private function sift(Channel $c, string $model, string $stage, string $format, string $body): Sift
    {
        $ask = new Sift($format, $this->path, $this->model, $body);
        [$ask->stage, $ask->upstream, $ask->base, $ask->group] = [$stage, $model, $this->core->names->base($this->model), $this->group];
        [$ask->userid, $ask->username, $ask->tokenId, $ask->tokenName] = [$this->token->userid, $this->username, $this->token->id, $this->token->id > 0 ? $this->token->name : ''];
        [$ask->channelId, $ask->channelType, $ask->bound, $ask->attempt] = [$c->id, $c->type, Sieve::bound($c->setting), count($this->tried)];

        return $ask;
    }

    /**
     * Tên định dạng theo cách plugin gọi
     */
    public static function format(string $way, string $path): string
    {
        return $way !== Ask::OPENAI ? $way : (['/v1/responses' => 'openai_responses', '/v1/embeddings' => 'embedding'][$path] ?? 'openai');
    }

    /**
     * Mức suy nghĩ mà plugin chọn, rỗng khi không đổi
     */
    private function newEffort(Channel $c, string $model): string
    {
        if (!$this->sieves?->all) {
            return '';
        }
        $format = self::format($this->way, $this->path);
        $ask = $this->sift($c, $model, 'request', $format, $this->raw);
        if (!$this->sieves->inScope($ask)) {
            return '';
        }
        $ask->effort = ($this->core->names->split($this->model)[1] ?? null)?->asEffort() ?: Weigh::effort($format, $this->raw);
        $ask->summary = Weigh::summary($this->raw, $ask->effort);

        return $this->sieves->run($ask);
    }

    /**
     * Cho plugin xét phần sắp gửi đi. Plugin từ chối thì cả yêu cầu dừng, không thử kênh khác
     *
     * @throws Stopped
     */
    private function sifted(Call $call, Channel $c, string $model, string $to, bool $asSent): Call
    {
        $ask = $this->sift($c, $model, 'ingress', self::format($to, $to === $this->way ? $this->path : ''), $call->body);
        foreach (['ingress', 'outbound', 'egress'] as $stage) {
            [$ask->stage, $ask->late] = [$stage, $stage === 'ingress'];
            $this->sieves?->run($ask);
        }
        $put = function (array $heads) use ($call) {
            foreach ($heads as [$name, $value]) {
                $value === null ? $call->without($name) : $call->without($name)->with($name, $value);
            }
        };
        $call->body = $ask->body;
        $put($ask->heads);
        // Ý của riêng kênh đặt sau, nên thắng ý chung của site
        $call->via($c);
        if (!$asSent) {
            [$call->body, $heads] = $c->extras()->override($ask);
            $put($heads);
        }

        return $call;
    }

    /**
     * Cho các plugin đọc câu trả lời bắt đầu nghe kênh $c
     */
    private function lendEar(Channel $c): void
    {
        if ($this->sieves?->all) {
            $this->sieves->closeEar();
            if ($this->way !== Ask::OPENAI or in_array($this->path, ['/v1/chat/completions', '/v1/responses'], true)) {
                $this->sieves->listen($this->sift($c, $c->mapped($this->model, $this->core->names), 'reply', self::format($this->way, $this->path), ''), $this->stream);
            }
        }
    }

    private function mayGoOn(): bool
    {
        return ($this->tries > 0 && $this->rest) || $this->later;
    }

    /**
     * Chọn kênh tiếp theo và soạn cuộc gọi
     *
     * @return Call|string Lý do kênh cuối cùng không dùng được
     */
    private function nextCall(): Call|string
    {
        $why = 'No channel left to ask';
        while (true) {
            if ($this->tries <= 0 or !$this->rest) {
                if (!$this->later) {
                    return $why;
                }
                [$this->group, $this->rest] = array_shift($this->later);
                $this->tries = 1 + $this->core->options->int('RetryTimes');
                continue;
            }
            --$this->tries;
            [$c] = array_splice($this->rest, Channels::choose($this->rest), 1);
            $call = $this->callTo($c);
            if ($call instanceof Call) {
                $this->channel = $c;
                $this->heard = (string) $c->speech();
                $this->tried[] = $c->id;
                $this->lendEar($c);

                return $call;
            }
            $why = $call;
        }
    }

    /**
     * Hỏi các kênh tới khi có câu trả lời gửi đi được
     *
     * @return string Lý do chưa kênh nào được hỏi, rỗng khi đã trả lời bên gọi
     * @throws Stopped
     */
    public function fly(): string
    {
        $call = $this->nextCall();
        if (is_string($call)) {
            return $call;
        }
        while (true) {
            $final = $this->ask($call);
            if ($final) {
                return '';
            }
            [$failed, $group, $status, $reply] = [$this->channel, $this->group, $this->status, $this->kept];
            if (Violation::in($reply)) {
                $this->deliver($status, $reply);

                return '';
            }
            try {
                $next = $this->nextCall();
            } catch (Stopped $e) {
                $next = $e->told(false);
            }
            if (is_string($next)) {
                $this->channel = $failed;
                $this->group = $group;
                $this->deliver($status, $reply);

                return '';
            }
            $this->noteFailure($failed, $group, $status, $reply);
            $call = $next;
        }
    }

    /**
     * Gọi một kênh
     *
     * @return bool true khi câu trả lời đã tới bên gọi, false khi còn giữ lại để thử kênh khác
     */
    private function ask(Call $call): bool
    {
        [$this->status, $this->kept, $this->pending, $this->type, $this->whole] = [0, '', '', '', ''];
        $this->events = 0;
        $back = null;
        $headers = [];
        $seconds = (int) ($this->channel->legacy['timeout'] ?? 0);
        $ch = $call->handle(10, $this->isTest ? 120 : $seconds);
        // Kênh không nói gì trong thời gian dài coi như đã chết
        curl_setopt_array($ch, [CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 600, CURLOPT_BUFFERSIZE => 16384, CURLOPT_NOPROGRESS => false]);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $line) use (&$headers) {
            if (preg_match('#^HTTP/[\d.]+\s+(\d{3})#', $line, $m)) {
                $this->status = $this->channel->extras()->code((int) $m[1]);
                $headers = [];
            } elseif (($at = strpos($line, ':')) !== false) {
                $headers[strtolower(trim(substr($line, 0, $at)))] = trim(substr($line, $at + 1));
            }

            return strlen($line);
        });
        $judge = function () use (&$back, &$headers) {
            if ($back === null) {
                $back = $this->keepsBack();
                $this->type = $headers['content-type'] ?? '';
                $this->waits = !$back && !$this->stream && $this->status === 200 && $this->sieves?->ear !== null;
                $back || $this->waits || $this->open($headers);
            }

            return $back;
        };
        $first = null;
        $code = 0;
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use ($judge, &$back, &$first, &$code) {
            if ($back === null and $this->stream and $this->status === 200 and !$this->isTest) {
                // Giữ sự kiện đầu của luồng: lỗi báo ngay ở đó thì bên gọi chưa nhận gì, còn sang kênh khác hoặc trả mã lỗi được
                $first .= $chunk;
                if (strlen($first) < self::MAX_FAILURE and !preg_match('/\r?\n\r?\n/', ltrim($first))) {
                    return strlen($chunk);
                }
                $code = self::brokenStart($first);
                if ($code > 0) {
                    $code = $this->channel->extras()->code($code);
                    [$this->status, $this->kept] = [$code, self::firstData($first)];
                    $back = $this->keepsBack();
                    $back || $this->deliver($code, $this->kept);

                    return 0;
                }
                $judge();
                $this->out($this->said($first, false));

                return strlen($chunk);
            }
            if ($judge()) {
                $this->kept .= $chunk;

                return strlen($this->kept) >= self::MAX_FAILURE && !$this->isTest ? 0 : strlen($chunk);
            }
            $this->out($this->said($chunk, false));
            if (connection_aborted()) {
                $this->hungUp = true;

                return 0;
            }

            return strlen($chunk);
        });
        $every = $this->pingSeconds();
        // Bên gọi bỏ đi trước khi có câu trả lời thì không cần chờ nữa
        curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, fn () => connection_aborted() && ($this->hungUp = true) ? 1 : 0);
        $errno = $every > 0 ? $this->listen($ch, $every) : Pool::exec($ch);
        curl_close($ch);
        if ($back === null and $first !== null and !$this->hungUp) {
            // Luồng kết thúc khi chưa đủ một sự kiện
            $judge();
            $this->out($this->said($first, false));
        }
        if ($back === null and $errno !== 0 and !$this->hungUp) {
            // Không mở được kết nối, hoặc đứt trước khi có chữ nào
            $slow = $errno === CURLE_OPERATION_TIMEDOUT;
            $this->status = $slow ? 504 : 502;
            $this->kept = Field::encode(['type' => 'error', 'error' => ['code' => 'do_request_failed', 'message' => $slow ? 'The channel did not answer in time' : 'The channel could not be reached', 'type' => 'new_api_error']]);
            if (!$this->isTest and !($this->mayGoOn() and Core::codeIn($this->retryOn, $this->status))) {
                $this->deliver($this->status, $this->kept);

                return true;
            }

            return $this->isTest;
        }
        if ($back === null and $this->hungUp) {
            return true;
        }
        if ($judge()) {
            return $this->isTest;
        }
        if ($code > 0) {
            return true;
        }
        $this->out($this->said('', true));

        return true;
    }

    /**
     * Nghe một kênh, giữa các sự kiện im lặng đủ lâu thì gửi ping để kết nối của bên gọi không bị cắt
     *
     * @param int $every Số giây im lặng
     * @return int Mã lỗi của curl
     */
    private function listen(\CurlHandle $ch, int $every): int
    {
        $errno = 0;
        $group = curl_multi_init();
        curl_multi_add_handle($group, $ch);
        do {
            curl_multi_exec($group, $running);
            while ($told = curl_multi_info_read($group)) {
                $errno = $told['result'];
            }
            if ($this->sent and $this->between and microtime(true) - $this->lastOut >= $every) {
                $this->out(self::PING);
            }
            $running && curl_multi_select($group, 0.1);
        } while ($running);
        curl_multi_remove_handle($group, $ch);
        curl_multi_close($group);

        return $errno;
    }

    /**
     * Phần data của sự kiện đầu tiên trong luồng
     */
    private static function firstData(string $text): string
    {
        return preg_match('/^data:[ \t]*(\{.*)$/m', $text, $m) ? rtrim($m[1]) : '';
    }

    /**
     * Mã lỗi khi luồng mở đầu bằng câu báo lỗi, 0 khi không phải
     */
    private static function brokenStart(string $text): int
    {
        $json = json_decode(self::firstData($text), true);
        if (!is_array($json) or (empty($json['error']) and !in_array($json['type'] ?? '', ['error', 'response.failed'], true))) {
            return 0;
        }

        return str_contains((string) json_encode($json['error'] ?? $json), 'invalid_request') ? 400 : 500;
    }

    /**
     * Câu trả lời này chưa được tới bên gọi: đang thử kênh, hoặc là lỗi mà kênh khác có thể gỡ
     */
    private function keepsBack(): bool
    {
        return $this->isTest || ($this->mayGoOn() && Core::codeIn($this->retryOn, $this->status));
    }

    private function pingSeconds(): int
    {
        $o = $this->core->options;
        // Như bản gốc, client của chính Gemini không nhận ping
        if ($this->isTest or !$this->stream or $this->way === Ask::GEMINI or !$o->on('general_setting.ping_interval_enabled')) {
            return 0;
        }

        return min(max($o->int('general_setting.ping_interval_seconds'), 1), 3600);
    }

    /**
     * Gửi mã trạng thái và header
     */
    private function open(array $headers, int $status = 0): void
    {
        if ($this->sent) {
            return;
        }
        $this->sent = true;
        http_response_code($status ?: $this->status);
        $translated = $this->heard !== $this->way;
        header('Content-Type: ' . ($translated || $this->type === '' ? ($this->stream && $this->status === 200 ? 'text/event-stream' : 'application/json; charset=utf-8') : str_replace(["\r", "\n"], '', $this->type)));
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no');
        header('X-Oneapi-Request-Id: ' . $this->rid);
        foreach ($headers as $name => $value) {
            if ($name === 'retry-after' or str_starts_with($name, 'x-ratelimit-') or str_starts_with($name, 'anthropic-ratelimit-') or $name === 'x-request-id' or $name === 'request-id') {
                header($name . ': ' . str_replace(["\r", "\n"], '', $value));
            }
        }
    }

    private function out(string $text): void
    {
        $this->lastOut = microtime(true);
        if ($text !== '') {
            echo $text;
            flush();
        }
    }

    /**
     * Trả cho bên gọi một câu đã giữ lại
     */
    private function deliver(int $status, string $reply): void
    {
        $this->status = $status;
        $this->pending = $this->kept = '';
        $this->type = 'application/json; charset=utf-8';
        $this->open([]);
        $this->out($this->take($reply, true));
    }

    /**
     * Phần bên gọi nhận được, sau khi các plugin đọc câu trả lời
     */
    private function said(string $chunk, bool $done): string
    {
        $text = $this->take($chunk, $done);
        $ear = $this->sieves?->ear;
        if ($ear === null or $this->status !== 200) {
            return $text;
        }
        if ($this->stream) {
            return $ear->flow($text, $done, $this->way, $this->rid);
        }
        // Câu trả lời trọn vẹn được đọc xong mới tới bên gọi
        $this->whole .= $text;
        if (!$done) {
            return '';
        }
        $text = $ear->all($this->whole);
        [$this->whole, $this->waits] = ['', false];
        $this->type = 'application/json; charset=utf-8';
        $this->open([], $ear->stop?->status() ?? 200);

        return $text ?? $ear->stop->answer($this->way, true, $this->rid);
    }

    /**
     * Nhận một mẩu của kênh: dịch nếu cần và đọc mức dùng khi nó đi qua
     */
    private function take(string $chunk, bool $done): string
    {
        if (!$done and $chunk === self::PING) {
            return $this->between ? $chunk : '';
        }
        if ($this->firstAt === 0.0 and $chunk !== '') {
            $this->firstAt = microtime(true);
        }
        $same = $this->heard === $this->way;
        $out = $same ? $chunk : '';
        if ($chunk !== '') {
            $this->between = !$same || str_ends_with($chunk, "\n\n") || str_ends_with($chunk, "\r\n\r\n");
        }
        if (strlen($this->pending) + strlen($chunk) <= self::MAX_KEPT) {
            $this->pending .= $chunk;
        }
        if ($this->status !== 200) {
            if ($done) {
                $this->kept = $this->pending;
                if (!$same) {
                    $out .= Voice::error($this->way, $this->status, 'upstream_error', Voice::failure($this->pending) ?: 'The upstream answered with status ' . $this->status);
                }
            }

            return $out;
        }
        if (!$this->stream) {
            if ($done) {
                $out .= $this->hear($this->pending);
                $this->pending = '';
                if (!$same and $this->path !== '/v1/embeddings') {
                    $out .= $this->voice->finish();
                }
            }

            return $out;
        }
        $lines = explode("\n", $this->pending);
        $this->pending = $done ? '' : (string) array_pop($lines);
        foreach ($lines as $line) {
            if (str_starts_with($line, 'data:') and strlen($line) > 5) {
                ++$this->events;
                $out .= $this->hear(substr($line, 5));
            }
        }
        if ($done and !$same) {
            $out .= $this->voice->finish();
        }

        return $out;
    }

    /**
     * Đọc một sự kiện hoặc cả câu trả lời, nói lại cho bên gọi dùng định dạng khác
     */
    private function hear(string $json): string
    {
        if ($this->path === '/v1/embeddings' and $this->heard === Ask::GEMINI) {
            return Embed::reply($json, $this->model, $this->guess, $this->voice->usage);
        }
        if ($this->heard === Ask::OPENAI and $this->way === Ask::OPENAI) {
            $used = Usage::fromOpenai(json_decode($json));
            $used === null || $this->voice->usage->grow($used);

            return '';
        }
        $pieces = Hear::pieces($this->heard, $json);
        if ($this->heard !== $this->way) {
            return $this->voice->say($pieces);
        }
        foreach ($pieces as $p) {
            $p[0] === 'used' && $this->voice->usage->grow($p[1]);
        }

        return '';
    }

    /**
     * Ghi lại kênh vừa hỏng khi yêu cầu đi tiếp sang kênh khác
     */
    private function noteFailure(Channel $failed, string $group, int $status, string $reply): void
    {
        $this->core->channels->ban($failed->id, $status, $reply);
        $this->core->books->write([
            'userid' => $this->token->userid, 'type' => Books::ERROR, 'content' => 'The upstream answered with status ' . $status . '; another channel was asked',
            'username' => $this->username, 'token_name' => $this->token->name, 'model_name' => $this->model, 'use_time' => (int) (microtime(true) - $this->startedAt),
            'is_stream' => $this->stream, 'channel_id' => $failed->id, 'token_id' => $this->token->id, 'grp' => $group, 'ip' => $this->core->ip, 'request_id' => $this->rid,
            'other' => ['admin_info' => ['use_channel' => array_map('strval', array_slice($this->tried, 0, -1))], 'request_path' => $this->path]
        ]);
    }

    /**
     * Tính tiền cho người dùng, khóa và kênh rồi ghi nhật ký, tất cả trong một giao dịch
     */
    public function settle(): void
    {
        $core = $this->core;
        $ended = microtime(true);
        $price = $core->prices->find($this->model) ?? Price::unknown();
        // Bên gọi bỏ đi trước khi kênh trả lời thì không tính tiền
        $ok = $this->status === 200;
        $usage = $this->voice->usage;
        $silent = $this->stream && $usage->prompt + $usage->completion === 0 && $this->events > 0;
        if ($silent) {
            // Luồng kết thúc mà không báo mức dùng, ví dụ vì bên gọi bỏ đi
            $usage = new Usage($this->guess, $this->events);
        }
        $special = $core->groups->special($this->ownGroup, $this->group);
        $factor = $special ?? $core->groups->factor($this->group);
        $fine = !$ok && Violation::in($this->kept);
        // Luồng tắt mà không nói gì, và kênh được đặt không tính tiền những lần như vậy
        $mute = $this->stream && $this->events === 0 && $usage->completion === 0 && $this->channel->extras()->freeEmpty;
        $quota = $ok ? ($mute ? 0 : $price->quota($usage, $factor)) : ($fine ? Violation::fee($core, $factor) : 0);
        $ok || $core->channels->ban($this->channel->id, $this->status, $this->kept);
        $ms = fn (float $at) => (int) (($at - $this->startedAt) * 1000);
        $first = $this->stream && $this->firstAt > 0 ? $ms($this->firstAt) : -1;
        $hold = $this->hold;
        [$forAdmin, $forOwner] = $this->sieves?->logFields() ?? [[], []];
        $other = fn (int $moved) => [
            'admin_info' => ['usage_billing_path' => $silent ? 'local' : 'upstream', 'use_channel' => array_map('strval', $this->tried)] + $forAdmin] + $forOwner + [
            'request_conversion' => $this->heard === $this->way ? [Ask::label($this->way)] : [Ask::label($this->way), Ask::label($this->heard)]
        ] + ($this->heard === Ask::CLAUDE ? ['claude' => true] : []) + $hold->about($moved) + [
            'cache_ratio' => $price->cache, 'cache_tokens' => $usage->cached, 'completion_ratio' => $price->completion, 'frt' => $first >= 0 ? $first : -1000,
            'group_ratio' => $factor, 'model_price' => $price->perCall, 'model_ratio' => $price->model, 'request_path' => $this->path, 'user_group_ratio' => $special ?? -1
        ] + Books::cacheFacts($usage, $price, $this->heard === Ask::CLAUDE);
        $moved = 0;
        $core->sql->atomic(function () use ($core, $ok, $fine, $quota, $factor, $usage, $other, $ended, &$moved) {
            $moved = $core->funds->settle($this->hold, $this->token->userid, $this->token->id, $quota, $this->rid, $ok ? 1 : 0);
            if ($ok) {
                $core->sql->exec('UPDATE ' . $core->table . '_relay_hits SET ok=1 WHERE userid=? AND ok=0 ORDER BY id DESC LIMIT 1', [$this->token->userid]);
            }
            $quota > 0 && $core->sql->exec('UPDATE ' . $core->table . '_channels SET used_quota=used_quota+? WHERE id=?', [$quota, $this->channel->id]);
            if (!$ok or $core->options->on('LogConsumeEnabled')) {
                $row = [
                    'userid' => $this->token->userid, 'type' => $ok ? Books::CONSUME : Books::ERROR, 'content' => $ok ? '' : 'The upstream answered with status ' . $this->status,
                    'username' => $this->username, 'token_name' => $this->token->name, 'model_name' => $this->model, 'quota' => $fine ? 0 : $quota, 'prompt_tokens' => $usage->prompt,
                    'completion_tokens' => $usage->completion, 'use_time' => (int) ($ended - $this->startedAt), 'is_stream' => $this->stream, 'channel_id' => $this->channel->id,
                    'token_id' => $this->token->id, 'grp' => $this->group, 'ip' => $core->ip, 'request_id' => $this->rid, 'other' => $other($moved)
                ];
                $core->books->write($row);
                $fine && $quota > 0 && Violation::note($core, $row, $quota, $factor);
            }
        });
        $core->billing->settleIfDue($this->token->userid);
        $core->notices->low($this->token->userid, $hold, $moved, $quota);
        if ($ok) {
            Affinity::bind($core, $this->session, $this->tried[0], $this->channel->id);
        }
        $core->books->health($this->model, $this->group, $this->status, $ms($ended), $first, $usage->completion);
    }
}
