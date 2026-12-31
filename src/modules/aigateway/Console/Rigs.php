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

use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Field;

/**
 * Các container thuê GPU ở io.net mà quản trị mở và trông coi từ console.
 * Mỗi lời gọi ở đây thành một hoặc hai lời gọi tới io.net bằng khóa trong cài đặt, không lưu gì lại
 */
final class Rigs
{
    private const HOST = 'https://api.io.solutions';
    private const BAD = 'Invalid parameters';
    private const LOST = 'Not found';
    private const HARDWARE = '/hardware/max-gpus-per-container';
    private const STATES = ['running', 'completed', 'failed', 'deployment requested', 'termination requested', 'destroyed'];

    private string $key;

    public function __construct(private App $app)
    {
        $this->key = trim($app->options->get('model_deployment.ionet.api_key'));
    }

    public function route(string $method, string $tail): Reply
    {
        $on = $this->app->options->on('model_deployment.ionet.enabled');
        $has = $this->key !== '';
        if ($method === 'GET' and $tail === '/settings') {
            return Reply::data(['can_connect' => $on && $has, 'configured' => $has, 'enabled' => $on, 'provider' => 'io.net']);
        }
        if ($method === 'POST' and ($tail === '/settings/test-connection' or $tail === '/test-connection')) {
            // Khóa thử được trước khi lưu, và cả khi trang này đang tắt
            $raw = $this->app->req->raw();
            if (trim($raw) !== '' and !json_decode($raw) instanceof \stdClass) {
                Stop::refuse('invalid request payload');
            }
            $this->key = trim(Field::str(json_decode($raw), 'api_key')) ?: $this->key;
            if ($this->key === '') {
                Stop::refuse('api_key is required');
            }
            [$kinds, $free] = self::hardware($this->data('', self::HARDWARE, brief: true));

            return Reply::data(['hardware_count' => count($kinds), 'total_available' => $free]);
        }
        if (!$on or !$has) {
            Stop::refuse('io.net model deployment is not enabled or api key missing');
        }

        return $this->serve($method, $tail);
    }

    // Hỏi

    /**
     * Một lời gọi tới io.net
     *
     * @param string $failure Lời đứng trước lý do của io.net khi hỏng
     * @param bool   $open    Vài lời gọi nằm ngoài phần dành cho doanh nghiệp
     * @param bool   $brief   Không kèm nguyên văn câu trả lời khi hỏng
     * @throws Stop
     */
    private function ask(string $failure, string $method, string $tail, ?array $body = null, bool $open = false, bool $brief = false): string
    {
        if (!Call::clean($this->key)) {
            Stop::refuse('The io.net API key cannot be sent');
        }
        // Địa chỉ thay thế chỉ dùng khi thử bằng máy chủ giả lập, không có trong trang cài đặt
        $host = $this->app->options->get('kept.rig_stand_in') ?: self::HOST;
        $call = new Call($host . ($open ? '' : '/enterprise') . '/v1/io-cloud/caas' . $tail, $body === null ? '' : Field::encode((object) $body), $method);
        if ($body === null) {
            $call->headers = [];
        }
        [$status, $reply] = $call->with('X-API-KEY', $this->key)->send(30);
        if ($status > 0 and $status < 400) {
            return $reply;
        }
        $told = Field::str(json_decode($reply), 'detail');
        if ($told === '') {
            $told = $status === 0 ? 'io.net could not be reached' : 'API request failed with status ' . $status . ($brief || trim($reply) === '' ? '' : ': ' . mb_strcut($reply, 0, 500, 'UTF-8'));
        }
        Stop::refuse($failure . $told);
    }

    /**
     * Hỏi rồi đọc câu trả lời JSON
     */
    private function json(string $failure, string $method, string $tail, ?array $body = null, bool $open = false, bool $brief = false): mixed
    {
        $t = $this->ask($failure, $method, $tail, $body, $open, $brief);
        $v = json_decode($t);

        return $v === null && trim($t) !== 'null' ? Stop::refuse($failure . 'io.net sent no JSON') : $v;
    }

