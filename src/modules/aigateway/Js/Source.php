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
 * Đọc mã nguồn plugin thành cây. Class, generator, hàm async, nhãn, getter và import bị từ chối như bản gốc
 *
 * Mỗi nút là một mảng, phần tử đầu là loại nút
 */
class Source
{
    private const NUM = 0;
    private const STR = 1;
    private const WORD = 2;
    private const SIGN = 3;
    private const REGEX = 4;
    private const TICK = 5;
    private const CHUNK = 6;
    private const TOCK = 7;
    private const END = 8;

    private const RESERVED = ['break' => 1, 'case' => 1, 'catch' => 1, 'class' => 1, 'const' => 1, 'continue' => 1, 'debugger' => 1, 'default' => 1, 'delete' => 1, 'do' => 1, 'else' => 1, 'enum' => 1, 'export' => 1, 'extends' => 1, 'false' => 1, 'finally' => 1, 'for' => 1, 'function' => 1, 'if' => 1, 'import' => 1, 'in' => 1, 'instanceof' => 1, 'new' => 1, 'null' => 1, 'return' => 1, 'super' => 1, 'switch' => 1, 'this' => 1, 'throw' => 1, 'true' => 1, 'try' => 1, 'typeof' => 1, 'var' => 1, 'void' => 1, 'while' => 1, 'with' => 1, 'yield' => 1, 'let' => 1, 'await' => 1];
    private const BEFORE_REGEX = ['return' => 1, 'typeof' => 1, 'case' => 1, 'in' => 1, 'of' => 1, 'delete' => 1, 'void' => 1, 'throw' => 1, 'new' => 1, 'else' => 1, 'do' => 1, 'instanceof' => 1];
    private const POWER = ['??' => 1, '||' => 2, '&&' => 3, '|' => 4, '^' => 5, '&' => 6, '==' => 7, '!=' => 7, '===' => 7, '!==' => 7, '<' => 8, '>' => 8, '<=' => 8, '>=' => 8, '<<' => 9, '>>' => 9, '>>>' => 9, '+' => 10, '-' => 10, '*' => 11, '/' => 11, '%' => 11, '**' => 12];
    private const CHANGES = ['+=' => 1, '-=' => 1, '*=' => 1, '/=' => 1, '%=' => 1, '**=' => 1, '<<=' => 1, '>>=' => 1, '>>>=' => 1, '&=' => 1, '|=' => 1, '^=' => 1, '&&=' => 1, '||=' => 1, '??=' => 1];

    /** @var array<int, array{0: int, 1: mixed, 2: int, 3: bool, 4?: string}> loại, chữ, chỗ, đứng đầu dòng, cờ của regex */
    private array $toks = [];
    private int $i = 0;
    /** @var array<int, array<string, int>> */
    private array $vars = [[]];
    /** @var array<string, string> tên ngoài => tên trong */
    private array $exports = [];
    private bool $noIn = false;
    private int $deep = 0;

    private function __construct(private string $src)
    {
    }

    /**
     * @return array{top: array<int, mixed>, vars: string[], exports: array<string, string>, arguments: bool}
     */
    public static function read(string $source): array
    {
        $s = new self($source);
        $s->scan();
        $list = [];
        while ($s->toks[$s->i][0] !== self::END) {
            $list[] = $s->statement(true);
        }

        return ['top' => $s->blockOf($list), 'vars' => array_map('strval', array_keys($s->vars[0])), 'exports' => $s->exports, 'arguments' => (bool) preg_match('/\barguments\b/', $source)];
    }

    private function fail(int $at, string $message): never
    {
        $before = substr($this->src, 0, $at);
        $line = strrpos($before, "\n");

        throw new BadSource($message, substr_count($before, "\n") + 1, $line === false ? strlen($before) + 1 : strlen($before) - $line);
    }

    // Tách từ

