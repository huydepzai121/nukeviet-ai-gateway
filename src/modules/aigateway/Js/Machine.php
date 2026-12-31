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
 * Máy chạy plugin: dịch cây mã nguồn sang closure rồi chạy
 *
 * undefined là null của PHP, null là Nil::Null, số luôn là float, chuỗi là UTF-8
 */
class Machine
{
    use Values;
    use Lists;
    use Words;
    use Numbers;
    use Things;
    use Json;
    use Host;

    /** Giây chạy và bộ nhớ của một lần gọi */
    public const MOST_SECONDS = 5.0;
    public const MOST_BYTES = 256000000;

    private const NEXT = 0;
    private const BREAK = 1;
    private const CONTINUE = 2;
    private const RETURN = 3;

    /** Những gì plugin in ra bằng console.log */
    public array $log = [];
    /** Yêu cầu đang xử lý, dạng JSON, cho utils.paramOverride */
    public string $about = '';
    /** @var array<string, Keywords> Các danh sách từ trong cài đặt của plugin */
    public array $lists = [];
    public float $seconds = self::MOST_SECONDS;

    private Scope $top;
    /** @var array<string, mixed> */
    private array $globals = [];
    /** @var array<string, string> */
    private array $exports;
    private bool $hasArguments;
    private mixed $result = null;
    private int $made = 0;
    private int $deep = 0;
    private int $ticks = 0;
    private float $end = 0.0;
    private int $room = 0;
    private int $drawn = 0;

    /**
     * @param array<string, mixed> $program Kết quả của Source::read
     */
    public function __construct(array $program, public int $now, public string $seed = '')
    {
        $this->top = new Scope();
        $this->exports = $program['exports'];
        $this->hasArguments = $program['arguments'];
        $this->fillGlobals();
        foreach ($program['vars'] as $name) {
            $this->top->vars[$name] = null;
        }
        $this->renew();
        ($this->block($program['top']))($this->top);
    }

    /**
     * Bắt đầu tính lại thời gian và bộ nhớ, dùng trước mỗi lần gọi
     */
    public function renew(): void
    {
        $this->deep = 0;
        $this->end = microtime(true) + $this->seconds;
        $limit = trim((string) ini_get('memory_limit'));
        $most = (int) $limit * match (strtolower(substr($limit, -1))) {
            'g' => 1 << 30,
            'm' => 1 << 20,
            'k' => 1 << 10,
            default => 1
        };
        $used = memory_get_usage();
        $this->room = $used + self::MOST_BYTES;
        if ($most > 0) {
            // Chừa chỗ cho phần còn lại của yêu cầu, vượt memory_limit là PHP dừng hẳn
            $this->room = min($this->room, max($used, $most - 16000000));
        }
    }

    private function tick(): void
    {
        if (++$this->ticks & 255) {
            return;
        }
        if (microtime(true) > $this->end) {
            throw new Halt(Halt::LONG);
        }
        if (memory_get_usage() > $this->room) {
            throw new Halt(Halt::BIG);
        }
    }

    /**
     * Kiểm tra trước khi tạo một thứ lớn
     */
    private function fits(int $bytes): void
    {
        if ($bytes > 65536 and memory_get_usage() + $bytes * 2 > $this->room) {
            throw new Halt(Halt::BIG);
        }
    }

    public function error(string $kind, string $message): Obj
    {
        $o = new Obj('Error', $kind);
        $o->p['message'] = $message;

        return $o;
    }

    private function throws(string $kind, string $message): never
    {
        throw new Thrown($this->error($kind, $message));
    }

    private function wrong(string $message): never
    {
        throw new Thrown($this->error('TypeError', $message));
    }

    // Biến

    private function read(Scope $scope, string $name): mixed
    {
        for ($s = $scope; $s !== null; $s = $s->up) {
            if (isset($s->vars[$name]) or array_key_exists($name, $s->vars)) {
                $v = $s->vars[$name];
                if ($v === Nil::Unset) {
                    $this->throws('ReferenceError', "Cannot access '" . $name . "' before initialization");
                }

                return $v;
            }
        }
        if (array_key_exists($name, $this->globals)) {
            return $this->globals[$name];
        }
        $this->throws('ReferenceError', $name . ' is not defined');
    }

