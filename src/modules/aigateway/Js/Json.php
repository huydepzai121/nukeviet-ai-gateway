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
 * JSON vào và ra khỏi máy
 */
trait Json
{
    /**
     * Đọc JSON thành giá trị, ném SyntaxError của JavaScript khi hỏng
     */
    public function parsed(string $t): mixed
    {
        $this->fits(strlen($t) * 6);
        $v = json_decode($t, false, 502);
        if ($v === null and ($code = json_last_error()) !== JSON_ERROR_NONE) {
            if ($code === JSON_ERROR_UTF16) {
                // Nửa ký tự lẻ viết bằng \u
                return $this->parsed((string) preg_replace('/(\\\\u[dD][89abAB][\da-fA-F]{2}\\\\u[dD][c-fC-F][\da-fA-F]{2})(*SKIP)(*F)|(?<!\\\\)((?:\\\\\\\\)*)\\\\u[dD][89a-fA-F][\da-fA-F]{2}/', '$2\ufffd', $t));
            }
            if ($code === JSON_ERROR_UTF8 and !mb_check_encoding($t, 'UTF-8')) {
                return $this->parsed(mb_scrub($t, 'UTF-8'));
            }
            $this->badJson($t, $code);
        }

        return $this->taken($v);
    }

    /**
     * Giá trị PHP của json_decode thành giá trị của máy
     */
    private function taken(mixed $v): mixed
    {
        if (is_int($v)) {
            return (float) $v;
        }
        if ($v === null) {
            return Nil::Null;
        }
        if (is_array($v)) {
            return new Arr(array_map($this->taken(...), $v));
        }
        if ($v instanceof \stdClass) {
            $o = new Obj();
            foreach ((array) $v as $k => $x) {
                $o->p[$k] = $this->taken($x);
            }

            return $o;
        }

        return $v;
    }

    private function badJson(string $t, int $code): never
    {
        if ($code === JSON_ERROR_DEPTH) {
            $this->throws('SyntaxError', 'JSON is nested too deeply');
        }
        if ($code === JSON_ERROR_INVALID_PROPERTY_NAME) {
            $this->throws('SyntaxError', 'JSON has a member name that is not allowed');
        }
        // Tìm chỗ hỏng: đi qua từng từ hợp lệ, giữ chồng ngoặc
        $at = 0;
        $n = strlen($t);
        $open = [];
        $want = 'value';
        while (true) {
            $at += strspn($t, " \n\t\r", $at);
            if ($at >= $n) {
                break;
            }
            $c = $t[$at];
            $top = $open ? $open[count($open) - 1] : '';
            if ($want === 'value' or $want === 'first') {
                if ($c === ']' and $want === 'first' and $top === '[') {
                    array_pop($open);
                    $want = 'end';
                    ++$at;
                    continue;
                }
                if ($c === '{' or $c === '[') {
                    $open[] = $c;
                    $want = $c === '{' ? 'firstname' : 'first';
                    ++$at;
                    continue;
                }
                if (!preg_match('/\G(?:"(?:[^"\\\\\x00-\x1f]|\\\\(?:["\\\\\/bfnrt]|u[\da-fA-F]{4}))*"|-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?|true|false|null)/', $t, $m, 0, $at)) {
                    if ($c === '"') {
                        preg_match('/\G"(?:[^"\\\\\x00-\x1f]|\\\\(?:["\\\\\/bfnrt]|u[\da-fA-F]{4}))*/', $t, $m, 0, $at);
                        $at += strlen($m[0]);
                    }
                    break;
                }
                $at += strlen($m[0]);
                $want = 'end';
            } elseif ($want === 'name' or $want === 'firstname') {
                if ($c === '}' and $want === 'firstname') {
                    array_pop($open);
                    $want = 'end';
                    ++$at;
                    continue;
                }
                if (!preg_match('/\G"(?:[^"\\\\\x00-\x1f]|\\\\(?:["\\\\\/bfnrt]|u[\da-fA-F]{4}))*"/', $t, $m, 0, $at)) {
                    break;
                }
                $at += strlen($m[0]);
                $want = 'colon';
            } elseif ($want === 'colon') {
                if ($c !== ':') {
                    break;
                }
                ++$at;
                $want = 'value';
            } else {
                if ($c === ',' and $top !== '') {
                    $want = $top === '{' ? 'name' : 'value';
                } elseif (($c === '}' and $top === '{') or ($c === ']' and $top === '[')) {
                    array_pop($open);
                } else {
                    break;
                }
                ++$at;
            }
        }
        if ($at >= $n) {
            $this->throws('SyntaxError', 'Unexpected end of JSON input');
        }
        $this->throws('SyntaxError', "Unexpected token '" . (Text::chars(substr($t, $at, 4))[0] ?? '') . "' in JSON at position " . Text::unitOf($t, $at));
    }

