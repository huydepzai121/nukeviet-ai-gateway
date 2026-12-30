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
 * Những tên có sẵn: Object, Array, Map, Set, các hàm toàn cục, và chỗ chọn hàm để chạy
 */
trait Things
{
    private const NATIVE = [
        'Array' => ['at' => 1, 'concat' => 1, 'every' => 1, 'fill' => 1, 'filter' => 1, 'find' => 1, 'findIndex' => 1, 'findLast' => 1, 'findLastIndex' => 1, 'flat' => 1, 'flatMap' => 1, 'forEach' => 1, 'includes' => 1, 'indexOf' => 1, 'join' => 1, 'keys' => 1, 'lastIndexOf' => 1, 'map' => 1, 'pop' => 1, 'push' => 1, 'reduce' => 1, 'reduceRight' => 1, 'reverse' => 1, 'shift' => 1, 'slice' => 1, 'some' => 1, 'sort' => 1, 'splice' => 1, 'toSorted' => 1, 'toReversed' => 1, 'toString' => 1, 'unshift' => 1, 'values' => 1, 'entries' => 1],
        'String' => ['at' => 1, 'charAt' => 1, 'charCodeAt' => 1, 'codePointAt' => 1, 'concat' => 1, 'endsWith' => 1, 'includes' => 1, 'indexOf' => 1, 'lastIndexOf' => 1, 'localeCompare' => 1, 'match' => 1, 'matchAll' => 1, 'normalize' => 1, 'padEnd' => 1, 'padStart' => 1, 'repeat' => 1, 'replace' => 1, 'replaceAll' => 1, 'search' => 1, 'slice' => 1, 'split' => 1, 'startsWith' => 1, 'substr' => 1, 'substring' => 1, 'toLowerCase' => 1, 'toString' => 1, 'toUpperCase' => 1, 'trim' => 1, 'trimEnd' => 1, 'trimStart' => 1, 'valueOf' => 1],
        'Number' => ['toFixed' => 1, 'toPrecision' => 1, 'toString' => 1, 'valueOf' => 1],
        'Boolean' => ['toString' => 1, 'valueOf' => 1],
        'Object' => ['hasOwnProperty' => 1, 'toString' => 1, 'valueOf' => 1, 'propertyIsEnumerable' => 1, 'isPrototypeOf' => 1],
        'Function' => ['call' => 1, 'apply' => 1, 'bind' => 1, 'toString' => 1],
        'RegExp' => ['test' => 1, 'exec' => 1, 'toString' => 1],
        'Map' => ['get' => 1, 'set' => 1, 'has' => 1, 'delete' => 1, 'clear' => 1, 'forEach' => 1, 'keys' => 1, 'values' => 1, 'entries' => 1],
        'Set' => ['add' => 1, 'has' => 1, 'delete' => 1, 'clear' => 1, 'forEach' => 1, 'keys' => 1, 'values' => 1, 'entries' => 1],
        'TextEncoder' => ['encode' => 1],
        'OfObject' => ['keys' => 1, 'values' => 1, 'entries' => 1, 'assign' => 1, 'fromEntries' => 1, 'freeze' => 1, 'isFrozen' => 1, 'create' => 1, 'getPrototypeOf' => 1, 'hasOwn' => 1, 'is' => 1, 'getOwnPropertyNames' => 1],
        'OfArray' => ['isArray' => 1, 'from' => 1, 'of' => 1],
        'OfNumber' => ['isFinite' => 1, 'isInteger' => 1, 'isNaN' => 1, 'isSafeInteger' => 1, 'parseFloat' => 1, 'parseInt' => 1],
        'OfString' => ['fromCharCode' => 1, 'fromCodePoint' => 1],
        'OfDate' => ['now' => 1],
        'Math' => ['abs' => 1, 'ceil' => 1, 'floor' => 1, 'round' => 1, 'trunc' => 1, 'sign' => 1, 'min' => 1, 'max' => 1, 'pow' => 1, 'sqrt' => 1, 'cbrt' => 1, 'log' => 1, 'log2' => 1, 'log10' => 1, 'exp' => 1, 'hypot' => 1, 'random' => 1],
        'JSON' => ['parse' => 1, 'stringify' => 1],
        'console' => ['log' => 1, 'info' => 1, 'warn' => 1, 'error' => 1, 'debug' => 1],
        'utils' => ['base64' => 1, 'base64URL' => 1, 'base64URLDecode' => 1, 'hmacSHA256' => 1, 'jwtSignHS256' => 1, 'sha256' => 1, 'unixNow' => 1, 'uuid' => 1, 'volcSignV4' => 1, 'hasCapability' => 1, 'fetch' => 1, 'paramOverride' => 1, 'attachments' => 1, 'media' => 1, 'mediaRead' => 1, 'mediaText' => 1, 'keywords' => 1, 'signRS256' => 1],
        'utils.json' => ['clone' => 1],
    ];
    private const PROTOTYPES = ['Array' => 1, 'String' => 1, 'Number' => 1, 'Boolean' => 1, 'Object' => 1, 'Function' => 1, 'RegExp' => 1, 'Map' => 1, 'Set' => 1];
    private const GLOBALS = ['Object', 'Array', 'String', 'Number', 'Boolean', 'RegExp', 'Map', 'Set', 'Error', 'TypeError', 'RangeError', 'SyntaxError', 'ReferenceError', 'Date', 'Uint8Array', 'TextEncoder', 'parseInt', 'parseFloat', 'isNaN', 'isFinite', 'encodeURIComponent', 'decodeURIComponent', 'encodeURI', 'decodeURI'];
    private const CONSTANTS = [
        'Number' => ['MAX_SAFE_INTEGER' => 9007199254740991.0, 'MIN_SAFE_INTEGER' => -9007199254740991.0, 'NaN' => NAN, 'POSITIVE_INFINITY' => INF, 'NEGATIVE_INFINITY' => -INF, 'EPSILON' => PHP_FLOAT_EPSILON, 'MAX_VALUE' => PHP_FLOAT_MAX],
        'Math' => ['PI' => M_PI, 'E' => M_E, 'LN2' => M_LN2, 'LN10' => M_LN10, 'SQRT2' => M_SQRT2],
    ];