    private function write(Scope $scope, string $name, mixed $v): void
    {
        for ($s = $scope; $s !== null; $s = $s->up) {
            if (isset($s->vars[$name]) or array_key_exists($name, $s->vars)) {
                if ($s->vars[$name] === Nil::Unset) {
                    $this->throws('ReferenceError', "Cannot access '" . $name . "' before initialization");
                }
                if (isset($s->fixed[$name])) {
                    $this->wrong('Assignment to constant variable.');
                }
                $s->vars[$name] = $v;

                return;
            }
        }
        $this->throws('ReferenceError', $name . ' is not defined');
    }

    // Câu lệnh. Mỗi câu thành một closure nhận Scope và trả về cách đi tiếp

    /**
     * Khối chạy ngay trong scope được đưa vào
     */
    private function block(array $n): \Closure
    {
        [, $names, $list] = $n;
        $hoisted = $steps = [];
        foreach ($list as $s) {
            if ($s[0] === 'func') {
                $hoisted[$s[1]] = new Code($s[2]);
            } elseif ($s[0] !== 'empty') {
                $steps[] = $this->statement($s);
            }
        }
        $names = array_values(array_diff($names, array_map('strval', array_keys($hoisted))));
        if ($names === [] and $hoisted === [] and count($steps) === 1) {
            return $steps[0];
        }

        return function (Scope $s) use ($names, $hoisted, $steps): int {
            foreach ($names as $name) {
                $s->vars[$name] = Nil::Unset;
            }
            foreach ($hoisted as $name => $code) {
                ++$this->made;
                $s->vars[$name] = new Func($code, $s);
            }
            foreach ($steps as $step) {
                if ($f = $step($s)) {
                    return $f;
                }
            }

            return self::NEXT;
        };
    }

    /**
     * Khối có scope riêng khi nó khai báo gì đó
     */
    private function innerBlock(array $n): \Closure
    {
        $run = $this->block($n);
        if ($n[1] === []) {
            return $run;
        }

        return fn (Scope $s): int => $run(new Scope($s));
    }

    private function statement(array $n): \Closure
    {
        switch ($n[0]) {
            case 'expr':
                $x = $this->expr($n[1]);

                return function (Scope $s) use ($x): int {
                    $this->tick();
                    $x($s);

                    return 0;
                };
            case 'var':
                return $this->varStatement($n);
            case 'ret':
                if ($n[1] === null) {
                    return function (): int {
                        $this->result = null;

                        return self::RETURN;
                    };
                }
                $x = $this->expr($n[1]);

                return function (Scope $s) use ($x): int {
                    $this->tick();
                    $this->result = $x($s);

                    return self::RETURN;
                };
            case 'if':
                $x = $this->expr($n[1]);
                $a = $this->statement($n[2]);
                $b = $n[3] ? $this->statement($n[3]) : null;

                return function (Scope $s) use ($x, $a, $b): int {
                    $this->tick();
                    $v = $x($s);

                    return $v === true || ($v !== false && $this->truth($v)) ? $a($s) : ($b ? $b($s) : 0);
                };
            case 'block':
                return $this->innerBlock($n);
            case 'throw':
                $x = $this->expr($n[1]);

                return fn (Scope $s): int => throw new Thrown($x($s));
            case 'break':
                return fn (): int => self::BREAK;
            case 'continue':
                return fn (): int => self::CONTINUE;
            case 'while':
            case 'do':
                return $this->whileLoop($n);
            case 'for':
                return $this->forLoop($n);
            case 'forof':
            case 'forin':
                return $this->forEach($n);
            case 'try':
                return $this->tryBlock($n);
            case 'switch':
                return $this->switchBlock($n);
            case 'func':
                // Hàm khai báo ở chỗ không phải khối, như thân của if
                $code = new Code($n[2]);

                return function (Scope $s) use ($n, $code): int {
                    ++$this->made;
                    $s->vars[$n[1]] = new Func($code, $s);

                    return 0;
                };
        }

        return fn (): int => 0;
    }

    private function varStatement(array $n): \Closure
    {
        $steps = [];
        foreach ($n[2] as [$target, $start]) {
            if ($start === null and $n[1] === 'var') {
                continue;
            }
            $steps[] = [$this->binder($target, $n[1]), $start ? $this->expr($start) : null];
        }

        return function (Scope $s) use ($steps): int {
            $this->tick();
            foreach ($steps as [$bind, $x]) {
                $bind($s, $x ? $x($s) : null);
            }

            return 0;
        };
    }