    /**
     * Phần data của câu trả lời, nơi io.net để gần như mọi thứ
     */
    private function data(string $failure, string $tail, bool $open = false, bool $brief = false): mixed
    {
        return Field::get($this->json($failure, 'GET', $tail, null, $open, $brief), 'data');
    }

    private function isFree(string $name, string $failure): bool
    {
        return trim($this->ask($failure, 'GET', '/clusters/check_cluster_name_availability?' . http_build_query(['cluster_name' => $name]))) === 'true';
    }

    private function serve(string $method, string $tail): Reply
    {
        $req = $this->app->req;
        switch ($method . ' ' . $tail) {
            case 'GET ':
            case 'GET /search':
                return $this->rigs($tail !== '');
            case 'GET /hardware-types':
                [$kinds, $free] = self::hardware($this->data('failed to list hardware types: failed to get max GPUs per container: ', self::HARDWARE));

                return Reply::data(['hardware_types' => $kinds, 'total' => count($kinds), 'total_available' => $free]);
            case 'GET /locations':
                return $this->places();
            case 'GET /available-replicas':
                return $this->replicas();
            case 'GET /check-name':
                $name = trim($req->query('name'));

                return $name === '' ? Stop::refuse('name parameter is required') : Reply::data(['available' => $this->isFree($name, 'failed to check cluster name availability: '), 'name' => $name]);
            case 'POST /price-estimation':
                return $this->price(json_decode($req->raw()));
            case 'POST ':
                return $this->begin(json_decode($req->raw()));
        }
        $parts = array_values(array_filter(array_map(fn ($p) => trim(rawurldecode($p)), explode('/', $tail)), fn ($p) => $p !== ''));
        if (!$parts or count($parts) > 3 or $tail[0] !== '/') {
            Stop::refuse(self::LOST);
        }

        return $this->one($method, $parts, '/deployment/' . rawurlencode($parts[0]));
    }

    /**
     * @param string[] $parts Mã, phần của nó, container
     */
    private function one(string $method, array $parts, string $place): Reply
    {
        $req = $this->app->req;
        $id = $parts[0];
        $body = json_decode($req->raw());
        $told = fn (mixed $r, array $more = []) => Reply::data(['deployment_id' => Field::str($r, 'deployment_id')] + $more + ['status' => Field::str($r, 'status')]);
        $ends = fn () => $told($this->json('failed to delete deployment: ', 'DELETE', $place), ['message' => 'Deployment termination requested successfully']);
        switch ($method . ' ' . ($parts[1] ?? '') . (isset($parts[2]) ? '/' : '')) {
            case 'GET ':
                return Reply::data(self::detail($this->data('failed to get deployment details: ', $place)));
            case 'DELETE ':
            case 'POST delete':
                return $ends();
            case 'PUT ':
                if (!$body instanceof \stdClass) {
                    Stop::refuse(self::BAD);
                }

                return $told($this->json('failed to update deployment: ', 'PATCH', $place, self::pick($body, ['env_variables', 'secret_env_variables', 'entrypoint', 'traffic_port', 'image_url', 'registry_username', 'registry_secret', 'args', 'command'])));
            case 'GET containers':
                $d = $this->data('failed to list containers: ', $place . '/containers');

                return Reply::data(['containers' => array_map(fn ($c) => self::box($c), Field::items($d, 'workers')), 'total' => self::whole($d, 'total')]);
            case 'GET containers/':
                return Reply::data(self::box($this->json('failed to get container details: ', 'GET', $place . '/container/' . rawurlencode($parts[2])), $id));
            case 'POST extend':
                $hours = self::whole($body, 'duration_hours');
                if ($hours < 1) {
                    Stop::refuse('duration_hours must be at least 1');
                }
                $d = Field::get($this->json('failed to extend deployment: ', 'POST', $place . '/extend', ['duration_hours' => $hours]), 'data');

                return Reply::data(self::line($d, $id, self::whole($d, 'total_gpus')));
            case 'PUT name':
                return $this->rename($id, trim(Field::str($body, 'name')));
            case 'GET logs':
                return $this->logs($place);
        }

        Stop::refuse(self::LOST);
    }