    private function fillGlobals(): void
    {
        foreach (self::GLOBALS as $name) {
            $this->globals[$name] = new Func(kind: 'Global', name: $name);
        }
        foreach (['Math', 'JSON', 'console', 'utils'] as $name) {
            $this->globals[$name] = new Obj('Space', $name);
        }
        $this->globals['utils']->p['json'] = new Obj('Space', 'utils.json');
        $this->globals['NaN'] = NAN;
        $this->globals['Infinity'] = INF;
        $this->globals['this'] = null;
    }

    private function native(string $family, string $name, mixed $this_, array $args): mixed
    {
        $a = $args[0] ?? null;
        switch ($family) {
            case 'Array': return $this->arrayMethod($name, $this_, $args);
            case 'String': return $this->textMethod($name, $this_, $args);
            case 'Number':
            case 'Boolean': return $this->numberMethod($name, $this_, $args);
            case 'Object':
                return match ($name) {
                    'hasOwnProperty', 'propertyIsEnumerable' => $this_ instanceof Obj && $this->has($this_, $this->text($a)),
                    'toString' => $this->tagOf($this_),
                    'isPrototypeOf' => false,
                    default => $this_
                };
            case 'Function':
                return match ($name) {
                    'call' => $this->call($this_, $a, array_slice($args, 1)),
                    'apply' => $this->call($this_, $a, ($args[1] ?? null) instanceof Obj ? $this->listed($args[1]) : []),
                    'bind' => $this_ instanceof Func ? new Func(bound: [$this_, $a, array_slice($args, 1)]) : $this->wrong('Bind must be called on a function'),
                    default => $this->text($this_)
                };
            case 'RegExp': return $this->regexMethod($name, $this_, $args);
            case 'Map':
            case 'Set': return $this->mapMethod($name, $this_, $args);
            case 'TextEncoder':
                $t = $a === null ? '' : $this->text($a);
                $this->fits(16 * strlen($t));

                return new Arr($t === '' ? [] : array_map('floatval', array_values(unpack('C*', Text::mended($t)))), 'Uint8Array');
            case 'Math': return $this->math($name, $args);
            case 'JSON':
                if ($name === 'parse') {
                    return $this->parsed($this->text($a));
                }

                return $this->written($a, $args[1] ?? null, $args[2] ?? null);
            case 'console':
                if (count($this->log) < 100) {
                    $this->log[] = implode(' ', array_map($this->text(...), $args));
                }

                return null;
            case 'OfObject': return $this->objectFunction($name, $args);
            case 'OfArray':
                return match ($name) {
                    'isArray' => $a instanceof Arr && $a->class === 'Array',
                    'of' => new Arr($args),
                    default => $this->arrayFrom($a, $args[1] ?? null)
                };
            case 'OfNumber':
                if ($name !== 'parseInt' and $name !== 'parseFloat') {
                    return is_float($a) && match ($name) {
                        'isFinite' => is_finite($a),
                        'isNaN' => is_nan($a),
                        'isInteger' => is_finite($a) && floor($a) === $a,
                        default => is_finite($a) && floor($a) === $a && abs($a) <= 9007199254740991.0
                    };
                }

                return $this->global($name, $args);
            case 'OfDate': return $this->now * 1000.0;
            case 'utils':
            case 'utils.json': return $this->hostTool($name, $args);
        }

        return $this->global($name, $args);
    }