    private function whileLoop(array $n): \Closure
    {
        $x = $this->expr($n[1]);
        $body = $this->statement($n[2]);
        $do = $n[0] === 'do';

        return function (Scope $s) use ($x, $body, $do): int {
            $first = $do;
            while (true) {
                $this->tick();
                if (!$first and !$this->truth($x($s))) {
                    return 0;
                }
                $first = false;
                $f = $body($s);
                if ($f === self::BREAK) {
                    return 0;
                }
                if ($f === self::RETURN) {
                    return $f;
                }
            }
        };
    }

    private function forLoop(array $n): \Closure
    {
        [, $first, $cond, $step, $body] = $n;
        $own = $first && $first[0] === 'var' && $first[1] !== 'var';
        $start = !$first ? null : ($first[0] === 'var' ? $this->varStatement($first) : $this->expr($first));
        $cond = $cond ? $this->expr($cond) : null;
        $step = $step ? $this->expr($step) : null;
        $body = $this->statement($body);

        return function (Scope $up) use ($own, $start, $cond, $step, $body): int {
            $s = new Scope($up);
            $start && $start($s);
            while (true) {
                $this->tick();
                if ($cond and !$this->truth($cond($s))) {
                    return 0;
                }
                $made = $this->made;
                $f = $body($s);
                if ($f === self::BREAK) {
                    return 0;
                }
                if ($f === self::RETURN) {
                    return $f;
                }
                if ($own and $this->made !== $made) {
                    // Hàm tạo ra trong vòng này giữ biến của riêng vòng này
                    $s = clone $s;
                }
                $step && $step($s);
            }
        };
    }

    private function forEach(array $n): \Closure
    {
        [$kind, $first, $over, $body] = $n;
        $bind = $first[0] === 'var' ? $this->binder($first[2][0][0], $first[1]) : $this->binder($first, 'var');
        $over = $this->expr($over);
        $body = $this->statement($body);
        $in = $kind === 'forin';

        return function (Scope $up) use ($bind, $over, $body, $in): int {
            $all = $over($up);
            foreach ($in ? $this->names($all) : $this->listed($all) as $v) {
                $this->tick();
                if ($in and $all instanceof Obj and !$this->has($all, $v)) {
                    continue;
                }
                $s = new Scope($up);
                $bind($s, $v);
                $f = $body($s);
                if ($f === self::BREAK) {
                    return 0;
                }
                if ($f === self::RETURN) {
                    return $f;
                }
            }

            return 0;
        };
    }

    private function tryBlock(array $n): \Closure
    {
        [, $body, $target, $catch, $finally] = $n;
        $body = $this->innerBlock($body);
        $bind = $target ? $this->binder($target, 'let') : null;
        $catch = $catch ? $this->block($catch) : null;
        $finally = $finally ? $this->innerBlock($finally) : null;
        $caught = $catch === null ? $body : function (Scope $s) use ($body, $bind, $catch): int {
            $deep = $this->deep;
            try {
                return $body($s);
            } catch (Thrown $e) {
                $this->deep = $deep;
                $inner = new Scope($s);
                $bind && $bind($inner, $e->value);

                return $catch($inner);
            }
        };
        if ($finally === null) {
            return $caught;
        }

        return function (Scope $s) use ($caught, $finally): int {
            $deep = $this->deep;
            $thrown = null;
            $f = 0;
            try {
                $f = $caught($s);
            } catch (Thrown $e) {
                $thrown = $e;
            }
            $this->deep = $deep;
            $result = $this->result;
            if ($g = $finally($s)) {
                return $g;
            }
            $this->result = $result;
            if ($thrown) {
                throw $thrown;
            }

            return $f;
        };
    }

    private function switchBlock(array $n): \Closure
    {
        [, $x, $names, $cases] = $n;
        $x = $this->expr($x);
        $probes = $bodies = $hoisted = [];
        $default = null;
        foreach ($cases as $i => [$probe, $body]) {
            if ($probe === null) {
                $default = $i;
            } else {
                $probes[$i] = $this->expr($probe);
            }
            $bodies[$i] = [];
            foreach ($body as $one) {
                if ($one[0] === 'func') {
                    $hoisted[$one[1]] = new Code($one[2]);
                } else {
                    $bodies[$i][] = $this->statement($one);
                }
            }
        }

        return function (Scope $up) use ($x, $names, $probes, $bodies, $hoisted, $default): int {
            $this->tick();
            $v = $x($up);
            $s = new Scope($up);
            foreach ($names as $name) {
                $s->vars[$name] = Nil::Unset;
            }
            foreach ($hoisted as $name => $code) {
                ++$this->made;
                $s->vars[$name] = new Func($code, $s);
            }
            $from = $default;
            foreach ($probes as $i => $probe) {
                if ($probe($s) === $v) {
                    $from = $i;
                    break;
                }
            }
            if ($from === null) {
                return 0;
            }
            for ($n = count($bodies); $from < $n; ++$from) {
                foreach ($bodies[$from] as $step) {
                    $f = $step($s);
                    if ($f === self::BREAK) {
                        return 0;
                    }
                    if ($f) {
                        return $f;
                    }
                }
            }

            return 0;
        };
    }

