<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Sieves;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Js\Halt;
use NukeViet\Module\aigateway\Js\Machine;
use NukeViet\Module\aigateway\Js\Pattern;
use NukeViet\Module\aigateway\Js\Text;
use NukeViet\Module\aigateway\Js\Tree;
use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Js\Unfit;

/**
 * Xét thiết lập của plugin theo khuôn của nó, và xét một mục có dành cho model này không
 */
final class Fit
{
    private static function bound(Tree $field, string $key): ?float
    {
        $v = $field->member($key);

        return $v?->isNumber() ? (float) $v->raw : null;
    }

    /**
     * Biểu thức có khớp không. Biểu thức viết sai là Unfit
     */
    public static function matches(string $rule, string $text): bool
    {
        try {
            return Pattern::of($rule)->find($text, 0) !== null;
        } catch (\InvalidArgumentException | Halt $e) {
            throw new Unfit($e->getMessage());
        }
    }

    private static function isAddress(string $t): bool
    {
        return (bool) preg_match('#^https?://[^/@\s\#]+(/[^\s\#]*)?$#D', $t);
    }

    /**
     * Xét một giá trị theo trường của khuôn, điền phần bị bỏ trống
     *
     * @throws Unfit
     */
    public static function field(Tree $field, Tree $v, string $path): Tree
    {
        $no = fn (string $why) => throw new Unfit($path . ' ' . $why);
        // Hai đầu cho phép của một con số
        $between = function (float $n, string $low, string $high, string $less, string $more, string $unit) use ($field, $no) {
            $a = self::bound($field, $low);
            $b = self::bound($field, $high);
            $a !== null && $n < $a && $no($less . ' ' . Text::number($a) . $unit);
            $b !== null && $n > $b && $no($more . ' ' . Text::number($b) . $unit);
        };
        $kind = $field->words('type');
        if ($kind === 'string') {
            $v->isText() || $no('must be a string');
            $t = $v->shown();
            $between((float) mb_strlen($t, 'UTF-8'), 'minLength', 'maxLength', 'must be at least', 'must not exceed', ' characters');
            $rule = $field->words('pattern');
            $rule !== '' && !self::matches($rule, $t) && $no('does not match the required pattern');
            $field->words('format') === 'url' && $t !== '' && !self::isAddress($t) && $no('must be an absolute http or https URL without credentials or fragment');
        } elseif ($kind === 'number' or $kind === 'integer') {
            $v->isNumber() || $no('must be a number');
            $x = (float) $v->raw;
            $kind === 'integer' && $x !== floor($x) && $no('must be an integer');
            $between($x, 'minimum', 'maximum', 'must be at least', 'must not exceed', '');
        } elseif ($kind === 'boolean') {
            $v->isBool() || $no('must be a boolean');
        } elseif ($kind === 'array') {
            $v->shape === Tree::LIST || $no('must be an array');
            $between((float) count($v->v), 'minItems', 'maxItems', 'must have at least', 'must not have more than', ' items');
            $item = $field->member('items');
            $alone = $field->yes('uniqueItems');
            foreach ($v->v as $i => $one) {
                $item === null || $v->v[$i] = self::field($item, $one, $path . '[' . $i . ']');
                for ($j = 0; $alone && $j < $i; ++$j) {
                    $v->v[$j]->equals($v->v[$i]) && throw new Unfit($path . '[' . $i . '] repeats an earlier item');
                }
            }
        } else {
            $v->shape === Tree::DICT || $no('must be an object');
            $all = $field->member('properties');
            if ($all !== null) {
                foreach ($v->v as $k => $_) {
                    isset($all->v[$k]) || $no('has unknown property ' . Machine::quote((string) $k));
                }
                $out = new Tree(Tree::DICT);
                foreach ($all->v as $k => $f) {
                    $one = $v->member((string) $k) ?? $f->member('default');
                    $one === null || $out->v[$k] = self::field($f, clone $one, $path . '.' . $k);
                }
                foreach (Sieve::texts($field, 'required') as $need) {
                    isset($out->v[$need]) || throw new Unfit($path . '.' . $need . ' is required');
                }
                $v = $out;
            }
        }
        $list = $field->member('enum');
        if ($list !== null and !array_filter($list->v, fn (Tree $x) => $x->equals($v))) {
            $no('must be one of the listed values');
        }

        return $v;
    }

    /**
     * Thiết lập của một plugin, có giá trị sẵn của nó ở chỗ không khai
     *
     * @throws Unfit
     */
    public static function config(Strainer $s, string $config): string
    {
        try {
            $t = Tree::read($config);
        } catch (Unfit) {
            throw new Unfit('config must be a JSON object');
        }
        $t->shape === Tree::DICT || throw new Unfit('config must be a JSON object');
        $schema = $s->about->member('configSchema');
        if ($schema?->shape === Tree::DICT) {
            $t = self::field($schema, $t, 'config');
        } elseif ($t->v) {
            throw new Unfit('plugin ' . $s->key . ' takes no config; config must be {}');
        }
        $done = $t->write();
        try {
            $p = $s->start();
        } catch (Trouble $e) {
            throw new Unfit($e->getMessage());
        }
        if ($p->has('validateConfig')) {
            try {
                $p->call('validateConfig', $s->lendWords($p, $done));
            } catch (Trouble $e) {
                throw new Unfit($e->thrown ? $e->getMessage() : 'plugin ' . $s->key . ' validateConfig failed');
            }
        }

        return $done;
    }

    /**
     * @param string[] $rules
     */
    public static function model(array $rules, string $model, string $base): bool
    {
        if ($rules === []) {
            return true;
        }
        foreach ($rules as $r) {
            if (str_starts_with($r, 're:')) {
                $rule = substr($r, 3);
                try {
                    if ($rule !== '' and (self::matches($rule, $model) or self::matches($rule, $base))) {
                        return true;
                    }
                } catch (Unfit) {
                    // Biểu thức hỏng coi như không khớp
                }
            } elseif ($r !== '' and ($r === $model or $r === $base)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Các loại kênh trong một phạm vi. Plugin ghi channelTypes, phần quản trị xác nhận ghi channel_types
     *
     * @return string[]
     */
    public static function kinds(Tree $scope): array
    {
        return Sieve::texts($scope, 'channel_types') ?: Sieve::texts($scope, 'channelTypes');
    }

    public static function covers(Tree $scope, string $model, string $base, int $kind): bool
    {
        $kinds = self::kinds($scope);

        return self::model(Sieve::texts($scope, 'models'), $model, $base) && ($kinds === [] || ($kind > 0 && in_array((string) $kind, $kinds, true)));
    }

    public static function alike(Tree $a, Tree $b): bool
    {
        $same = function (array $x, array $y) {
            sort($x);
            sort($y);

            return $x === $y;
        };

        return $same(Sieve::texts($a, 'models'), Sieve::texts($b, 'models')) && $same(self::kinds($a), self::kinds($b));
    }
}