    private function scan(): void
    {
        $src = $this->src;
        $n = strlen($src);
        $at = 0;
        $fresh = true;
        $braces = [];
        $word = '/\G[A-Za-z_$\x80-\xff][\w$\x80-\xff]*/';
        $sign = '/\G(?:>>>=|\.\.\.|===|!==|\*\*=|<<=|>>=|>>>|&&=|\|\|=|\?\?=|=>|==|!=|<=|>=|&&|\|\||\?\?|\?\.(?!\d)|\+\+|--|\+=|-=|\*=|\/=|%=|&=|\|=|\^=|<<|>>|\*\*|[{}()\[\];,<>+\-*\/%&|^!~?:=.])/';
        while (true) {
            // Khoảng trống và chú thích
            if (preg_match('~\G(?:[ \t\r\n\x0b\x0c]+|\xef\xbb\xbf|//[^\n]*|/\*.*?(?:\*/|\z))+~s', $src, $m, 0, $at)) {
                if (str_contains($m[0], "\n")) {
                    $fresh = true;
                }
                $at += strlen($m[0]);
            }
            if ($at >= $n) {
                break;
            }
            $c = $src[$at];
            $from = $at;
            if (preg_match($word, $src, $m, 0, $at)) {
                $at += strlen($m[0]);
                $this->toks[] = [self::WORD, $m[0], $from, $fresh];
            } elseif (ctype_digit($c) or ($c === '.' and $at + 1 < $n and ctype_digit($src[$at + 1]))) {
                $this->toks[] = [self::NUM, $this->number($at), $from, $fresh];
            } elseif ($c === '"' or $c === "'") {
                $this->toks[] = [self::STR, $this->quoted($at, $c), $from, $fresh];
            } elseif ($c === '`') {
                $this->toks[] = [self::TICK, '', $from, $fresh];
                ++$at;
                $this->chunk($at, $braces);
            } elseif ($c === '/' and !$this->divides()) {
                if (!preg_match('~\G/((?:[^\\\\/\[\n]|\\\\[^\n]|\[(?:[^\\\\\]\n]|\\\\[^\n])*\])+)/([\w$]*)~', $src, $m, 0, $at)) {
                    $this->fail($at, 'Invalid regular expression: missing /');
                }
                try {
                    Pattern::of($m[1], $m[2]);
                } catch (\InvalidArgumentException $e) {
                    $this->fail($at, $e->getMessage());
                }
                $at += strlen($m[0]);
                $this->toks[] = [self::REGEX, $m[1], $from, $fresh, $m[2]];
            } elseif ($c === '}' and $braces and array_pop($braces)) {
                ++$at;
                $this->chunk($at, $braces);
            } else {
                if (!preg_match($sign, $src, $m, 0, $at)) {
                    $this->fail($at, 'Invalid or unexpected token');
                }
                if ($c === '{') {
                    $braces[] = false;
                }
                $at += strlen($m[0]);
                $this->toks[] = [self::SIGN, $m[0], $from, $fresh];
            }
            $fresh = false;
        }
        $this->toks[] = [self::END, '', $at, $fresh];
    }

    /**
     * Dấu gạch chéo ở đây là phép chia hay mở một regex, xét theo từ đứng trước
     */
    private function divides(): bool
    {
        if ($this->toks === []) {
            return false;
        }
        $t = $this->toks[array_key_last($this->toks)];

        return match ($t[0]) {
            self::NUM, self::STR, self::REGEX, self::TOCK => true,
            self::WORD => !isset(self::BEFORE_REGEX[$t[1]]),
            self::SIGN => in_array($t[1], [')', ']', '}', '++', '--'], true),
            default => false
        };
    }

    private function number(int &$at): float
    {
        if (preg_match('/\G0(?:[xX][\da-fA-F_]+|[bB][01_]+|[oO][0-7_]+)/', $this->src, $m, 0, $at)) {
            $base = ['x' => 16, 'b' => 2, 'o' => 8][strtolower($m[0][1])];
            $v = 0.0;
            foreach (str_split(str_replace('_', '', substr($m[0], 2))) as $d) {
                $v = $v * $base + hexdec($d);
            }
        } elseif (preg_match('/\G(?:\d[\d_]*(?:\.[\d_]*)?|\.\d[\d_]*)(?:[eE][+-]?\d+)?/', $this->src, $m, 0, $at)) {
            $v = (float) str_replace('_', '', $m[0]);
        } else {
            $this->fail($at, 'Invalid number');
        }
        $at += strlen($m[0]);
        if (preg_match('/\G[\w$\x80-\xff]/', $this->src, $x, 0, $at)) {
            $this->fail($at, 'Invalid or unexpected token');
        }

        return $v;
    }

