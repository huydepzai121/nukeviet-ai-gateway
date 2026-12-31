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

use NukeViet\Module\aigateway\Relay\Channel;

/**
 * Một tác vụ chạy nền ở nhà cung cấp: video, ảnh, nhạc. Tính tiền khi nhà cung cấp nhận, hỏng thì trả lại tiền
 */
final class Task
{
    public const SORA = 'sora';
    private const SORA_VERSION = '1.1.0';

    /** Tên việc mà các bản cũ của New API dùng */
    private const OLD_ACTIONS = ['generate' => 'image_to_video', 'textGenerate' => 'text_to_video', 'firstTailGenerate' => 'first_tail_to_video', 'referenceGenerate' => 'reference_to_video', 'remixGenerate' => 'remix'];

    private const NUMBERS = ['id', 'userid', 'channel_id', 'quota', 'submit_time', 'start_time', 'finish_time', 'created_at', 'updated_at', 'token_id', 'sub_id', 'failures'];

    /**
     * @param array $row Một dòng của bảng _tasks, có thể kèm username
     */
    public function __construct(public array $row)
    {
        foreach (self::NUMBERS as $name) {
            $this->row[$name] = (int) ($row[$name] ?? 0);
        }
        foreach (['price', 'factor', 'seconds'] as $name) {
            $this->row[$name] = (float) ($row[$name] ?? 0);
        }
    }

    public function __get(string $name): mixed
    {
        return $this->row[$name];
    }

    public function __isset(string $name): bool
    {
        return isset($this->row[$name]);
    }

    public static function plainAction(string $name): string
    {
        return self::OLD_ACTIONS[$name] ?? $name;
    }

    /**
     * Cổng tự nói định dạng của tác vụ này, không cần plugin
     */
    public function isSora(): bool
    {
        return $this->plugin === self::SORA && $this->producer === '';
    }

    public function isDone(): bool
    {
        return $this->status === 'SUCCESS';
    }

    public function isOpen(): bool
    {
        return $this->status !== 'SUCCESS' && $this->status !== 'FAILURE';
    }

    /**
     * Phần nói tác vụ do plugin nào làm, null khi không do plugin
     */
    private function maker(): ?\stdClass
    {
        return $this->isSora() ? (object) ['key' => self::SORA, 'name' => 'Sora', 'version' => self::SORA_VERSION, 'author' => ['name' => 'QuantumNous']] : Look::kept($this->producer);
    }

    /**
     * Tác vụ như danh sách của console và GET /v1/video/generations/:id trả về
     *
     * @param int $role 0 là người gọi bằng khóa, 10 là quản trị, 100 là quản trị tối cao
     */
    public function json(int $role, bool $whole): array
    {
        $out = [
            'id' => $this->id, 'created_at' => $this->created_at, 'updated_at' => $this->updated_at, 'task_id' => $this->task_id, 'platform' => $this->platform,
            'user_id' => $this->userid, 'group' => $this->grp, 'channel_id' => $this->channel_id, 'quota' => $this->quota, 'action' => self::plainAction($this->action),
            'status' => $this->status, 'fail_reason' => $this->fail_reason
        ];
        if ($this->result_url !== '' and ($whole or !$this->isDone())) {
            $out['result_url'] = $this->result_url;
        }
        $out += ['submit_time' => $this->submit_time, 'start_time' => $this->start_time, 'finish_time' => $this->finish_time, 'progress' => $this->progress];
        $out['properties'] = ['input' => $this->input] + ($this->upstream_model === '' ? [] : ['upstream_model_name' => $this->upstream_model]) + ($this->origin_model === '' ? [] : ['origin_model_name' => $this->origin_model]);
        $maker = $this->maker();
        if ($role >= 10) {
            $out['username'] = (string) ($this->row['username'] ?? '');
            $out['admin_info'] = ['request_id' => $this->request_id, 'request_path' => $this->request_path] + ($maker === null ? [] : ['task_plugin' => $maker]);
        }
        if ($role >= 100) {
            $out['root_info'] = ($maker === null ? [] : ['task_plugin' => ['key' => $this->plugin, 'version' => Look::text($maker, 'version'), 'api_version' => 1, 'generation' => 1]]) + ['upstream_task_id' => $this->upstream_id, 'node_name' => $this->node];
        }
        $out['data'] = $whole ? Look::kept($this->data) : null;

        return $out;
    }

