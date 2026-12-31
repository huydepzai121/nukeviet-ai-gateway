<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Console\Member;
use NukeViet\Module\aigateway\Gateway\Bedrock\EventStreamDecoder;
use NukeViet\Module\aigateway\Gateway\Bedrock\SigV4;
use NukeViet\Module\aigateway\Gateway\Convert\AnthropicToOpenaiStream;
use NukeViet\Module\aigateway\Gateway\Convert\ChatToResponsesStream;
use NukeViet\Module\aigateway\Gateway\Convert\Gemini;
use NukeViet\Module\aigateway\Gateway\Convert\Ollama;
use NukeViet\Module\aigateway\Gateway\Convert\OpenaiToAnthropicStream;
use NukeViet\Module\aigateway\Gateway\Convert\Requests;
use NukeViet\Module\aigateway\Gateway\Convert\Responses;
use NukeViet\Module\aigateway\Gateway\Convert\ResponsesReplies;
use NukeViet\Module\aigateway\Gateway\Convert\ResponsesRequests;
use NukeViet\Module\aigateway\Gateway\Convert\ResponsesToChatStream;
use NukeViet\Module\aigateway\Gateway\Convert\Usage;
use NukeViet\Module\aigateway\Gateway\Media\Endpoints;
use NukeViet\Module\aigateway\Relay\Ask;
use NukeViet\Module\aigateway\Relay\Bodies;
use NukeViet\Module\aigateway\Relay\Books;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Hold;
use NukeViet\Module\aigateway\Relay\Price;
use NukeViet\Module\aigateway\Relay\Refused;
use NukeViet\Module\aigateway\Relay\Relay;
use NukeViet\Module\aigateway\Relay\Token;
use NukeViet\Module\aigateway\Relay\Violation;
use NukeViet\Module\aigateway\Shared\Billing;
use NukeViet\Module\aigateway\Shared\Combos;
use NukeViet\Module\aigateway\Shared\Keys;
use NukeViet\Module\aigateway\Shared\Pricing;
use NukeViet\Module\aigateway\Shared\ProviderCatalog;
use NukeViet\Module\aigateway\Shared\Topup;
use NukeViet\Module\aigateway\Sieves\Sieve;
use NukeViet\Module\aigateway\Sieves\Sieves;
use NukeViet\Module\aigateway\Sieves\Sift;
use NukeViet\Module\aigateway\Sieves\Stopped;
use NukeViet\Module\aigateway\Sieves\Weigh;
use NukeViet\Module\aigateway\Tasks\Door;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Điểm vào của gateway: định tuyến endpoint, xác thực, gọi upstream, ghi log và trừ tiền
 */
class Kernel
{
    use Endpoints;

    public const DEFAULT_BASE = [
        'openai' => 'https://api.openai.com/v1',
        'anthropic' => 'https://api.anthropic.com',
        'gemini' => 'https://generativelanguage.googleapis.com/v1beta/openai'
    ];

    /** Các đường dẫn mà Relay trả lời theo cách của New API */
    private const RELAYED = ['v1/messages', 'v1/chat/completions', 'v1/completions', 'v1/responses', 'v1/embeddings', 'v1/moderations'];

    private $db;
    private $crypt;
    private string $table;
    private array $config;
    private array $headers;
    private Output $out;
    private Limiter $limiter;
    private Router $router;
    private Billing $billing;
    /** @var \NukeViet\Core\Request|null */
    private $request;
    private int $attempts = 0;
    private ?array $lastUpstream = null;

    /**
     * Yêu cầu suy nghĩ ghi trong tên model, dạng "model(high)"
     */
    private ?array $thinking = null;

    /**
     * Client gọi /v1/responses/compact
     */
    private bool $compact = false;

    /**
     * Request đã đổi về Chat Completions của client Gemini, Ollama
     */
    private ?array $converted = null;

    /**
     * Tiền đang giữ trước cho request này, null khi chưa giữ hoặc đã tính xong
     */
    private ?Hold $hold = null;
    private ?array $holder = null;
    private int $guess = 0;
    private string $rid;
    private string $path = '';
    /** Các plugin xét yêu cầu và câu trả lời, null khi chưa cần */
    private ?Sieves $sieves = null;
    /** Yêu cầu mà các plugin đang xét: key, model, format, stream */
    private array $sifting = [];

    /**
     * Người đang đăng nhập gọi từ sân chơi, null khi gọi bằng khóa
     */
    private ?Member $person = null;

    public function __construct($db, private Core $core, $request = null)
    {
        $this->db = $db;
        $this->crypt = $core->crypt;
        $this->table = $core->table;
        $this->config = $core->config;
        $this->headers = self::requestHeaders();
        $this->out = new Output();
        $this->limiter = new Limiter($db, $core);
        $this->router = new Router($db, $core);
        $this->billing = $core->billing;
        $this->request = $request;
        $this->rid = Core::requestId();
    }

    public static function requestHeaders(): array
    {
        $out = [];
        foreach (getallheaders() as $k => $v) {
            $out[strtolower((string) $k)] = (string) $v;
        }

        return $out;
    }

    /**
     * Trả lời một lượt chat từ sân chơi của console
     */
    public function play(Member $person): void
    {
        $this->person = $person;
        $this->run('v1/chat/completions', 'POST');
    }

