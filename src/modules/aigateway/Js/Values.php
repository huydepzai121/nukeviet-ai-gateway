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
 * Đọc, ghi thành viên và đổi kiểu giá trị theo cách của JavaScript
 */
trait Values
{
    /**
     * Chỗ trong mảng mà một tên chỉ tới, null khi tên không phải số
     */
    private static function place(string|int $name): ?int
    {
        if (is_int($name)) {
            return $name >= 0 ? $name : null;
        }

        return $name !== '' && strlen($name) < 10 && ctype_digit($name) && ($name === '0' || $name[0] !== '0') ? (int) $name : null;
    }

    private function item(Arr $o, int $i): mixed
    {
        $v = $o->v[$i] ?? null;

        return $v === Nil::Unset ? null : $v;
    }

    public function get(mixed $v, string|int $name): mixed
    {
        if ($v instanceof Obj) {
            if ($v instanceof Arr) {
                if ($name === 'length') {
                    return (float) count($v->v);
                }
                if (($i = self::place($name)) !== null) {
                    return $this->item($v, $i);
                }
            }
            for ($o = $v; $o !== null; $o = $o->proto) {
                if (isset($o->p[$name])) {
                    return $o->p[$name] === Nil::Unset ? null : $o->p[$name];
                }
                if (array_key_exists($name, $o->p)) {
                    return null;
                }
            }

            return $this->builtIn($v, (string) $name);
        }
        $name = (string) $name;
        if (is_string($v)) {
            if ($name === 'length') {
                return (float) Text::length($v);
            }
            if (($i = self::place($name)) !== null) {
                return $this->letter($v, $i);
            }

            return $this->nativeOf('String', $name);
        }
        if (is_float($v)) {
            return $this->nativeOf('Number', $name);
        }
        if (is_bool($v)) {
            return $this->nativeOf('Boolean', $name);
        }
        $this->wrong('Cannot read properties of ' . ($v === Nil::Null ? 'null' : 'undefined') . " (reading '" . $name . "')");
    }

    private function nativeOf(string $family, string $name): ?Func
    {
        return isset(self::NATIVE[$family][$name]) ? new Func(kind: $family, name: $name) : null;
    }

    /**
     * Thành viên mà máy có sẵn cho một đối tượng
     */
    private function builtIn(Obj $v, string $name): mixed
    {
        switch ($v->class) {
            case 'Map':
            case 'Set':
                if ($name === 'size') {
                    return (float) count($v->items);
                }
                break;
            case 'Error':
                if ($name === 'name') {
                    return $v->kind;
                }
                if ($name === 'stack') {
                    return $this->shown($v);
                }
                break;
            case 'RegExp':
                switch ($name) {
                    case 'source': return $v->pattern->source;
                    case 'flags': return $v->pattern->flags;
                    case 'global': return $v->pattern->global;
                    case 'lastIndex': return $v->lastIndex;
                }
                break;
            case 'Function':
                if ($name === 'name') {
                    return $v->code ? ($v->code->node[1] ?? '') : $v->name;
                }
                if ($name === 'length') {
                    return (float) ($v->code ? count($v->code->node[2]) : 0);
                }
                if ($v->kind === 'Global') {
                    if ($name === 'prototype') {
                        return new Obj('Space', in_array($v->name, ['Array', 'String', 'Number', 'Boolean', 'Function', 'RegExp', 'Map', 'Set'], true) ? $v->name : 'Object');
                    }
                    if (isset(self::CONSTANTS[$v->name][$name])) {
                        return self::CONSTANTS[$v->name][$name];
                    }
                    if ($f = $this->nativeOf('Of' . $v->name, $name)) {
                        return $f;
                    }
                }
                break;
            case 'Space':
                return self::CONSTANTS[$v->kind][$name] ?? $this->nativeOf($v->kind, $name) ?? (isset(self::PROTOTYPES[$v->kind]) ? $this->nativeOf('Object', $name) : null);
        }

        return $this->nativeOf($v->class === 'Uint8Array' ? 'Array' : $v->class, $name) ?? $this->nativeOf('Object', $name);
    }

    public function getAt(mixed $v, mixed $key): mixed
    {
        if (is_float($key) and $key >= 0 and $key < 4e9 and floor($key) === $key) {
            if ($v instanceof Arr) {
                return $this->item($v, (int) $key);
            }
            if (is_string($v)) {
                return $this->letter($v, (int) $key);
            }
        }

        return $this->get($v, is_string($key) ? $key : $this->text($key));
    }