    private function rename(string $id, string $name): Reply
    {
        if ($name === '') {
            Stop::refuse('deployment name cannot be empty');
        }
        // io.net từ chối tên đã có người dùng mà không nói lý do, nên hỏi trước
        if (!$this->isFree($name, 'failed to check name availability: ')) {
            Stop::refuse('deployment name is not available, please choose a different name');
        }
        $r = $this->json('failed to update cluster name: ', 'PUT', '/clusters/' . rawurlencode($id) . '/update-name', ['cluster_name' => $name]);

        return Reply::data(['id' => $id, 'message' => Field::str($r, 'message'), 'name' => $name, 'status' => Field::str($r, 'status')]);
    }

    private function logs(string $place): Reply
    {
        $req = $this->app->req;
        $box = $req->query('container_id');
        if ($box === '') {
            Stop::refuse('container_id parameter is required');
        }
        $most = $req->queryInt('limit', 100);
        $asked = ['limit' => $most < 1 ? 100 : min($most, 1000)];
        foreach (['level', 'stream', 'cursor'] as $name) {
            $asked[$name] = $req->query($name);
        }
        $asked['follow'] = $req->query('follow') === 'true' ? 'true' : '';
        foreach (['start_time', 'end_time'] as $name) {
            $asked[$name] = self::when($req->query($name), true) === null ? '' : $req->query($name);
        }

        return Reply::data($this->ask('failed to get container logs: ', 'GET', $place . '/log/' . rawurlencode($box) . '?' . http_build_query(array_filter($asked, fn ($v) => $v !== '')), null, true));
    }

    /**
     * Danh sách mã, null khi rỗng hoặc có thứ khác
     *
     * @return int[]|null
     */
    private static function ids(mixed $from, string $name): ?array
    {
        $ids = Field::items($from, $name);

        return $ids && array_filter($ids, 'is_int') === $ids ? $ids : null;
    }

    private function price(mixed $b): Reply
    {
        $b instanceof \stdClass || Stop::refuse(self::BAD);
        $places = self::ids($b, 'location_ids') ?? Stop::refuse('location_ids is required');
        $hardware = self::whole($b, 'hardware_id');
        $hardware > 0 || Stop::refuse('hardware_id is required');
        $replicas = self::whole($b, 'replica_count');
        $replicas > 0 || Stop::refuse('replica_count must be at least 1');
        $hours = self::whole($b, 'duration_hours');
        $amount = self::whole($b, 'duration_qty');
        $amount = $amount < 1 ? $hours : $amount;
        $amount > 0 || Stop::refuse('duration_qty must be at least 1');
        $amount <= 1000000 || Stop::refuse(self::BAD);
        $gpus = self::whole($b, 'gpus_per_container');
        $count = self::whole($b, 'hardware_qty');
        $count = $count < 1 ? $gpus : $count;
        $count > 0 || Stop::refuse('hardware_qty must be at least 1');
        // Số giờ, và cách io.net gọi đơn vị
        [$each, $unit] = match (strtolower(trim(Field::str($b, 'duration_type')))) {
            'day', 'days', 'daily' => [24, 'daily'],
            'week', 'weeks', 'weekly' => [168, 'weekly'],
            'month', 'months', 'monthly' => [720, 'monthly'],
            default => [1, 'hourly']
        };
        $currency = trim(Field::str($b, 'currency')) ?: 'usdc';
        $asked = ['currency' => $currency, 'duration_qty' => $amount, 'duration_type' => $unit, 'hardware_id' => $hardware, 'hardware_qty' => $count, 'location_ids' => Field::encode($places), 'replica_count' => $replicas];
        $hours > 0 && $asked['duration_hours'] = $hours;
        $gpus > 0 && $asked['gpus_per_container'] = $gpus;
        $d = $this->data('failed to get price estimation: ', '/price?' . http_build_query($asked));
        $total = self::real($d, 'total_cost_usdc');

        return Reply::data(['estimated_cost' => $total, 'currency' => strtoupper($currency), 'price_breakdown' => [
            'compute_cost' => $total - self::real($d, 'ionet_fee') - self::real($d, 'currency_conversion_fee'), 'total_cost' => $total, 'hourly_rate' => $total / ($amount * $each)
        ], 'estimation_valid' => true]);
    }

