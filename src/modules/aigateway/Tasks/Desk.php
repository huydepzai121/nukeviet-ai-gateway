<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Tasks;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Console\Member;
use NukeViet\Module\aigateway\Console\Reply;
use NukeViet\Module\aigateway\Gateway\Limiter;
use NukeViet\Module\aigateway\Js\Plugin;
use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Relay\Ask;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Refused;
use NukeViet\Module\aigateway\Relay\Token;
use NukeViet\Module\aigateway\Relay\Tokens;
use NukeViet\Module\aigateway\Relay\Voice;

/**
 * Những thứ mọi nơi nhận đơn dùng chung: ai gọi, gọi bằng gì, và cách trả lời khi có lỗi
 */
final class Desk
{
    public Gears $gears;
    public Shelf $shelf;
    /** Kênh cuối cùng vừa hỏi, để nhật ký lỗi nói đúng chỗ */
    public string $rid;

    /**
     * @param array<string, string> $headers Tên viết thường
     */
    public function __construct(public Core $core, public Limiter $limiter, public array $headers, public string $query, public string $method)
    {
        $this->gears = new Gears($core);
        $this->shelf = new Shelf($core);
        $this->rid = Core::requestId();
    }

    public function sent(): Sent
    {
        return Sent::now($this->headers);
    }

    /**
     * Người gọi theo khóa trong header
     *
     * @return array{0: Token, 1: Member}
     * @throws Refused
     */
    public function caller(string $key = ''): array
    {
        [$token, $user] = $this->core->tokens->check($key === '' ? Tokens::sent($this->headers, Sight::lists($this->query)['key'][0] ?? '') : $key);
        $token->rpm > 0 && $this->method !== 'GET' && $this->limiter->checkRpm(['id' => $token->id, 'rpm_limit' => $token->rpm]);

        return [$token, $user];
    }

    /**
     * Lỗi theo khuôn chung của cổng
     */
    public function sorry(int $status, string $code, string $why): Reply
    {
        return new Reply($status, Voice::error(Ask::OPENAI, $status, $code, $why));
    }

    /**
     * Lỗi theo khuôn của các lời gọi tác vụ trong bản gốc
     */
    public static function taskError(int $status, string $code, string $why): Reply
    {
        return Reply::json($status, ['code' => $code, 'message' => $why, 'data' => null]);
    }

    /**
     * Lời của nhà cung cấp về một lỗi, hoặc cả câu trả lời
     */
    public static function toldError(string $reply): string
    {
        return Voice::failure($reply) ?: $reply;
    }

    /**
     * Gọi nhà cung cấp, không tới được thì 502, quá lâu thì 504
     *
     * @return array{0: int, 1: string}
     */
    public static function ask(\NukeViet\Module\aigateway\Relay\Call $call, int $seconds): array
    {
        $at = microtime(true);
        [$status, $reply] = $call->send($seconds, 67108864);

        return $status === 0 ? [microtime(true) - $at >= $seconds - 1 ? 504 : 502, ''] : [$status, $reply];
    }

    /**
     * @throws Trouble
     */
    public function start(Gear $g): Plugin
    {
        return $this->gears->start($g->key, $g->row);
    }

    /**
     * Lỗi theo lời của plugin, cho địa chỉ của chính nó
     */
    public function nativeError(Gear $g, Sight $s, int $status, string $why): Reply
    {
        $at = $status < 400 || $status > 599 ? 500 : $status;
        [$code, $plain] = [
            401 => ['authentication_error', 'Authentication failed'], 403 => ['permission_denied', 'Access denied'], 404 => ['task_not_found', 'Task not found'],
            409 => ['request_conflict', 'Request conflict'], 429 => ['rate_limit_exceeded', 'Too many requests']
        ][$at] ?? ($at < 500 ? ['invalid_request', 'Invalid request'] : ['server_error', 'Task request failed']);
        $message = $why !== '' && $at < 500 ? $why : $plain;
        try {
            $p = $this->start($g);
            if ($p->has('native.error')) {
                $out = $p->ask('native.error', $s->told(), ['code' => $code, 'message' => $message, 'httpStatus' => $at, 'retryable' => $at === 429 || $at >= 500, 'requestId' => $this->rid]);
                $r = self::nativeReply($at, $out);
                if ($r !== null) {
                    return $r;
                }
            }
        } catch (Trouble) {
        }

        return self::taskError($at, $code, $message . ' (request id: ' . $this->rid . ')');
    }

    /**
     * Câu trả lời ở địa chỉ của plugin: JSON, hoặc {__status, __headers, __body}
     */
    public static function nativeReply(int $status, mixed $out): ?Reply
    {
        if (Look::at($out, '__status') === null) {
            return new Reply($status, \NukeViet\Module\aigateway\Relay\Field::encode($out));
        }
        $own = (int) Look::number($out, '__status');
        if ($own < 200 or $own > 599) {
            return null;
        }
        $body = Look::at($out, '__body');
        $r = new Reply($own, $body === null ? '' : \NukeViet\Module\aigateway\Relay\Field::encode($body));
        foreach (['Location', 'Retry-After'] as $name) {
            $v = Look::text(Look::at($out, '__headers'), $name);
            $v === '' || $r->with($name, $v);
        }

        return $r;
    }
}
