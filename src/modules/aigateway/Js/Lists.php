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
 * Các phương thức của mảng
 */
trait Lists
{
    /**
     * Chỗ trong một thứ dài `$n`, số âm đếm từ cuối
     */
    private function spot(mixed $v, int $n, int $fallback): int
    {
        if ($v === null) {
            return $fallback;
        }
        $x = $this->num($v);
        if (is_nan($x)) {
            return 0;
        }
        if ($x < 0) {
            $x = ceil($x) + $n;
        }

        return $x <= 0 ? 0 : ($x >= $n ? $n : (int) $x);
    }

    private function arrayMethod(string $name, mixed $o, array $args): mixed
    {
        if (!$o instanceof Arr) {
            // `Array.prototype.slice.call("chữ")` và những cách gọi tương tự
            $o = new Arr($this->listed($o));
        }
        $n = count($o->v);
        $f = $args[0] ?? null;
        if ($o->frozen and in_array($name, ['push', 'pop', 'shift', 'unshift', 'splice', 'reverse', 'sort', 'fill'], true)) {
            $this->wrong($name === 'push' ? 'Cannot add property ' . $n . ', object is not extensible' : "Cannot assign to read only property '0' of object '[object Array]'");
        }
        switch ($name) {
            case 'push':
                foreach ($args as $a) {
                    $o->v[] = $a;
                }

                return (float) count($o->v);
            case 'pop':
                $v = $n ? $this->item($o, $n - 1) : null;
                array_pop($o->v);

                return $v;
            case 'shift':
                $v = $n ? $this->item($o, 0) : null;
                array_shift($o->v);

                return $v;
            case 'unshift':
                array_unshift($o->v, ...$args);

                return (float) count($o->v);
            case 'at':
                $i = $this->num($f);
                $i = is_nan($i) ? 0.0 : ($i < 0 ? ceil($i) + $n : floor($i));

                return $i >= 0 && $i < $n ? $this->item($o, (int) $i) : null;
            case 'concat':
                $out = $o->v;
                foreach ($args as $a) {
                    if ($a instanceof Arr and $a->class === 'Array') {
                        array_push($out, ...$a->v);
                    } else {
                        $out[] = $a;
                    }
                }
                $this->fits(16 * count($out));

                return new Arr($out);
            case 'slice':
                $from = $this->spot($f, $n, 0);

                return new Arr(array_slice($o->v, $from, max(0, $this->spot($args[1] ?? null, $n, $n) - $from)), $o->class);
            case 'splice':
                $from = $this->spot($f, $n, 0);
                $count = count($args) < 2 ? ($args ? $n - $from : 0) : (int) max(0, min($this->num($args[1]) ?: 0, $n - $from));

                return new Arr(array_splice($o->v, $from, $count, array_slice($args, 2)));
            case 'join':
                return $this->joined($o, $f === null ? ',' : $this->text($f));
            case 'toString':
                return $this->text($o);
            case 'includes':
            case 'indexOf':
                for ($i = $this->spot($args[1] ?? null, $n, 0); $i < $n; ++$i) {
                    $v = $o->v[$i];
                    if ($v === $f) {
                        return $name === 'includes' ? true : (float) $i;
                    }
                    if ($name === 'includes' and is_float($v) and is_float($f) and is_nan($v) and is_nan($f)) {
                        return true;
                    }
                }

                return $name === 'includes' ? false : -1.0;
            case 'lastIndexOf':
                for ($i = $n - 1; $i >= 0; --$i) {
                    if ($o->v[$i] === $f) {
                        return (float) $i;
                    }
                }

                return -1.0;
            case 'reverse':
                $o->v = array_reverse($o->v);

                return $o;
            case 'toReversed':
                return new Arr(array_reverse($o->v));
            case 'fill':
                for ($i = $this->spot($args[1] ?? null, $n, 0), $to = $this->spot($args[2] ?? null, $n, $n); $i < $to; ++$i) {
                    $o->v[$i] = $f;
                }

                return $o;
            case 'keys':
                return new Arr($n ? array_map('floatval', range(0, $n - 1)) : []);
            case 'values':
                return new Arr($this->listed($o));
            case 'entries':
                $out = [];
                foreach ($this->listed($o) as $i => $v) {
                    $out[] = new Arr([(float) $i, $v]);
                }

                return new Arr($out);
            case 'flat':
                return new Arr($this->flattened($o, $f === null ? 1.0 : $this->num($f)));
            case 'sort':
            case 'toSorted':
                $items = array_values(array_filter($o->v, fn ($v) => $v !== null && $v !== Nil::Unset));
                $out = array_pad($this->sorted($items, $f), $n, null);
                if ($name === 'toSorted') {
                    return new Arr($out);
                }
                $o->v = $out;

                return $o;
            case 'reduce':
            case 'reduceRight':
                $back = $name === 'reduceRight';
                $i = 0;
                if (count($args) < 2) {
                    if (!$n) {
                        $this->wrong('Reduce of empty array with no initial value');
                    }
                    $sum = $this->item($o, $back ? $n - 1 : 0);
                    $i = 1;
                } else {
                    $sum = $args[1];
                }
                for (; $i < count($o->v); ++$i) {
                    $at = $back ? $n - 1 - $i : $i;
                    if (($o->v[$at] ?? null) !== Nil::Unset) {
                        $sum = $this->call($f, null, [$sum, $this->item($o, $at), (float) $at, $o]);
                    }
                }

                return $sum;
        }

        return $this->askEach($name, $o, $n, $f, $args[1] ?? null);
    }

