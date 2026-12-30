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
 * JSON dưới dạng cây, giữ nguyên cách viết của số và chữ, để sửa một yêu cầu tại chỗ
 */
class Tree
{
    public const LEAF = 0;
    public const LIST = 1;
    public const DICT = 2;

    /**
     * @param array<int|string, Tree> $v Các phần tử, theo tên khi là đối tượng
     * @param string $raw Giá trị đơn viết như trong JSON
     */
    public function __construct(public int $shape = self::LEAF, public array $v = [], public string $raw = 'null')
    {
    }

    public function __clone()
    {
        foreach ($this->v as $k => $x) {
            $this->v[$k] = clone $x;
        }
    }

    public static function read(string $t): self
    {
        $at = 0;
        $n = self::node($t, $at, 0);
        $at += strspn($t, " \n\t\r", $at);
        if ($at < strlen($t)) {
            throw new Unfit('value is not valid JSON');
        }

        return $n;
    }

    private static function node(string $t, int &$at, int $deep): self
    {
        if ($deep > 200) {
            throw new Unfit('JSON nests deeper than 200 levels');
        }
        $at += strspn($t, " \n\t\r", $at);
        $c = $t[$at] ?? '';
        if ($c === '{' or $c === '[') {
            $dict = $c === '{';
            $end = $dict ? '}' : ']';
            $out = new self($dict ? self::DICT : self::LIST);
            ++$at;
            $at += strspn($t, " \n\t\r", $at);
            if (($t[$at] ?? '') === $end) {
                ++$at;

                return $out;
            }
            while (true) {
                if ($dict) {
                    $at += strspn($t, " \n\t\r", $at);
                    $name = json_decode(self::quoted($t, $at));
                    if (!is_string($name)) {
                        throw new Unfit('value is not valid JSON');
                    }
                    $at += strspn($t, " \n\t\r", $at);
                    if (($t[$at] ?? '') !== ':') {
                        throw new Unfit('value is not valid JSON');
                    }
                    ++$at;
                    $out->v[$name] = self::node($t, $at, $deep + 1);
                } else {
                    $out->v[] = self::node($t, $at, $deep + 1);
                }
                $at += strspn($t, " \n\t\r", $at);
                $c = $t[$at] ?? '';
                ++$at;
                if ($c === $end) {
                    return $out;
                }
                if ($c !== ',') {
                    throw new Unfit('value is not valid JSON');
                }
            }
        }
        if ($c === '"') {
            return new self(raw: self::quoted($t, $at));
        }
        if (!preg_match('/\G(?:true|false|null|-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?)(?=[\s,\]}]|$)/D', $t, $m, 0, $at)) {
            throw new Unfit('value is not valid JSON');
        }
        $at += strlen($m[0]);

        return new self(raw: $m[0]);
    }

    /**
     * Một chuỗi kể cả dấu nháy, đọc không dùng regex vì ảnh base64 có thể rất dài
     */
    private static function quoted(string $t, int &$at): string
    {
        $from = $at;
        if (($t[$at] ?? '') !== '"') {
            throw new Unfit('value is not valid JSON');
        }
        ++$at;
        while (true) {
            $at += strcspn($t, '"\\', $at);
            $c = $t[$at] ?? '';
            if ($c === '') {
                throw new Unfit('value is not valid JSON');
            }
            $at += $c === '"' ? 1 : 2;
            if ($c === '"') {
                return substr($t, $from, $at - $from);
            }
        }
    }

    public static function ofText(string $t): self
    {
        return new self(raw: Machine::quote($t));
    }

    public function write(): string
    {
        if ($this->shape === self::LEAF) {
            return $this->raw;
        }
        $out = [];
        foreach ($this->v as $k => $x) {
            $out[] = $this->shape === self::DICT ? Machine::quote((string) $k) . ':' . $x->write() : $x->write();
        }

        return $this->shape === self::DICT ? '{' . implode(',', $out) . '}' : '[' . implode(',', $out) . ']';
    }

