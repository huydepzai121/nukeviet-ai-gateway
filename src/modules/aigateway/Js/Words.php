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
 * Các phương thức của chuỗi và biểu thức chính quy
 */
trait Words
{
    private function letter(string $t, int $i): ?string
    {
        if (Text::plain($t)) {
            return $t[$i] ?? null;
        }

        return $i < Text::length($t) ? Text::part($t, $i, $i + 1) : null;
    }

    private function textMethod(string $name, mixed $this_, array $args): mixed
    {
        if ($this_ === null or $this_ instanceof Nil) {
            $this->wrong('String.prototype.' . $name . ' called on null or undefined');
        }
        $s = $this->text($this_);
        $a = $args[0] ?? null;
        $b = $args[1] ?? null;
        switch ($name) {
            case 'trim': return Text::trim($s);
            case 'trimStart': return Text::trim($s, true, false);
            case 'trimEnd': return Text::trim($s, false, true);
            case 'toLowerCase': return mb_strtolower($s, 'UTF-8');
            case 'toUpperCase': return mb_strtoupper($s, 'UTF-8');
            case 'normalize': return class_exists(\Normalizer::class) ? (\Normalizer::normalize($s, match ($a === null ? 'NFC' : $this->text($a)) {
                'NFC' => \Normalizer::FORM_C,
                'NFD' => \Normalizer::FORM_D,
                'NFKC' => \Normalizer::FORM_KC,
                'NFKD' => \Normalizer::FORM_KD,
                default => $this->throws('RangeError', 'The normalization form should be one of NFC, NFD, NFKC, NFKD.')
            }) ?: $s) : $s;
            case 'toString':
            case 'valueOf': return $s;
            case 'includes':
            case 'startsWith':
            case 'endsWith':
                if ($a instanceof Regex) {
                    $this->wrong('First argument to String.prototype.' . $name . ' must not be a regular expression');
                }
                $w = $this->text($a);
                if ($b !== null) {
                    $n = Text::length($s);
                    $i = (int) max(0, min($n, $this->num($b) ?: 0));
                    $s = $name === 'endsWith' ? Text::part($s, 0, $i) : Text::part($s, $i, $n);
                }

                return match ($name) {
                    'includes' => str_contains($s, $w),
                    'startsWith' => str_starts_with($s, $w),
                    default => str_ends_with($s, $w)
                };
            case 'indexOf':
                $from = $b === null ? 0 : Text::byteOf($s, (int) max(0, min(strlen($s), $this->num($b) ?: 0)));
                $k = strpos($s, $this->text($a), $from);

                return $k === false ? -1.0 : (float) Text::unitOf($s, $k);
            case 'lastIndexOf':
                $k = strrpos($s, $this->text($a));

                return $k === false ? -1.0 : (float) Text::unitOf($s, $k);
            case 'slice':
                $n = Text::length($s);

                return Text::part($s, $this->spot($a, $n, 0), $this->spot($b, $n, $n));
            case 'substring':
                $n = Text::length($s);
                $x = (int) max(0, min($n, $this->num($a) ?: 0));
                $y = $b === null ? $n : (int) max(0, min($n, is_nan($z = $this->num($b)) ? 0 : $z));

                return Text::part($s, min($x, $y), max($x, $y));
            case 'substr':
                $n = Text::length($s);
                $from = $this->spot($a, $n, 0);
                $count = $b === null ? $n : max(0, min($n, is_nan($z = $this->num($b)) ? 0 : $z));

                return Text::part($s, $from, (int) min($n, $from + $count));
            case 'charAt':
            case 'at':
                $i = $this->num($a);
                $i = is_nan($i) ? 0.0 : ($i < 0 ? ceil($i) : floor($i));
                if ($name === 'at' and $i < 0) {
                    $i += Text::length($s);
                }
                $v = $i >= 0 && $i < 4e9 ? $this->letter($s, (int) $i) : null;

                return $name === 'at' ? $v : ($v ?? '');
            case 'charCodeAt':
            case 'codePointAt':
                $i = $this->num($a);
                $i = is_nan($i) ? 0 : (int) max(-1, min(4e9, $i));
                $plain = Text::plain($s);
                if ($i < 0 or $i >= ($plain ? strlen($s) : Text::length($s))) {
                    return $name === 'charCodeAt' ? NAN : null;
                }
                if ($plain) {
                    return (float) ord($s[$i]);
                }
                $u = unpack('n*', substr(Text::to16($s), $i * 2, 4));
                if ($name === 'codePointAt' and $u[1] >= 0xd800 and $u[1] < 0xdc00 and isset($u[2]) and $u[2] >= 0xdc00 and $u[2] < 0xe000) {
                    return (float) (0x10000 + (($u[1] - 0xd800) << 10) + $u[2] - 0xdc00);
                }

                return (float) $u[1];
            case 'concat':
                foreach ($args as $x) {
                    $s = Text::join($s, $this->text($x));
                }
                $this->fits(strlen($s));

                return $s;
            case 'repeat':
                $c = $this->num($a);
                if ($c < 0 or is_infinite($c)) {
                    $this->throws('RangeError', 'Invalid count value: ' . Text::number($c));
                }
                if ($c * strlen($s) > 64000000) {
                    $this->throws('RangeError', 'Invalid string length');
                }
                $this->fits((int) ($c * strlen($s)));

                return str_repeat($s, is_nan($c) ? 0 : (int) $c);
            case 'padStart':
            case 'padEnd':
                $want = $this->num($a);
                $by = $b === null ? ' ' : $this->text($b);
                $n = Text::length($s);
                if (!($want > $n) or $by === '' or $want > 1000000) {
                    return $s;
                }
                $left = (int) $want - $n;
                $fill = Text::part(str_repeat($by, (int) ceil($left / Text::length($by))), 0, $left);

                return $name === 'padStart' ? $fill . $s : $s . $fill;
            case 'localeCompare':
                $w = $this->text($a);

                return class_exists(\Collator::class) ? (float) (new \Collator('en_US'))->compare($s, $w) : (float) (strcmp($s, $w) <=> 0);
            case 'split':
                return $this->split($s, $a, $b);
            case 'replace':
            case 'replaceAll':
                return $this->replace($s, $a, $b, $name === 'replaceAll');
        }

        // match, matchAll và search
        $r = $a instanceof Regex ? $a : new Regex($this->pattern($a === null ? '(?:)' : $this->text($a), $name === 'matchAll' ? 'g' : ''));
        $p = $r->pattern;
        if ($name === 'search') {
            $m = $p->find($s, 0);

            return $m ? (float) Text::unitOf($s, $m[0][1]) : -1.0;
        }
        if ($name === 'match' and !$p->global) {
            return $this->regexMethod('exec', $r, [$s]);
        }
        if (!$p->global) {
            $this->wrong('String.prototype.matchAll called with a non-global RegExp argument');
        }
        $out = [];
        $at = 0;
        while ($at <= strlen($s) and $m = $p->find($s, $at)) {
            $this->tick();
            $out[] = $name === 'match' ? $m[0][0] : $this->found($s, $m);
            $at = $this->after($s, $m);
        }

        return $name === 'match' && $out === [] ? Nil::Null : new Arr($out);
    }