    // Gán vào tên hoặc mẫu

    /**
     * @param string $way let, const, hoặc var khi biến đã có sẵn
     */
    private function binder(array $n, string $way): \Closure
    {
        switch ($n[0]) {
            case 'name':
                $name = $n[1];

                return match ($way) {
                    'var' => function (Scope $s, mixed $v) use ($name): void {
                        $this->write($s, $name, $v);
                    },
                    'let' => function (Scope $s, mixed $v) use ($name): void {
                        $s->vars[$name] = $v;
                    },
                    default => function (Scope $s, mixed $v) use ($name): void {
                        $s->vars[$name] = $v;
                        $s->fixed[$name] = true;
                    }
                };
            case 'mem':
                $o = $this->expr($n[1]);
                $name = $n[2];

                return function (Scope $s, mixed $v) use ($o, $name): void {
                    $this->put($o($s), $name, $v);
                };
            case 'idx':
                $o = $this->expr($n[1]);
                $k = $this->expr($n[2]);

                return function (Scope $s, mixed $v) use ($o, $k): void {
                    $this->putAt($o($s), $k($s), $v);
                };
            case 'set':
                $bind = $this->binder($n[1], $way);
                $x = $this->expr($n[2]);

                return function (Scope $s, mixed $v) use ($bind, $x): void {
                    $bind($s, $v ?? $x($s));
                };
            case 'arr':
                $parts = [];
                foreach ($n[1] as $i => $one) {
                    if ($one[0] !== 'hole') {
                        $parts[$i] = $one[0] === 'spread' ? [$this->binder($one[1], $way), true] : [$this->binder($one, $way), false];
                    }
                }

                return function (Scope $s, mixed $v) use ($parts): void {
                    $items = $this->listed($v);
                    foreach ($parts as $i => [$bind, $rest]) {
                        $bind($s, $rest ? new Arr(array_slice($items, $i)) : ($items[$i] ?? null));
                    }
                };
            case 'obj':
                $parts = [];
                foreach ($n[1] as $one) {
                    $parts[] = $one[0] === 'spread' ? [$this->binder($one[1], $way), null, null] : [$this->binder($one[3], $way), $one[1], $one[2] ? $this->expr($one[2]) : null];
                }

                return function (Scope $s, mixed $v) use ($parts): void {
                    if ($v === null or $v instanceof Nil) {
                        $what = $v === Nil::Null ? 'null' : 'undefined';
                        $this->wrong("Cannot destructure '" . $what . "' as it is " . $what . '.');
                    }
                    $seen = [];
                    foreach ($parts as [$bind, $name, $key]) {
                        if ($name === null and $key === null) {
                            $rest = new Obj();
                            foreach ($this->names($v) as $k) {
                                if (!isset($seen[$k])) {
                                    $rest->p[$k] = $this->get($v, $k);
                                }
                            }
                            $bind($s, $rest);
                            continue;
                        }
                        $name ??= $this->text($key($s));
                        $seen[$name] = true;
                        $bind($s, $this->get($v, $name));
                    }
                };
        }

        return fn () => $this->wrong('Invalid assignment target');
    }

    // Biểu thức. Mỗi biểu thức thành một closure nhận Scope và trả về giá trị