    private function begin(mixed $b): Reply
    {
        $b instanceof \stdClass || Stop::refuse(self::BAD);
        [$config, $registry] = [Field::get($b, 'container_config'), Field::get($b, 'registry_config')];
        $name = Field::str($b, 'resource_private_name');
        $name !== '' || Stop::refuse('resource_private_name is required');
        $places = self::ids($b, 'location_ids') ?? Stop::refuse('location_ids is required');
        $hardware = self::whole($b, 'hardware_id');
        $hardware > 0 || Stop::refuse('hardware_id is required');
        Field::str($registry, 'image_url') !== '' || Stop::refuse('registry_config.image_url is required');
        $gpus = self::whole($b, 'gpus_per_container');
        $gpus > 0 || Stop::refuse('gpus_per_container must be at least 1');
        $hours = self::whole($b, 'duration_hours');
        $hours > 0 || Stop::refuse('duration_hours must be at least 1');
        self::whole($config, 'replica_count') > 0 || Stop::refuse('container_config.replica_count must be at least 1');
        $r = $this->json('failed to deploy container: ', 'POST', '/deploy', [
            'resource_private_name' => $name, 'duration_hours' => $hours, 'gpus_per_container' => $gpus, 'hardware_id' => $hardware, 'location_ids' => $places,
            'container_config' => (object) self::pick($config, ['replica_count', 'env_variables', 'secret_env_variables', 'entrypoint', 'traffic_port', 'args']),
            'registry_config' => (object) self::pick($registry, ['image_url', 'registry_username', 'registry_secret'])
        ]);

        return Reply::data(['deployment_id' => Field::str($r, 'deployment_id'), 'message' => 'Deployment created successfully', 'status' => Field::str($r, 'status')]);
    }

    // Đọc câu trả lời. io.net bỏ trống hoặc gửi null nên trường nào cũng có giá trị thay thế

    private static function real(mixed $c, string $name): float
    {
        return Field::num($c, $name) ?? 0.0;
    }

    private static function whole(mixed $c, string $name): int
    {
        return (int) self::real($c, $name);
    }

    /**
     * Giây tính từ 1970, 0 khi không đọc được. Giờ không ghi múi là giờ UTC
     *
     * @param bool $strict Phải ghi múi giờ, không thì null
     */
    private static function when(string $text, bool $strict = false): ?int
    {
        if (!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?(Z|[+-]\d\d:\d\d)?$/Di', trim($text), $m) or ($strict and !isset($m[2]))) {
            return $strict ? null : 0;
        }
        try {
            return max((new \DateTimeImmutable(trim($text), new \DateTimeZone('UTC')))->getTimestamp(), 0);
        } catch (\Exception) {
            return $strict ? null : 0;
        }
    }

    /**
     * Các trường có giá trị trong số này, để gửi tiếp
     */
    private static function pick(mixed $c, array $names): array
    {
        $out = [];
        foreach ($names as $n) {
            $v = Field::get($c, $n);
            $v === null || $v === '' || $out[$n] = $v;
        }

        return $out;
    }