    private function quoted(int &$at, string $by): string
    {
        $out = '';
        ++$at;
        while (true) {
            $k = strcspn($this->src, "\\\n" . $by, $at);
            $out .= substr($this->src, $at, $k);
            $at += $k;
            $c = $this->src[$at] ?? "\n";
            if ($c === "\n") {
                $this->fail($at, 'Invalid or unexpected token');
            }
            ++$at;
            if ($c === $by) {
                return $out;
            }
            $out = Text::join($out, $this->escape($at));
        }
    }

    private function escape(int &$at): string
    {
        $c = $this->src[$at] ?? '';
        ++$at;
        switch ($c) {
            case 'n': return "\n";
            case 't': return "\t";
            case 'r': return "\r";
            case 'b': return "\x08";
            case 'f': return "\f";
            case 'v': return "\v";
            case '0': return "\0";
            case "\n": return '';
            case "\r":
                if (($this->src[$at] ?? '') === "\n") {
                    ++$at;
                }

                return '';
            case 'x':
                if (!preg_match('/\G[\da-fA-F]{2}/', $this->src, $m, 0, $at)) {
                    $this->fail($at, 'Invalid hexadecimal escape sequence');
                }
                $at += 2;

                return Text::chr((int) hexdec($m[0]));
            case 'u':
                if (preg_match('/\G\{([\da-fA-F]{1,8})\}/', $this->src, $m, 0, $at) and hexdec($m[1]) <= 0x10ffff) {
                    $at += strlen($m[0]);

                    return Text::chr((int) hexdec($m[1]));
                }
                if (!preg_match('/\G[\da-fA-F]{4}/', $this->src, $m, 0, $at)) {
                    $this->fail($at, ($this->src[$at] ?? '') === '{' ? 'Invalid Unicode escape sequence' : 'Invalid hexadecimal escape sequence');
                }
                $at += 4;

                return Text::chr((int) hexdec($m[0]));
        }

        // Ký tự khác giữ nguyên, các byte sau của nó được đọc tiếp như chữ thường
        return $c;
    }

    /**
     * Phần chữ của một template, tới dấu đóng hoặc tới `${`
     *
     * @param bool[] $braces
     */
    private function chunk(int &$at, array &$braces): void
    {
        $from = $at;
        $out = '';
        while (true) {
            $k = strcspn($this->src, '\\`$', $at);
            $out .= substr($this->src, $at, $k);
            $at += $k;
            $c = $this->src[$at] ?? '';
            if ($c === '') {
                $this->fail($at, 'Unterminated template literal');
            }
            ++$at;
            if ($c === '\\') {
                $out = Text::join($out, $this->escape($at));
            } elseif ($c === '`') {
                $this->toks[] = [self::CHUNK, $out, $from, false];
                $this->toks[] = [self::TOCK, '', $at, false];

                return;
            } elseif (($this->src[$at] ?? '') === '{') {
                ++$at;
                $this->toks[] = [self::CHUNK, $out, $from, false];
                $braces[] = true;

                return;
            } else {
                $out .= '$';
            }
        }
    }

    // Dựng cây

    private function isSign(string $sign): bool
    {
        $t = $this->toks[$this->i];

        return $t[0] === self::SIGN && $t[1] === $sign;
    }

    private function isWord(string $word): bool
    {
        $t = $this->toks[$this->i];

        return $t[0] === self::WORD && $t[1] === $word;
    }

    private function eat(string $sign): bool
    {
        $t = $this->toks[$this->i];
        if ($t[0] === self::SIGN and $t[1] === $sign) {
            ++$this->i;

            return true;
        }

        return false;
    }

    private function eatWord(string $word): bool
    {
        return $this->isWord($word) && ++$this->i;
    }

    private function need(string $sign): void
    {
        $this->eat($sign) || $this->unexpected();
    }

    private function bad(string $message): never
    {
        $this->fail($this->toks[$this->i][2], $message);
    }

    private function unexpected(): never
    {
        $t = $this->toks[$this->i];
        $this->bad(match ($t[0]) {
            self::END => 'Unexpected end of input',
            self::WORD, self::SIGN => "Unexpected token '" . $t[1] . "'",
            default => 'Invalid or unexpected token'
        });
    }

    private function endStatement(): void
    {
        if ($this->eat(';') or $this->isSign('}') or $this->toks[$this->i][0] === self::END or $this->toks[$this->i][3]) {
            return;
        }
        $this->unexpected();
    }

    private function name(): string
    {
        $t = $this->toks[$this->i];
        if ($t[0] !== self::WORD or isset(self::RESERVED[$t[1]])) {
            $this->unexpected();
        }
        ++$this->i;

        return $t[1];
    }

