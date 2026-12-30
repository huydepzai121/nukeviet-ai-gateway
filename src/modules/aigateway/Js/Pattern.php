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
 * Biểu thức chính quy của JavaScript, dịch sang PCRE
 */
class Pattern
{
    private const BLANK = '\x{9}-\x{d}\x{20}\x{a0}\x{1680}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}\x{feff}';

    public readonly bool $global;
    public readonly bool $sticky;
    private readonly string $pcre;
    /** @var array<string, self> */
    private static array $made = [];

    private function __construct(public readonly string $source, public readonly string $flags)
    {
        if (!preg_match('/^(?!.*(.).*\1)[dgimsuy]*$/D', $flags)) {
            throw new \InvalidArgumentException("Invalid regular expression flags '" . $flags . "'");
        }
        $this->global = str_contains($flags, 'g');
        $this->sticky = str_contains($flags, 'y');
        $this->pcre = '~' . $this->translated() . '~u' . (str_contains($flags, 'i') ? 'i' : '') . (str_contains($flags, 'm') ? 'm' : 'D');
        if (@preg_match($this->pcre, '') === false and preg_last_error() === PREG_INTERNAL_ERROR) {
            throw new \InvalidArgumentException('Invalid regular expression: /' . $source . '/: ' . (preg_replace('/^.*?(?:Compilation failed: |: )| at offset.*$/', '', error_get_last()['message'] ?? '') ?: 'syntax error'));
        }
    }

    public static function of(string $source, string $flags = ''): self
    {
        $key = $flags . '/' . $source;
        if (count(self::$made) > 2000) {
            self::$made = [];
        }

        return self::$made[$key] ??= new self($source, $flags);
    }