    private function tagOf(mixed $v): string
    {
        return '[object ' . match (true) {
            $v === null, $v === Nil::Unset => 'Undefined',
            $v === Nil::Null => 'Null',
            is_bool($v) => 'Boolean',
            is_float($v) => 'Number',
            is_string($v) => 'String',
            $v->class === 'Error' => 'Error',
            in_array($v->class, ['Array', 'Function', 'RegExp', 'Map', 'Set', 'Uint8Array'], true) => $v->class,
            default => 'Object'
        } . ']';
    }

    private function arrayFrom(mixed $from, mixed $f): Arr
    {
        if ($from instanceof Obj and $from->class === 'Object') {
            $n = $this->num($this->get($from, 'length'));
            if ($n > 1000000) {
                $this->throws('RangeError', 'Invalid array length');
            }
            $items = [];
            for ($i = 0; $i < $n; ++$i) {
                $items[] = $this->get($from, (string) $i);
            }
        } else {
            $items = $this->listed($from);
        }
        if ($f !== null) {
            foreach ($items as $i => $v) {
                $items[$i] = $this->call($f, null, [$v, (float) $i]);
            }
        }

        return new Arr($items);
    }

    private function objectFunction(string $name, array $args): mixed
    {
        $v = $args[0] ?? null;
        if (in_array($name, ['keys', 'getOwnPropertyNames', 'values', 'entries', 'assign', 'getPrototypeOf', 'hasOwn'], true) and ($v === null or $v instanceof Nil)) {
            $this->wrong('Cannot convert undefined or null to object');
        }
        switch ($name) {
            case 'keys':
            case 'getOwnPropertyNames': return new Arr($this->names($v));
            case 'values': return new Arr(array_map(fn (string $k) => $this->get($v, $k), $this->names($v)));
            case 'entries': return new Arr(array_map(fn (string $k) => new Arr([$k, $this->get($v, $k)]), $this->names($v)));
            case 'assign':
                foreach (array_slice($args, 1) as $from) {
                    foreach ($this->names($from) as $k) {
                        $this->put($v, $k, $this->get($from, $k));
                    }
                }

                return $v;
            case 'fromEntries':
                $out = new Obj();
                foreach ($this->listed($v) as $pair) {
                    $out->p[$this->text($this->getAt($pair, 0.0))] = $this->getAt($pair, 1.0);
                }

                return $out;
            case 'freeze':
                if ($v instanceof Obj) {
                    $v->frozen = true;
                }

                return $v;
            case 'isFrozen': return !$v instanceof Obj || $v->frozen;
            case 'create':
                $out = new Obj();
                $out->proto = $v instanceof Obj ? $v : null;

                return $out;
            case 'getPrototypeOf':
                return $v instanceof Obj ? ($v->proto ?? ($v->class === 'Object' ? new Obj('Space', 'Object') : Nil::Null)) : Nil::Null;
            case 'hasOwn': return $v instanceof Obj && $this->has($v, $this->text($args[1] ?? null));
        }
        // Object.is
        $w = $args[1] ?? null;
        if (is_float($v) and is_float($w)) {
            return (is_nan($v) && is_nan($w)) || pack('E', $v) === pack('E', $w);
        }

        return $v === $w;
    }