    private function pattern(string $source, string $flags): Pattern
    {
        try {
            return Pattern::of($source, $flags);
        } catch (\InvalidArgumentException $e) {
            $this->throws('SyntaxError', $e->getMessage());
        }
    }

    /**
     * Chỗ tìm lần sau, qua khỏi cuối chuỗi khi không còn gì để tìm
     */
    private function after(string $s, array $m): int
    {
        $to = $m[0][1] + strlen($m[0][0]);
        if ($m[0][0] === '') {
            ++$to;
            while ($to < strlen($s) and (ord($s[$to]) & 0xc0) === 0x80) {
                ++$to;
            }
        }

        return $to;
    }

    /**
     * Mảng mà exec trả về
     */
    private function found(string $s, array $m): Arr
    {
        $items = [];
        $groups = null;
        foreach ($m as $k => $g) {
            if (is_int($k)) {
                $items[] = $g[0];
            } else {
                $groups ??= new Obj();
                $groups->p[$k] = $g[0];
            }
        }
        $o = new Arr($items);
        $o->p = ['index' => (float) Text::unitOf($s, $m[0][1]), 'input' => $s, 'groups' => $groups];

        return $o;
    }

    private function regexMethod(string $name, mixed $r, array $args): mixed
    {
        if (!$r instanceof Regex) {
            $this->wrong('Receiver is not a RegExp');
        }
        if ($name === 'toString') {
            return $this->text($r);
        }
        $s = $this->text($args[0] ?? null);
        $keeps = $r->pattern->global || $r->pattern->sticky;
        $from = 0;
        $m = null;
        $last = $keeps ? max(0, $this->num($r->lastIndex) ?: 0) : 0;
        if ($last <= Text::length($s)) {
            $m = $r->pattern->find($s, $last ? Text::byteOf($s, (int) $last) : 0);
        }
        if ($keeps) {
            $r->lastIndex = $m ? (float) Text::unitOf($s, $m[0][1] + strlen($m[0][0])) : 0.0;
        }
        if ($name === 'test') {
            return (bool) $m;
        }

        return $m ? $this->found($s, $m) : Nil::Null;
    }

