<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Tra cứu cách bật suy nghĩ và giới hạn của model
 */
class ThinkingCaps
{
    private const DEFAULTS = [
        'r' => false,
        'f' => null,
        'off' => true,
        'range' => null,
        'effort' => false,
        'levels' => null,
        'off_type' => null,
        'forced' => true,
        'max' => 64000,
        'ctx' => 200000
    ];

    private static array $regex = [];

    public static function match(string $pattern, string $model): bool
    {
        $regex = self::$regex[$pattern] ??= '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#i';

        return (bool) preg_match($regex, $model);
    }

    public static function of(string $provider, string $model): array
    {
        $slash = strrpos($model, '/');
        $base = $slash === false ? $model : substr($model, $slash + 1);
        $own = ThinkingData::PROVIDER[$provider] ?? [];
        if (isset($own[$model]) or isset($own[$base])) {
            return ($own[$model] ?? $own[$base]) + self::DEFAULTS;
        }
        $normalized = preg_replace('/^glm-(\d+)-(\d+)(?=-|$)/i', 'glm-$1.$2', $base);
        $exact = ThinkingData::MODEL[$base] ?? (ThinkingData::MODEL[$model] ?? (ThinkingData::MODEL[$normalized] ?? null));
        if ($exact !== null) {
            return $exact + self::DEFAULTS;
        }
        $dashed = preg_replace('/[\s_]+/', '-', $normalized);
        foreach (ThinkingData::PATTERN as [$pattern, $caps]) {
            if (self::match($pattern, $normalized) or self::match($pattern, $model) or self::match($pattern, $dashed)) {
                return $caps + self::DEFAULTS;
            }
        }

        return self::DEFAULTS;
    }

    /**
     * Các mức suy nghĩ model nhận, null nếu model không suy nghĩ
     */
    public static function levels(string $provider, string $model, array $caps): ?array
    {
        if (!$caps['r']) {
            return null;
        }
        $levels = $caps['levels'];
        if ($levels === null) {
            foreach (ThinkingData::PATTERN_LEVELS as [$only, $pattern, $list]) {
                if (($only === '' or $only === $provider) and self::match($pattern, $model)) {
                    $levels = $list;
                    break;
                }
            }
        }
        $levels ??= ThinkingData::FORMAT_LEVELS[$caps['f'] ?? ''] ?? ['none', 'low', 'medium', 'high'];

        return $caps['off'] ? $levels : array_values(array_diff($levels, ['none']));
    }
}
