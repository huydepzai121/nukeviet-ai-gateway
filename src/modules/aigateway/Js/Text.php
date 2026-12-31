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
 * Chữ và số như JavaScript hiểu: độ dài đếm theo UTF-16, nửa ký tự lẻ được giữ bằng ba byte
 */
class Text
{
    public static function chr(int $c): string
    {
        if ($c >= 0xd800 and $c < 0xe000) {
            return "\xed" . chr(0x80 | ($c >> 6 & 0x3f)) . chr(0x80 | ($c & 0x3f));
        }

        return (string) mb_chr($c, 'UTF-8');
    }

    public static function plain(string $t): bool
    {
        return mb_check_encoding($t, 'ASCII');
    }

    /**
     * Nối hai chuỗi, hai nửa của một ký tự gặp nhau thì thành ký tự đó
     */
    public static function join(string $a, string $b): string
    {
        if (isset($b[2]) and $b[0] === "\xed" and $b[1] >= "\xb0" and isset($a[2]) and $a[-3] === "\xed" and $a[-2] >= "\xa0" and $a[-2] < "\xb0") {
            $high = (ord($a[-2]) & 0x0f) << 6 | (ord($a[-1]) & 0x3f);
            $low = (ord($b[1]) & 0x0f) << 6 | (ord($b[2]) & 0x3f);

            return substr($a, 0, -3) . mb_chr(0x10000 + ($high << 10) + $low, 'UTF-8') . substr($b, 3);
        }

        return $a . $b;
    }

    /**
     * Có nửa ký tự lẻ không
     */
    public static function torn(string $t): bool
    {
        return (bool) preg_match('/\xed[\xa0-\xbf]/', $t);
    }

    /**
     * Thay nửa ký tự lẻ bằng dấu hỏi, số byte không đổi
     */
    public static function mended(string $t): string
    {
        return self::torn($t) ? (string) preg_replace('/\xed[\xa0-\xbf][\x80-\xbf]/', "\u{fffd}", $t) : $t;
    }