    /**
     * Các phương thức hỏi một hàm về từng phần tử
     */
    private function askEach(string $name, Arr $o, int $n, mixed $f, mixed $this_): mixed
    {
        $out = [];
        $back = $name === 'findLast' || $name === 'findLastIndex';
        $finds = str_starts_with($name, 'find');
        for ($i = 0; $i < $n and $i < count($o->v); ++$i) {
            $at = $back ? $n - 1 - $i : $i;
            $v = $o->v[$at] ?? null;
            if ($v === Nil::Unset) {
                if (!$finds) {
                    if ($name === 'map') {
                        $out[] = $v;
                    }
                    continue;
                }
                $v = null;
            }
            $got = $this->call($f, $this_, [$v, (float) $at, $o]);
            switch ($name) {
                case 'map':
                    $out[] = $got;
                    break;
                case 'flatMap':
                    if ($got instanceof Arr and $got->class === 'Array') {
                        array_push($out, ...$got->v);
                    } else {
                        $out[] = $got;
                    }
                    break;
                case 'filter':
                    if ($this->truth($got)) {
                        $out[] = $v;
                    }
                    break;
                case 'some':
                    if ($this->truth($got)) {
                        return true;
                    }
                    break;
                case 'every':
                    if (!$this->truth($got)) {
                        return false;
                    }
                    break;
                case 'find':
                case 'findLast':
                    if ($this->truth($got)) {
                        return $v;
                    }
                    break;
                case 'findIndex':
                case 'findLastIndex':
                    if ($this->truth($got)) {
                        return (float) $at;
                    }
            }
        }

        return match ($name) {
            'map', 'flatMap', 'filter' => new Arr($out),
            'some' => false,
            'every' => true,
            'findIndex', 'findLastIndex' => -1.0,
            default => null
        };
    }

    /**
     * @return array<int, mixed>
     */
    private function flattened(Arr $o, float $deep): array
    {
        if (++$this->deep > 150) {
            throw new Halt(Halt::DEEP);
        }
        $out = [];
        foreach ($o->v as $v) {
            if ($v instanceof Arr and $v->class === 'Array' and $deep >= 1) {
                array_push($out, ...$this->flattened($v, $deep - 1));
            } elseif ($v !== Nil::Unset) {
                $out[] = $v;
            }
        }
        --$this->deep;

        return $out;
    }

    /**
     * Sắp xếp trộn, giữ thứ tự của những phần tử bằng nhau
     *
     * @param array<int, mixed> $items
     * @return array<int, mixed>
     */
    private function sorted(array $items, mixed $f): array
    {
        if ($f === null) {
            $keys = array_map($this->text(...), $items);
            asort($keys, SORT_STRING);

            return array_map(fn (int $i) => $items[$i], array_keys($keys));
        }
        $n = count($items);
        if ($n < 2) {
            return $items;
        }
        $left = $this->sorted(array_slice($items, 0, $n >> 1), $f);
        $right = $this->sorted(array_slice($items, $n >> 1), $f);
        $out = [];
        $i = $j = 0;
        while ($i < count($left) and $j < count($right)) {
            $out[] = $this->num($this->call($f, null, [$left[$i], $right[$j]])) > 0 ? $right[$j++] : $left[$i++];
        }

        return [...$out, ...array_slice($left, $i), ...array_slice($right, $j)];
    }
}
