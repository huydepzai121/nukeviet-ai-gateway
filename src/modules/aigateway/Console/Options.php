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
 * Cài đặt của console: mỗi tên một dòng trong bảng _options
 */
final class Options
{
    private ?array $rows = null;

    /**
     * @param \NukeViet\Core\Encryption $crypt
     */
    public function __construct(private Sql $sql, private string $table, private $crypt, private string $siteName, private string $siteUrl, private float $usdRate)
    {
    }

    private function load(): array
    {
        if ($this->rows === null) {
            $this->rows = [];
            foreach ($this->sql->all('SELECT name, value FROM ' . $this->table . '_options') as $row) {
                $this->rows[$row['name']] = $row['value'];
            }
        }

        return $this->rows;
    }

    public function get(string $name): string
    {
        $value = $this->load()[$name] ?? (OptionDefaults::ALL[$name] ?? '');
        if ($value !== '' and in_array($name, OptionDefaults::SECRETS, true)) {
            return (string) $this->crypt->decrypt($value);
        }
        // Một tỷ giá duy nhất cho cả module: usd_rate trong cấu hình
        if ($name === 'general_setting.custom_currency_exchange_rate' or $name === 'USDExchangeRate') {
            return (string) $this->usdRate;
        }
        if ($value === '') {
            if ($name === 'SystemName' or $name === 'passkey.rp_display_name') {
                return $this->siteName;
            }
            if ($name === 'ServerAddress') {
                return $this->siteUrl;
            }
        }

        return $value;
    }

    public function on(string $name): bool
    {
        return $this->get($name) === 'true';
    }

    public function int(string $name): int
    {
        $value = trim($this->get($name));

        return (int) (preg_match('/^-?\d+$/', $value) ? $value : (OptionDefaults::ALL[$name] ?? 0));
    }

    public function float(string $name): float
    {
        $value = trim($this->get($name));

        return (float) (is_numeric($value) ? $value : (OptionDefaults::ALL[$name] ?? 0));
    }

    /**
     * Cài đặt dạng JSON, mảng rỗng khi hỏng
     */
    public function json(string $name): array
    {
        $value = json_decode($this->get($name), true);

        return is_array($value) ? $value : [];
    }

    /**
     * @return string[] Các mục menu đang tắt
     */
    public function hidden(): array
    {
        $off = [];
        foreach (array_replace(OptionDefaults::ALL, $this->load()) as $name => $value) {
            if ($value === 'false' and (str_starts_with($name, 'nav.') or str_starts_with($name, 'side.'))) {
                $off[] = $name;
            }
        }

        return $off;
    }

    /**
     * Lưu các cài đặt đã được kiểm tra, tất cả hoặc không gì cả
     *
     * @param array<string, string> $values
     */
    public function save(array $values): void
    {
        $this->sql->atomic(function () use ($values) {
            foreach ($values as $name => $value) {
                if ($value !== '' and in_array($name, OptionDefaults::SECRETS, true)) {
                    $value = $this->crypt->encrypt($value);
                }
                $this->sql->exec('UPDATE ' . $this->table . '_options SET value=? WHERE name=?', [$value, $name]);
            }
        });
        $this->rows = null;
    }

    /**
     * Bảng _options có dòng của tên này hay chưa
     */
    public function known(string $name): bool
    {
        return isset($this->load()[$name]);
    }
}