    /**
     * Các tên mà một mẫu gán
     *
     * @param string[] $out
     */
    private function bound(array $n, array &$out): void
    {
        switch ($n[0]) {
            case 'name': $out[] = $n[1]; break;
            case 'arr':
            case 'obj':
                foreach ($n[1] as $x) {
                    $this->bound($x, $out);
                }
                break;
            case 'prop': $this->bound($n[3], $out); break;
            case 'spread':
            case 'set': $this->bound($n[1], $out); break;
        }
    }

    /**
     * Một khối, kèm tên những gì let, const và function trong đó khai báo
     */
    private function blockOf(array $list): array
    {
        $names = [];
        foreach ($list as $s) {
            if ($s[0] === 'var' and $s[1] !== 'var') {
                foreach ($s[2] as $d) {
                    $this->bound($d[0], $names);
                }
            } elseif ($s[0] === 'func') {
                $names[] = $s[1];
            }
        }

        return ['block', $names, $list];
    }

    private function block(): array
    {
        $this->need('{');
        $list = [];
        while (!$this->eat('}')) {
            if ($this->toks[$this->i][0] === self::END) {
                $this->unexpected();
            }
            $list[] = $this->statement(false);
        }

        return $this->blockOf($list);
    }

    private function declare(string $word, bool $inFor): array
    {
        $list = [];
        do {
            $target = $this->target();
            $start = null;
            if ($this->eat('=')) {
                $start = $this->assign();
            } elseif (!$inFor and ($word === 'const' or $target[0] !== 'name')) {
                $this->bad('Missing initializer in ' . ($word === 'const' ? 'const' : 'destructuring') . ' declaration');
            }
            $list[] = [$target, $start];
        } while ($this->eat(','));
        if ($word === 'var') {
            $names = [];
            foreach ($list as $d) {
                $this->bound($d[0], $names);
            }
            foreach ($names as $n) {
                $this->vars[array_key_last($this->vars)][$n] = 1;
            }
        }

        return ['var', $word, $list];
    }

    private function target(): array
    {
        if ($this->isSign('[') or $this->isSign('{')) {
            $n = $this->primary();
            $this->checkPattern($n);

            return $n;
        }

        return ['name', $this->name()];
    }

    private function checkPattern(array $n): void
    {
        switch ($n[0]) {
            case 'name':
            case 'mem':
            case 'idx':
            case 'hole': return;
            case 'arr':
            case 'obj':
                foreach ($n[1] as $x) {
                    $this->checkPattern($x);
                }

                return;
            case 'prop': $this->checkPattern($n[3]); return;
            case 'spread':
            case 'set': $this->checkPattern($n[1]); return;
        }
        $this->bad('Invalid destructuring assignment target');
    }

    private function statement(bool $outer): array
    {
        if (++$this->deep > 200) {
            $this->bad('The source is nested too deeply');
        }
        $n = $this->oneStatement($outer);
        --$this->deep;

        return $n;
    }

