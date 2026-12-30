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
 * Tra giá: giá do quản trị đặt trước, bảng giá đi kèm sau
 */
final class Prices
{
    /** @var array<string, array>|null */
    private ?array $own = null;

    public function __construct(private Core $core)
    {
    }

    /**
     * @return array<string, array> Các giá do quản trị đặt, theo tên model
     */
    public function own(): array
    {
        if ($this->own === null) {
            $this->own = [];
            foreach ($this->core->sql->all('SELECT * FROM ' . $this->core->table . '_model_prices ORDER BY model_name') as $row) {
                $this->own[$row['model_name']] = $row;
            }
        }

        return $this->own;
    }

    public function forget(): void
    {
        $this->own = null;
    }

    private static function fromRow(string $name, array $r): Price
    {
        [$out, $cache, $write] = Price::usual($name);

        return new Price(
            (float) $r['per_call'],
            max((float) $r['input'], 0),
            $r['completion'] < 0 ? $out : (float) $r['completion'],
            $r['cache'] < 0 ? $cache : (float) $r['cache'],
            $r['cache_write'] < 0 ? $write : (float) $r['cache_write'],
            (string) $r['kind'],
            (float) $r['unit_price']
        );
    }

    private function asNamed(string $name): ?Price
    {
        $own = $this->own();
        if (isset($own[$name])) {
            return self::fromRow($name, $own[$name]);
        }
        // Giá chuyển từ bản trước dùng cho cả các tên có đuôi ngày, tên dài nhất thắng
        $best = '';
        foreach ($own as $prefix => $r) {
            $prefix = (string) $prefix;
            if ($r['by_prefix'] and strlen($prefix) > strlen($best) and str_starts_with($name, $prefix)) {
                $best = $prefix;
            }
        }

        return $best === '' ? Price::builtin($name) : self::fromRow($best, $own[$best]);
    }

    /**
     * Giá đang áp dụng cho một tên model, kể cả tên có đuôi nói về suy nghĩ. Null khi chưa có giá
     */
    public function find(string $name): ?Price
    {
        $found = $this->asNamed($name);
        if ($found !== null) {
            return $found;
        }
        $base = $this->core->names->base($name);

        return $base === $name ? null : $this->asNamed($base);
    }
}
