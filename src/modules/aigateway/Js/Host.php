<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Js;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * `utils`: những gì plugin được nhờ máy chủ. Tất cả chỉ tính trên giá trị đưa vào, việc cần mạng bị từ chối
 */
trait Host
{
    private function plainText(mixed $v): string
    {
        return $v === null || $v instanceof Nil ? '' : $this->text($v);
    }

    private function bytesOf(mixed $v): string
    {
        return $v instanceof Arr && $v->class === 'Uint8Array' ? pack('C*', ...array_map('intval', $v->v)) : $this->plainText($v);
    }

    private function digest(string $name, string $raw, mixed $way): mixed
    {
        return match ($way === null ? 'hex' : $this->plainText($way)) {
            'hex' => bin2hex($raw),
            'base64' => base64_encode($raw),
            'base64url' => self::base64Url($raw),
            'bytes' => new Arr(array_map('floatval', array_values(unpack('C*', $raw))), 'Uint8Array'),
            default => $this->wrong('utils.' . $name . ' encoding must be hex, base64, base64url or bytes')
        };
    }

    private static function base64Url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * JSON với tên các thành viên theo thứ tự chữ cái, như Go viết một map
     */
    private function sortedJson(mixed $v, int $deep = 0): string
    {
        if ($deep > 150) {
            throw new Halt(Halt::DEEP);
        }
        if ($v instanceof Arr) {
            return '[' . implode(',', array_map(fn ($x) => $this->sortedJson($x, $deep + 1), $this->listed($v))) . ']';
        }
        if ($v instanceof Obj) {
            $names = $this->names($v);
            sort($names, SORT_STRING);

            return '{' . implode(',', array_map(fn (string $k) => self::quote($k) . ':' . $this->sortedJson($this->get($v, $k), $deep + 1), $names)) . '}';
        }

        return $this->written($v) ?? 'null';
    }

    private function copied(mixed $v, int $deep = 0): mixed
    {
        if (!$v instanceof Obj) {
            return $v === Nil::Unset ? null : $v;
        }
        if ($deep > 150) {
            $this->wrong('json.clone: value is nested too deeply or has a cycle');
        }
        $this->tick();
        if ($v instanceof Arr and $v->class === 'Array') {
            return new Arr(array_map(fn ($x) => $this->copied($x, $deep + 1) ?? Nil::Null, $v->v));
        }
        if ($v->class !== 'Object') {
            $this->wrong('json.clone: value is not JSON');
        }
        $out = new Obj();
        foreach ($this->names($v) as $k) {
            $x = $this->copied($this->get($v, $k), $deep + 1);
            if ($x !== null) {
                $out->p[$k] = $x;
            }
        }

        return $out;
    }

    /**
     * Ký một yêu cầu theo cách của Volcengine
     */
    private function volc(Obj $request): Obj
    {
        $read = [];
        foreach (['Method', 'URL', 'Body', 'AccessKey', 'SecretKey', 'Region', 'Service'] as $name) {
            $read[$name] = $this->plainText($this->get($request, $name));
        }
        if (!preg_match('~^.*?://([^/?#]+)([^?#]*)(?:\?([^#]*))?~', $read['URL'], $m)) {
            $this->throws('Error', 'invalid Volcengine signing URL');
        }
        $pairs = [];
        foreach (explode('&', $m[3] ?? '') as $one) {
            if ($one !== '') {
                [$k, $v] = explode('=', $one, 2) + [1 => ''];
                $pairs[] = rawurlencode(urldecode($k)) . '=' . rawurlencode(urldecode($v));
            }
        }
        sort($pairs, SORT_STRING);
        $area = $read['Region'] === '' ? 'cn-north-1' : $read['Region'];
        $service = $read['Service'] === '' ? 'cv' : $read['Service'];
        $when = $this->num($this->get($request, 'Timestamp') ?? 0.0);
        $at = is_finite($when) && (int) $when !== 0 ? (int) $when : $this->now;
        $day = gmdate('Ymd', $at);
        $time = gmdate('Ymd\THis\Z', $at);
        $body = hash('sha256', $read['Body']);
        $lines = ['host' => $m[1], 'x-content-sha256' => $body, 'x-date' => $time];
        $own = $this->get($request, 'Headers');
        foreach ($own instanceof Obj ? $this->names($own) : [] as $name) {
            $lines[strtolower($name)] ??= trim($this->plainText($this->get($own, $name)));
        }
        ksort($lines, SORT_STRING);
        $head = '';
        foreach ($lines as $name => $value) {
            $head .= $name . ':' . $value . "\n";
        }
        $list = implode(';', array_keys($lines));
        $whole = strtoupper($read['Method']) . "\n" . ($m[2] === '' ? '/' : $m[2]) . "\n" . implode('&', $pairs) . "\n" . $head . "\n" . $list . "\n" . $body;
        $scope = $day . '/' . $area . '/' . $service . '/request';
        $key = $read['SecretKey'];
        foreach ([$day, $area, $service, 'request'] as $part) {
            $key = hash_hmac('sha256', $part, $key, true);
        }
        $seal = hash_hmac('sha256', "HMAC-SHA256\n" . $time . "\n" . $scope . "\n" . hash('sha256', $whole), $key);
        $out = new Obj();
        $out->p = ['Authorization' => 'HMAC-SHA256 Credential=' . $read['AccessKey'] . '/' . $scope . ', SignedHeaders=' . $list . ', Signature=' . $seal, 'X-Date' => $time, 'X-Content-Sha256' => $body];

        return $out;
    }