    private function translated(): string
    {
        $s = $this->source;
        if ($s === '' or !mb_check_encoding($s, 'UTF-8')) {
            return $s === '' ? '(?:)' : throw new \InvalidArgumentException('Invalid regular expression: /' . Text::mended($s) . '/: invalid character');
        }
        $dotAll = str_contains($this->flags, 's');
        $unicode = str_contains($this->flags, 'u');
        $out = '';
        $set = false;
        for ($i = 0, $n = strlen($s); $i < $n; ++$i) {
            $c = $s[$i];
            if ($c === '\\') {
                $e = $s[++$i] ?? throw new \InvalidArgumentException('Invalid regular expression: /' . $s . '/: \\ at end of pattern');
                if ($e === 'u' and preg_match('/\G(?:\{([\da-fA-F]+)\}|([\da-fA-F]{4}))/', $s, $m, 0, $i + 1)) {
                    $i += strlen($m[0]);
                    $v = hexdec($m[1] !== '' ? $m[1] : $m[2]);
                    if ($v >= 0xd800 and $v < 0xdc00 and preg_match('/\G\\\\u([dD][c-fC-F][\da-fA-F]{2})/', $s, $m, 0, $i + 1)) {
                        $i += 6;
                        $v = 0x10000 + (($v - 0xd800) << 10) + hexdec($m[1]) - 0xdc00;
                    }
                    // Nửa ký tự lẻ không có trong chuỗi UTF-8, thay bằng dấu hỏi như khi tìm
                    $out .= sprintf('\x{%x}', $v >= 0xd800 && $v < 0xe000 ? 0xfffd : $v);
                } elseif ($e === 'x' and preg_match('/\G[\da-fA-F]{2}/', $s, $m, 0, $i + 1)) {
                    $i += 2;
                    $out .= '\x{' . $m[0] . '}';
                } elseif ($e === 's') {
                    $out .= $set ? self::BLANK : '[' . self::BLANK . ']';
                } elseif ($e === 'S') {
                    $out .= $set ? '\S' : '[^' . self::BLANK . ']';
                } elseif ($e === 'c' and preg_match('/\G[A-Za-z]/', $s, $m, 0, $i + 1)) {
                    ++$i;
                    $out .= sprintf('\x{%x}', ord($m[0]) % 32);
                } elseif ($e === 'k' and preg_match('/\G<\w+>/', $s, $m, 0, $i + 1)) {
                    $i += strlen($m[0]);
                    $out .= '\k' . $m[0];
                } elseif ($e === '0') {
                    $out .= '\x{0}';
                } elseif ($e === 'b' and $set) {
                    $out .= '\x{8}';
                } elseif (str_contains('dDwWnrtfv', $e) or (!$set and ($e === 'b' or $e === 'B')) or ($unicode and ($e === 'p' or $e === 'P'))) {
                    $out .= $e === 'v' ? '\x{b}' : '\\' . $e;
                } elseif ($e >= '1' and $e <= '9') {
                    preg_match('/\G\d+/', $s, $m, 0, $i);
                    $i += strlen($m[0]) - 1;
                    $out .= $set ? sprintf('\x{%x}', octdec($m[0])) : '\g{' . $m[0] . '}';
                } else {
                    $out .= ctype_alnum($e) || ord($e) >= 0x80 ? $e : '\\' . $e;
                }
            } elseif ($set) {
                if ($c === ']') {
                    $set = false;
                }
                $out .= $c === '[' || $c === '~' ? '\\' . $c : $c;
            } elseif ($c === '[') {
                if (substr($s, $i, 3) === '[^]') {
                    $out .= '[\s\S]';
                    $i += 2;
                } elseif (substr($s, $i, 2) === '[]') {
                    $out .= '(?!)';
                    ++$i;
                } else {
                    $set = true;
                    $out .= '[';
                    if (($s[$i + 1] ?? '') === '^') {
                        $out .= '^';
                        ++$i;
                    }
                }
            } elseif ($c === '.') {
                $out .= $dotAll ? '[\s\S]' : '[^\n\r\x{2028}\x{2029}]';
            } elseif ($c === '~') {
                $out .= '\~';
            } elseif ($c === '{' and !preg_match('/\G\{\d+(?:,\d*)?\}/', $s, $m, 0, $i)) {
                $out .= '\{';
            } elseif ($c === '(' and preg_match('/\G\(\?(?![:=!]|<[=!]|<[A-Za-z_$])/', $s, $m, 0, $i)) {
                throw new \InvalidArgumentException('Invalid regular expression: /' . $s . '/: Invalid group');
            } elseif (str_contains('+*?}', $c) and ($s[$i + 1] ?? '') === '+') {
                throw new \InvalidArgumentException('Invalid regular expression: /' . $s . '/: Nothing to repeat');
            } elseif ($c === '(' and ($s[$i + 1] ?? '') === '*') {
                throw new \InvalidArgumentException('Invalid regular expression: /' . $s . '/: Nothing to repeat');
            } else {
                $out .= $c;
            }
        }
        if ($set) {
            throw new \InvalidArgumentException('Invalid regular expression: /' . $s . '/: Unterminated character class');
        }

        return $out;
    }

    /**
     * Tìm từ một byte. Mỗi nhóm là [chữ, byte bắt đầu], chữ là null khi nhóm không tham gia
     *
     * @return array<int|string, array{0: string|null, 1: int}>|null
     */
    public function find(string $text, int $from): ?array
    {
        $text = Text::mended($text);
        $flags = PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL;
        $end = (int) strrpos($this->pcre, '~');
        $pcre = $this->sticky ? '~\G(?:' . substr($this->pcre, 1, $end - 1) . ')' . substr($this->pcre, $end) : $this->pcre;
        $got = preg_match($pcre, $text, $m, $flags, $from);
        if ($got === false and preg_last_error() === PREG_JIT_STACKLIMIT_ERROR) {
            $jit = ini_set('pcre.jit', '0');
            $got = preg_match($pcre, $text, $m, $flags, $from);
            ini_set('pcre.jit', (string) $jit);
        }
        if ($got === false) {
            throw new Halt(Halt::LONG);
        }

        return $got ? $m : null;
    }
}