    public static function to16(string $t): string
    {
        if (!self::torn($t)) {
            return mb_convert_encoding($t, 'UTF-16BE', 'UTF-8');
        }
        $out = '';
        foreach (preg_split('/(\xed[\xa0-\xbf][\x80-\xbf])/', $t, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            $out .= $i % 2 ? pack('n', 0xd000 | (ord($part[1]) & 0x3f) << 6 | (ord($part[2]) & 0x3f)) : mb_convert_encoding($part, 'UTF-16BE', 'UTF-8');
        }

        return $out;
    }

    public static function from16(string $t): string
    {
        if (mb_check_encoding($t, 'UTF-16BE')) {
            return mb_convert_encoding($t, 'UTF-8', 'UTF-16BE');
        }
        $out = '';
        $units = array_values(unpack('n*', $t));
        for ($i = 0, $n = count($units); $i < $n; ++$i) {
            $c = $units[$i];
            if ($c >= 0xd800 and $c < 0xdc00 and $i + 1 < $n and $units[$i + 1] >= 0xdc00 and $units[$i + 1] < 0xe000) {
                $c = 0x10000 + (($c - 0xd800) << 10) + $units[++$i] - 0xdc00;
            }
            $out .= self::chr($c);
        }

        return $out;
    }

    public static function length(string $t): int
    {
        if (self::plain($t)) {
            return strlen($t);
        }

        // Byte nối tiếp không tính, ký tự bốn byte tính hai
        return strlen($t) - (int) preg_match_all('/[\x80-\xbf]/', $t) + (int) preg_match_all('/[\xf0-\xf7]/', $t);
    }

    /**
     * Một đoạn, tính theo đơn vị UTF-16
     */
    public static function part(string $t, int $from, int $to): string
    {
        if ($from >= $to) {
            return '';
        }

        return self::plain($t) ? substr($t, $from, $to - $from) : self::from16(substr(self::to16($t), $from * 2, ($to - $from) * 2));
    }

    /**
     * Chỗ của một byte tính theo đơn vị UTF-16
     */
    public static function unitOf(string $t, int $byte): int
    {
        return self::length(substr($t, 0, $byte));
    }

    /**
     * Byte mà một đơn vị UTF-16 bắt đầu
     */
    public static function byteOf(string $t, int $unit): int
    {
        if (self::plain($t)) {
            return min($unit, strlen($t));
        }

        return strlen(self::mended(self::part($t, 0, $unit)));
    }

    /**
     * @return string[] Từng ký tự, như for...of
     */
    public static function chars(string $t): array
    {
        if ($t === '') {
            return [];
        }
        preg_match_all('/[\x00-\x7f]|[\xc0-\xff][\x80-\xbf]*/', $t, $m);

        return $m[0];
    }

    /**
     * Số viết như JavaScript
     */
    public static function number(float $x): string
    {
        if (is_nan($x)) {
            return 'NaN';
        }
        if ($x == 0.0) {
            return '0';
        }
        if (is_infinite($x)) {
            return $x > 0 ? 'Infinity' : '-Infinity';
        }
        if (floor($x) === $x and abs($x) < 9007199254740992.0) {
            return (string) (int) $x;
        }
        if (ini_get('serialize_precision') !== '-1') {
            ini_set('serialize_precision', '-1');
        }
        preg_match('/^(-?)(\d+)(?:\.(\d+))?(?:e([+-]?\d+))?$/i', (string) json_encode($x), $m);
        $all = $m[2] . ($m[3] ?? '');
        $digits = ltrim($all, '0');
        $point = strlen($m[2]) + (int) ($m[4] ?? 0) - (strlen($all) - strlen($digits));
        $digits = rtrim($digits, '0');
        $n = strlen($digits);
        if ($point > 21 or $point < -5) {
            $e = $point - 1;

            return $m[1] . $digits[0] . ($n > 1 ? '.' . substr($digits, 1) : '') . 'e' . ($e < 0 ? '-' : '+') . abs($e);
        }
        if ($point <= 0) {
            return $m[1] . '0.' . str_repeat('0', -$point) . $digits;
        }

        return $m[1] . ($point >= $n ? $digits . str_repeat('0', $point - $n) : substr($digits, 0, $point) . '.' . substr($digits, $point));
    }

    /**
     * Số với số chữ số cố định sau dấu phẩy, làm tròn từ giá trị nhị phân thật
     */
    public static function fixed(float $x, int $digits): string
    {
        if (!is_finite($x) or abs($x) >= 1e21) {
            return self::number($x);
        }
        [$whole, $rest] = explode('.', sprintf('%.50F', abs($x)));
        $all = $whole . substr($rest, 0, min($digits, 50));
        if ($digits < 50 and $rest[$digits] >= '5') {
            for ($i = strlen($all) - 1; $i >= 0 and $all[$i] === '9'; --$i) {
                $all[$i] = '0';
            }
            if ($i < 0) {
                $all = '1' . $all;
            } else {
                $all[$i] = (string) ((int) $all[$i] + 1);
            }
        }
        $kept = min($digits, 50);
        $out = $kept ? substr($all, 0, -$kept) . '.' . substr($all, -$kept) . str_repeat('0', $digits - $kept) : $all;

        return $x < 0 && trim($out, '0.') !== '' ? '-' . $out : $out;
    }

    /**
     * Số trong một chuỗi, NAN khi không phải số
     */
    public static function toNumber(string $t): float
    {
        $t = self::trim($t);
        if ($t === '') {
            return 0.0;
        }
        if (preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/D', $t)) {
            return (float) $t;
        }
        if (preg_match('/^0(?:[xX]([\da-fA-F]+)|[bB]([01]+)|[oO]([0-7]+))$/D', $t, $m)) {
            $base = [1 => 16, 2 => 2, 3 => 8][count($m) - 1];
            $v = 0.0;
            foreach (str_split($m[count($m) - 1]) as $d) {
                $v = $v * $base + hexdec($d);
            }

            return $v;
        }

        return match ($t) {
            'Infinity', '+Infinity' => INF,
            '-Infinity' => -INF,
            default => NAN
        };
    }

    public static function trim(string $t, bool $front = true, bool $back = true): string
    {
        $blank = '(?:[\x20\x09-\x0d]|\xc2\xa0|\xe1\x9a\x80|\xe2\x80[\x80-\x8a\xa8\xa9\xaf]|\xe2\x81\x9f|\xe3\x80\x80|\xef\xbb\xbf)';
        if ($front) {
            $t = (string) preg_replace('/^' . $blank . '+/', '', $t);
        }
        if ($back) {
            // Bỏ từ cuối lên, tránh quét lại cả chuỗi dài nhiều lần
            while ($t !== '' and preg_match('/' . $blank . '$/D', substr($t, -3), $m)) {
                $t = substr($t, 0, -strlen($m[0]));
            }
        }

        return $t;
    }
}