    private function oneStatement(bool $outer): array
    {
        $t = $this->toks[$this->i];
        if ($t[0] === self::SIGN) {
            if ($t[1] === '{') {
                return $this->block();
            }
            if ($t[1] === ';') {
                ++$this->i;

                return ['empty'];
            }
        }
        if ($t[0] === self::WORD) {
            switch ($t[1]) {
                case 'const':
                case 'let':
                case 'var':
                    ++$this->i;
                    $n = $this->declare($t[1], false);
                    $this->endStatement();

                    return $n;
                case 'function':
                    ++$this->i;

                    return $this->function(true);
                case 'return':
                    ++$this->i;
                    $a = null;
                    if (!$this->isSign(';') and !$this->isSign('}') and !$this->toks[$this->i][3] and $this->toks[$this->i][0] !== self::END) {
                        $a = $this->expression();
                    }
                    $this->endStatement();

                    return ['ret', $a];
                case 'if':
                    ++$this->i;
                    $a = $this->inParens();
                    $b = $this->statement(false);

                    return ['if', $a, $b, $this->eatWord('else') ? $this->statement(false) : null];
                case 'for':
                    return $this->forLoop();
                case 'while':
                    ++$this->i;
                    $a = $this->inParens();

                    return ['while', $a, $this->statement(false)];
                case 'do':
                    ++$this->i;
                    $b = $this->statement(false);
                    $this->eatWord('while') || $this->unexpected();
                    $a = $this->inParens();
                    $this->eat(';');

                    return ['do', $a, $b];
                case 'break':
                case 'continue':
                    ++$this->i;
                    if ($this->toks[$this->i][0] === self::WORD and !$this->toks[$this->i][3]) {
                        $this->bad('Labels are not supported here');
                    }
                    $this->endStatement();

                    return [$t[1]];
                case 'throw':
                    ++$this->i;
                    $a = $this->expression();
                    $this->endStatement();

                    return ['throw', $a];
                case 'try':
                    ++$this->i;
                    $a = $this->block();
                    $target = $catch = $finally = null;
                    if ($this->eatWord('catch')) {
                        if ($this->eat('(')) {
                            $target = $this->target();
                            $this->need(')');
                        }
                        $catch = $this->block();
                    }
                    if ($this->eatWord('finally')) {
                        $finally = $this->block();
                    }
                    if ($catch === null and $finally === null) {
                        $this->bad('Missing catch or finally after try');
                    }

                    return ['try', $a, $target, $catch, $finally];
                case 'switch':
                    return $this->switchBlock();
                case 'export':
                    if (!$outer) {
                        $this->unexpected();
                    }

                    return $this->export();
                case 'class':
                case 'import':
                case 'with':
                case 'debugger':
                    $this->bad('unsupported plugin syntax "' . $t[1] . '"');
                    // no break
                case 'async':
                    if ($this->ahead(1)[0] === self::WORD) {
                        $this->bad('unsupported plugin syntax "async"');
                    }
                    break;
                default:
                    $next = $this->ahead(1);
                    if ($next[0] === self::SIGN and $next[1] === ':' and !isset(self::RESERVED[$t[1]])) {
                        $this->bad('Labels are not supported here');
                    }
            }
        }
        $a = $this->expression();
        $this->endStatement();

        return ['expr', $a];
    }

    private function inParens(): array
    {
        $this->need('(');
        $a = $this->expression();
        $this->need(')');

        return $a;
    }

    /**
     * @return array{0: int, 1: mixed, 2: int, 3: bool}
     */
    private function ahead(int $n): array
    {
        return $this->toks[min($this->i + $n, count($this->toks) - 1)];
    }

    private function switchBlock(): array
    {
        ++$this->i;
        $a = $this->inParens();
        $this->need('{');
        $cases = $all = [];
        while (!$this->eat('}')) {
            $probe = null;
            if ($this->eatWord('case')) {
                $probe = $this->expression();
            } elseif (!$this->eatWord('default')) {
                $this->unexpected();
            }
            $this->need(':');
            $body = [];
            while (!$this->isWord('case') and !$this->isWord('default') and !$this->isSign('}')) {
                $body[] = $all[] = $this->statement(false);
            }
            $cases[] = [$probe, $body];
        }

        return ['switch', $a, $this->blockOf($all)[1], $cases];
    }

    private function export(): array
    {
        ++$this->i;
        if ($this->eat('{')) {
            while (!$this->eat('}')) {
                $here = $there = $this->name();
                if ($this->eatWord('as')) {
                    $there = (string) $this->toks[$this->i][1];
                    ++$this->i;
                }
                $this->exports[$there] = $here;
                if (!$this->eat(',')) {
                    $this->need('}');
                    break;
                }
            }
            if ($this->isWord('from')) {
                $this->bad('unsupported plugin syntax: re-export: plugins must be synchronous and cannot import modules');
            }
            $this->endStatement();

            return ['empty'];
        }
        if ($this->isWord('default')) {
            $this->bad('A default export is not supported here');
        }
        if (!$this->isWord('const') and !$this->isWord('let') and !$this->isWord('var') and !$this->isWord('function')) {
            $this->unexpected();
        }
        $n = $this->statement(false);
        $names = [];
        if ($n[0] === 'func') {
            $names[] = $n[1];
        } else {
            foreach ($n[2] as $d) {
                $this->bound($d[0], $names);
            }
        }
        foreach ($names as $x) {
            $this->exports[$x] = $x;
        }

        return $n;
    }