    private function mapMethod(string $name, mixed $o, array $args): mixed
    {
        if (!$o instanceof Coll) {
            $this->wrong('Method ' . $name . ' called on an incompatible receiver');
        }
        $map = $o->class === 'Map';
        $k = $args[0] ?? null;
        switch ($name) {
            case 'has': return isset($o->items[Coll::key($k)]);
            case 'get': return $o->items[Coll::key($k)][1] ?? null;
            case 'set':
                $o->items[Coll::key($k)] = [$k, $args[1] ?? null];

                return $o;
            case 'add':
                $o->items[Coll::key($k)] ??= [$k, $k];

                return $o;
            case 'delete':
                $had = isset($o->items[Coll::key($k)]);
                unset($o->items[Coll::key($k)]);

                return $had;
            case 'clear':
                $o->items = [];

                return null;
            case 'forEach':
                foreach ($o->items as [$a, $b]) {
                    $this->call($k, null, [$b, $a, $o]);
                }

                return null;
            case 'entries': return new Arr(array_values(array_map(fn (array $x) => new Arr($x), $o->items)));
        }

        return new Arr(array_column($o->items, $map && $name === 'values' ? 1 : 0));
    }

    /**
     * Những gì tạo được bằng `new`, null khi tên này không tạo gì
     */
    private function construct(string $name, array $args): ?Obj
    {
        $a = $args[0] ?? null;
        switch ($name) {
            case 'Error':
            case 'TypeError':
            case 'RangeError':
            case 'SyntaxError':
            case 'ReferenceError':
                $e = $this->error($name, $a === null ? '' : $this->text($a));
                if (($args[1] ?? null) instanceof Obj) {
                    $e->p['cause'] = $this->get($args[1], 'cause');
                }

                return $e;
            case 'Object': return $a instanceof Obj ? $a : new Obj();
            case 'Array':
                if (count($args) === 1 and is_float($a)) {
                    if ($a < 0 or $a > 1000000 or floor($a) !== $a) {
                        $this->throws('RangeError', 'Invalid array length');
                    }

                    return new Arr(array_fill(0, (int) $a, Nil::Unset));
                }

                return new Arr($args);
            case 'Map':
            case 'Set':
                $o = new Coll($name);
                if ($a !== null and $a !== Nil::Null) {
                    foreach ($this->listed($a) as $v) {
                        if ($name === 'Set') {
                            $o->items[Coll::key($v)] ??= [$v, $v];
                        } else {
                            $k = $this->getAt($v, 0.0);
                            $o->items[Coll::key($k)] = [$k, $this->getAt($v, 1.0)];
                        }
                    }
                }

                return $o;
            case 'RegExp':
                $source = $a instanceof Regex ? $a->pattern->source : ($a === null ? '(?:)' : $this->text($a));

                return new Regex($this->pattern($source, isset($args[1]) ? $this->text($args[1]) : ($a instanceof Regex ? $a->pattern->flags : '')));
            case 'Uint8Array':
                if (is_float($a)) {
                    if ($a < 0 or $a > 16000000) {
                        $this->throws('RangeError', 'Invalid typed array length');
                    }
                    $this->fits(16 * (int) $a);

                    return new Arr(array_fill(0, (int) $a, 0.0), 'Uint8Array');
                }

                return new Arr($a === null ? [] : array_map(fn ($v) => (float) (self::int32($this->num($v)) & 255), $this->listed($a)), 'Uint8Array');
            case 'TextEncoder': return new Obj('TextEncoder');
        }

        return null;
    }