    private function expr(array $n): \Closure
    {
        switch ($n[0]) {
            case 'num':
            case 'str':
                $v = $n[1];

                return static fn (): mixed => $v;
            case 'name':
                $name = $n[1];
                switch ($name) {
                    case 'undefined': return static fn (): mixed => null;
                    case 'null': return static fn (): mixed => Nil::Null;
                    case 'true': return static fn (): bool => true;
                    case 'false': return static fn (): bool => false;
                }

                return function (Scope $s) use ($name): mixed {
                    // Tìm ngay ở đây cho nhanh, phần lỗi để read() lo
                    for ($at = $s; $at !== null; $at = $at->up) {
                        if (isset($at->vars[$name])) {
                            $v = $at->vars[$name];
                            if ($v === Nil::Unset) {
                                break;
                            }

                            return $v;
                        }
                        if (array_key_exists($name, $at->vars)) {
                            return null;
                        }
                    }

                    return $this->read($s, $name);
                };
            case 'mem':
                return $this->memberExpr($n);
            case 'idx':
                $o = $this->expr($n[1]);
                $k = $this->expr($n[2]);
                $chained = $n[3] || in_array($n[1][0], ['mem', 'idx', 'call'], true);
                $optional = $n[3];

                return function (Scope $s) use ($o, $k, $chained, $optional): mixed {
                    $v = $o($s);
                    if ($chained and ($v === Nil::Unset or ($optional and ($v === null or $v === Nil::Null)))) {
                        return Nil::Unset;
                    }

                    return $this->getAt($v, $k($s));
                };
            case 'chain':
                $x = $this->expr($n[1]);

                return static function (Scope $s) use ($x): mixed {
                    $v = $x($s);

                    return $v === Nil::Unset ? null : $v;
                };
            case 'and':
                $a = $this->expr($n[1]);
                $b = $this->expr($n[2]);

                return function (Scope $s) use ($a, $b): mixed {
                    $v = $a($s);

                    return $v !== false && $this->truth($v) ? $b($s) : $v;
                };
            case 'or':
                $a = $this->expr($n[1]);
                $b = $this->expr($n[2]);

                return function (Scope $s) use ($a, $b): mixed {
                    $v = $a($s);

                    return $v !== false && $this->truth($v) ? $v : $b($s);
                };
            case 'nul':
                $a = $this->expr($n[1]);
                $b = $this->expr($n[2]);

                return static function (Scope $s) use ($a, $b): mixed {
                    $v = $a($s);

                    return $v === null || $v === Nil::Null ? $b($s) : $v;
                };
            case 'cond':
                $x = $this->expr($n[1]);
                $a = $this->expr($n[2]);
                $b = $this->expr($n[3]);

                return fn (Scope $s): mixed => $this->truth($x($s)) ? $a($s) : $b($s);
            case 'call':
                return $this->callExpr($n);
            case 'bin':
                return $this->binaryExpr($n);
            case 'un':
                return $this->unaryExpr($n);
            case 'fn':
                $code = new Code($n);

                return function (Scope $s) use ($code): Func {
                    ++$this->made;

                    return new Func($code, $s);
                };
            case 'set':
                return $this->assignExpr($n);
            case 'setas':
            case 'setif':
            case 'upd':
                return $this->changeExpr($n);
            case 'obj':
                return $this->objectExpr($n);
            case 'arr':
                $values = $this->valuesExpr($n[1]);

                return static fn (Scope $s): Arr => new Arr($values($s));
            case 'tpl':
                $parts = array_map(fn (array $x) => $x[0] === 'str' ? $x[1] : $this->expr($x), $n[1]);

                return function (Scope $s) use ($parts): string {
                    $out = '';
                    foreach ($parts as $x) {
                        $out = Text::join($out, is_string($x) ? $x : $this->text($x($s)));
                    }
                    $this->fits(strlen($out));

                    return $out;
                };
            case 're':
                [, $source, $flags] = $n;

                return static fn (): Regex => new Regex(Pattern::of($source, $flags));
            case 'new':
                return $this->newExpr($n);
            case 'seq':
                $list = array_map($this->expr(...), $n[1]);

                return static function (Scope $s) use ($list): mixed {
                    $v = null;
                    foreach ($list as $x) {
                        $v = $x($s);
                    }

                    return $v;
                };
            case 'hole':
                return static fn (): Nil => Nil::Unset;
        }

        return fn () => $this->wrong('Unexpected part of the program');
    }

    private function memberExpr(array $n): \Closure
    {
        $o = $this->expr($n[1]);
        $name = $n[2];
        if (!$n[3] and !in_array($n[1][0], ['mem', 'idx', 'call'], true)) {
            return fn (Scope $s): mixed => $this->get($o($s), $name);
        }
        $optional = $n[3];

        return function (Scope $s) use ($o, $name, $optional): mixed {
            $v = $o($s);
            if ($v === Nil::Unset or ($optional and ($v === null or $v === Nil::Null))) {
                return Nil::Unset;
            }

            return $this->get($v, $name);
        };
    }