    /**
     * Giá trị viết thành JSON, null khi JSON không chứa được
     */
    public function written(mixed $v, mixed $by = null, mixed $space = null): ?string
    {
        $step = is_float($space) ? str_repeat(' ', (int) max(0, min(10, $space))) : (is_string($space) ? Text::part($space, 0, 10) : '');
        $only = $by instanceof Arr ? array_map($this->text(...), $by->v) : null;

        return $this->jsonOf($v, '', new Obj(), $by instanceof Func ? $by : null, $only, $step, []);
    }

    /**
     * @param string[]|null $only
     * @param array<int, true> $open Các đối tượng đang viết dở
     */
    private function jsonOf(mixed $v, string $name, mixed $holder, ?Func $by, ?array $only, string $step, array $open): ?string
    {
        if ($v instanceof Obj and ($f = $v->p['toJSON'] ?? null) instanceof Func) {
            $v = $this->call($f, $v, [$name]);
        }
        if ($by) {
            $v = $this->call($by, $holder, [$name, $v]);
        }
        $this->tick();
        if (is_string($v)) {
            return self::quote($v);
        }
        if (is_float($v)) {
            return is_finite($v) ? Text::number($v) : 'null';
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if ($v === Nil::Null) {
            return 'null';
        }
        if (!$v instanceof Obj or $v instanceof Func) {
            return null;
        }
        $id = spl_object_id($v);
        if (isset($open[$id])) {
            $this->wrong('Converting circular structure to JSON');
        }
        if (count($open) > 500) {
            throw new Halt(Halt::DEEP);
        }
        $open[$id] = true;
        $line = $step === '' ? '' : "\n" . str_repeat($step, count($open));
        $end = $step === '' ? '' : "\n" . str_repeat($step, count($open) - 1);
        $parts = [];
        $size = 0;
        if ($v instanceof Arr and $v->class === 'Array') {
            foreach ($v->v as $i => $x) {
                $parts[] = $t = $line . ($this->jsonOf($x === Nil::Unset ? null : $x, $by ? (string) $i : '', $v, $by, $only, $step, $open) ?? 'null');
                $size += strlen($t);
            }
            $this->fits($size);

            return $parts ? '[' . implode(',', $parts) . $end . ']' : '[]';
        }
        $names = $v instanceof Coll || $v instanceof Regex ? [] : ($only ?? $this->names($v));
        foreach ($names as $k) {
            if ($only !== null and !$this->has($v, $k)) {
                continue;
            }
            $t = $this->jsonOf($this->get($v, $k), $k, $v, $by, $only, $step, $open);
            if ($t !== null) {
                $parts[] = $t = $line . self::quote($k) . ($step === '' ? ':' : ': ') . $t;
                $size += strlen($t);
            }
        }
        $this->fits($size);

        return $parts ? '{' . implode(',', $parts) . $end . '}' : '{}';
    }

    public static function quote(string $t): string
    {
        $out = json_encode($t, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS);
        if ($out !== false) {
            return $out;
        }
        // Nửa ký tự lẻ được viết bằng \u, byte hỏng thay bằng dấu hỏi
        $out = '';
        foreach (preg_split('/(\xed[\xa0-\xbf][\x80-\xbf])/', $t, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            $out .= $i % 2 ? sprintf('\u%04x', 0xd000 | (ord($part[1]) & 0x3f) << 6 | (ord($part[2]) & 0x3f)) : substr((string) json_encode($part, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_INVALID_UTF8_SUBSTITUTE), 1, -1);
        }

        return '"' . $out . '"';
    }
}
