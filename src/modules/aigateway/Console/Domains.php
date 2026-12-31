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
 * Passkey thuộc về tên miền nào và được dùng trên những trang nào, theo cài đặt
 */
final class Domains
{
    public const BAD = 'Invalid Passkey domain. Enter a domain without a scheme, port, path or wildcard.';
    private const NAMES = ['address' => 'ServerAddress', 'primary' => 'passkey.rp_id', 'older' => 'passkey.legacy_rp_ids', 'origins' => 'passkey.origins'];

    public function __construct(public string $address, public string $primary, public string $older, public string $origins)
    {
    }

    /**
     * @param array<string, string> $over Cài đặt sắp lưu, thay cho giá trị đang dùng
     */
    public static function of(Options $o, array $over = []): self
    {
        return new self(...array_map(fn ($name) => $over[$name] ?? $o->get($name), self::NAMES));
    }

    /**
     * https://example.com:8443 như trình duyệt viết: chữ thường, bỏ cổng mặc định và đường dẫn. Trống khi không phải địa chỉ web
     */
    public static function originOf(string $address): string
    {
        if (!preg_match('#^(https?)://([^/?\#]+)#', strtolower(trim($address)), $m) or str_contains($m[2], '@')) {
            return '';
        }

        return $m[1] . '://' . preg_replace($m[1] === 'https' ? '/:443$/' : '/:80$/', '', $m[2]);
    }

    /**
     * Tên trong một địa chỉ web hoặc trong tên:cổng
     */
    public static function host(string $address): string
    {
        $origin = self::originOf($address);
        $host = $origin === '' ? trim($address) : explode('://', $origin)[1];

        return str_starts_with($host, '[') ? $host : explode(':', $host)[0];
    }

    /**
     * Các mục của danh sách cách nhau bằng dấu phẩy hoặc xuống dòng
     *
     * @return string[]
     */
    private static function listed(string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[,\r\n]/', $text)), fn ($x) => $x !== '')));
    }

    /**
     * Trình duyệt ở $origin có dùng được passkey của tên miền $id không: đúng tên đó hoặc tên con của nó
     */
    public static function covers(string $id, string $origin): bool
    {
        $host = self::host($origin);
        $domain = strtolower($id);
        if ($domain === '') {
            return false;
        }
        if (!str_contains($domain, '.') and $domain !== 'localhost') {
            return $host === $domain && str_starts_with($origin, 'https://');
        }

        return $host === $domain || str_ends_with($host, '.' . $domain);
    }

    /**
     * Tên miền mà passkey có thể thuộc về, trống với địa chỉ IP, số và đuôi trống như com
     */
    private static function name(string $text, array $sites): string
    {
        $name = strtolower(trim($text));
        if (strlen($name) > 253 or filter_var($name, FILTER_VALIDATE_IP) or !preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $name)) {
            return '';
        }
        if ($name === 'localhost' or str_contains($name, '.')) {
            return $name;
        }
        // Tên một từ chỉ được khi đó chính là tên của một trang được phép
        foreach ($sites as $site) {
            if (str_starts_with(self::originOf($site), 'https://') and self::host($site) === $name) {
                return $name;
            }
        }

        return '';
    }

    /**
     * Các trang được dùng passkey
     *
     * @return string[]
     */
    public function websites(): array
    {
        return self::listed($this->origins) ?: self::listed($this->address);
    }

    /**
     * Tên miền của passkey mới
     */
    public function chosen(): string
    {
        foreach ([$this->primary, $this->address, ...$this->websites()] as $one) {
            if (trim($one) !== '') {
                return self::host($one);
            }
        }

        return '';
    }

    /**
     * Tên miền của passkey mới rồi tới các tên của passkey cũ
     *
     * @return string[]
     */
    public function all(): array
    {
        $older = array_filter(self::listed($this->older), fn ($one) => self::name($one, $this->websites()) !== '');

        return array_values(array_unique(array_filter([$this->chosen(), ...$older], fn ($x) => $x !== '')));
    }

    /**
     * Xem trước một thay đổi. Tên miền chính đang dùng được chuyển sang danh sách tên cũ
     *
     * @param \Closure(string[]): array{0: int, 1: int} $count Số passkey đã biết và chưa biết tên miền bị ảnh hưởng khi bỏ các tên này
     * @return array|null Thay đổi như giao diện đọc, null khi có tên miền không hợp lệ
     */
    public static function plan(self $old, self $new, \Closure $count): ?array
    {
        $d = new self($new->address, trim($new->primary), $new->older, implode(',', self::listed($new->origins)));
        $sites = $d->websites();
        if ($d->primary !== '' and ($d->primary = self::name($d->primary, $sites)) === '') {
            return null;
        }
        $older = self::listed($d->older);
        foreach ($older as $one) {
            if (self::name($one, $sites) === '') {
                return null;
            }
        }
        [$before, $after] = [$old->chosen(), $d->chosen()];
        if ($before !== $after and self::name($before, $old->websites()) !== '' and !in_array($before, $older, true)) {
            $older[] = $before;
        }
        $d->older = implode(',', $older);
        $removed = array_values(array_diff($old->all(), $d->all()));
        [$known, $unknown] = $removed ? $count($removed) : [0, 0];

        return [
            'rp_id' => $d->primary,
            'legacy_rp_ids' => $d->older,
            'origins' => $d->origins,
            'previous_rp_id' => $before,
            'effective_rp_id' => $after,
            'removed_rp_ids' => $removed,
            'affected_credentials' => $known,
            'unknown_credentials' => $unknown,
            'confirmation_required' => $known > 0 || $unknown > 0,
            // Gắn lời đồng ý với đúng điều đã hiện ra: có thay đổi khác xen vào thì hỏi lại
            'removal_confirmation' => Text::digest(implode("\n", [$old->address, $old->primary, $old->older, $old->origins, $d->address, $d->primary, $d->older, $d->origins, $known, $unknown]))
        ];
    }
}