    private function forLoop(): array
    {
        ++$this->i;
        if ($this->isWord('await')) {
            $this->bad('unsupported plugin syntax "await"');
        }
        $this->need('(');
        $first = null;
        if (!$this->isSign(';')) {
            $t = $this->toks[$this->i];
            $this->noIn = true;
            if ($t[0] === self::WORD and in_array($t[1], ['const', 'let', 'var'], true)) {
                ++$this->i;
                $first = $this->declare($t[1], true);
            } else {
                $first = $this->expression();
            }
            $this->noIn = false;
            $of = $this->isWord('of');
            if ($of or $this->isWord('in')) {
                ++$this->i;
                if ($first[0] !== 'var') {
                    $this->checkPattern($first);
                }
                $over = $of ? $this->assign() : $this->expression();
                $this->need(')');

                return [$of ? 'forof' : 'forin', $first, $over, $this->statement(false)];
            }
        }
        $this->need(';');
        $b = $this->isSign(';') ? null : $this->expression();
        $this->need(';');
        $c = $this->isSign(')') ? null : $this->expression();
        $this->need(')');

        return ['for', $first, $b, $c, $this->statement(false)];
    }

    private function function(bool $declared): array
    {
        if ($this->isSign('*')) {
            $this->bad('Generators are not supported here');
        }
        $name = $declared || $this->toks[$this->i][0] === self::WORD ? $this->name() : null;
        $f = $this->restOfFunction($name);

        return $declared ? ['func', $name, $f] : $f;
    }

    /**
     * Nút hàm: tên, tham số, thân, các biến var, là hàm mũi tên
     */
    private function restOfFunction(?string $name): array
    {
        $this->need('(');
        $list = [];
        while (!$this->eat(')')) {
            $list[] = $this->parameter();
            if (!$this->eat(',')) {
                $this->need(')');
                break;
            }
        }
        [$b, $vars] = $this->body();

        return ['fn', $name, $list, $b, $vars, false];
    }

    /**
     * @return array{0: array<int, mixed>, 1: string[]}
     */
    private function body(): array
    {
        $this->vars[] = [];
        $noIn = $this->noIn;
        $this->noIn = false;
        $b = $this->block();
        $this->noIn = $noIn;

        return [$b, array_map('strval', array_keys(array_pop($this->vars)))];
    }

    private function parameter(): array
    {
        if ($this->eat('...')) {
            return ['spread', $this->target()];
        }
        $a = $this->target();

        return $this->eat('=') ? ['set', $a, $this->assign()] : $a;
    }

    /**
     * Dấu ngoặc ở đây có mở danh sách tham số của hàm mũi tên không
     */
    private function opensArrow(): bool
    {
        $deep = 0;
        for ($i = $this->i, $n = count($this->toks); $i < $n; ++$i) {
            if ($this->toks[$i][0] !== self::SIGN) {
                continue;
            }
            $s = $this->toks[$i][1];
            if ($s === '(' or $s === '[' or $s === '{') {
                ++$deep;
            } elseif (($s === ')' or $s === ']' or $s === '}') and --$deep === 0) {
                return $this->toks[$i + 1][0] === self::SIGN && $this->toks[$i + 1][1] === '=>';
            }
        }

        return false;
    }

    private function arrow(array $list): array
    {
        $this->need('=>');
        if ($this->isSign('{')) {
            [$b, $vars] = $this->body();

            return ['fn', null, $list, $b, $vars, true];
        }

        return ['fn', null, $list, ['block', [], [['ret', $this->assign()]]], [], true];
    }

    private function expression(): array
    {
        $first = $this->assign();
        if (!$this->isSign(',')) {
            return $first;
        }
        $list = [$first];
        while ($this->eat(',')) {
            $list[] = $this->assign();
        }

        return ['seq', $list];
    }

    private function assign(): array
    {
        if (++$this->deep > 200) {
            $this->bad('The source is nested too deeply');
        }
        $n = $this->oneAssign();
        --$this->deep;

        return $n;
    }