    private function hostTool(string $name, array $args): mixed
    {
        $a = $args[0] ?? null;
        $b = $args[1] ?? null;
        switch ($name) {
            case 'clone': return $a === null ? $this->wrong('json.clone requires a JSON value') : $this->copied($a);
            case 'unixNow': return (float) $this->now;
            case 'base64': return base64_encode($this->plainText($a));
            case 'base64URL': return self::base64Url($this->plainText($a));
            case 'base64URLDecode':
                $t = $this->plainText($a);
                $raw = preg_match('/^[\w-]*$/D', $t) && strlen($t) % 4 !== 1 ? base64_decode(strtr($t, '-_', '+/'), true) : false;

                return $raw === false ? $this->throws('Error', 'illegal base64 data') : Text::mended($raw);
            case 'sha256': return $this->digest($name, hash('sha256', $this->bytesOf($a), true), $b);
            case 'hmacSHA256': return $this->digest($name, hash_hmac('sha256', $this->bytesOf($a), $this->bytesOf($b), true), $args[2] ?? null);
            case 'jwtSignHS256':
                $t = self::base64Url('{"alg":"HS256","typ":"JWT"}') . '.' . self::base64Url($this->sortedJson($a));

                return $t . '.' . self::base64Url(hash_hmac('sha256', $t, $this->plainText($b), true));
            case 'signRS256':
                // Khóa riêng dạng PEM, dùng để đăng nhập tài khoản dịch vụ của Google
                $key = @openssl_pkey_get_private(str_replace('\n', "\n", $this->plainText($b)));
                if (!$key or !openssl_sign($this->bytesOf($a), $seal, $key, OPENSSL_ALGO_SHA256)) {
                    $this->throws('Error', 'invalid RSA private key');
                }

                return $this->digest($name, $seal, $args[2] ?? 'base64url');
            case 'volcSignV4': return $a instanceof Obj ? $this->volc($a) : $this->wrong('volcSignV4 request must be an object');
            case 'uuid':
                $h = $this->seed === '' ? bin2hex(random_bytes(16)) : hash('sha256', $this->seed . '/' . ++$this->drawn);

                return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-4' . substr($h, 13, 3) . '-a' . substr($h, 17, 3) . '-' . substr($h, 20, 12);
            case 'hasCapability': return false;
            // Cổng này không mở tệp nằm trong yêu cầu: plugin được báo là không có tệp nào
            case 'attachments': return new Arr();
            case 'mediaText': return Nil::Null;
            case 'keywords':
                $field = $this->text($a);
                $list = $this->lists[$field] ?? $this->wrong('utils.keywords: "' . $field . '" is not a keywords field of the instance config');
                $o = $args[2] ?? null;

                return new Arr($list->find($this->text($b), $o instanceof Obj && $this->truth($this->get($o, 'caseSensitive'))));
            case 'paramOverride':
                try {
                    return $this->parsed(Override::run($this->written($a) ?? 'null', $this->written($b) ?? 'null', $this->about));
                } catch (Unfit $e) {
                    $this->throws('Error', $e->getMessage());
                }
        }
        $this->throws('Error', 'utils.' . $name . ' is not supported by this gateway');
    }
}