    /**
     * Các giá trị của một danh sách, kể cả phần trải ra bằng `...`
     */
    private function valuesExpr(array $list): \Closure
    {
        $parts = [];
        $spread = false;
        foreach ($list as $one) {
            $isSpread = $one[0] === 'spread';
            $spread = $spread || $isSpread;
            $parts[] = [$this->expr($isSpread ? $one[1] : $one), $isSpread];
        }
        if (!$spread) {
            $parts = array_column($parts, 0);

            return static function (Scope $s) use ($parts): array {
                $out = [];
                foreach ($parts as $x) {
                    $out[] = $x($s);
                }

                return $out;
            };
        }

        return function (Scope $s) use ($parts): array {
            $out = [];
            foreach ($parts as [$x, $all]) {
                if ($all) {
                    array_push($out, ...$this->listed($x($s)));
                } else {
                    $out[] = $x($s);
                }
            }

            return $out;
        };
    }

    private function objectExpr(array $n): \Closure
    {
        $parts = [];
        foreach ($n[1] as $one) {
            $parts[] = $one[0] === 'spread' ? [null, null, $this->expr($one[1])] : [$one[1], $one[2] ? $this->expr($one[2]) : null, $this->expr($one[3])];
        }

        return function (Scope $s) use ($parts): Obj {
            $o = new Obj();
            foreach ($parts as [$name, $key, $x]) {
                if ($name !== null) {
                    $o->p[$name] = $x($s);
                } elseif ($key) {
                    $k = $this->text($key($s));
                    $o->p[$k] = $x($s);
                } else {
                    $v = $x($s);
                    foreach ($this->names($v) as $k) {
                        $o->p[$k] = $this->get($v, $k);
                    }
                }
            }

            return $o;
        };
    }

    private function unaryExpr(array $n): \Closure
    {
        [, $op, $a] = $n;
        if ($op === 'delete') {
            $t = $a[0] === 'chain' ? $a[1] : $a;
            if ($t[0] !== 'mem' and $t[0] !== 'idx') {
                return static fn (): bool => true;
            }
            $o = $this->expr($t[1]);
            $name = $t[0] === 'mem' ? $t[2] : null;
            $key = $t[0] === 'idx' ? $this->expr($t[2]) : null;

            return function (Scope $s) use ($o, $name, $key): bool {
                $v = $o($s);
                if ($v instanceof Obj) {
                    $this->remove($v, $name ?? $this->text($key($s)));
                }

                return true;
            };
        }
        $x = $this->expr($a);
        if ($op === 'typeof' and $a[0] === 'name') {
            $name = $a[1];

            return function (Scope $s) use ($x, $name): string {
                for ($at = $s; $at !== null; $at = $at->up) {
                    if (array_key_exists($name, $at->vars)) {
                        return $this->typeOf($x($s));
                    }
                }

                return in_array($name, ['null', 'true', 'false'], true) || array_key_exists($name, $this->globals) ? $this->typeOf($x($s)) : 'undefined';
            };
        }

        return match ($op) {
            '!' => fn (Scope $s): bool => !$this->truth($x($s)),
            '-' => fn (Scope $s): float => -$this->num($x($s)),
            '+' => fn (Scope $s): float => $this->num($x($s)),
            '~' => fn (Scope $s): float => (float) (-self::int32($this->num($x($s))) - 1),
            'typeof' => fn (Scope $s): string => $this->typeOf($x($s)),
            default => static function (Scope $s) use ($x): mixed {
                $x($s);

                return null;
            }
        };
    }

    private function binaryExpr(array $n): \Closure
    {
        [, $op, $a, $b] = $n;
        $a = $this->expr($a);
        $b = $this->expr($b);

        return match ($op) {
            '===' => static fn (Scope $s): bool => $a($s) === $b($s),
            '!==' => static fn (Scope $s): bool => $a($s) !== $b($s),
            '+' => function (Scope $s) use ($a, $b): float|string {
                $x = $a($s);
                $y = $b($s);

                return is_float($x) && is_float($y) ? $x + $y : $this->combine('+', $x, $y);
            },
            default => fn (Scope $s): mixed => $this->combine($op, $a($s), $b($s))
        };
    }