    /**
     * @return array{0: array, 1: int} Các loại phần cứng, và tổng số còn trống
     */
    private static function hardware(mixed $d): array
    {
        [$out, $free] = [[], 0];
        foreach (Field::items($d, 'hardware') as $c) {
            $id = self::whole($c, 'hardware_id');
            $count = self::whole($c, 'available');
            $brand = trim(Field::str($c, 'brand_name'));
            $free += $count;
            $out[] = ['id' => $id, 'name' => trim(Field::str($c, 'hardware_name')) ?: 'Hardware ' . $id, 'gpu_type' => '', 'gpu_memory' => 0, 'max_gpus' => self::whole($c, 'max_gpus_per_container'), 'hourly_rate' => 0, 'available' => $count > 0]
                + ($brand === '' ? [] : ['brand_name' => $brand]) + ($count === 0 ? [] : ['available_count' => $count]);
        }

        return [$out, self::whole($d, 'total') ?: $free];
    }

    private function places(): Reply
    {
        $d = $this->data('failed to list locations: ', '/locations', true);
        [$out, $free] = [[], 0];
        foreach (Field::items($d, 'locations') as $c) {
            $free += self::whole($c, 'available');
            $iso = strtoupper(trim(Field::str($c, 'iso2')));
            $out[] = ['id' => self::whole($c, 'id'), 'name' => Field::str($c, 'name')] + ($iso === '' ? [] : ['iso2' => $iso]) + self::pick($c, ['region', 'country', 'latitude', 'longitude', 'available', 'description']);
        }

        return Reply::data(['locations' => $out, 'total' => self::whole($d, 'total') ?: ($free ?: count($out))]);
    }

    private function replicas(): Reply
    {
        $req = $this->app->req;
        $req->query('hardware_id') !== '' || Stop::refuse('hardware_id parameter is required');
        $id = $req->queryInt('hardware_id');
        $id > 0 || Stop::refuse('invalid hardware_id parameter');
        $gpus = max($req->queryInt('gpu_count', 1), 1);
        $r = $this->json('failed to get available replicas: ', 'GET', '/available-replicas?hardware_id=' . $id . '&hardware_qty=' . $gpus);

        return Reply::data(['replicas' => array_map(fn ($c) => [
            'location_id' => self::whole($c, 'id'), 'location_name' => Field::str($c, 'name'), 'hardware_id' => $id, 'hardware_name' => '', 'available_count' => self::whole($c, 'available_replicas'), 'max_gpus' => $gpus
        ], Field::items($r, 'data'))]);
    }

    private function rigs(bool $search): Reply
    {
        $req = $this->app->req;
        $page = new Page($req);
        $word = mb_strtolower(trim($req->query('keyword')));
        $state = strtolower(trim($req->query('status')));
        $d = $this->data('failed to list deployments: ', '/deployments?' . http_build_query(['page' => $page->number, 'page_size' => $page->size, 'sort_by' => 'created_at', 'sort_order' => 'desc'] + ($state === '' ? [] : ['status' => $state])));
        $counts = array_fill_keys(self::STATES, 0);
        $out = [];
        foreach (Field::items($d, 'deployments') as $c) {
            $is = strtolower(trim(Field::str($c, 'status')));
            $counts[$is] = ($counts[$is] ?? 0) + 1;
            $name = Field::str($c, 'name');
            if (!$search or $word === '' or str_contains(mb_strtolower($name), $word)) {
                $out[] = self::line($c, $name, self::whole($c, 'hardware_quantity'));
            }
        }
        $total = $search && $word !== '' ? count($out) : self::whole($d, 'total');

        return Reply::data(['items' => $out, 'page' => $page->number, 'page_size' => $page->size] + ($search ? [] : ['status_counts' => ['all' => $total] + $counts]) + ['total' => $total]);
    }

    private static function left(int $minutes): string
    {
        [$hours, $rest] = [intdiv($minutes, 60), $minutes % 60];

        return $hours > 0 ? $hours . ' hour ' . $rest . ' minutes' : ($rest > 0 ? $rest . ' minutes' : 'completed');
    }