    public function run(string $path, string $method): void
    {
        Output::prepare();
        $this->person === null && Output::cors();
        $path = trim($path, '/');
        // Base URL là https://domain/v1 nên client Anthropic gọi /v1/v1/messages: gộp lại thành một /v1
        while (str_starts_with($path, 'v1/v1/') or $path === 'v1/v1') {
            $path = substr($path, 3);
        }
        // Site chưa thêm rule rewrite cho /v1beta vẫn gọi được qua /v1/v1beta
        if (str_starts_with($path, 'v1/v1beta/')) {
            $path = substr($path, 3);
        }
        if (in_array($path, ['v1', 'v1/status', 'v1beta', 'v1beta/status'], true)) {
            $path = 'status';
        } elseif ($path === 'v1/webhook/sepay') {
            $path = 'webhook/sepay';
        }
        $format = str_contains($path, 'messages') && !str_starts_with($path, 'v1beta/') ? 'anthropic' : 'openai';

        try {
            if ($method === 'OPTIONS') {
                http_response_code(204);

                return;
            }
            if ($path === '' or $path === 'status') {
                $this->out->json(200, ['status' => 'ok', 'service' => 'nukeviet-ai-gateway']);

                return;
            }
            if ($path === 'webhook/sepay' and $method === 'POST') {
                $topup = new Topup($this->db, $this->table, $this->config, $this->billing);
                [$code, $body] = $topup->sepayWebhook($this->headers, (string) file_get_contents('php://input'));
                $this->out->json($code, $body);

                return;
            }
            if (empty($this->config['gateway_enabled'])) {
                throw new ApiError(503, 'overloaded_error', 'The gateway is temporarily disabled');
            }
            if (preg_match('#^(models|messages|chat|completions|responses|embeddings|moderations|systemone|images|audio|videos|video|tasks|search|web|api|dashboard)(/|$)#', $path)) {
                $path = 'v1/' . $path;
            }
            $this->path = '/' . $path;
            if ($this->person === null and (new Door($this->core, $this->limiter, $this->headers, (string) ($_SERVER['QUERY_STRING'] ?? ''), $method))->open($this->path)) {
                return;
            }
            if ($method === 'POST' and (in_array($path, self::RELAYED, true) or preg_match('#^v1(beta)?/models/.+:(generateContent|streamGenerateContent)$#', $path)) and $this->relay()) {
                return;
            }
            if (str_starts_with($path, 'v1beta/models')) {
                $this->gemini(trim(substr($path, 13), '/'), $method);
            } elseif ($path === 'v1/api/tags' and $method === 'GET') {
                $this->out->json(200, Ollama::tags($this->visibleModels($this->enter(), '')));
            } elseif ($path === 'v1/models' and $method === 'GET') {
                $this->models('');
            } elseif (preg_match('#^v1/dashboard/billing/(subscription|usage)$#', $path, $m) and $method === 'GET') {
                [$status, $body] = (new Relay($this->core, $this->db, $this->limiter))->billing($this->headers, $m[1] === 'usage');
                $this->out->json($status, $body);
            } elseif ($this->mediaRoute($path, $method)) {
                return;
            } elseif ($method !== 'POST') {
                throw new ApiError(405, 'invalid_request_error', 'Method not allowed');
            } elseif ($path === 'v1/messages') {
                $this->proxy('anthropic');
            } elseif ($path === 'v1/messages/count_tokens') {
                $this->countTokens();
            } elseif ($path === 'v1/chat/completions') {
                $this->proxy('openai');
            } elseif ($path === 'v1/responses') {
                $this->proxy('responses');
            } elseif ($path === 'v1/responses/compact') {
                $this->compact = true;
                $this->proxy('responses');
            } elseif ($path === 'v1/api/chat') {
                $this->ollama();
            } elseif ($path === 'v1/embeddings') {
                $this->embeddings();
            } elseif ($path === 'v1/systemone') {
                $this->systemone();
            } else {
                throw new ApiError(404, 'not_found_error', 'Unknown endpoint: /' . $path);
            }
        } catch (Stopped $e) {
            $key = $this->sifting['key'];
            $this->out->json($e->status(), $e->answer($format === 'anthropic' ? Ask::CLAUDE : Ask::OPENAI, false, $this->rid));
            Relay::noteStop($this->core, $e, $this->sieves, $key['token'], $key['user']->username, $this->sifting['model'], $this->router->groupOf($this->sifting['model']), $this->path, $this->sifting['stream'], $this->rid);
        } catch (ApiError $e) {
            $this->out->error($format, $e->status, $e->type, $e->getMessage());
        } catch (\Throwable $e) {
            trigger_error('AI Gateway: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), E_USER_WARNING);
            $this->out->error($format, 500, 'api_error', 'Internal gateway error');
        } finally {
            $this->giveBack();
            $this->limiter->releaseAll();
            if (random_int(1, 50) === 1) {
                $this->cleanup();
            }
        }
    }

    /**
     * Trả lời theo cách của New API
     *
     * @return bool false khi request cần phần này: combo, danh mục nhà cung cấp, Bedrock, Vertex, Azure
     */
    private function relay(): bool
    {
        return (new Relay($this->core, $this->db, $this->limiter))->handle($this->person === null ? $this->path : Relay::PLAYGROUND, $this->headers, (string) file_get_contents('php://input'), $this->query('key'), $this->person);
    }

    /**
     * Xác thực khóa trong header và lấy các nhóm giá nó được dùng
     *
     * @throws ApiError
     */
    private function enter(): array
    {
        $key = $this->person === null ? $this->limiter->authenticate(Limiter::extractKey($this->headers)) : $this->playerKey($this->person);
        $groups = $this->core->tokens->groupsOf($key['token'], $key['user']);
        if (!$groups) {
            throw new ApiError(503, 'overloaded_error', 'None of the auto groups is open to this user');
        }
        $this->router->useGroups($groups);

        return $key;
    }

    /**
     * Thế chỗ khóa cho lượt gọi từ sân chơi. Relay đã kiểm tra người này được dùng nhóm họ chọn
     */
    private function playerKey(Member $person): array
    {
        $asked = $this->body(false)[0]['group'] ?? '';

        return Limiter::keyOf(Token::playground($person->id, is_string($asked) && $asked !== '' ? $asked : $person->group), $person);
    }

    /**
     * Đọc body JSON của request
     *
     * @throws ApiError
     */
    private function body(bool $strip = true): array
    {
        if ($this->converted !== null) {
            return [$this->converted, Json::encode($this->converted)];
        }
        $raw = (string) file_get_contents('php://input');
        $req = json_decode($raw, true);
        if (!is_array($req)) {
            throw new ApiError(400, 'invalid_request_error', 'Request body must be valid JSON');
        }
        if ($this->person !== null and isset($req['group']) and $strip) {
            // Nhóm giá là của riêng cổng, nhà cung cấp không nhận
            unset($req['group']);
            $raw = Json::encode($req);
        }

        return [$req, $raw];
    }

    /**
     * Cổng chuẩn Gemini: GET /v1beta/models và POST /v1beta/models/{model}:generateContent|streamGenerateContent
     *
     * @throws ApiError
     */
    private function gemini(string $target, string $method): void
    {
        if (Limiter::extractKey($this->headers) === '') {
            // Client Gemini có thể gửi khóa trong ?key=
            $this->headers['x-goog-api-key'] = $this->query('key');
        }
        if ($method === 'GET' and $target === '') {
            $this->out->json(200, Gemini::models($this->visibleModels($this->enter(), '')));

            return;
        }
        if ($method !== 'POST') {
            throw new ApiError(405, 'invalid_request_error', 'Method not allowed');
        }
        [$model, $stream] = Gemini::target($target);
        [$req, $raw] = $this->body();
        if (str_starts_with($model, 'gemini/') and !Pricing::named($this->core, $model) and !isset(Combos::all($this->db, $this->table)[$model])) {
            // 9Router nhận cả tên có tiền tố nhà cung cấp
            $model = substr($model, 7);
        }
        if (Gemini::wantsAudio($req) or Pricing::find($this->core, $model, 'tts') !== null && Pricing::find($this->core, $model) === null) {
            $this->geminiSpeech($model, $req, $raw, $stream);

            return;
        }
        $this->converted = Gemini::toChat($req, $model, $stream);
        $this->out->dialect = new Gemini($model);
        $this->proxy('openai');
    }

    /**
     * Cổng chuẩn Ollama: POST /v1/api/chat
     *
     * @throws ApiError
     */
    private function ollama(): void
    {
        $this->out->dialect = new Ollama('');
        [$req] = $this->body();
        $this->out->dialect = new Ollama(is_string($req['model'] ?? null) ? $req['model'] : '');
        $this->converted = Ollama::toChat($req);
        $this->proxy('openai');
    }

    /**
     * GET /v1/models: theo định dạng Anthropic nếu có header anthropic-version
     */
    private function models(string $kind): void
    {
        $key = $this->enter();
        $list = $this->visibleModels($key, $kind);
        if (isset($this->headers['anthropic-version'])) {
            $data = array_map([self::class, 'anthropicModel'], $list);
            $this->out->json(200, [
                'data' => $data,
                'has_more' => false,
                'first_id' => $data[0]['id'] ?? null,
                'last_id' => empty($data) ? null : $data[count($data) - 1]['id']
            ]);

            return;
        }
        $this->out->json(200, [
            'data' => array_map([self::class, 'openaiModel'], $list),
            'object' => 'list',
            'success' => true
        ]);
    }

    /**
     * POST /v1/messages/count_tokens: chuyển cho upstream Anthropic, không có thì ước lượng
     */
    private function countTokens(): void
    {
        $key = $this->enter();
        [$req, $raw] = $this->body();
        $model = (string) ($req['model'] ?? '');
        $candidates = [];
        foreach (ComboRunner::leaves(Combos::all($this->db, $this->table), $model) as $leaf) {
            $candidates = array_merge($candidates, $this->router->candidates($leaf, 'anthropic', null));
        }
        foreach ($candidates as $up) {
            if ($up['provider'] === 'bedrock' or $up['catalog'] !== '' or $up['api_format'] !== 'anthropic' or !empty($up['_busy'])) {
                continue;
            }
            [$url, $headers] = $this->anthropicTarget($up, false);
            $headers = $this->headed($headers, [[], []], $up);
            $url = preg_replace('#/messages$#', '/messages/count_tokens', $url);
            $res = UpstreamClient::send($url, $headers, Json::patchRaw($raw, ['model' => $up['upstream_model']], ['stream']), 30, null, $up['extras'] ?? null);
            if ($res['status'] === 200) {
                $this->out->json(200, $res['body']);

                return;
            }
            break;
        }
        $text = json_encode([$req['system'] ?? '', $req['messages'] ?? [], $req['tools'] ?? []], JSON_UNESCAPED_UNICODE);
        $this->out->json(200, ['input_tokens' => max(1, (int) ceil(mb_strlen((string) $text) / 3.5))]);
        unset($key);
    }

    /**
     * Sân chơi không có khóa nên phân biệt theo người
     */
    private static function owner(array $key): string
    {
        return $key['id'] ? (string) $key['id'] : 'u' . $key['userid'];
    }

    /**
     * Mã phiên dùng cho sticky session
     */
    private function sessionHash(array $req, array $key, string $model): string
    {
        $candidates = [
            $req['metadata']['user_id'] ?? null,
            $req['prompt_cache_key'] ?? null,
            $req['user'] ?? null,
            $this->headers['session_id'] ?? null,
            $this->headers['x-session-id'] ?? null,
            $req['previous_response_id'] ?? null
        ];
        foreach ($candidates as $c) {
            if (is_string($c) and $c !== '') {
                return sha1(self::owner($key) . '|' . $c);
            }
        }
        // Không có mã phiên: dùng phần đầu hội thoại (system + tin nhắn đầu tiên không đổi giữa các lượt)
        $first = $req['messages'][0] ?? ($req['input'][0] ?? ($req['input'] ?? ''));

        return sha1(self::owner($key) . '|' . $model . '|' . mb_substr(json_encode([$req['system'] ?? '', $first], JSON_UNESCAPED_UNICODE), 0, 4000));
    }

    /**
     * Luồng chính cho /v1/messages, /v1/chat/completions, /v1/responses
     */
    private function proxy(string $clientFormat): void
    {
        $started = microtime(true);
        $errFormat = $clientFormat === 'anthropic' ? 'anthropic' : 'openai';
        $key = $this->enter();
        [$req, $raw] = $this->body();
        $model = trim((string) ($req['model'] ?? ''));
        // "model(mức)": mức suy nghĩ ghi ngay trong tên model
        [$clean, $this->thinking] = Thinking::suffix($model);
        if ($this->thinking !== null) {
            $model = $clean;
            $req['model'] = $model;
            $raw = Json::patchRaw($raw, ['model' => $model]);
        }
        if ($model === '') {
            throw new ApiError(400, 'invalid_request_error', 'Missing "model"');
        }
        if (!Keys::modelAllowed((string) $key['allowed_models'], $model)) {
            throw new ApiError(403, 'permission_error', 'This API key is not allowed to use model ' . $model);
        }
        $combos = Combos::all($this->db, $this->table);
        $isCombo = isset($combos[$model]);
        if (!$isCombo) {
            $this->price($model);
        }
        [$req, $raw] = $this->sift($key, $model, ['anthropic' => Ask::CLAUDE, 'responses' => 'openai_responses'][$clientFormat] ?? 'openai', $req, $raw);
        $pools = CapacityAdapter::pools((string) $this->config['capacity_adapter']);
        $needs = CapacityAdapter::models($pools) === [] ? [] : ComboRunner::requiredCaps($req);
        $this->guess = Bodies::guess(json_decode($raw) ?? new \stdClass());
        $inflight = $this->admit($key, $isCombo ? ComboRunner::leaves($combos, $model) : [$model]);
        $stream = !empty($req['stream']);
        $session = $this->sessionHash($req, $key, $model);
        $this->attempts = 0;
        $this->lastUpstream = null;
        if ($isCombo or !empty($needs)) {
            $runner = new ComboRunner(
                $this->db,
                $this->table,
                $combos,
                (int) $this->config['combo_sticky_limit'],
                function (array $q, string $r, string $m) use ($clientFormat, $session, $inflight) {
                    try {
                        return $this->runModel($clientFormat, $q, $r, $m, $session, $inflight, true);
                    } catch (ApiError $e) {
                        return ComboRunner::fail($e->status, $e->getMessage());
                    }
                },
                fn (array $q, string $r, array $models) => $this->runPanel($clientFormat, $q, $r, $models)
            );
            $runner->withAdapter($pools, fn (string $m): bool => Keys::modelAllowed((string) $key['allowed_models'], $m));
        }
        if ($isCombo) {
            $conversation = SystemOne::sessionId($this->headers, $req);
            $runner->withSmart($conversation === null ? null : self::owner($key) . '|' . $conversation, fn (array $q, array $models, string $m) => $this->chooseModel($q, $models, $m));
            $result = $runner->run($model, $req, $raw);
        } else {
            // Model không đọc được ảnh, PDF... thì chạy các model dự phòng trước, null là không cần
            $result = empty($needs) ? null : $runner->runSolo($model, $needs, $req, $raw);
            $result ??= $this->runModel($clientFormat, $req, $raw, $model, $session, $inflight, false);
        }

        $statusCode = 200;
        if ($result['ok']) {
            if (isset($result['body'])) {
                $this->out->json(200, $result['body']);
            } else {
                $this->out->release();
                $this->out->finish();
            }
        } else {
            $status = (int) $result['status'];
            if (($result['errno'] ?? 0) !== 0 or $status === 0) {
                $status = 502;
            }
            if (!$this->out->started and !empty($result['retry_at'])) {
                header('Retry-After: ' . max(1, (int) $result['retry_at'] - time()));
            }
            $this->out->error($errFormat, $status, $result['type'] ?? self::errorType($status), (string) $result['message']);
            $statusCode = $status;
        }

        $endpoint = $clientFormat === 'anthropic' ? 'messages' : ($clientFormat === 'responses' ? 'responses' : 'chat');
        $this->settle($key, $endpoint, $model, $isCombo, $stream, $started, $result, $statusCode);
        $this->limiter->release($inflight);
    }

    private function siftOf(string $stage, string $format, string $body): Sift
    {
        ['key' => $key, 'model' => $model] = $this->sifting;
        $ask = new Sift($format, $this->path, $model, $body);
        [$ask->stage, $ask->base, $ask->group, $ask->userid, $ask->username] = [$stage, $this->core->names->base($model), $this->router->groupOf($model), (int) $key['userid'], $key['user']->username];
        [$ask->tokenId, $ask->tokenName] = [$key['token']->id, $key['token']->id > 0 ? $key['token']->name : ''];

        return $ask;
    }

    /**
     * Cho các plugin xử lý yêu cầu xét yêu cầu vừa nhận, như Relay làm
     *
     * @return array{0: array, 1: string} Yêu cầu sau khi sửa
     * @throws Stopped
     */
    private function screen(array $key, string $model, string $format, array $req, string $raw): array
    {
        $this->sieves = Sieves::live($this->core);
        $this->sifting = ['key' => $key, 'model' => $model, 'format' => $format, 'stream' => !empty($req['stream'])];
        if (!$this->sieves->all) {
            return [$req, $raw];
        }
        $ask = $this->siftOf('ingress', $format, $raw);
        $this->sieves->run($ask);

        return [json_decode($ask->body, true), $ask->body];
    }

    /**
     * Như screen(), rồi cho plugin chọn mức suy nghĩ và đọc câu trả lời trước khi nó tới client
     *
     * @return array{0: array, 1: string} Yêu cầu sau khi sửa
     * @throws Stopped
     */
    private function sift(array $key, string $model, string $format, array $req, string $raw): array
    {
        [$req, $raw] = $this->screen($key, $model, $format, $req, $raw);
        if (!$this->sieves->all) {
            return [$req, $raw];
        }
        $ask = $this->siftOf('request', $format, $raw);
        $ask->effort = Weigh::effort($format, $raw);
        $ask->summary = Weigh::summary($raw, $ask->effort);
        $effort = $this->sieves->run($ask);
        if ($effort !== '') {
            $this->thinking = Thinking::suffix('m(' . $effort . ')')[1] ?? $this->thinking;
        }
        $this->out->sieves = $this->sieves;
        $this->out->way = $format === Ask::CLAUDE ? Ask::CLAUDE : Ask::OPENAI;
        $this->out->rid = $this->rid;

        return [$req, $raw];
    }

    /**
     * Cho các plugin xét phần sắp gửi tới một upstream, rồi nghe câu trả lời của nó
     *
     * @return array{0: string, 1: array{0: array, 1: array}} Thân yêu cầu, và các header cần đặt hoặc bỏ: theo ý chung của site, rồi theo ý riêng của kênh
     * @throws Stopped
     */
    private function siftOut(string $body, string $upFormat, array $up, bool $stream): array
    {
        $extras = $up['extras'] ?? null;
        if (!$this->sieves?->all and $extras === null) {
            return [$body, [[], []]];
        }
        $channel = $this->core->channels->find((int) $up['id']);
        $ask = $this->siftOf('ingress', ['anthropic' => Ask::CLAUDE, 'responses' => 'openai_responses', 'embedding' => 'embedding'][$upFormat] ?? 'openai', $body);
        [$ask->upstream, $ask->attempt] = [(string) $up['upstream_model'], max($this->attempts - 1, 0)];
        if ($channel !== null) {
            [$ask->channelId, $ask->channelType, $ask->bound] = [$channel->id, $channel->type, Sieve::bound($channel->setting)];
        }
        foreach (['ingress', 'outbound', 'egress'] as $stage) {
            [$ask->stage, $ask->late] = [$stage, $stage === 'ingress'];
            $this->sieves?->run($ask);
        }
        [$body, $heads] = [$ask->body, [$ask->heads, []]];
        if ($extras !== null and !$extras->untouched) {
            $extras->asked = $this->headers;
            [$body, $heads[1]] = $extras->override($ask);
        }
        if (!$this->sieves?->all) {
            return [$body, $heads];
        }
        $ear = clone $ask;
        [$ear->stage, $ear->format, $ear->heads] = ['reply', $this->sifting['format'], []];
        $this->sifting['format'] === 'embedding' || $this->sieves->listen($ear, $stream);

        return [$body, $heads];
    }

    /**
     * Header gửi upstream, sau khi site rồi tới kênh sửa
     *
     * @param array{0: array, 1: array} $heads Như siftOut() trả
     */
    private function headed(array $headers, array $heads, array $up): array
    {
        $headers = self::patched($headers, $heads[0]);
        if (isset($up['extras'])) {
            $up['extras']->asked = $this->headers;
            $headers = $up['extras']->headers($headers, $this->secret((string) $up['api_key']));
        }

        return self::patched($headers, $heads[1]);
    }

    /**
     * @param array<int, array{0: string, 1: string|null}> $heads Tên và giá trị, null là bỏ header
     */
    private static function patched(array $headers, array $heads): array
    {
        foreach ($heads as [$name, $value]) {
            $headers = array_filter($headers, fn ($k) => strcasecmp((string) $k, $name) !== 0, ARRAY_FILTER_USE_KEY);
            $value === null || $headers[$name] = $value;
        }

        return $headers;
    }

    /**
     * Kiểm tra tốc độ, giữ trước tiền và một chỗ trong giới hạn đồng thời
     *
     * @param string[] $models Các model có thể được gọi, giữ theo model đắt nhất
     * @return int Mã chỗ đang giữ
     * @throws ApiError
     */
    private function admit(array $key, array $models): int
    {
        $this->limiter->checkRpm($key);
        $group = $this->router->groupOf($models[0] ?? '');
        $why = $this->core->tokens->overLimit((int) $key['userid'], $group);
        if ($why !== null) {
            throw new ApiError(429, 'rate_limit_error', $why);
        }
        $cost = 0;
        foreach ($models as $m) {
            $price = $this->core->prices->find(Thinking::suffix($m)[0]) ?? Price::unknown();
            $one = $price->estimate($this->guess, $this->core->groups->factorFor($key['user']->group, $this->router->groupOf($m)), $this->core->options->float('quota_setting.pre_consume_multiplier'));
            $cost = max($cost, $one + (int) ($price->unit * Price::QUOTA_PER_UNIT));
        }
        $inflight = $this->limiter->acquire($key);
        try {
            $this->hold = $this->core->funds->setAside($key['user'], $key['token'], $cost, false, $this->rid);
            $this->holder = $key;
        } catch (Refused $e) {
            throw new ApiError($e->status, $e->status === 429 ? 'rate_limit_error' : 'billing_error', $e->getMessage());
        }

        return $inflight;
    }

    /**
     * Trả lại tiền giữ trước khi request không đi tới chỗ tính tiền
     */
    private function giveBack(): void
    {
        if ($this->hold !== null and $this->hold->taken > 0) {
            $this->core->sql->atomic(fn () => $this->core->funds->settle($this->hold, (int) $this->holder['userid'], (int) $this->holder['id'], 0, $this->rid, 0));
        }
        $this->hold = null;
    }

    /**
     * Tính tiền theo model thật sự trả lời (fusion cộng cả hội đồng và giám khảo) rồi ghi nhật ký
     */
    private function settle(array $key, string $endpoint, string $model, bool $isCombo, bool $stream, float $started, array $result, int $statusCode): void
    {
        $core = $this->core;
        $usage = (new Usage())->toArray() + ['units' => 0.0];
        $cost = 0.0;
        $own = $key['user']->group;
        foreach ($result['spent'] ?? [] as $spent) {
            $factor = $core->groups->factorFor($own, $this->router->groupOf((string) ($spent['price']['model'] ?? $model)));
            $cost += Pricing::costUsd($spent['price'], $spent['usage']) * $factor;
            foreach ($spent['usage'] as $k => $v) {
                $usage[$k] += $v;
            }
        }
        // Luồng tắt mà không nói gì, và kênh được đặt không tính tiền những lần như vậy
        $mute = $stream && empty($result['ttft']) && $usage['output'] <= 0 && (($result['upstream'] ?? $this->lastUpstream)['extras'] ?? null)?->freeEmpty;
        $quota = $cost > 0 && !$mute ? max((int) round($cost * Price::QUOTA_PER_UNIT), 1) : 0;
        $fine = !$result['ok'] && Violation::in((string) ($result['message'] ?? ''));
        $up = $result['upstream'] ?? $this->lastUpstream;
        $name = (string) ($result['model'] ?? $model);
        $group = $this->router->groupOf($name);
        $price = $core->prices->find($name) ?? Price::unknown();
        $ttft = (int) ($result['ttft'] ?? 0);
        $first = $ttft > 0 ? max(0, $ttft - (int) round($started * 1000)) : -1;
        $took = (int) round((microtime(true) - $started) * 1000);
        $ok = $result['ok'];
        $channel = (int) ($up['id'] ?? 0);
        $prompt = (int) ($usage['input'] + $usage['cache_read'] + $usage['cache_write']);
        $special = $core->groups->special($own, $group);
        $rate = $special ?? $core->groups->factor($group);
        $fine && $quota = Violation::fee($core, $rate);
        $hold = $this->hold;
        [$forAdmin, $forOwner] = $this->sieves?->logFields() ?? [[], []];
        $other = fn (int $moved) => [
            'admin_info' => ['usage_billing_path' => 'upstream', 'use_channel' => $channel ? [(string) $channel] : []] + $forAdmin
        ] + $forOwner + ($up !== null && $up['api_format'] === 'anthropic' ? ['claude' => true] : []) + $hold->about($moved) + [
            'cache_ratio' => $price->cache, 'cache_tokens' => (int) $usage['cache_read'], 'completion_ratio' => $price->completion, 'frt' => $first >= 0 ? $first : -1000,
            'group_ratio' => $rate, 'model_price' => $price->perCall, 'model_ratio' => $price->model, 'request_path' => $this->path, 'user_group_ratio' => $special ?? -1
        ] + Books::cacheFacts(new \NukeViet\Module\aigateway\Relay\Usage($prompt, 0, 0, (int) $usage['cache_write']), $price, true) + array_filter(['combo' => $isCombo ? $model : '', 'units' => $usage['units'], 'endpoint' => $endpoint])
            + (in_array($up['upstream_model'] ?? '', ['', $name], true) ? [] : ['is_model_mapped' => true, 'upstream_model_name' => $up['upstream_model']]);
        $moved = 0;
        $core->sql->atomic(function () use ($core, $key, $quota, $ok, $fine, $rate, $channel, $name, $usage, $prompt, $took, $stream, $group, $other, $hold, $statusCode, $result, &$moved) {
            $moved = $core->funds->settle($hold, (int) $key['userid'], (int) $key['id'], $quota, $this->rid, $ok ? 1 : 0);
            $this->hold = null;
            if ($ok) {
                $core->sql->exec('UPDATE ' . $this->table . '_relay_hits SET ok=1 WHERE userid=? AND ok=0 ORDER BY id DESC LIMIT 1', [(int) $key['userid']]);
            }
            $quota > 0 && $core->sql->exec('UPDATE ' . $this->table . '_channels SET used_quota=used_quota+? WHERE id=?', [$quota, $channel]);
            if (!$ok or $core->options->on('LogConsumeEnabled')) {
                $row = [
                    'userid' => (int) $key['userid'], 'type' => $ok ? Books::CONSUME : Books::ERROR, 'content' => $ok ? '' : mb_substr('status_code=' . $statusCode . ', ' . $result['message'], 0, 1000),
                    'username' => $key['user']->username, 'token_name' => $key['token']->name, 'model_name' => $name, 'quota' => $fine ? 0 : $quota, 'prompt_tokens' => $prompt,
                    'completion_tokens' => (int) $usage['output'], 'use_time' => intdiv($took, 1000), 'is_stream' => $stream, 'channel_id' => $channel, 'token_id' => (int) $key['id'],
                    'grp' => $group, 'ip' => $core->ip, 'request_id' => $this->rid, 'other' => $other($moved)
                ];
                $core->books->write($row);
                $fine && $quota > 0 && Violation::note($core, $row, $quota, $rate);
            }
        });
        $this->billing->settleIfDue((int) $key['userid']);
        $core->notices->low((int) $key['userid'], $hold, $moved, $quota);
        $core->books->health($name, $group, $statusCode, $took, $stream ? $first : -1, (int) $usage['output']);
    }

    /**
     * Upstream chuẩn OpenAI phục vụ model, dùng cho các endpoint gọi thẳng
     */
    private function openaiSeats(string $model): array
    {
        return array_values(array_filter($this->router->candidates($model, 'openai', null), fn ($up) => $up['api_format'] === 'openai' and $up['provider'] !== 'bedrock'));
    }

    /**
     * URL gốc và header của upstream chuẩn OpenAI
     */
    private function openaiTarget(array $up): array
    {
        $headers = ['Content-Type' => 'application/json'];
        $apiKey = $this->secret((string) $up['api_key']);
        if (GoogleAuth::uses($up)) {
            [$apiKey, $project] = GoogleAuth::token($this->db, $this->table, $this->crypt, $up, $apiKey);
            $up['base_url'] = GoogleAuth::chatBase((string) $up['base_url'], $project);
        }
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        return [rtrim($up['base_url'] ?: (self::DEFAULT_BASE[$up['provider']] ?? self::DEFAULT_BASE['openai']), '/'), $headers + $this->extraHeaders($up)];
    }

    private function sendSystemOne(array $up, string $raw, int $timeout): array
    {
        [$base, $headers] = $this->openaiTarget($up);
        [$url, $name] = SystemOne::target($base, (string) $up['upstream_model']);
        $headers = $this->headed($headers, [[], []], $up);
        $res = UpstreamClient::send($url, $headers, Json::patchRaw($raw, ['model' => $name]), $timeout, null, $up['extras'] ?? null);
        if ($res['errno'] !== 0 or $res['status'] < 200 or $res['status'] >= 300) {
            return $this->failure($res);
        }
        $json = json_decode($res['body']);
        if (!is_object($json)) {
            return ComboRunner::fail(502, 'Upstream returned an invalid response');
        }
        // Cloudflare bọc câu trả lời trong {"result": ...}
        if (isset($json->result->answers) and !isset($json->answers)) {
            $json = $json->result;
        }

        return ['ok' => true, 'status' => 200, 'body' => Json::encode($json), 'json' => json_decode((string) json_encode($json), true)];
    }

    /**
     * Hỏi model định tuyến xem nên dùng model nào trong combo. Mọi lỗi đều trả null để combo chạy theo thứ tự khai báo
     */
    private function chooseModel(array $req, array $models, string $routerModel): ?array
    {
        $question = $routerModel === '' ? null : SystemOne::question($req, $models);
        if ($question === null) {
            return null;
        }
        foreach ($this->openaiSeats($routerModel) as $up) {
            if ($up['_cooling']) {
                continue;
            }
            $res = $this->sendSystemOne($up, Json::encode($question), SystemOne::TIMEOUT);

            return $res['ok'] ? SystemOne::parseAnswer($res['json']) : null;
        }

        return null;
    }

    /**
     * POST /v1/systemone: chuyển thẳng câu hỏi tới model ra quyết định
     *
     * @throws ApiError
     */
    private function systemone(): void
    {
        $started = microtime(true);
        $key = $this->enter();
        [$req, $raw] = $this->body();
        $model = trim((string) ($req['model'] ?? ''));
        if ($model === '') {
            throw new ApiError(400, 'invalid_request_error', 'Missing "model"');
        }
        $error = SystemOne::payloadError($req);
        if ($error !== '') {
            throw new ApiError(400, 'invalid_request_error', $error);
        }
        if (!Keys::modelAllowed((string) $key['allowed_models'], $model)) {
            throw new ApiError(403, 'permission_error', 'This API key is not allowed to use model ' . $model);
        }
        $price = $this->price($model);
        [, $raw] = $this->screen($key, $model, 'openai', $req, $raw);
        $this->direct($key, 'systemone', $model, $price, $this->openaiSeats($model), $started, function (array $up) use ($raw): array {
            $result = $this->sendSystemOne($up, $raw, 60);
            $usage = new Usage();
            $usage->addAnthropic((array) ($result['json']['usage'] ?? []));

            return $result + ['usage' => $usage->toArray()];
        });
    }

    /**
     * POST /v1/embeddings
     *
     * @throws ApiError
     */
    private function embeddings(): void
    {
        $started = microtime(true);
        $key = $this->enter();
        [$req] = $this->body();
        $model = trim((string) ($req['model'] ?? ''));
        if ($model === '') {
            throw new ApiError(400, 'invalid_request_error', 'Missing "model"');
        }
        if (empty($req['input'])) {
            throw new ApiError(400, 'invalid_request_error', 'Missing required field: input');
        }
        if (!is_string($req['input']) and !is_array($req['input'])) {
            throw new ApiError(400, 'invalid_request_error', 'input must be a string or array of strings');
        }
        if (!Keys::modelAllowed((string) $key['allowed_models'], $model)) {
            throw new ApiError(403, 'permission_error', 'This API key is not allowed to use model ' . $model);
        }
        [$req] = $this->screen($key, $model, 'embedding', $req, Json::encode($req));
        $price = $this->price($model);
        $this->direct($key, 'embeddings', $model, $price, $this->router->candidates($model, 'embedding', null), $started, function (array $up) use ($req): array {
            [$base, $headers] = $this->openaiTarget($up);
            $prep = Embeddings::request($up, $base, $headers, $req);
            [$prep['body'], $heads] = $this->siftOut($prep['body'], 'embedding', $up, false);
            $prep['headers'] = $this->headed($prep['headers'], $heads, $up);
            $res = UpstreamClient::send($prep['url'], $prep['headers'], $prep['body'], max(30, (int) $up['timeout']), null, $up['extras'] ?? null);
            if ($res['errno'] !== 0 or $res['status'] < 200 or $res['status'] >= 300) {
                return $this->failure($res);
            }

            return Embeddings::reply($res['body'], $up, $req['input']) ?? ComboRunner::fail(502, 'Upstream returned an invalid response');
        });
    }

    /**
     * Endpoint gọi thẳng: thử lần lượt các upstream, trả kết quả cho client, tính tiền
     *
     * @param callable $call fn(array $up): outcome có body và usage (theo Usage::toArray)
     * @throws ApiError
     */
    private function direct(array $key, string $endpoint, string $model, ?array $price, array $seats, float $started, callable $call): void
    {
        if (empty($seats)) {
            throw new ApiError(404, 'not_found_error', 'No upstream is configured for model ' . $model);
        }
        $inflight = $this->admit($key, [$model]);
        $result = ComboRunner::fail(503, 'All upstreams are unavailable');
        foreach (array_slice($seats, 0, max(1, (int) $this->config['max_attempts'])) as $up) {
            $this->attempts++;
            $this->lastUpstream = $up;
            $this->limiter->setUpstream($inflight, (int) $up['id']);
            $result = $call($up);
            if ($result['ok']) {
                $this->router->markSuccess((int) $up['id']);
                $result += ['model' => $model, 'upstream' => $up, 'spent' => [['price' => $price, 'usage' => $result['usage']]]];
                break;
            }
            if (!Router::retryable($result['status'], $result['errno'] ?? 0, $result['message'])) {
                break;
            }
            $this->router->markFailure((int) $up['id'], $result['status'], $result['message']);
        }
        $status = $result['ok'] ? 200 : ((int) $result['status'] ?: 502);
        if ($result['ok']) {
            $this->out->json(200, $result['body']);
        } else {
            $this->out->error('openai', $status, $result['type'] ?? self::errorType($status), (string) $result['message']);
        }
        $this->settle($key, $endpoint, $model, false, false, $started, $result, $status);
        $this->limiter->release($inflight);
    }

    /**
     * Giá của model, model chưa có giá thì từ chối, trừ khi site bật chế độ tự dùng
     *
     * @param string $kind Loại model trong bảng giá, rỗng là chat và embeddings
     * @throws ApiError
     */
    private function price(string $model, string $kind = ''): ?array
    {
        $price = Pricing::find($this->core, $model, $kind);
        if ($price === null) {
            // Model đã có trong bảng giá nhưng thuộc loại khác thì không coi là model lạ
            if (!$this->core->options->on('SelfUseModeEnabled') or $kind !== '' or Pricing::find($this->core, $model, null) !== null) {
                throw new ApiError(404, 'not_found_error', 'Model ' . $model . ' is not available');
            }
            $price = Price::unknown()->row($model);
        }

        return $price;
    }

    /**
     * Gọi một model, lần lượt qua các upstream phục vụ model đó
     *
     * @param bool $inCombo Trong combo: bỏ qua upstream đang nghỉ và giữ luồng tới khi có nội dung
     * @return array outcome, xem ComboRunner
     * @throws ApiError
     */
    private function runModel(string $clientFormat, array $req, string $raw, string $model, string $session, int $inflight, bool $inCombo): array
    {
        [$clean, $level] = Thinking::suffix($model);
        if ($level !== null) {
            // Thành viên combo có thể ghi kèm mức suy nghĩ riêng
            $outer = $this->thinking;
            $this->thinking = $level;
            try {
                return $this->runModel($clientFormat, $req, $raw, $clean, $session, $inflight, $inCombo);
            } finally {
                $this->thinking = $outer;
            }
        }
        $price = $this->price($model);
        $stream = !empty($req['stream']);
        $candidates = $this->router->candidates($model, $clientFormat, $session);
        if (empty($candidates)) {
            throw new ApiError(404, 'not_found_error', 'No upstream is configured for model ' . $model);
        }
        if ($inCombo) {
            [$candidates, $resting] = self::splitReady($candidates);
            if (empty($candidates)) {
                return $resting;
            }
        }

        $maxAttempts = max(1, (int) $this->config['max_attempts']);
        $last = ComboRunner::fail(503, 'All upstreams are unavailable');
        $queue = array_slice($candidates, 0, $maxAttempts);
        foreach ($queue as $i => $up) {
            $this->attempts++;
            $this->lastUpstream = $up;
            $upId = (int) $up['id'];
            $this->limiter->setUpstream($inflight, $upId);
            try {
                $prep = $this->buildRequest($clientFormat, $req, $raw, $up, $stream);
            } catch (ApiError $e) {
                if ($e->status < 500) {
                    // Lỗi của chính request, không phải của upstream
                    throw $e;
                }
                $this->router->markFailure($upId, 0, $e->getMessage());
                $last = ComboRunner::fail(502, $e->getMessage());
                continue;
            }
            // Còn upstream hoặc model khác sẵn sàng thì chuyển ngay, không thì thử lại chính upstream này
            $again = !$inCombo && !empty($this->config['upstream_retry']) && ($queue[$i + 1]['_cooling'] ?? true);
            for ($tries = 0; ; $tries++) {
                $usage = new Usage();
                if ($stream) {
                    $inCombo && $this->out->hold();
                    $result = $this->runStream($clientFormat, $prep, $up, $model, $req, $usage);
                } else {
                    $result = $this->runPlain($clientFormat, $prep, $model, $usage);
                }
                $wait = ($again and !$result['ok'] and !$this->out->started) ? RetryRules::wait($result, (string) $up['catalog'], $tries) : null;
                if ($wait === null) {
                    break;
                }
                $this->attempts++;
                usleep($wait * 1000);
            }
            if ($result['ok']) {
                $this->router->markSuccess($upId);
                $this->router->stickySet($session, $upId);

                return $result + [
                    'model' => $model,
                    'upstream' => $up,
                    'spent' => [['price' => $price, 'usage' => $usage->toArray()]],
                    'empty' => $stream && $this->out->holding,
                    'finish' => $this->out->heldFinish
                ];
            }
            $this->out->discard();
            $last = $result;
            if ($result['status'] === 401 and GoogleAuth::uses($up)) {
                GoogleAuth::forget($this->db, $this->table, $upId);
            }
            $retry = Router::retryable($result['status'], $result['errno'] ?? 0, $result['message']);
            if ($retry) {
                $this->router->markFailure($upId, $result['status'], $result['message']);
            }
            if ($this->out->started or !$retry) {
                break;
            }
        }

        return $last;
    }

    /**
     * Bỏ các upstream đang nghỉ hoặc hết chỗ
     *
     * @return array [upstream sẵn sàng, outcome lỗi dùng khi không còn upstream nào]
     */
    private static function splitReady(array $candidates): array
    {
        $ready = array_values(array_filter($candidates, fn ($up) => !$up['_cooling']));
        $until = array_filter(array_map(fn ($up) => (int) $up['cooldown_until'], $candidates), fn ($t) => $t > time());

        return [$ready, ComboRunner::fail(503, 'All upstreams of this model are cooling down', empty($until) ? time() + 1 : min($until))];
    }

    /**
     * Hội đồng fusion: hỏi các model cùng lúc, đủ số câu trả lời tối thiểu thì chỉ chờ thêm một khoảng ngắn
     *
     * @param string[] $models
     * @return array outcome theo tên model
     */
    private function runPanel(string $clientFormat, array $req, string $raw, array $models): array
    {
        $seats = [];
        $out = [];
        foreach ($models as $model) {
            try {
                [$name, $level] = Thinking::suffix($model);
                $price = $this->price($name);
                [$ready] = self::splitReady($this->router->candidates($name, $clientFormat, null));
                $seats[$model] = ['price' => $price, 'thinking' => $level ?? $this->thinking, 'queue' => array_slice($ready, 0, max(1, (int) $this->config['max_attempts'])), 'up' => null, 'prep' => null];
            } catch (ApiError $e) {
                // Model không dùng được, bỏ khỏi hội đồng
            }
        }
        $next = function (string $model) use (&$seats, $clientFormat, $req, $raw): ?array {
            while ($up = array_shift($seats[$model]['queue'])) {
                $this->attempts++;
                $this->lastUpstream = $up;
                $outer = $this->thinking;
                $this->thinking = $seats[$model]['thinking'];
                try {
                    $prep = $this->buildRequest($clientFormat, $req, $raw, $up, false);
                } catch (ApiError $e) {
                    if ($e->status >= 500) {
                        $this->router->markFailure((int) $up['id'], 0, $e->getMessage());
                    }
                    continue;
                } finally {
                    $this->thinking = $outer;
                }
                $seats[$model]['up'] = $up;
                $seats[$model]['prep'] = $prep;

                return $prep;
            }

            return null;
        };
        $done = function (string $model, array $res) use (&$seats, &$out, $clientFormat): string {
            $up = $seats[$model]['up'];
            $usage = new Usage();
            $result = $this->readPlain($clientFormat, $seats[$model]['prep'], $model, $usage, $res);
            if ($result['ok']) {
                $this->router->markSuccess((int) $up['id']);
                $out[$model] = $result + ['model' => $model, 'upstream' => $up, 'spent' => [['price' => $seats[$model]['price'], 'usage' => $usage->toArray()]]];

                return 'ok';
            }
            if (Router::retryable($result['status'], $result['errno'], $result['message'])) {
                $this->router->markFailure((int) $up['id'], $result['status'], $result['message']);

                return 'retry';
            }

            return 'fail';
        };
        UpstreamClient::pool(array_keys($seats), $next, $done, min(ComboRunner::MIN_PANEL, count($models)), ComboRunner::STRAGGLER_GRACE_MS, ComboRunner::PANEL_TIMEOUT_MS);

        return $out;
    }

    /**
     * Hỏi thử một kênh vài token, dùng cho nút thử kênh trong console
     *
     * @return string Lý do kênh không trả lời được, rỗng khi đạt
     */
    public function probe(Channel $c, string $model, string $format): string
    {
        $req = ['model' => $model] + ($format === 'responses' ? ['input' => 'hi'] : ['max_tokens' => 16, 'messages' => [['role' => 'user', 'content' => 'hi']]]);
        // Không có ai đứng sau lượt thử, plugin và luật của kênh vẫn chạy như thường
        $this->sifting = ['key' => ['userid' => 0, 'user' => (object) ['username' => ''], 'token' => new Token()], 'model' => $model, 'format' => $format, 'stream' => false];
        try {
            $prep = $this->buildRequest($format, $req, Json::encode($req), $this->router->seat($c, $model), false);
            $prep['timeout'] = 90;
            $res = $this->runPlain($format, $prep, $model, new Usage());
        } catch (ApiError | Stopped $e) {
            return $e->getMessage();
        }

        return $res['ok'] ? '' : (string) $res['message'] . ($res['status'] > 0 ? ' (status ' . $res['status'] . ')' : '');
    }

    private static function errorType(int $status): string
    {
        return match (true) {
            $status === 400, $status === 413, $status === 422 => 'invalid_request_error',
            $status === 401 => 'authentication_error',
            $status === 403 => 'permission_error',
            $status === 404 => 'not_found_error',
            $status === 429 => 'rate_limit_error',
            $status === 529, $status === 503 => 'overloaded_error',
            default => 'api_error'
        };
    }

    private function secret(string $value): string
    {
        if ($value === '') {
            return '';
        }
        try {
            $plain = $this->crypt->decrypt($value);

            return is_string($plain) ? $plain : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function extraHeaders(array $up): array
    {
        $extra = json_decode((string) $up['extra_headers'], true);
        $out = [];
        if (is_array($extra)) {
            foreach ($extra as $k => $v) {
                if (is_string($k) and is_scalar($v) and preg_match('/^[A-Za-z0-9-]+$/', $k)) {
                    $out[$k] = str_replace(["\r", "\n"], '', (string) $v);
                }
            }
        }

        return $out;
    }

    /**
     * URL và header cho upstream định dạng Anthropic (trừ Bedrock)
     */
    private function anthropicTarget(array $up, bool $stream): array
    {
        $base = rtrim($up['base_url'] ?: self::DEFAULT_BASE['anthropic'], '/');
        $entry = ProviderCatalog::get((string) $up['catalog']);
        $url = (str_ends_with($base, '/v1') ? $base . '/messages' : $base . '/v1/messages') . ($entry['suffix'] ?? '');
        $headers = [
            'Content-Type' => 'application/json',
            'anthropic-version' => $this->headers['anthropic-version'] ?? '2023-06-01'
        ];
        $apiKey = $this->secret((string) $up['api_key']);
        if ($apiKey !== '') {
            if (!empty($entry['bearer'])) {
                $headers['Authorization'] = 'Bearer ' . $apiKey;
            } else {
                $headers['x-api-key'] = $apiKey;
            }
        }
        $beta = $this->betaList();
        if (empty($beta) and $entry !== null) {
            $beta = ['interleaved-thinking-2025-05-14'];
        }
        if (!empty($beta)) {
            $headers['anthropic-beta'] = implode(',', $beta);
        }
        $stream && $headers['Accept'] = 'text/event-stream';

        return [$url, $headers + $this->extraHeaders($up)];
    }

    /**
     * anthropic-beta của client, bỏ các mục OAuth
     */
    private function betaList(): array
    {
        $out = [];
        foreach (explode(',', $this->headers['anthropic-beta'] ?? '') as $b) {
            $b = trim($b);
            if ($b !== '' and !str_contains(strtolower($b), 'oauth') and preg_match('/^[a-z0-9._-]+$/i', $b)) {
                $out[] = $b;
            }
        }

        return $out;
    }

    /**
     * Dựng request gửi upstream
     *
     * @return array url, headers, body, format (anthropic|openai|responses), transport (sse|eventstream)
     * @throws ApiError
     */
    private function buildRequest(string $clientFormat, array $req, string $raw, array $up, bool $stream): array
    {
        $provider = $up['provider'];
        $upFormat = in_array($provider, ['anthropic', 'bedrock'], true) ? 'anthropic' : ($provider === 'gemini' ? 'openai' : $up['api_format']);
        $upModel = (string) $up['upstream_model'];
        $entry = ProviderCatalog::get((string) $up['catalog']);
        [$req, $raw] = Modality::strip($raw, $clientFormat, $upModel) ?? [$req, $raw];
        $google = GoogleAuth::uses($up);
        if ($google and GoogleAuth::readsBucket($req)) {
            throw new ApiError(400, 'invalid_request_error', 'gs:// files are not supported, send the file as a data URL');
        }

        // Thân request theo định dạng của upstream
        $names = null;
        if ($clientFormat === $upFormat) {
            $set = ['model' => $upModel];
            if ($upFormat === 'openai' and $stream) {
                $set['stream_options'] = array_merge((array) ($req['stream_options'] ?? []), ['include_usage' => true]);
            }
            $body = Json::patchRaw($raw, $set);
        } else {
            // Chat Completions là dạng trung gian
            $arr = $req;
            if ($clientFormat === 'anthropic') {
                $arr = Requests::anthropicToOpenai($req, $provider, !empty($entry['quirks']['preserveCacheControl']));
            } elseif ($clientFormat === 'responses') {
                $arr = ResponsesRequests::toChat($req, $names);
            }
            if ($upFormat === 'anthropic') {
                $arr = Requests::openaiToAnthropic($arr, max(256, (int) $this->config['default_max_tokens']));
            } elseif ($upFormat === 'responses') {
                $arr = ResponsesRequests::fromChat($arr);
            } elseif ($stream) {
                $arr['stream_options'] = ['include_usage' => true];
            }
            $arr['model'] = $upModel;
            $body = Json::encode($arr);
        }
        $off = $this->headers['x-aigw-token-saver'] ?? ($this->headers['x-9router-token-saver'] ?? '');
        $timeout = max(30, (int) $up['timeout']);
        $extras = $up['extras'] ?? null;
        $untouched = $extras !== null && $extras->untouched && $clientFormat === $upFormat;
        if ($untouched) {
            // Kênh nhận nguyên thân yêu cầu, chỉ đổi tên model
            $body = Json::patchRaw($raw, ['model' => $upModel]);
        } elseif ($entry !== null or $this->thinking !== null) {
            $body = ProviderRules::apply($body, $upFormat, $up, (string) ($up['client_model'] ?? $upModel), Thinking::intent($req, $this->thinking), $stream);
        }
        if (!$stream and !empty($entry['force_stream']) and $upFormat === 'openai') {
            // Nhà cung cấp chỉ trả luồng: readPlain() ghép lại thành một câu trả lời
            $body = Json::patchRaw($body, ['stream' => true, 'stream_options' => ['include_usage' => true]]);
        }

        if (!$untouched) {
            $body = TokenSaver::apply($body, $upFormat, $this->config, strtolower($off) !== 'off');
            $body = $extras?->prompted($body, ['anthropic' => Ask::CLAUDE, 'responses' => 'openai_responses'][$upFormat] ?? 'openai') ?? $body;
        }
        [$body, $heads] = $this->siftOut($body, $upFormat, $up, $stream);
        if ($provider === 'bedrock') {
            $prep = $this->bedrockRequest($up, $body, $stream, $timeout) + ['names' => $names, 'extras' => $extras];
            $prep['headers'] = $this->headed($prep['headers'], $heads, $up);

            return $prep;
        }
        if ($upFormat === 'anthropic') {
            [$url, $headers] = $this->anthropicTarget($up, $stream);

            return ['url' => $url, 'headers' => $this->headed($headers, $heads, $up), 'body' => $body, 'format' => 'anthropic', 'transport' => 'sse', 'timeout' => $timeout, 'names' => $names, 'extras' => $extras];
        }

        if ($provider === 'gemini' or $google) {
            $body = ProviderRules::gemini($body, $upModel, $up['catalog'] === 'vertex');
        }
        [$base, $headers] = $this->openaiTarget($up);
        $stream && $headers['Accept'] = 'text/event-stream';
        $url = $base . ($upFormat === 'responses' ? '/responses' : '/chat/completions');
        if ($this->compact and $provider === 'openai') {
            $url .= '/compact';
        }
        if ($up['catalog'] === 'azure') {
            // Azure đặt tên bản triển khai trong đường dẫn, phiên bản API trong tham số
            [$host, $query] = explode('?', $base, 2) + [1 => 'api-version=2024-10-01-preview'];
            $url = rtrim($host, '/') . '/openai/deployments/' . rawurlencode($upModel) . '/chat/completions?' . $query;
            $headers['api-key'] = $this->secret((string) $up['api_key']);
            unset($headers['Authorization']);
        }

        return [
            'url' => $url,
            'headers' => $this->headed($headers, $heads, $up),
            'extras' => $extras,
            'lift' => !empty($entry['quirks']['reasoningAliasFields']),
            'names' => $names,
            'body' => $body,
            'format' => $upFormat,
            'transport' => 'sse',
            'timeout' => $timeout
        ];
    }

    /**
     * AWS Bedrock: body Anthropic không có model/stream, thêm anthropic_version, ký SigV4 hoặc dùng API key
     *
     * @throws ApiError
     */
    private function bedrockRequest(array $up, string $body, bool $stream, int $timeout): array
    {
        $region = $up['aws_region'] ?: 'us-east-1';
        $set = ['anthropic_version' => 'bedrock-2023-05-31'];
        $beta = $this->betaList();
        if (!empty($beta)) {
            $set['anthropic_beta'] = $beta;
        }
        $body = Json::patchRaw($body, $set, ['model', 'stream']);
        $base = rtrim($up['base_url'] ?: ('https://bedrock-runtime.' . $region . '.amazonaws.com'), '/');
        $path = '/model/' . rawurlencode((string) $up['upstream_model']) . ($stream ? '/invoke-with-response-stream' : '/invoke');
        $parts = parse_url($base);
        if (empty($parts['host'])) {
            throw new ApiError(502, 'api_error', 'Invalid Bedrock endpoint');
        }
        $basePath = rtrim($parts['path'] ?? '', '/');
        $host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $headers = ['Content-Type' => 'application/json', 'Accept' => $stream ? 'application/vnd.amazon.eventstream' : 'application/json'];

        $apiKey = $this->secret((string) $up['api_key']);
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        } else {
            $secret = $this->secret((string) $up['aws_secret_key']);
            if ($up['aws_access_key'] === '' or $secret === '') {
                throw new ApiError(502, 'api_error', 'Bedrock credentials are missing');
            }
            $headers += SigV4::sign('POST', $host, $basePath . $path, $body, $region, (string) $up['aws_access_key'], $secret);
        }

        return [
            'url' => $parts['scheme'] . '://' . $host . $basePath . $path,
            'headers' => $headers + $this->extraHeaders($up),
            'body' => $body,
            'format' => 'anthropic',
            'transport' => $stream ? 'eventstream' : 'json',
            'timeout' => $timeout
        ];
    }

    /**
     * Request không stream
     */
    private function runPlain(string $clientFormat, array $prep, string $model, Usage $usage): array
    {
        return $this->readPlain($clientFormat, $prep, $model, $usage, UpstreamClient::send($prep['url'], $prep['headers'], $prep['body'], $prep['timeout'], null, $prep['extras'] ?? null));
    }

    /**
     * Đọc phản hồi không stream, đổi sang định dạng của client
     */
    private function readPlain(string $clientFormat, array $prep, string $model, Usage $usage, array $res): array
    {
        if ($res['errno'] !== 0 or $res['status'] < 200 or $res['status'] >= 300) {
            return $this->failure($res);
        }
        if ($prep['format'] !== 'anthropic' and preg_match('/^\s*(data|event|:)/', $res['body'])) {
            $joined = $prep['format'] === 'openai' ? Responses::joinOpenaiStream($res['body']) : ResponsesReplies::joinStream($res['body']);
            if (isset($joined['error'])) {
                return ComboRunner::fail(502, (string) ($joined['error']['message'] ?? 'Upstream stream error'));
            }
            $res['body'] = Json::encode($joined);
        }
        $json = json_decode($res['body'], true);
        if (!is_array($json)) {
            return ['ok' => false, 'status' => 502, 'errno' => 0, 'type' => 'api_error', 'message' => 'Upstream returned an invalid response'];
        }
        if ($prep['format'] === 'responses' and ($json['status'] ?? '') === 'failed') {
            return ComboRunner::fail(502, (string) ($json['error']['message'] ?? 'Upstream returned a failed response'));
        }
        if ($prep['format'] === 'anthropic') {
            $usage->addAnthropic($json['usage'] ?? []);
        } else {
            $usage->addOpenai($json['usage'] ?? []);
        }
        if ($prep['format'] === $clientFormat) {
            $body = $res['body'];
        } else {
            $body = match ($prep['format']) {
                'anthropic' => Responses::anthropicToOpenai($json, $model),
                'responses' => ResponsesReplies::toChat($json, $model),
                default => $json
            };
            if ($clientFormat === 'anthropic') {
                $body = Responses::openaiToAnthropic($body, $model);
            } elseif ($clientFormat === 'responses') {
                $body = ResponsesReplies::fromChat($body, $model, $prep['names']);
            }
        }

        return [
            'ok' => true,
            'status' => 200,
            'ttft' => (int) (microtime(true) * 1000),
            'body' => is_string($body) ? $body : Json::encode($body),
            'zero' => ComboRunner::isZeroContent(is_string($body) ? $json : $body)
        ];
    }

    private function failure(array $res): array
    {
        $status = (int) $res['status'];
        if ($res['errno'] !== 0) {
            return ['ok' => false, 'http' => true, 'status' => 0, 'errno' => $res['errno'], 'type' => 'api_error', 'message' => 'Upstream connection error: ' . $res['error']];
        }

        return ['ok' => false, 'http' => true, 'status' => $status, 'errno' => 0, 'type' => self::errorType($status), 'message' => UpstreamClient::errorMessage($res['body'], $status)];
    }

    /**
     * Request stream: đọc SSE hoặc eventstream của upstream, chuyển đổi và gửi tiếp cho client
     */
    private function runStream(string $clientFormat, array $prep, array $up, string $model, array $req, Usage $usage): array
    {
        $out = $this->out;
        $upFormat = $prep['format'];
        $wantUsage = !empty($req['stream_options']['include_usage']);
        // Đổi sự kiện của upstream thành chunk Chat Completions, rồi từ chunk sang định dạng của client
        $a2o = ($upFormat === 'anthropic' and $clientFormat !== 'anthropic') ? new AnthropicToOpenaiStream($model, $wantUsage, $usage) : null;
        $r2o = ($upFormat === 'responses' and $clientFormat !== 'responses') ? new ResponsesToChatStream($model, $wantUsage, $usage) : null;
        $toClient = null;
        if ($upFormat !== $clientFormat and $clientFormat !== 'openai') {
            $toClient = $clientFormat === 'anthropic' ? new OpenaiToAnthropicStream($model, $usage) : new ChatToResponsesStream($model, $prep['names'], $usage);
        }
        $decoder = $prep['transport'] === 'eventstream' ? new EventStreamDecoder() : new SseDecoder();
        $state = ['early' => null, 'done' => false, 'ttft' => 0];

        // Gửi các sự kiện đã chuyển đổi
        $emitEvents = function (array $events) use ($out, &$state) {
            foreach ($events as [$name, $data]) {
                $state['ttft'] = $state['ttft'] ?: (int) (microtime(true) * 1000);
                $out->event($name, $data);
            }
        };
        $emitChunks = function (array $chunks) use ($toClient, $emitEvents) {
            foreach ($chunks as $c) {
                $emitEvents($toClient === null ? [[null, $c]] : $toClient->feed($c));
            }
        };
        $emitDone = function () use ($toClient, $emitEvents, $out) {
            if ($toClient === null) {
                $out->raw("data: [DONE]\n\n");
            } else {
                $emitEvents($toClient->finish());
            }
        };
        $emitError = function (string $type, string $message) use ($clientFormat, $toClient, $emitEvents, $out) {
            if ($toClient instanceof ChatToResponsesStream) {
                $emitEvents($toClient->fail($message));
            } else {
                $out->error($clientFormat === 'anthropic' ? 'anthropic' : 'openai', 502, $type, $message);
            }
        };

        // Xử lý một sự kiện Anthropic từ upstream
        $onAnthropic = function (array $data, ?string $rawJson) use ($out, $clientFormat, $a2o, $usage, $emitChunks, $emitDone, &$state) {
            $type = $data['type'] ?? '';
            if ($type === 'error' and !$out->started) {
                $err = $data['error'] ?? [];
                $state['early'] = [
                    'status' => ($err['type'] ?? '') === 'overloaded_error' ? 529 : (($err['type'] ?? '') === 'rate_limit_error' ? 429 : 500),
                    'message' => (string) ($err['message'] ?? 'Upstream stream error')
                ];

                return false;
            }
            $usage->observeAnthropicEvent($data);
            if ($type === 'message_stop') {
                $state['done'] = true;
            }
            if ($clientFormat === 'anthropic') {
                if ($type !== 'ping') {
                    $state['ttft'] = $state['ttft'] ?: (int) (microtime(true) * 1000);
                }
                $out->event($type, $rawJson ?? $data);
            } else {
                $emitChunks($a2o->feed($data));
                if ($type === 'message_stop') {
                    $emitDone();
                }
            }

            return true;
        };

        $onData = function (string $chunk) use ($decoder, $prep, $upFormat, $clientFormat, $out, $r2o, $usage, $wantUsage, $onAnthropic, $emitChunks, $emitDone, $emitError, &$state) {
            if ($prep['transport'] === 'eventstream') {
                foreach ($decoder->feed($chunk) as $ev) {
                    if ($ev['type'] === 'exception') {
                        $data = ['type' => 'error', 'error' => ['type' => str_contains(strtolower($ev['data']['type']), 'throttl') ? 'rate_limit_error' : 'api_error', 'message' => $ev['data']['message']]];
                        if (!$out->started) {
                            $state['early'] = ['status' => $data['error']['type'] === 'rate_limit_error' ? 429 : 502, 'message' => (string) $ev['data']['message']];

                            return false;
                        }
                        $emitError($data['error']['type'], (string) $ev['data']['message']);
                        continue;
                    }
                    if ($onAnthropic($ev['data'], $ev['raw'] ?? null) === false) {
                        return false;
                    }
                }

                return !$out->aborted;
            }
            foreach ($decoder->feed($chunk) as [$event, $dataRaw]) {
                if ($upFormat === 'anthropic') {
                    $data = json_decode($dataRaw, true);
                    if (!is_array($data)) {
                        continue;
                    }
                    if ($onAnthropic($data, $dataRaw) === false) {
                        return false;
                    }
                } elseif ($upFormat === 'responses') {
                    $data = json_decode($dataRaw, true);
                    $type = is_array($data) ? ($data['type'] ?? (string) $event) : '';
                    if ($type !== '') {
                        $usage->observeResponsesEvent($data);
                        if ($r2o !== null and in_array($type, ['error', 'response.failed'], true) and !$out->started) {
                            $state['early'] = ['status' => 502, 'message' => ResponsesToChatStream::errorText($data)];

                            return false;
                        }
                        $ended = in_array($type, ['response.completed', 'response.done', 'response.incomplete', 'response.failed', 'error'], true);
                        if ($r2o !== null) {
                            $emitChunks($r2o->feed(['type' => $type] + $data));
                            if ($ended and !$state['done']) {
                                $emitDone();
                            }
                        } else {
                            $state['ttft'] = $state['ttft'] ?: (int) (microtime(true) * 1000);
                        }
                        $state['done'] = $state['done'] || $ended;
                    }
                    if ($r2o === null) {
                        $out->event($event, $dataRaw);
                    }
                } else {
                    // Upstream OpenAI chat
                    if (trim($dataRaw) === '[DONE]') {
                        $state['done'] = true;
                        $emitDone();
                        continue;
                    }
                    $data = json_decode($dataRaw, true);
                    if (!is_array($data)) {
                        continue;
                    }
                    if (isset($data['error']) and !$out->started) {
                        $state['early'] = ['status' => 502, 'message' => (string) ($data['error']['message'] ?? 'Upstream stream error')];

                        return false;
                    }
                    if ($clientFormat === 'openai') {
                        $usage->addOpenai($data['usage'] ?? []);
                        if (empty($data['choices']) and !empty($data['usage']) and !$wantUsage) {
                            // Client không yêu cầu usage: bỏ chunk usage do gateway tự bật
                            continue;
                        }
                        if (!$wantUsage and array_key_exists('usage', $data)) {
                            unset($data['usage']);
                            $dataRaw = Json::encode($data);
                        }
                        if (!empty($prep['lift'])) {
                            $dataRaw = Responses::liftReasoning($data, $dataRaw);
                        }
                        $state['ttft'] = $state['ttft'] ?: (int) (microtime(true) * 1000);
                        $out->event(null, $dataRaw);
                    } else {
                        $emitChunks([$data]);
                    }
                }
            }

            return !$out->aborted;
        };

        $res = UpstreamClient::send($prep['url'], $prep['headers'], $prep['body'], $prep['timeout'], $onData, $prep['extras'] ?? null);

        if ($state['early'] !== null) {
            return ['ok' => false, 'status' => $state['early']['status'], 'errno' => 0, 'type' => self::errorType($state['early']['status']), 'message' => $state['early']['message']];
        }
        if ($res['status'] < 200 or $res['status'] >= 300 or ($res['errno'] !== 0 and !$out->started)) {
            return $this->failure($res);
        }
        if ($out->holding and $res['errno'] !== 0) {
            // Đứt kết nối khi chưa có nội dung: client chưa nhận gì nên còn thử được upstream khác
            return $this->failure($res);
        }
        if (!$out->started and !$out->hasHeld()) {
            return ['ok' => false, 'status' => 502, 'errno' => 0, 'type' => 'api_error', 'message' => 'Upstream returned an empty stream'];
        }

        // Kết thúc stream nếu upstream đóng kết nối mà chưa gửi sự kiện cuối
        if (!$out->aborted and !$state['done']) {
            if ($res['errno'] !== 0) {
                $emitError('api_error', 'Upstream stream interrupted: ' . $res['error']);
            } elseif ($upFormat !== $clientFormat) {
                $emitChunks($a2o?->finish() ?? ($r2o?->finish() ?? []));
                $emitDone();
            }
        }

        return ['ok' => true, 'status' => 200, 'ttft' => $state['ttft']];
    }

    /**
     * Dọn bảng đếm, phiên dính hết hạn, log cũ
     */
    private function cleanup(): void
    {
        try {
            $now = time();
            $this->db->exec('DELETE FROM ' . $this->table . '_rate WHERE minute<' . (intdiv($now, 60) - 10));
            $this->db->exec('DELETE FROM ' . $this->table . '_sticky WHERE expire_time<' . $now);
            $this->db->exec('DELETE FROM ' . $this->table . '_combo_sessions WHERE last_used<' . ($now - Combos::SESSION_TTL));
            $days = (int) $this->config['log_retention_days'];
            if ($days > 0) {
                $this->core->sql->exec('DELETE FROM ' . $this->table . '_usage_logs WHERE type IN (2, 5) AND created_at < ? LIMIT 5000', [$now - $days * 86400]);
            }
            $this->core->funds->returnStale();
            (new Topup($this->db, $this->table, $this->config, $this->billing))->expireOld();
        } catch (\Throwable $e) {
            // Bỏ qua
        }
    }
}
