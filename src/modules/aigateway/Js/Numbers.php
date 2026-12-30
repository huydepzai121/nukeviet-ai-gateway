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
 * Các phương thức của số và Math
 */
trait Numbers
{
    private function numberMethod(string $name, mixed $x, array $args): mixed
    {
        if ($name === 'valueOf') {
            return $x;
        }
        if (!is_float($x)) {
            return $this->text($x);
        }
        $a = isset($args[0]) ? $this->num($args[0]) : 0.0;
        if ($name === 'toFixed') {
            $a = is_nan($a) ? 0.0 : $a;
            if ($a < 0 or $a > 100) {
                $this->throws('RangeError', 'toFixed() digits argument must be between 0 and 100');
            }

            return Text::fixed($x, (int) $a);
        }
        if ($name === 'toPrecision' and $a >= 1 and $x != 0.0 and is_finite($x)) {
            $e = (int) explode('e', sprintf('%.' . ((int) $a - 1) . 'e', $x))[1];

            return $e >= -6 && $e < $a ? Text::fixed($x, (int) $a - 1 - $e) : (string) preg_replace('/^(-?\d)\.?(\d*)e([+-])0*(\d+)$/', (int) $a > 1 ? '$1.$2e$3$4' : '$1e$3$4', sprintf('%.' . ((int) $a - 1) . 'e', $x));
        }
        if ($name === 'toString' and $a >= 2 and $a <= 36 and $a != 10.0 and is_finite($x)) {
            $n = floor(abs($x));
            $rest = abs($x) - $n;
            $out = '';
            do {
                $out = base_convert((string) (int) fmod($n, $a), 10, 36) . $out;
                $n = floor($n / $a);
            } while ($n >= 1);
            if ($rest > 0) {
                $out .= '.';
                for ($left = 52; $rest > 0 and $left > 0; --$left) {
                    $rest *= $a;
                    $out .= base_convert((string) (int) $rest, 10, 36);
                    $rest -= floor($rest);
                }
            }

            return ($x < 0 ? '-' : '') . $out;
        }

        return $this->text($x);
    }

    private function math(string $name, array $args): float
    {
        $nums = array_map($this->num(...), $args);
        if ($name === 'random') {
            return random_int(0, (1 << 53) - 1) / (1 << 53);
        }
        if ($name === 'min' or $name === 'max') {
            foreach ($nums as $x) {
                if (is_nan($x)) {
                    return NAN;
                }
            }

            return $nums === [] ? ($name === 'min' ? INF : -INF) : (float) $name($nums);
        }
        if ($name === 'hypot') {
            return sqrt(array_sum(array_map(fn (float $x) => $x * $x, $nums)));
        }
        $x = $nums[0] ?? NAN;

        return (float) match ($name) {
            'abs' => abs($x),
            'ceil' => ceil($x),
            'floor' => floor($x),
            'trunc' => $x < 0 ? ceil($x) : floor($x),
            'sqrt' => sqrt($x),
            'cbrt' => $x < 0 ? -((-$x) ** (1 / 3)) : (($r = round($x ** (1 / 3))) ** 3 === $x ? $r : $x ** (1 / 3)),
            'log' => log($x),
            'log2' => log($x, 2),
            'log10' => log10($x),
            'exp' => exp($x),
            'round' => is_finite($x) && abs($x) < 4503599627370496.0 ? ($x - floor($x) >= 0.5 ? floor($x) + 1 : floor($x)) : $x,
            'sign' => $x > 0 ? 1.0 : ($x < 0 ? -1.0 : $x),
            default => $this->combine('**', $x, $nums[1] ?? NAN)
        };
    }
}