    public function put(mixed $v, string|int $name, mixed $to): void
    {
        if (!$v instanceof Obj) {
            if ($v === null or $v instanceof Nil) {
                $this->wrong('Cannot set properties of ' . ($v === Nil::Null ? 'null' : 'undefined') . " (setting '" . $name . "')");
            }
            $this->wrong("Cannot create property '" . $name . "' on a primitive value");
        }
        if ($v->frozen) {
            $this->wrong("Cannot assign to read only property '" . $name . "' of object");
        }
        if ($v instanceof Arr) {
            if (($i = self::place($name)) !== null) {
                $this->putItem($v, $i, $to);

                return;
            }
            if ($name === 'length' and $v->class === 'Array') {
                $n = $this->num($to);
                if ($n < 0 or $n > 10000000 or is_nan($n)) {
                    $this->throws('RangeError', 'Invalid array length');
                }
                $n = (int) $n;
                if ($n < count($v->v)) {
                    $v->v = array_slice($v->v, 0, $n);
                } else {
                    $this->fits(16 * $n);
                    $v->v = array_pad($v->v, $n, Nil::Unset);
                }

                return;
            }
        } elseif ($v instanceof Regex and $name === 'lastIndex') {
            $v->lastIndex = $to;

            return;
        } elseif ($v->class === 'Space') {
            $this->wrong('Cannot add a property to a built-in object');
        }
        $v->p[$name] = $to;
    }

    private function putItem(Arr $o, int $i, mixed $to): void
    {
        if ($o->frozen) {
            $this->wrong("Cannot assign to read only property '" . $i . "' of object '[object Array]'");
        }
        $n = count($o->v);
        if ($o->class === 'Uint8Array') {
            if ($i < $n) {
                $o->v[$i] = (float) (self::int32($this->num($to)) & 255);
            }

            return;
        }
        if ($i > $n) {
            if ($i > $n + 1000000) {
                $this->throws('RangeError', 'The array has too many holes');
            }
            $this->fits(16 * $i);
            $o->v = array_pad($o->v, $i, Nil::Unset);
        }
        $o->v[$i] = $to;
    }

    public function putAt(mixed $v, mixed $key, mixed $to): void
    {
        if ($v instanceof Arr and is_float($key) and $key >= 0 and $key < 4e9 and floor($key) === $key) {
            $this->putItem($v, (int) $key, $to);

            return;
        }
        $this->put($v, $this->text($key), $to);
    }

    public function has(Obj $o, string|int $name): bool
    {
        if ($o instanceof Arr) {
            if ($name === 'length') {
                return true;
            }
            if (($i = self::place($name)) !== null) {
                return isset($o->v[$i]) ? $o->v[$i] !== Nil::Unset : array_key_exists($i, $o->v);
            }
        }

        return array_key_exists($name, $o->p);
    }

    private function remove(Obj $o, string $name): void
    {
        if ($o->frozen) {
            $this->wrong('Cannot delete property of a frozen object');
        }
        if ($o instanceof Arr and ($i = self::place($name)) !== null) {
            if ($i < count($o->v)) {
                $o->v[$i] = Nil::Unset;
            }

            return;
        }
        unset($o->p[$name]);
    }

    /**
     * @return string[]
     */
    public function names(mixed $v): array
    {
        if ($v instanceof Obj) {
            return $v->names();
        }
        if (is_string($v) and $v !== '') {
            return array_map('strval', range(0, Text::length($v) - 1));
        }

        return [];
    }

    /**
     * Mọi thứ mà for...of hoặc `...` lấy ra từ một giá trị
     *
     * @return array<int, mixed>
     */
    public function listed(mixed $v): array
    {
        if ($v instanceof Arr) {
            if (in_array(Nil::Unset, $v->v, true)) {
                return array_map(fn ($x) => $x === Nil::Unset ? null : $x, $v->v);
            }

            return $v->v;
        }
        if (is_string($v)) {
            $this->fits(strlen($v) * 24);

            return Text::chars($v);
        }
        if ($v instanceof Coll) {
            return array_values($v->class === 'Set' ? array_column($v->items, 0) : array_map(fn (array $x) => new Arr($x), $v->items));
        }
        $this->wrong($this->typeOf($v) . ' is not iterable');
    }

    // Đổi kiểu

    public function truth(mixed $v): bool
    {
        return match (true) {
            is_bool($v) => $v,
            $v === null, $v instanceof Nil => false,
            is_string($v) => $v !== '',
            is_float($v) => $v != 0.0 && !is_nan($v),
            default => true
        };
    }

    public function num(mixed $v): float
    {
        return match (true) {
            is_float($v) => $v,
            is_string($v) => Text::toNumber($v),
            is_bool($v) => $v ? 1.0 : 0.0,
            $v === Nil::Null => 0.0,
            $v instanceof Obj => Text::toNumber($this->text($v)),
            default => NAN
        };
    }