    private function oneAssign(): array
    {
        $t = $this->toks[$this->i];
        if ($t[0] === self::WORD) {
            $next = $this->ahead(1);
            if ($next[0] === self::SIGN and $next[1] === '=>') {
                return $this->arrow([['name', $this->name()]]);
            }
            if (($t[1] === 'async' or $t[1] === 'await' or $t[1] === 'yield') and $next[0] === self::WORD and !$next[3]) {
                $this->bad('unsupported plugin syntax "' . $t[1] . '": plugins must be synchronous and cannot import modules');
            }
        } elseif ($t[0] === self::SIGN and $t[1] === '(' and $this->opensArrow()) {
            ++$this->i;
            $list = [];
            while (!$this->eat(')')) {
                $list[] = $this->parameter();
                if (!$this->eat(',')) {
                    $this->need(')');
                    break;
                }
            }

            return $this->arrow($list);
        }
        $left = $this->conditional();
        $s = $this->toks[$this->i];
        if ($s[0] !== self::SIGN) {
            return $left;
        }
        if ($s[1] === '=') {
            $this->checkPattern($left);
            ++$this->i;

            return ['set', $left, $this->assign()];
        }
        if (!isset(self::CHANGES[$s[1]])) {
            return $left;
        }
        if (!in_array($left[0], ['name', 'mem', 'idx'], true)) {
            $this->bad('Invalid left-hand side in assignment');
        }
        ++$this->i;
        $op = substr($s[1], 0, -1);

        return [in_array($op, ['&&', '||', '??'], true) ? 'setif' : 'setas', $op, $left, $this->assign()];
    }

    private function conditional(): array
    {
        $a = $this->binary(0);
        if (!$this->eat('?')) {
            return $a;
        }
        $noIn = $this->noIn;
        $this->noIn = false;
        $b = $this->assign();
        $this->noIn = $noIn;
        $this->need(':');

        return ['cond', $a, $b, $this->assign()];
    }

    private function binary(int $least): array
    {
        $left = $this->unary();
        while (true) {
            $t = $this->toks[$this->i];
            $power = match ($t[0]) {
                self::SIGN => self::POWER[$t[1]] ?? 0,
                self::WORD => $t[1] === 'instanceof' || ($t[1] === 'in' && !$this->noIn) ? 8 : 0,
                default => 0
            };
            if ($power <= $least) {
                return $left;
            }
            ++$this->i;
            $right = $this->binary($t[1] === '**' ? $power - 1 : $power);
            $left = match ($t[1]) {
                '&&' => ['and', $left, $right],
                '||' => ['or', $left, $right],
                '??' => ['nul', $left, $right],
                default => ['bin', $t[1], $left, $right]
            };
        }
    }

    private function unary(): array
    {
        $t = $this->toks[$this->i];
        if ($t[0] === self::SIGN or $t[0] === self::WORD) {
            switch ($t[1]) {
                case '!':
                case '-':
                case '+':
                case '~':
                case 'typeof':
                case 'void':
                case 'delete':
                    ++$this->i;
                    $a = $this->unary();

                    return $t[1] === '-' && $a[0] === 'num' ? ['num', -$a[1]] : ['un', $t[1], $a];
                case '++':
                case '--':
                    ++$this->i;

                    return ['upd', $t[1], $this->unary(), true];
            }
        }
        $a = $this->postfix();
        $t = $this->toks[$this->i];
        if ($t[0] === self::SIGN and ($t[1] === '++' or $t[1] === '--') and !$t[3]) {
            ++$this->i;

            return ['upd', $t[1], $a, false];
        }

        return $a;
    }

    private function arguments(): array
    {
        $list = [];
        $noIn = $this->noIn;
        $this->noIn = false;
        while (!$this->eat(')')) {
            $list[] = $this->eat('...') ? ['spread', $this->assign()] : $this->assign();
            if (!$this->eat(',')) {
                $this->need(')');
                break;
            }
        }
        $this->noIn = $noIn;

        return $list;
    }

    private function memberName(): string
    {
        $t = $this->toks[$this->i];
        if ($t[0] !== self::WORD) {
            $this->unexpected();
        }
        ++$this->i;

        return $t[1];
    }

    /**
     * Những gì đứng sau một giá trị: thành viên, lời gọi. Nút chain kết thúc phần mà `?.` bỏ qua
     */
    private function postfix(): array
    {
        if ($this->isWord('new')) {
            ++$this->i;
            $a = $this->primary();
            while ($this->eat('.')) {
                $a = ['mem', $a, $this->memberName(), false];
            }
            $n = ['new', $a, $this->eat('(') ? $this->arguments() : []];
        } else {
            $n = $this->primary();
        }
        $optional = false;
        while (true) {
            $t = $this->toks[$this->i];
            if ($t[0] === self::TICK) {
                $this->bad('Tagged templates are not supported here');
            }
            if ($t[0] !== self::SIGN) {
                break;
            }
            if ($t[1] === '.') {
                ++$this->i;
                $n = ['mem', $n, $this->memberName(), false];
            } elseif ($t[1] === '?.') {
                ++$this->i;
                $optional = true;
                if ($this->eat('(')) {
                    $n = ['call', $n, $this->arguments(), true];
                } elseif ($this->eat('[')) {
                    $n = ['idx', $n, $this->inBrackets(), true];
                } else {
                    $n = ['mem', $n, $this->memberName(), true];
                }
            } elseif ($t[1] === '[') {
                ++$this->i;
                $n = ['idx', $n, $this->inBrackets(), false];
            } elseif ($t[1] === '(') {
                ++$this->i;
                $n = ['call', $n, $this->arguments(), false];
            } else {
                break;
            }
        }

        return $optional ? ['chain', $n] : $n;
    }

