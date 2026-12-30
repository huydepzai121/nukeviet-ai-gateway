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
 * Nhóm giá: ai được dùng nhóm nào và trả theo hệ số bao nhiêu
 */
final class Groups
{
    private ?array $all = null;

    public function __construct(private Options $options)
    {
    }

    /**
     * @return array<string, array{name: string, ratio: string, selectable: string, description: string}>
     */
    public function all(): array
    {
        if ($this->all === null) {
            $list = json_decode($this->options->get('list.groups'), true) ?: json_decode(OptionDefaults::ALL['list.groups'], true);
            $this->all = [];
            foreach ($list as $g) {
                $this->all[(string) $g['name']] = $g + ['ratio' => '1', 'selectable' => 'true', 'description' => ''];
            }
        }

        return $this->all;
    }

    private static function ratio(array $group): float
    {
        return is_numeric(trim((string) $group['ratio'])) ? (float) $group['ratio'] : 1.0;
    }

    public function factor(string $name): float
    {
        return isset($this->all()[$name]) ? self::ratio($this->all()[$name]) : 1.0;
    }

    /**
     * Hệ số riêng mà người của nhóm $own trả khi gọi bằng nhóm $name, null khi không có luật riêng
     */
    public function special(string $own, string $name): ?float
    {
        $x = $this->options->json('GroupGroupRatio')[$own][$name] ?? null;

        return is_numeric($x) ? (float) $x : null;
    }

    public function factorFor(string $own, string $name): float
    {
        return $this->special($own, $name) ?? $this->factor($name);
    }

    /**
     * Các nhóm mà người của nhóm $own được gọi: nhóm mở cho mọi người, thêm bớt theo luật của nhóm họ, và chính nhóm
     * của họ. $own rỗng thì chỉ có nhóm mở cho mọi người
     */
    public function usable(string $own): array
    {
        $more = $less = [];
        foreach ((array) ($this->options->json('group_ratio_setting.group_special_usable_group')[$own] ?? []) as $rule => $about) {
            $rule = (string) $rule;
            if (str_starts_with($rule, '-:')) {
                $less[] = substr($rule, 2);
            } else {
                $more[str_starts_with($rule, '+:') ? substr($rule, 2) : $rule] = (string) $about;
            }
        }
        $out = [];
        foreach ($this->all() as $name => $g) {
            $name = (string) $name;
            if (!($g['selectable'] === 'true' and !in_array($name, $less, true)) and !isset($more[$name]) and $name !== $own) {
                continue;
            }
            if (($more[$name] ?? '') !== '') {
                $g['description'] = $more[$name];
            }
            $out[$name] = $g;
        }

        return $out;
    }

    /**
     * Các nhóm mà khóa đặt nhóm auto sẽ thử, theo thứ tự
     *
     * @return string[]
     */
    public function auto(string $own): array
    {
        return array_values(array_unique(array_filter($this->options->json('AutoGroups'), fn ($name) => is_string($name) && isset($this->usable($own)[$name]))));
    }

    /**
     * Người của nhóm $own được đặt nhóm $name cho khóa API hay không
     */
    public function may(string $own, string $name): bool
    {
        return $name === '' || $name === 'auto' || $name === $own || isset($this->usable($own)[$name]);
    }

    /**
     * Danh sách cho ô chọn nhóm của giao diện
     */
    public function shown(string $own): \stdClass
    {
        $out = new \stdClass();
        foreach ($this->usable($own) as $name => $g) {
            $out->{(string) $name} = ['desc' => $g['description'] === '' ? (string) $name : $g['description'], 'ratio' => (string) $name === 'auto' ? 'auto' : ($this->special($own, (string) $name) ?? self::ratio($g))];
        }

        return $out;
    }
}
