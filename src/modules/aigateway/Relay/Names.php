<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Relay;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}


/**
 * Tên model và điều nó nói về mức suy nghĩ, theo cài đặt của site
 */
final class Names
{
    public function __construct(private \NukeViet\Module\aigateway\Console\Options $options)
    {
    }

    /**
     * @return array{0: string, 1: Intent}|null Model và mức suy nghĩ, null khi tên không nói gì hoặc cài đặt giữ nguyên tên
     */
    public function split(string $name): ?array
    {
        if ($this->kept($name)) {
            return null;
        }
        [$base, $asked] = self::modifiers($name);
        $tail = $this->kept($base) ? null : Intent::splitName($base, $this->options->on('claude.thinking_adapter_enabled'), $this->options->on('gemini.thinking_adapter_enabled'));
        if ($asked === null) {
            return $tail;
        }

        return [$tail[0] ?? $base, $asked];
    }

    /**
     * Tên nằm trong danh sách giữ nguyên. Mục bắt đầu bằng re: là biểu thức chính quy
     */
    private function kept(string $name): bool
    {
        foreach ($this->options->json('global.thinking_model_blacklist') as $rule) {
            if (!is_string($rule) or ($rule = trim($rule)) === '') {
                continue;
            }
            if (str_starts_with($rule, 're:')) {
                $pattern = substr($rule, 3);
                if ($pattern !== '' and @preg_match('~' . str_replace('~', '\\~', $pattern) . '~u', $name) === 1) {
                    return true;
                }
            } elseif ($rule === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * Phần đuôi @effort:high và @thinking:on, off, adaptive hoặc số token. Từ không hiểu được thì cả tên giữ nguyên
     *
     * @return array{0: string, 1: Intent|null}
     */
    private static function modifiers(string $name): array
    {
        if (!preg_match('/^(.+?)((?:@(?:effort|thinking):[^@]*)+)$/isD', $name, $m)) {
            return [$name, null];
        }
        $effort = $thinking = null;
        preg_match_all('/@(effort|thinking):([^@]*)/i', $m[2], $all, PREG_SET_ORDER);
        foreach ($all as [, $key, $value]) {
            strtolower($key) === 'effort' ? $effort = strtolower(trim($value)) : $thinking = strtolower(trim($value));
        }
        if ($effort !== null and !in_array($effort, Intent::EFFORTS, true)) {
            return [$name, null];
        }
        $out = $effort === null ? new Intent() : Intent::ofEffort($effort);
        if ($thinking !== null) {
            if (in_array($thinking, ['on', 'adaptive'], true)) {
                $out->mode = $thinking;
                $out->effort === 'none' && $out->effort = '';
            } elseif ($thinking === 'off') {
                $out = Intent::ofEffort('none');
            } elseif (preg_match('/^(-1|\d{1,9})$/', $thinking)) {
                $out->budget = (int) $thinking;
            } else {
                return [$name, null];
            }
        }
        $out->named = true;

        return [$m[1], $out];
    }

    /**
     * Tên bỏ phần nói về suy nghĩ
     */
    public function base(string $name): string
    {
        return $this->split($name)[0] ?? $name;
    }
}
