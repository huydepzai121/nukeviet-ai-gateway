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

use NukeViet\Module\aigateway\Relay\Call;
use NukeViet\Module\aigateway\Relay\Channel;
use NukeViet\Module\aigateway\Relay\Core;

/**
 * Một plugin tác vụ đang dùng
 */
final class Gear
{
    private const ONLY_COUNT = ['n', 'count', 'imagecount', 'samplecount', 'batchcount', 'numimages'];

    public function __construct(public readonly string $key, public readonly string $version, public readonly \stdClass $meta, public readonly int $row)
    {
    }

    /**
     * Phần nói tác vụ do plugin nào làm
     */
    public function producer(): array
    {
        return ['key' => $this->key, 'name' => Look::text($this->meta, 'name'), 'version' => $this->version, 'author' => Look::at($this->meta, 'author')];
    }

    /**
     * Tác vụ của kênh loại này có thuộc về plugin không
     */
    public function serves(Channel $c): bool
    {
        return $c->type === 61 || $c->type === 60 ? $c->plugin === $this->key : in_array($c->type, Look::items($this->meta, 'channelTypes'), true);
    }

    public function speaks(string $protocol): bool
    {
        foreach (Look::items($this->meta, 'protocols') as $p) {
            if ($p === $protocol or Look::text($p, 'name') === $protocol) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    public function models(): array
    {
        return Look::texts($this->meta, 'models');
    }

    /**
     * Các model mà plugin trả lời được qua một kiểu gọi của cổng
     *
     * @return string[]
     */
    public function modelsFor(string $protocol): array
    {
        foreach (Look::items($this->meta, 'protocols') as $p) {
            if (Look::text($p, 'name') === $protocol and Look::texts($p, 'models')) {
                return Look::texts($p, 'models');
            }
        }

        return $this->models();
    }

    /**
     * Tên model như plugin biết: tên của nó, hoặc tên mà một kênh đổi sang
     *
     * @param string[] $list
     */
    public function knows(Core $core, string $model, array $list): ?string
    {
        foreach ($list as $m) {
            if (strcasecmp($m, $model) === 0) {
                return $m;
            }
        }
        foreach ($core->channels->live() as $c) {
            if ($this->serves($c) and $c->serves($model)) {
                $mapped = $c->mapped($model, $core->names);
                if (in_array($mapped, $list, true)) {
                    return $mapped;
                }
            }
        }

        return null;
    }

    /**
     * Máy chủ kèm cổng của một địa chỉ, để so sánh
     */
    private static function host(string $url): string
    {
        $at = parse_url($url);
        $scheme = strtolower((string) ($at['scheme'] ?? ''));

        return empty($at['host']) || !in_array($scheme, ['http', 'https'], true) ? '' : strtolower($at['host']) . ':' . ($at['port'] ?? ($scheme === 'https' ? 443 : 80));
    }

    /**
     * Vì sao plugin không được gọi địa chỉ này cho kênh, rỗng là được
     */
    public function hostProblem(string $url, string $base): string
    {
        $want = self::host($url);
        if ($want === '') {
            return 'plugin request URL must be absolute';
        }
        if (self::host($base) === '') {
            return 'channel base URL is invalid';
        }
        if ($want === self::host($base)) {
            return '';
        }
        $scheme = explode('://', $url)[0];
        foreach (Look::texts($this->meta, 'allowedHosts') as $h) {
            if (self::host($scheme . '://' . trim($h)) === $want) {
                return '';
            }
        }

        return 'plugin request host "' . preg_replace('~[/?].*$~s', '', substr($url, strlen($scheme) + 3)) . '" is not allowed';
    }

    /**
     * Cuộc gọi mà plugin mô tả bằng {url, method, headers, body, bodyType, parts}
     *
     * @param Sent|null $sent Yêu cầu của người gọi, để lấy tệp họ gửi kèm
     * @return Call|string Lý do khi không gọi được
     */
    public function callOf(mixed $plan, string $base, string $fallback, ?Sent $sent = null): Call|string
    {
        if (!$plan instanceof \stdClass) {
            return 'plugin must return a request descriptor';
        }
        $url = Look::text($plan, 'url');
        if (trim($url) === '') {
            return 'plugin returned an empty submit URL';
        }
        $why = $this->hostProblem($url, $base);
        if ($why !== '') {
            return $why;
        }
        $way = strtoupper(trim(Look::text($plan, 'method'))) ?: $fallback;
        if (!in_array($way, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD'], true)) {
            return 'plugin returned an unsupported request method';
        }
        $call = new Call($url, '', $way);
        $call->headers = [];
        foreach ((array) Look::object($plan, 'headers') as $name => $v) {
            $v = is_string($v) ? $v : (string) json_encode($v);
            if (!preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/D', (string) $name) or ($v !== '' and !Call::clean($v))) {
                return 'plugin request headers are invalid';
            }
            $v === '' || $call->with((string) $name, $v);
        }
        if (Look::text($plan, 'bodyType') === 'multipart') {
            $out = [];
            foreach (Look::items($plan, 'parts') as $one) {
                $ref = Look::text($one, 'fileRef');
                if ($ref === '') {
                    $v = Look::at($one, 'value');
                    $out[] = ['name' => Look::text($one, 'name'), 'file' => false, 'value' => is_string($v) ? $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
                    continue;
                }
                $part = $sent?->file($ref);
                if ($part === null) {
                    return 'unknown file reference ' . json_encode($ref, JSON_UNESCAPED_SLASHES);
                }
                $out[] = ['name' => Look::text($one, 'name'), 'filename' => Look::text($one, 'filename') ?: $part['filename']] + $part;
            }
            [$call->body, $type] = Sent::form($out);
            unset($call->headers['content-type']);

            return $call->with('Content-Type', $type);
        }
        $body = Look::at($plan, 'body');
        if ($body === null) {
            return $call;
        }
        if (!is_string($body)) {
            $why = '';
            $body = $this->fill($body, $sent, $why);
            if ($why !== '') {
                return $why;
            }
            $body = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $call->body = (string) $body;

        return $call;
    }

    /**
     * Đặt tệp vào chỗ của {"__fileRef": ...}
     */
    private function fill(mixed $v, ?Sent $sent, string &$why): mixed
    {
        if ($v instanceof \stdClass and property_exists($v, '__fileRef')) {
            $ref = Look::text($v, '__fileRef');
            $part = $sent?->file($ref);
            $shown = json_encode($ref, JSON_UNESCAPED_SLASHES);
            if ($part === null) {
                $why = 'unknown file reference ' . $shown;

                return null;
            }
            $most = (int) (Look::number($v, 'maxBytes') ?: 67108864);
            if ($part['size'] > $most) {
                $why = 'file ' . $shown . ' exceeds the ' . $most . ' byte limit';

                return null;
            }
            $load = base64_encode(Sent::bytes($part));
            switch (Look::text($v, 'encoding')) {
                case 'base64': return $load;
                case 'dataUrl': return 'data:' . (Look::text($v, 'mimeType') ?: $part['kind']) . ';base64,' . $load;
            }
            $why = 'file placeholder encoding must be "base64" or "dataUrl"';

            return null;
        }
        if ($v instanceof \stdClass or is_array($v)) {
            foreach ($v as $k => $x) {
                if ($x instanceof \stdClass or is_array($x)) {
                    $x = $this->fill($x, $sent, $why);
                    is_array($v) ? $v[$k] = $x : $v->{$k} = $x;
                }
            }
        }

        return $v;
    }

    /**
     * Những con số plugin nói về cỡ của tác vụ, số dương nào cũng nhân vào giá
     *
     * @return array<string, float>|string Lý do khi số không dùng được
     */
    public function facts(string $model, mixed $raw): array|string
    {
        if (!$raw instanceof \stdClass) {
            return [];
        }
        $schema = Look::object($this->meta, 'usageSchema');
        foreach (Look::items($this->meta, 'usageProfiles') as $one) {
            if (in_array(strtolower($model), array_map('strtolower', Look::texts($one, 'models')), true)) {
                $schema = Look::object($one, 'usageSchema') ?? $schema;
            }
        }
        $out = [];
        foreach ($raw as $name => $n) {
            $rule = Look::object($schema, (string) $name);
            if (!is_int($n) and !is_float($n)) {
                if (Look::text($rule, 'type') === 'number') {
                    return 'plugin usage value must be a number';
                }
                continue;
            }
            if ($n < 0 or !is_finite((float) $n)) {
                return 'plugin usage value must be a finite non-negative number';
            }
            $most = Look::number($rule, 'max') ?: (in_array(str_replace(['_', '-'], '', strtolower((string) $name)), self::ONLY_COUNT, true) ? 128 : 3600);
            if ($n > $most and !in_array(Look::text($rule, 'unit'), ['token', 'credit'], true)) {
                return 'plugin usage value exceeds the host limit';
            }
            $n > 0 && $out[(string) $name] = (float) $n;
        }

        return $out;
    }
}
