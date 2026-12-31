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

use NukeViet\Module\aigateway\Console\Reply;
use NukeViet\Module\aigateway\Gateway\ApiError;
use NukeViet\Module\aigateway\Gateway\Limiter;
use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Refused;

/**
 * Đường vào của ảnh Midjourney, video và mọi tác vụ chạy nền, kể cả địa chỉ riêng của các plugin
 */
final class Door
{
    private Desk $desk;

    /**
     * @param array<string, string> $headers Tên viết thường
     */
    public function __construct(private Core $core, Limiter $limiter, array $headers, string $query, string $method)
    {
        $this->desk = new Desk($core, $limiter, $headers, $query, $method);
    }

    /**
     * Trả lời lời gọi tới một đường dẫn
     *
     * @return bool false khi đường dẫn không thuộc phần này
     */
    public function open(string $path): bool
    {
        $picture = Drawings::door($path) ?? Drawings::door(substr($path, 3));
        try {
            $r = $picture !== null ? $this->drawing(...$picture) : (new Orders($this->desk, $this->core))->native($path) ?? $this->own($path);
        } catch (Refused $e) {
            $r = $this->desk->sorry($e->status, $e->reason, $e->getMessage() . ' (request id: ' . $this->desk->rid . ')');
        } catch (ApiError $e) {
            $r = $this->desk->sorry($e->status, $e->type, $e->getMessage() . ' (request id: ' . $this->desk->rid . ')');
        }
        if ($r === null) {
            return false;
        }
        header('X-Oneapi-Request-Id: ' . $this->desk->rid);
        $r instanceof Call ? (new Files($this->core, $this->desk->headers))->pass($r, $picture !== null) : $r->send();

        return true;
    }

    private function drawing(string $rest, string $path): Reply|Call
    {
        $it = new Drawings($this->core, $this->desk);

        return $this->desk->method === 'GET' && str_starts_with($rest, 'image/') ? $it->picture(substr($rest, 6)) : $it->handle($rest, $path);
    }

    private function own(string $path): Reply|Call|null
    {
        if (!preg_match('#^/v1/(videos|video|tasks)(/|$)#', $path)) {
            return null;
        }
        $results = new Results($this->desk, $this->core);
        $clips = new Clips($this->desk, $this->core);
        $id = '([^/]+)';
        if ($this->desk->method === 'GET') {
            return match (true) {
                (bool) preg_match('#^/v1/videos/' . $id . '/content$#', $path, $m) => $results->content($m[1], ''),
                (bool) preg_match('#^/v1/tasks/' . $id . '/artifacts/' . $id . '/content$#', $path, $m) => $results->content($m[1], $m[2]),
                (bool) preg_match('#^/v1/tasks/' . $id . '/artifacts$#', $path, $m) => $results->list($this->desk->caller()[1], $m[1], false),
                (bool) preg_match('#^/v1/tasks/' . $id . '$#', $path, $m) => $results->state($this->desk->caller()[1], $m[1]),
                (bool) preg_match('#^/v1/video/generations/' . $id . '$#', $path, $m) => $clips->show($m[1], false) ?? Desk::taskError(400, 'task_not_exist', 'task_not_exist'),
                // Mã không phải của phần này có thể là video kiểu danh mục nhà cung cấp
                (bool) preg_match('#^/v1/videos/(task_[^/]+)$#', $path, $m) => $clips->show($m[1], true) ?? Desk::taskError(400, 'task_not_exist', 'task_not_exist'),
                (bool) preg_match('#^/v1/videos/' . $id . '$#', $path, $m) => $clips->show($m[1], true),
                default => null
            };
        }
        if ($this->desk->method !== 'POST') {
            return null;
        }
        if ($path === '/v1/videos' or $path === '/v1/video/generations') {
            return (new Orders($this->desk, $this->core))->video($path, $this->desk->sent()) ?? $clips->start($path, '');
        }

        return preg_match('#^/v1/videos/' . $id . '/remix$#', $path, $m) ? $clips->start($path, $m[1]) : null;
    }
}