    private function global(string $name, array $args): mixed
    {
        $a = $args[0] ?? null;
        switch ($name) {
            case 'String': return $args ? $this->text($a) : '';
            case 'Number': return $args ? $this->num($a) : 0.0;
            case 'Boolean': return $this->truth($a);
            case 'isNaN': return is_nan($this->num($a));
            case 'isFinite': return is_finite($this->num($a));
            case 'parseFloat':
                $t = Text::trim($this->text($a));
                if (preg_match('/^([+-]?)(?:Infinity|((?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?))/', $t, $m)) {
                    $v = isset($m[2]) ? (float) $m[2] : INF;

                    return $m[1] === '-' ? -$v : $v;
                }

                return NAN;
            case 'parseInt':
                $base = self::int32($this->num($args[1] ?? null));
                if ($base !== 0 and ($base < 2 or $base > 36)) {
                    return NAN;
                }
                preg_match('/^([+-]?)(0[xX](?=[\da-fA-F]))?(.*)$/s', Text::trim($this->text($a)), $m);
                if ($m[2] !== '' and $base !== 0 and $base !== 16) {
                    $m[3] = '0';
                }
                $base = $m[2] !== '' && $base === 0 ? 16 : ($base ?: 10);
                $digits = substr('0123456789abcdefghijklmnopqrstuvwxyz', 0, $base);
                $n = strspn(strtolower($m[3]), $digits);
                if (!$n) {
                    return NAN;
                }
                $v = 0.0;
                if ($base === 10) {
                    $v = (float) substr($m[3], 0, $n);
                } else {
                    foreach (str_split(strtolower(substr($m[3], 0, $n))) as $d) {
                        $v = $v * $base + strpos($digits, $d);
                    }
                }

                return $m[1] === '-' ? -$v : $v;
            case 'fromCharCode':
            case 'fromCodePoint':
                $out = '';
                foreach ($args as $x) {
                    $c = $this->num($x);
                    if ($name === 'fromCodePoint' and !($c >= 0 and $c <= 0x10ffff and floor($c) === $c)) {
                        $this->throws('RangeError', 'Invalid code point ' . $this->text($x));
                    }
                    $out = Text::join($out, Text::chr($name === 'fromCharCode' ? self::int32($c) & 0xffff : (int) $c));
                }

                return $out;
            case 'encodeURIComponent':
            case 'encodeURI':
                $t = $this->text($a);
                if (Text::torn($t)) {
                    $this->throws('URIError', 'URI malformed');
                }
                $kept = ['%21' => '!', '%27' => "'", '%28' => '(', '%29' => ')', '%2A' => '*'];
                if ($name === 'encodeURI') {
                    $kept += ['%3B' => ';', '%2F' => '/', '%3F' => '?', '%3A' => ':', '%40' => '@', '%26' => '&', '%3D' => '=', '%2B' => '+', '%24' => '$', '%2C' => ',', '%23' => '#'];
                }

                return strtr(rawurlencode($t), $kept);
            case 'decodeURIComponent':
            case 'decodeURI':
                $t = $this->text($a);
                if (preg_match('/%(?![\da-fA-F]{2})/', $t)) {
                    $this->throws('URIError', 'URI malformed');
                }
                if ($name === 'decodeURI') {
                    $t = (string) preg_replace('/%(3B|2F|3F|3A|40|26|3D|2B|24|2C|23)/i', '%25$1', $t);
                }
                $out = rawurldecode($t);
                if (!mb_check_encoding($out, 'UTF-8')) {
                    $this->throws('URIError', 'URI malformed');
                }

                return $out;
            case 'Date': $this->wrong('Date is not supported here; use utils.unixNow()');
        }

        return $this->construct($name, $args) ?? $this->wrong($name . ' is not a function');
    }
}