    private function inBrackets(): array
    {
        $noIn = $this->noIn;
        $this->noIn = false;
        $b = $this->expression();
        $this->noIn = $noIn;
        $this->need(']');

        return $b;
    }

    private function primary(): array
    {
        $t = $this->toks[$this->i];
        switch ($t[0]) {
            case self::NUM:
                ++$this->i;

                return ['num', $t[1]];
            case self::STR:
                ++$this->i;

                return ['str', $t[1]];
            case self::REGEX:
                ++$this->i;

                return ['re', $t[1], $t[4]];
            case self::TICK:
                ++$this->i;
                $list = [];
                while (true) {
                    if ($this->toks[$this->i][0] !== self::CHUNK) {
                        $this->unexpected();
                    }
                    $list[] = ['str', $this->toks[$this->i][1]];
                    ++$this->i;
                    if ($this->toks[$this->i][0] === self::TOCK) {
                        ++$this->i;
                        break;
                    }
                    $list[] = $this->expression();
                }

                return ['tpl', $list];
            case self::WORD:
                $word = $t[1];
                if ($word === 'function') {
                    ++$this->i;

                    return $this->function(false);
                }
                if ($word === 'class' or $word === 'import' or $word === 'super') {
                    $this->bad('unsupported plugin syntax "' . $word . '"');
                }
                if (isset(self::RESERVED[$word]) and !in_array($word, ['null', 'true', 'false', 'this'], true)) {
                    $this->unexpected();
                }
                ++$this->i;

                return ['name', $word];
            case self::SIGN:
                break;
            default:
                $this->unexpected();
        }
        $noIn = $this->noIn;
        $this->noIn = false;
        if ($this->eat('(')) {
            $n = $this->expression();
            $this->need(')');
        } elseif ($this->eat('[')) {
            $list = [];
            while (!$this->eat(']')) {
                if ($this->eat(',')) {
                    $list[] = ['hole'];
                    continue;
                }
                $list[] = $this->eat('...') ? ['spread', $this->assign()] : $this->assign();
                if (!$this->eat(',')) {
                    $this->need(']');
                    break;
                }
            }
            $n = ['arr', $list];
        } else {
            $this->need('{');
            $list = [];
            while (!$this->eat('}')) {
                $list[] = $this->property();
                if (!$this->eat(',')) {
                    $this->need('}');
                    break;
                }
            }
            $n = ['obj', $list];
        }
        $this->noIn = $noIn;

        return $n;
    }

    private function property(): array
    {
        if ($this->eat('...')) {
            return ['spread', $this->assign()];
        }
        $k = $this->toks[$this->i];
        $name = $key = null;
        if ($this->eat('[')) {
            $key = $this->assign();
            $this->need(']');
        } elseif ($k[0] === self::WORD or $k[0] === self::STR or $k[0] === self::NUM) {
            $name = $k[0] === self::NUM ? Text::number($k[1]) : $k[1];
            ++$this->i;
        } else {
            $this->unexpected();
        }
        $next = $this->toks[$this->i][0];
        if ($k[0] === self::WORD and ($next === self::WORD or $next === self::STR)) {
            $this->bad('Getters, setters and async methods are not supported here');
        }
        if ($this->isSign('(')) {
            return ['prop', $name, $key, $this->restOfFunction($name)];
        }
        if ($this->eat(':')) {
            return ['prop', $name, $key, $this->assign()];
        }
        if ($k[0] !== self::WORD or (isset(self::RESERVED[$name]) and $name !== 'this')) {
            $this->unexpected();
        }
        $b = ['name', $name];

        return ['prop', $name, $key, $this->eat('=') ? ['set', $b, $this->assign()] : $b];
    }
}