    /**
     * Phần nhật ký nói về giá của tác vụ
     */
    public function bill(?float $special): array
    {
        $out = ['is_task' => true, 'request_path' => $this->request_path, 'model_price' => $this->price, 'group_ratio' => $this->factor]
            + ($special === null ? [] : ['user_group_ratio' => $special]) + ($this->seconds > 0 ? ['seconds' => $this->seconds] : [])
            + ($this->upstream_model === $this->origin_model ? [] : ['is_model_mapped' => true, 'upstream_model_name' => $this->upstream_model]) + $this->ratios();
        $maker = $this->maker();
        if ($maker !== null) {
            unset($maker->author);
            $out['admin_info'] = ['task_plugin' => $maker];
        }

        return $out + ['task_id' => $this->task_id];
    }

    /**
     * Các số đã nhân vào giá
     *
     * @return array<string, float>
     */
    public function ratios(): array
    {
        return array_map('floatval', (array) Look::kept($this->row['ratios']));
    }

    /**
     * Đối tượng video của OpenAI
     *
     * @param array $more Các trường khác của nhà cung cấp
     */
    public function video(array $more = []): array
    {
        $out = [
            'id' => $this->task_id, 'object' => 'video', 'model' => $this->origin_model,
            'status' => ['NOT_START' => 'queued', 'QUEUED' => 'queued', 'SUBMITTED' => 'queued', 'IN_PROGRESS' => 'in_progress', 'SUCCESS' => 'completed', 'FAILURE' => 'failed'][$this->status] ?? 'unknown',
            'progress' => (int) $this->progress, 'created_at' => $this->created_at
        ] + ($this->isDone() ? ['completed_at' => $this->finish_time ?: $this->updated_at] : []);
        unset($more['id'], $more['object'], $more['model'], $more['status'], $more['progress'], $more['created_at'], $more['completed_at'], $more['task_id']);

        return $out + $more;
    }

    /**
     * Thay mã của nhà cung cấp bằng mã của cổng ở các trường giữ mã tác vụ
     */
    public static function swapped(mixed $v, string $from, string $to): mixed
    {
        if ($from === '' or $from === $to or !($v instanceof \stdClass or is_array($v))) {
            return $v;
        }
        $out = [];
        foreach ($v as $k => $x) {
            $out[$k] = $v instanceof \stdClass && $x === $from && in_array($k, ['id', 'task_id', 'taskId'], true) ? $to : self::swapped($x, $from, $to);
        }

        return is_array($v) ? $out : (object) $out;
    }

    /**
     * Tác vụ như các hàm hiển thị của plugin thấy, không có mã của nhà cung cấp
     */
    public function view(): array
    {
        return [
            'task_id' => $this->task_id, 'platform' => $this->platform, 'status' => $this->status, 'progress' => $this->progress, 'fail_reason' => $this->fail_reason,
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at, 'finished_at' => $this->finish_time, 'data' => self::swapped(Look::kept($this->data), $this->upstream_id, $this->task_id)
        ];
    }

    /**
     * Thứ các hàm cần để gọi nhà cung cấp của kênh
     */
    public static function keysOf(Channel $c): array
    {
        $key = trim($c->key);
        $shown = $c->type === 60 ? 'Bearer ' . $key : $key;

        return ['config' => new \stdClass(), 'channelOther' => '', 'upstream' => ['kind' => $c->type === 60 ? 'new_api' : 'vendor'], 'auth' => ['authHeader' => $shown], 'authHeader' => $shown, 'apiKey' => $key];
    }

    /**
     * Tác vụ như các hàm hỏi nhà cung cấp thấy
     */
    public function question(Channel $c): array
    {
        return [
            'taskId' => $this->upstream_id, 'publicTaskId' => $this->task_id, 'action' => self::plainAction($this->action), 'model' => $this->origin_model,
            'upstreamModel' => $this->upstream_model ?: $this->origin_model, 'baseUrl' => $c->origin(), 'data' => Look::kept($this->data), 'state' => Look::kept($this->state)
        ] + self::keysOf($c);
    }

    /**
     * Tác vụ như các hàm về kết quả thấy
     */
    public function artifact(): array
    {
        return ['taskId' => $this->task_id, 'status' => $this->status, 'action' => $this->action, 'data' => Look::kept($this->data), 'state' => Look::kept($this->state), 'producerVersion' => Look::text(Look::kept($this->producer), 'version')];
    }
}