    public function isText(): bool
    {
        return $this->shape === self::LEAF && $this->raw[0] === '"';
    }

    public function isNull(): bool
    {
        return $this->shape === self::LEAF && $this->raw === 'null';
    }

    public function isBool(): bool
    {
        return $this->shape === self::LEAF && ($this->raw === 'true' || $this->raw === 'false');
    }

    public function isNumber(): bool
    {
        return $this->shape === self::LEAF && !$this->isText() && !$this->isNull() && !$this->isBool();
    }

    /**
     * Chữ của một giá trị đơn, bỏ dấu nháy; thứ khác thì là JSON
     */
    public function shown(): string
    {
        return $this->isText() ? (string) json_decode($this->raw) : $this->write();
    }

    public function member(string $key): ?self
    {
        return $this->shape === self::DICT ? ($this->v[$key] ?? null) : null;
    }

    public function words(string $key): string
    {
        $v = $this->member($key);

        return $v?->isText() ? $v->shown() : '';
    }

    public function yes(string $key): bool
    {
        return $this->member($key)?->raw === 'true';
    }

    private static function index(string $t, int $n, bool $toEnd): int
    {
        if ($t === '-' and $toEnd) {
            return $n;
        }
        if (!ctype_digit($t) or strlen($t) > 15 or (strlen($t) > 1 and $t[0] === '0')) {
            throw new Unfit('array index "' . $t . '" is invalid');
        }
        if ((int) $t > $n or ((int) $t === $n and !$toEnd)) {
            throw new Unfit('array index ' . $t . ' is out of range');
        }

        return (int) $t;
    }

    /**
     * Phần tử mà một bước dẫn tới
     */
    public function step(string $t): self
    {
        return match ($this->shape) {
            self::DICT => $this->v[$t] ?? throw new Unfit('member "' . $t . '" does not exist'),
            self::LIST => $this->v[self::index($t, count($this->v), false)],
            default => throw new Unfit('cannot reference "' . $t . '" inside a scalar')
        };
    }

    public function dropAt(string $t): void
    {
        $this->step($t);
        unset($this->v[$t]);
        if ($this->shape === self::LIST) {
            $this->v = array_values($this->v);
        }
    }

    /**
     * @param string[] $steps
     */
    public function dropSteps(array $steps): void
    {
        if ($steps === []) {
            throw new Unfit('cannot remove the whole document');
        }
        $last = array_pop($steps);
        $n = $this;
        foreach ($steps as $t) {
            $n = $n->step($t);
        }
        $n->dropAt($last);
    }

    // JSON Patch

    /**
     * @return string[]
     */
    public static function pointer(string $p): array
    {
        if ($p === '') {
            return [];
        }
        if ($p[0] !== '/') {
            throw new Unfit('path "' . $p . '" must be empty or start with /');
        }
        if (preg_match('/~(?![01])/', $p)) {
            throw new Unfit('path "' . $p . '" has an invalid ~ escape');
        }

        return array_map(fn (string $t) => strtr($t, ['~1' => '/', '~0' => '~']), explode('/', substr($p, 1)));
    }

    /**
     * @param string[] $steps
     */
    private function putSteps(array $steps, self $v, bool $anew): void
    {
        if ($steps === []) {
            [$this->shape, $this->v, $this->raw] = [$v->shape, $v->v, $v->raw];

            return;
        }
        $t = array_pop($steps);
        $n = $this;
        foreach ($steps as $one) {
            $n = $n->step($one);
        }
        if (!$anew) {
            $n->step($t);
            $n->v[$t] = $v;
        } elseif ($n->shape === self::DICT) {
            $n->v[$t] = $v;
        } elseif ($n->shape === self::LIST) {
            array_splice($n->v, self::index($t, count($n->v), true), 0, [$v]);
        } else {
            throw new Unfit('cannot add "' . $t . '" inside a scalar');
        }
    }

    public function atSteps(array $steps): self
    {
        $n = $this;
        foreach ($steps as $t) {
            $n = $n->step($t);
        }

        return $n;
    }

