<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Console;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Đọc câu trả lời của nhà cung cấp đăng nhập theo đường dẫn như data.user.id, và xét người đó có được vào không
 */
final class Policy
{
    /**
     * Giá trị tại $path: tên, thứ tự trong danh sách, # là độ dài danh sách, #.tên là trường đó của mọi phần tử.
     * Dấu chấm sau dấu \ thuộc về tên
     *
     * @return array{0: bool, 1: mixed} Có giá trị hay không, và giá trị
     */
    public static function dig($value, string $path): array
    {
        $parts = array_map(fn ($p) => str_replace("\x01", '.', $p), explode('.', str_replace('\\.', "\x01", $path)));

        return self::walk($value, $parts);
    }

    private static function walk($value, array $parts): array
    {
        if (!$parts) {
            return [true, $value];
        }
        $part = array_shift($parts);
        if ($value instanceof \stdClass) {
            return property_exists($value, $part) ? self::walk($value->{$part}, $parts) : [false, null];
        }
        if (!is_array($value)) {
            return [false, null];
        }
        if ($part === '#') {
            if (!$parts) {
                return [true, count($value)];
            }
            $found = [];
            foreach ($value as $item) {
                [$there, $x] = self::walk($item, $parts);
                if ($there) {
                    $found[] = $x;
                }
            }

            return [true, $found];
        }

        return ctype_digit($part) && array_key_exists((int) $part, $value) ? self::walk($value[(int) $part], $parts) : [false, null];
    }

    /**
     * Một trường dưới dạng chữ, trống khi không có
     */
    public static function text($value, string $path): string
    {
        $x = self::dig($value, $path)[1];

        return $x === null ? '' : (is_string($x) ? $x : Reply::encode($x));
    }

    private static function word($rules, string $name): string
    {
        $x = $rules instanceof \stdClass ? ($rules->{$name} ?? '') : '';

        return is_string($x) ? trim($x) : '';
    }

    private static function items($rules, string $name): array
    {
        $x = $rules instanceof \stdClass ? ($rules->{$name} ?? []) : [];

        return is_array($x) ? $x : [];
    }

    /**
     * Quy định viết sai chỗ nào, trống là đúng
     */
    public static function problem($rules): string
    {
        $logic = strtolower(self::word($rules, 'logic'));
        if (!in_array($logic, ['', 'and', 'or'], true)) {
            return 'unsupported logic: ' . $logic;
        }
        $conditions = self::items($rules, 'conditions');
        $groups = self::items($rules, 'groups');
        if (!$conditions and !$groups) {
            return 'policy requires at least one condition or group';
        }
        foreach ($conditions as $i => $c) {
            if (self::word($c, 'field') === '') {
                return "condition[$i].field is required";
            }
            $op = strtolower(self::word($c, 'op'));
            if ($op === 'in' or $op === 'not_in') {
                if (!is_array($c->value ?? null)) {
                    return "condition[$i].value must be an array for op $op";
                }
            } elseif (!in_array($op, ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'contains', 'not_contains', 'exists', 'not_exists'], true)) {
                return "condition[$i].op is unsupported: $op";
            }
        }
        foreach ($groups as $i => $group) {
            $why = self::problem($group);
            if ($why !== '') {
                return "group[$i]: $why";
            }
        }

        return '';
    }

    /**
     * Điều kiện đầu tiên mà người này không đạt, null là được vào
     *
     * @return array{field: string, op: string, wanted: mixed, found: mixed}|null
     */
    public static function miss($who, $rules): ?array
    {
        $either = strtolower(self::word($rules, 'logic')) === 'or';
        $first = null;
        $all = [
            ...array_map(fn ($c) => fn () => self::missOne($who, $c), self::items($rules, 'conditions')),
            ...array_map(fn ($g) => fn () => self::miss($who, $g), self::items($rules, 'groups'))
        ];
        foreach ($all as $look) {
            $miss = $look();
            if ($miss === null) {
                if ($either) {
                    return null;
                }
                continue;
            }
            if (!$either) {
                return $miss;
            }
            $first ??= $miss;
        }

        return $first;
    }

    private static function missOne($who, $c): ?array
    {
        $field = self::word($c, 'field');
        $op = strtolower(self::word($c, 'op'));
        [$there, $found] = self::dig($who, $field);
        $wanted = $c->value ?? null;
        $met = match ($op) {
            'exists' => $there,
            'not_exists' => !$there,
            'eq' => self::weigh($found, $wanted) === 0,
            'ne' => self::weigh($found, $wanted) !== 0,
            'gt' => self::weigh($found, $wanted) > 0,
            'gte' => self::weigh($found, $wanted) >= 0,
            'lt' => self::weigh($found, $wanted) < 0,
            'lte' => self::weigh($found, $wanted) <= 0,
            'in' => self::among($found, $wanted),
            'not_in' => !self::among($found, $wanted),
            'contains' => self::holds($found, $wanted),
            'not_contains' => !self::holds($found, $wanted),
            default => false
        };

        return $met ? null : ['field' => $field, 'op' => $op, 'wanted' => $wanted, 'found' => $found];
    }

    /**
     * So hai giá trị: số, kể cả số viết dạng chữ, thì so như số, còn lại so như chữ
     */
    private static function weigh($a, $b): int
    {
        $number = fn ($x) => is_int($x) || is_float($x) || (is_string($x) && is_numeric(trim($x)));
        if ($number($a) and $number($b)) {
            return (float) $a <=> (float) $b;
        }

        return strcmp(trim(self::shown($a)), trim(self::shown($b))) <=> 0;
    }

    private static function among($value, $list): bool
    {
        foreach (is_array($list) ? $list : [] as $item) {
            if (self::weigh($value, $item) === 0) {
                return true;
            }
        }

        return false;
    }

    private static function holds($value, $want): bool
    {
        return is_string($value) ? str_contains($value, trim(self::shown($want))) : self::among($want, $value);
    }

    /**
     * Giá trị như New API viết trong lời nhắn
     */
    private static function shown($value): string
    {
        return match (true) {
            $value === null => '<nil>',
            is_string($value) => $value,
            is_array($value) => '[' . implode(' ', array_map(self::shown(...), $value)) . ']',
            default => Reply::encode($value)
        };
    }

    /**
     * Lời từ chối theo mẫu của quản trị viên
     */
    public static function denial(string $template, string $provider, $who, array $miss): string
    {
        $text = trim($template);
        if ($text === '') {
            return "Access denied: your account does not meet this provider's access requirements.";
        }

        return trim(preg_replace_callback('/\{\{(.*?)\}\}/s', fn ($m) => match (true) {
            $m[1] === 'provider' => $provider,
            $m[1] === 'field' => $miss['field'],
            $m[1] === 'op' => $miss['op'],
            $m[1] === 'required' => self::shown($miss['wanted']),
            $m[1] === 'current' => self::shown($miss['found']),
            str_starts_with($m[1], 'current.') => trim(self::text($who, trim(substr($m[1], 8)))),
            str_starts_with($m[1], 'required.') => trim(substr($m[1], 9)) === $miss['field'] ? self::shown($miss['wanted']) : '',
            default => $m[0]
        }, $text));
    }
}