    private function split(string $s, mixed $by, mixed $limit): Arr
    {
        $most = $limit === null ? PHP_INT_MAX : (int) max(0, min(4e9, $this->num($limit) ?: 0));
        if ($by === null) {
            return new Arr(array_slice([$s], 0, $most));
        }
        if (!$by instanceof Regex) {
            $w = $this->text($by);
            $this->fits(strlen($s) * 8);

            return new Arr(array_slice($w === '' ? (Text::plain($s) ? ($s === '' ? [] : str_split($s)) : array_map(fn (int $i) => $this->letter($s, $i), range(0, Text::length($s) - 1))) : explode($w, $s), 0, $most));
        }
        $p = $by->pattern;
        if ($s === '') {
            return new Arr($p->find('', 0) ? [] : ['']);
        }
        $out = [];
        $last = $at = 0;
        while ($at < strlen($s) and count($out) < $most and $m = $p->find($s, $at)) {
            $this->tick();
            [$word, $from] = $m[0];
            if ($from >= strlen($s)) {
                break;
            }
            if ($word === '' and $from === $last) {
                $at = $this->after($s, [['', $from]]);
                if ($at >= strlen($s)) {
                    break;
                }
                continue;
            }
            $out[] = substr($s, $last, $from - $last);
            foreach ($m as $k => $g) {
                if (is_int($k) and $k > 0) {
                    $out[] = $g[0];
                }
            }
            $last = $from + strlen($word);
            $at = $word === '' ? $this->after($s, $m) : $last;
        }
        $out[] = substr($s, $last);

        return new Arr(array_slice($out, 0, $most));
    }

    private function replace(string $s, mixed $what, mixed $with, bool $all): string
    {
        $calls = $with instanceof Func;
        $plan = $calls ? '' : $this->text($with);
        $p = $what instanceof Regex ? $what->pattern : null;
        if ($p and $all and !$p->global) {
            $this->wrong('replaceAll must be called with a global RegExp');
        }
        $word = $p ? '' : $this->text($what);
        $many = $p ? $p->global : $all;
        if (!$p and $many and $word !== '' and !$calls and !str_contains($plan, '$')) {
            return str_replace($word, $plan, $s);
        }
        $out = '';
        $last = $at = 0;
        while ($at <= strlen($s)) {
            if ($p) {
                $m = $p->find($s, $at);
            } else {
                $k = strpos($s, $word, $at);
                $m = $k === false ? null : [[$word, $k]];
            }
            if (!$m) {
                break;
            }
            $this->tick();
            $from = $m[0][1];
            $out .= substr($s, $last, $from - $last);
            if ($calls) {
                $list = [];
                $groups = new Obj();
                foreach ($m as $k => $g) {
                    if (is_int($k)) {
                        $list[] = $g[0];
                    } else {
                        $groups->p[$k] = $g[0];
                    }
                }
                array_push($list, (float) Text::unitOf($s, $from), $s);
                if ($groups->p) {
                    $list[] = $groups;
                }
                $out .= $this->text($this->call($with, null, $list));
            } else {
                $out .= str_contains($plan, '$') ? $this->expanded($plan, $s, $m) : $plan;
            }
            $last = $from + strlen($m[0][0]);
            if (!$many) {
                break;
            }
            $at = $this->after($s, $m);
            if (strlen($out) > 64000000) {
                $this->throws('RangeError', 'Invalid string length');
            }
            $this->fits(strlen($out));
        }

        return $out . substr($s, $last);
    }

    /**
     * Điền những chỗ `$1`, `$&` và tương tự
     */
    private function expanded(string $plan, string $s, array $m): string
    {
        $groups = count(array_filter(array_keys($m), 'is_int')) - 1;

        return (string) preg_replace_callback('/\$(?:(\$)|(&)|(`)|(\')|(\d{1,2})|<([^>]*)>)/', function (array $x) use ($s, $m, $groups): string {
            if ($x[0] === '$$') {
                return '$';
            }
            if ($x[0] === '$&') {
                return $m[0][0];
            }
            if ($x[0] === '$`') {
                return substr($s, 0, $m[0][1]);
            }
            if ($x[0] === "$'") {
                return substr($s, $m[0][1] + strlen($m[0][0]));
            }
            if (isset($x[6])) {
                return array_filter(array_keys($m), 'is_string') ? (string) ($m[$x[6]][0] ?? '') : $x[0];
            }
            $i = (int) $x[5];
            if ($i >= 1 and $i <= $groups) {
                return (string) $m[$i][0];
            }
            // Hai chữ số mà không có nhóm đó thì là nhóm một chữ số và một chữ số thường
            $i = (int) $x[5][0];

            return $i >= 1 && $i <= $groups && strlen($x[5]) === 2 ? $m[$i][0] . $x[5][1] : $x[0];
        }, $plan);
    }
}