    public function equals(self $b): bool
    {
        if ($this->shape !== $b->shape or count($this->v) !== count($b->v)) {
            return false;
        }
        if ($this->shape === self::LEAF) {
            return $this->isNumber() && $b->isNumber() ? (float) $this->raw === (float) $b->raw : ($this->isText() && $b->isText() ? $this->shown() === $b->shown() : $this->raw === $b->raw);
        }
        foreach ($this->v as $k => $x) {
            if (!isset($b->v[$k]) or !$x->equals($b->v[$k])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Một phép của JSON Patch
     */
    public function patch(self $op): void
    {
        $name = $op->words('op');
        $path = self::pointer($op->words('path'));
        switch ($name) {
            case 'add':
            case 'replace':
                $this->putSteps($path, clone ($op->member('value') ?? new self()), $name === 'add');

                return;
            case 'remove':
                $this->dropSteps($path);

                return;
            case 'move':
            case 'copy':
                $from = self::pointer($op->words('from'));
                $v = clone $this->atSteps($from);
                if ($name === 'move') {
                    if ($from === $path) {
                        return;
                    }
                    if (array_slice($path, 0, count($from)) === $from) {
                        throw new Unfit('cannot move a value into itself');
                    }
                    $this->dropSteps($from);
                }
                $this->putSteps($path, $v, true);

                return;
            case 'test':
                if (!$this->atSteps($path)->equals($op->member('value') ?? new self())) {
                    throw new Unfit('test failed');
                }

                return;
        }

        throw new Unfit('unsupported operation');
    }

    // Đường dẫn có dấu chấm

    /**
     * `a.b\.c.0` thành từng bước
     *
     * @return string[]
     */
    public static function dotted(string $p): array
    {
        $out = [''];
        for ($i = 0, $n = strlen($p); $i < $n; ++$i) {
            if ($p[$i] === '\\' and $i + 1 < $n) {
                $out[count($out) - 1] .= $p[++$i];
            } elseif ($p[$i] === '.') {
                $out[] = '';
            } else {
                $out[count($out) - 1] .= $p[$i];
            }
        }

        return $out;
    }

    /**
     * Một tên thành một bước của đường dẫn có dấu chấm
     */
    public static function undotted(string $name): string
    {
        return addcslashes($name, '\\.*?');
    }

    public function dig(string $path): ?self
    {
        $n = $this;
        if ($path === '@this') {
            return $n;
        }
        $steps = self::dotted($path);
        foreach ($steps as $i => $t) {
            if ($n->shape === self::LIST and $t === '#' and $i === count($steps) - 1) {
                return new self(raw: (string) count($n->v));
            }
            try {
                $n = $n->step($t);
            } catch (Unfit) {
                return null;
            }
        }

        return $n;
    }

    /**
     * Đặt một giá trị, tạo những gì còn thiếu trên đường: mảng khi bước kế là số, ngoài ra là đối tượng
     *
     * @param string[] $steps
     */
    public function plant(array $steps, self $v): void
    {
        $n = $this;
        foreach ($steps as $t) {
            if ($n->shape === self::LEAF) {
                $n->shape = ctype_digit($t) || $t === '-1' ? self::LIST : self::DICT;
                $n->v = [];
            }
            if ($n->shape === self::LIST) {
                if ($t !== '-1' and !ctype_digit($t)) {
                    throw new Unfit("cannot set array element for non-numeric key '" . $t . "'");
                }
                $at = $t === '-1' ? count($n->v) : (int) $t;
                if ($at > count($n->v) + 10000) {
                    throw new Unfit('array index ' . $at . ' is out of range');
                }
                while (count($n->v) <= $at) {
                    $n->v[] = new self();
                }
                $n = $n->v[$at];
            } else {
                $n = $n->v[$t] ??= new self();
            }
        }
        [$n->shape, $n->v, $n->raw] = [$v->shape, $v->v, $v->raw];
    }
}