    private function assignExpr(array $n): \Closure
    {
        [, $t, $x] = $n;
        $x = $this->expr($x);
        if ($t[0] === 'mem') {
            // Nhìn vào chỗ được gán trước, như JavaScript
            $o = $this->expr($t[1]);
            $name = $t[2];

            return function (Scope $s) use ($o, $name, $x): mixed {
                $holder = $o($s);
                $v = $x($s);
                $this->put($holder, $name, $v);

                return $v;
            };
        }
        if ($t[0] === 'idx') {
            $o = $this->expr($t[1]);
            $k = $this->expr($t[2]);

            return function (Scope $s) use ($o, $k, $x): mixed {
                $holder = $o($s);
                $key = $k($s);
                $v = $x($s);
                $this->putAt($holder, $key, $v);

                return $v;
            };
        }
        $bind = $this->binder($t, 'var');

        return static function (Scope $s) use ($bind, $x): mixed {
            $v = $x($s);
            $bind($s, $v);

            return $v;
        };
    }

    /**
     * `a += b`, `a ||= b`, `a++` và những thứ cùng loại
     */
    private function changeExpr(array $n): \Closure
    {
        [$kind, $op, $t] = $n;
        $x = $kind === 'upd' ? null : $this->expr($n[3]);
        $first = $kind === 'upd' && $n[3];
        if ($t[0] === 'name') {
            $o = null;
            $k = null;
        } elseif ($t[0] === 'mem' or $t[0] === 'idx') {
            $o = $this->expr($t[1]);
            $k = $t[0] === 'mem' ? null : $this->expr($t[2]);
        } else {
            return fn () => $this->wrong('Invalid assignment target');
        }
        $name = $t[0] === 'mem' ? $t[2] : ($t[0] === 'name' ? $t[1] : null);

        return function (Scope $s) use ($kind, $op, $x, $first, $o, $k, $name): mixed {
            $holder = $o ? $o($s) : null;
            $key = $k ? $k($s) : $name;
            $old = $o ? $this->getAt($holder, $key) : $this->read($s, $name);
            if ($kind === 'upd') {
                $was = $this->num($old);
                $new = $op === '++' ? $was + 1.0 : $was - 1.0;
                $answer = $first ? $new : $was;
            } else {
                if ($kind === 'setif') {
                    if (match ($op) {
                        '&&' => !$this->truth($old),
                        '||' => $this->truth($old),
                        default => $old !== null && $old !== Nil::Null
                    }) {
                        return $old;
                    }
                    $new = $x($s);
                } else {
                    $new = $this->combine($op, $old, $x($s));
                }
                $answer = $new;
            }
            if ($o) {
                $this->putAt($holder, $key, $new);
            } else {
                $this->write($s, $name, $new);
            }

            return $answer;
        };
    }

    // Lời gọi

    /**
     * Phần mã nguồn gọi tên thứ được gọi
     */
    private function called(array $n): string
    {
        return match ($n[0]) {
            'name' => $n[1],
            'mem' => $this->called($n[1]) . '.' . $n[2],
            'idx' => $this->called($n[1]) . '[...]',
            'call' => $this->called($n[1]) . '(...)',
            default => '(intermediate value)'
        };
    }

    private function callExpr(array $n): \Closure
    {
        [, $f, $args, $optional] = $n;
        $values = $this->valuesExpr($args);
        $chained = in_array($f[0], ['mem', 'idx', 'call'], true);
        $what = $this->called($f);
        if ($f[0] !== 'mem' and $f[0] !== 'idx') {
            $x = $this->expr($f);

            return function (Scope $s) use ($x, $values, $optional, $chained, $what): mixed {
                $f = $x($s);
                if (!$f instanceof Obj) {
                    if (($chained and $f === Nil::Unset) or ($optional and ($f === null or $f === Nil::Null))) {
                        return Nil::Unset;
                    }
                    $this->wrong($what . ' is not a function');
                }

                return $this->call($f, null, $values($s));
            };
        }
        $o = $this->expr($f[1]);
        $name = $f[0] === 'mem' ? $f[2] : null;
        $key = $f[0] === 'idx' ? $this->expr($f[2]) : null;
        $skips = $f[3];
        $chained = in_array($f[1][0], ['mem', 'idx', 'call'], true);

        return function (Scope $s) use ($o, $name, $key, $values, $optional, $skips, $chained, $what): mixed {
            $this->tick();
            $this_ = $o($s);
            if (($chained and $this_ === Nil::Unset) or ($skips and ($this_ === null or $this_ === Nil::Null))) {
                return Nil::Unset;
            }
            if ($name !== null) {
                // Phương thức có sẵn chạy thẳng, không phải tạo hàm trước
                $family = is_string($this_) ? 'String' : ($this_ instanceof Arr && $this_->p === [] ? 'Array' : ($this_ instanceof Obj && $this_->class === 'Space' && !isset($this_->p[$name]) ? $this_->kind : null));
                if ($family !== null and isset(self::NATIVE[$family][$name])) {
                    return $this->native($family, $name, $this_, $values($s));
                }
                $f = $this->get($this_, $name);
            } else {
                $f = $this->getAt($this_, $key($s));
            }
            if (!$f instanceof Obj) {
                if ($optional and ($f === null or $f === Nil::Null)) {
                    return Nil::Unset;
                }
                $this->wrong($what . ' is not a function');
            }

            return $this->call($f, $this_, $values($s));
        };
    }