    public function text(mixed $v): string
    {
        if (is_string($v)) {
            return $v;
        }
        if (is_float($v)) {
            return Text::number($v);
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if ($v === null or $v === Nil::Unset) {
            return 'undefined';
        }
        if ($v === Nil::Null) {
            return 'null';
        }
        if ($v instanceof Arr) {
            return $this->joined($v, ',');
        }

        return match ($v->class) {
            'Error' => $this->shown($v),
            'RegExp' => '/' . $v->pattern->source . '/' . $v->pattern->flags,
            'Function' => 'function () { [native code] }',
            'Map' => '[object Map]',
            'Set' => '[object Set]',
            default => '[object Object]'
        };
    }

    private function joined(Arr $o, string $by): string
    {
        if (++$this->deep > 150) {
            throw new Halt(Halt::DEEP);
        }
        $parts = [];
        $size = 0;
        foreach ($o->v as $v) {
            $parts[] = $t = $v === null || $v instanceof Nil ? '' : $this->text($v);
            $size += strlen($t) + strlen($by);
        }
        --$this->deep;
        $this->fits($size);

        return implode($by, $parts);
    }

    /**
     * Lỗi dưới dạng chữ: tên và lời nhắn
     */
    private function shown(Obj $v): string
    {
        $name = $this->text($v->p['name'] ?? $v->kind);
        $message = $this->text($v->p['message'] ?? '');

        return $message === '' ? $name : $name . ': ' . $message;
    }

    public static function int32(float $x): int
    {
        if (!is_finite($x)) {
            return 0;
        }
        $n = abs($x) < 9e18 ? (int) $x : (int) fmod($x, 4294967296.0);
        $n &= 0xffffffff;

        return $n >= 0x80000000 ? $n - 0x100000000 : $n;
    }

    public function typeOf(mixed $v): string
    {
        return match (true) {
            is_string($v) => 'string',
            is_float($v) => 'number',
            is_bool($v) => 'boolean',
            $v instanceof Func => 'function',
            $v instanceof Obj, $v === Nil::Null => 'object',
            default => 'undefined'
        };
    }

    private function alike(mixed $a, mixed $b): bool
    {
        $noneA = $a === null || $a instanceof Nil;
        $noneB = $b === null || $b instanceof Nil;
        if ($noneA or $noneB) {
            return $noneA && $noneB;
        }
        if ((is_string($a) and is_string($b)) or ($a instanceof Obj and $b instanceof Obj)) {
            return $a === $b;
        }
        if (($a instanceof Obj and is_string($b)) or (is_string($a) and $b instanceof Obj)) {
            return $this->text($a) === $this->text($b);
        }

        return $this->num($a) === $this->num($b);
    }

    private function combine(string $op, mixed $a, mixed $b): mixed
    {
        switch ($op) {
            case '+':
                if (is_string($a) or is_string($b) or $a instanceof Obj or $b instanceof Obj) {
                    $a = $this->text($a);
                    $b = $this->text($b);
                    $this->fits(strlen($a) + strlen($b));

                    return Text::join($a, $b);
                }

                return $this->num($a) + $this->num($b);
            case '==': return $this->alike($a, $b);
            case '!=': return !$this->alike($a, $b);
            case 'in':
                if (!$b instanceof Obj) {
                    $this->wrong("Cannot use 'in' operator to search for a key in " . $this->typeOf($b));
                }

                return $this->has($b, $this->text($a)) || ($b->proto && $this->get($b, $this->text($a)) !== null);
            case 'instanceof': return $this->madeBy($a, $b);
            case '<':
            case '>':
            case '<=':
            case '>=':
                if (is_string($a) and is_string($b)) {
                    $c = strcmp($a, $b);

                    return match ($op) {
                        '<' => $c < 0,
                        '>' => $c > 0,
                        '<=' => $c <= 0,
                        default => $c >= 0
                    };
                }
        }
        $x = $this->num($a);
        $y = $this->num($b);

        return match ($op) {
            '-' => $x - $y,
            '*' => $x * $y,
            '/' => fdiv($x, $y),
            '%' => is_infinite($y) && is_finite($x) ? $x : ($y == 0.0 ? NAN : fmod($x, $y)),
            '**' => is_nan($y) || (abs($x) === 1.0 && is_infinite($y)) ? NAN : $x ** $y,
            '<' => $x < $y,
            '>' => $x > $y,
            '<=' => $x <= $y,
            '>=' => $x >= $y,
            '<<' => (float) self::int32((float) ((self::int32($x) & 0xffffffff) << (self::int32($y) & 31) & 0xffffffff)),
            '>>' => (float) (self::int32($x) >> (self::int32($y) & 31)),
            '>>>' => (float) ((self::int32($x) & 0xffffffff) >> (self::int32($y) & 31)),
            '&' => (float) (self::int32($x) & self::int32($y)),
            '|' => (float) (self::int32($x) | self::int32($y)),
            '^' => (float) (self::int32($x) ^ self::int32($y)),
            default => null
        };
    }

    private function madeBy(mixed $a, mixed $b): bool
    {
        if (!$b instanceof Func) {
            $this->wrong("Right-hand side of 'instanceof' is not callable");
        }
        if (!$a instanceof Obj) {
            return false;
        }
        if ($b->code) {
            $proto = $b->p['prototype'] ?? null;
            for ($o = $a->proto; $o !== null; $o = $o->proto) {
                if ($o === $proto) {
                    return true;
                }
            }

            return false;
        }

        return match ($b->name) {
            'Object' => true,
            'TypeError', 'RangeError', 'SyntaxError', 'ReferenceError' => $a->class === 'Error' && $a->kind === $b->name,
            default => $a->class === $b->name
        };
    }
}