    /**
     * Một dòng trong danh sách của console
     */
    private static function line(mixed $c, string $name, int $count): array
    {
        $made = self::when(Field::str($c, 'created_at')) ?: time();
        $left = self::whole($c, 'compute_minutes_remaining');
        [$brand, $hardware] = [Field::str($c, 'brand_name'), Field::str($c, 'hardware_name')];

        return [
            'brand_name' => $brand, 'completed_percent' => self::real($c, 'completed_percent'), 'compute_minutes_remaining' => $left, 'compute_minutes_served' => self::whole($c, 'compute_minutes_served'),
            'container_name' => $name, 'created_at' => $made, 'deployment_name' => $name, 'description' => '', 'hardware_info' => $brand . ' ' . $hardware . ' x' . $count, 'hardware_name' => $hardware,
            'hardware_quantity' => $count, 'id' => Field::str($c, 'id'), 'instance_count' => $count, 'model_name' => '', 'model_version' => '', 'provider' => 'io.net',
            'resource_config' => ['cpu' => '', 'gpu' => (string) $count, 'memory' => ''], 'status' => strtolower(Field::str($c, 'status')), 'time_remaining' => self::left($left), 'time_remaining_minutes' => $left,
            'type' => 'Container', 'updated_at' => $made
        ];
    }

    private static function detail(mixed $c): array
    {
        $made = self::when(Field::str($c, 'created_at'));
        $gpus = self::whole($c, 'total_gpus');
        $id = Field::str($c, 'id');
        $config = Field::get($c, 'container_config');

        return [
            'amount_paid' => self::real($c, 'amount_paid'), 'brand_name' => Field::str($c, 'brand_name'), 'completed_percent' => self::real($c, 'completed_percent'),
            'compute_minutes_remaining' => self::whole($c, 'compute_minutes_remaining'), 'compute_minutes_served' => self::whole($c, 'compute_minutes_served'),
            'container_config' => ['entrypoint' => Field::get($config, 'entrypoint'), 'env_variables' => Field::get($config, 'env_variables'), 'traffic_port' => self::whole($config, 'traffic_port'), 'image_url' => Field::str($config, 'image_url')],
            'created_at' => $made, 'deployment_name' => $id, 'description' => '', 'gpus_per_container' => self::whole($c, 'gpus_per_container'), 'hardware_id' => self::whole($c, 'hardware_id'),
            'hardware_name' => Field::str($c, 'hardware_name'), 'id' => $id, 'instance_count' => self::whole($c, 'total_containers'),
            'locations' => array_map(fn ($p) => ['id' => self::whole($p, 'id'), 'iso2' => Field::str($p, 'iso2'), 'name' => Field::str($p, 'name')], Field::items($c, 'locations')),
            'model_name' => '', 'model_version' => '', 'resource_config' => ['cpu' => '', 'gpu' => (string) $gpus, 'memory' => ''], 'status' => strtolower(Field::str($c, 'status')),
            'total_containers' => self::whole($c, 'total_containers'), 'total_gpus' => $gpus, 'updated_at' => $made
        ];
    }

    private static function box(mixed $c, string $rig = ''): array
    {
        return ['brand_name' => Field::str($c, 'brand_name'), 'container_id' => Field::str($c, 'container_id'), 'created_at' => self::when(Field::str($c, 'created_at'))]
            + ($rig === '' ? [] : ['deployment_id' => $rig]) + [
                'device_id' => Field::str($c, 'device_id'), 'events' => array_map(fn ($e) => ['message' => Field::str($e, 'message'), 'time' => self::when(Field::str($e, 'time'))], Field::items($c, 'container_events')),
                'gpus_per_container' => self::whole($c, 'gpus_per_container'), 'hardware' => Field::str($c, 'hardware'), 'public_url' => Field::str($c, 'public_url'),
                'status' => strtolower(trim(Field::str($c, 'status'))), 'uptime_percent' => self::whole($c, 'uptime_percent')
            ];
    }
}