    /**
     * @param array<int, mixed> $args
     */
    public function call(mixed $f, mixed $this_, array $args): mixed
    {
        if (!$f instanceof Func) {
            $this->wrong($this->typeOf($f) . ' is not a function');
        }
        if ($f->bound) {
            return $this->call($f->bound[0], $f->bound[1], [...$f->bound[2], ...$args]);
        }
        $code = $f->code;
        if ($code === null) {
            return $this->native($f->kind, $f->name, $this_, $args);
        }
        if (++$this->deep > 150) {
            $this->throws('RangeError', 'Maximum call stack size exceeded');
        }
        $this->tick();
        $n = $code->node;
        if ($code->body === null) {
            $code->takes = [];
            foreach ($n[2] as $one) {
                $code->takes[] = match ($one[0]) {
                    'name' => $one[1],
                    'spread' => [$this->binder($one[1], 'let'), true],
                    default => [$this->binder($one, 'let'), false]
                };
            }
            $code->body = $this->block($n[3]);
        }
        $s = new Scope($f->scope);
        if (!$n[5]) {
            $s->vars['this'] = $this_;
            if ($this->hasArguments) {
                $s->vars['arguments'] = new Arr($args);
            }
        }
        foreach ($code->takes as $i => $take) {
            if (is_string($take)) {
                $v = $args[$i] ?? null;
                $s->vars[$take] = $v === Nil::Unset ? null : $v;
            } else {
                $take[0]($s, $take[1] ? new Arr(array_slice($args, $i)) : ($args[$i] ?? null));
            }
        }
        foreach ($n[4] as $name) {
            if (!array_key_exists($name, $s->vars)) {
                $s->vars[$name] = null;
            }
        }
        $flow = ($code->body)($s);
        --$this->deep;

        return $flow === self::RETURN ? $this->result : null;
    }

    private function newExpr(array $n): \Closure
    {
        $x = $this->expr($n[1]);
        $values = $this->valuesExpr($n[2]);
        $what = $this->called($n[1]);

        return function (Scope $s) use ($x, $values, $what): mixed {
            $f = $x($s);
            $args = $values($s);
            if ($f instanceof Func and $f->code and !$f->code->node[5]) {
                $made = new Obj();
                $made->proto = $this->prototypeOf($f);
                $got = $this->call($f, $made, $args);

                return $got instanceof Obj ? $got : $made;
            }
            if ($f instanceof Func and $f->kind === 'Global' and ($v = $this->construct($f->name, $args)) !== null) {
                return $v;
            }
            $this->wrong($what . ' is not a constructor');
        };
    }

    private function prototypeOf(Func $f): Obj
    {
        $p = $f->p['prototype'] ?? null;
        if (!$p instanceof Obj) {
            $p = $f->p['prototype'] = new Obj();
        }

        return $p;
    }

    /**
     * Thứ mà module xuất ra dưới một tên, undefined khi không có
     */
    public function exported(string $path): mixed
    {
        $v = null;
        foreach (explode('.', $path) as $i => $name) {
            if ($i === 0) {
                $own = $this->exports[$name] ?? null;
                $v = $own === null ? null : ($this->top->vars[$own] ?? null);
            } else {
                $v = $v instanceof Obj ? $this->get($v, $name) : null;
            }
        }

        return $v instanceof Nil ? null : $v;
    }
}
