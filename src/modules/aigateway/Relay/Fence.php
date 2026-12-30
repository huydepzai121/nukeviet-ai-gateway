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


use NukeViet\Module\aigateway\Console\Options;

/**
 * Địa chỉ mà máy chủ được gọi khi người chọn địa chỉ không phải quản trị viên: phần "SSRF Protection" trong cài đặt
 */
final class Fence
{
    /** Địa chỉ riêng, dành riêng hoặc dùng cho việc đặc biệt, theo sổ của IANA */
    private const INNER = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24',
        '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '255.255.255.255/32',
        '::/128', '::1/128', '64:ff9b::/96', '100::/64', '2001::/23', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'ff00::/8'
    ];

    /**
     * @param string[] $domains
     * @param string[] $ips
     * @param bool $resolved Có kiểm tra cả các địa chỉ đứng sau tên miền không
     */
    public function __construct(
        private string $ports = '',
        private array $domains = [],
        private array $ips = [],
        private bool $on = true,
        private bool $private = false,
        private bool $onlyDomains = false,
        private bool $onlyIps = false,
        public bool $resolved = true
    ) {
    }

    public static function of(Options $o): self
    {
        $f = fn (string $name) => $o->on('fetch_setting.' . $name);

        return new self(
            $o->get('fetch_setting.allowed_ports'),
            self::words($o->get('fetch_setting.domain_list')),
            self::words($o->get('fetch_setting.ip_list')),
            $f('enable_ssrf_protection'),
            $f('allow_private_ip'),
            $f('domain_filter_mode'),
            $f('ip_filter_mode'),
            $f('apply_ip_filter_for_domain')
        );
    }

    /**
     * Các mục của một danh sách viết cách nhau bằng dấu phẩy, khoảng trắng hoặc xuống dòng
     *
     * @return string[]
     */
    public static function words(string $text): array
    {
        return array_values(array_filter(preg_split('/[\s,]+/', strtolower($text)), fn ($w) => $w !== ''));
    }

    /**
     * Chỗ sai trong danh sách cổng như 80,8000-9000, rỗng là đúng
     */
    public static function portsProblem(string $text): string
    {
        foreach (self::words($text) as $word) {
            if (self::portRange($word) === null) {
                return 'Invalid port: ' . $word;
            }
        }

        return '';
    }

    /**
     * @return int[]|null
     */
    private static function portRange(string $word): ?array
    {
        if (!preg_match('/^(\d{1,5})(?:-(\d{1,5}))?$/', $word, $m)) {
            return null;
        }
        [$low, $high] = [(int) $m[1], (int) ($m[2] ?? $m[1])];

        return $low < 1 || $high > 65535 || $low > $high ? null : [$low, $high];
    }

    /**
     * Chỗ sai trong danh sách địa chỉ như 10.0.0.0/8, rỗng là đúng
     */
    public static function ipsProblem(string $text): string
    {
        foreach (self::words($text) as $word) {
            if (self::net($word) === null) {
                return 'Invalid IP address or range: ' . $word;
            }
        }

        return '';
    }

    /**
     * Địa chỉ thành 16 byte. IPv4 viết theo dạng IPv6 của nó, vì ::ffff:1.2.3.4 là cùng một máy
     */
    private static function bytes(string $text): ?string
    {
        $ip = @inet_pton(preg_match('/^\[(.*)\]$/', $text, $m) ? $m[1] : $text);

        return $ip === false ? null : (strlen($ip) === 4 ? str_repeat("\0", 10) . "\xff\xff" . $ip : $ip);
    }

    /**
     * @return array{0: string, 1: int}|null Địa chỉ đầu và số bit phải khớp
     */
    private static function net(string $text): ?array
    {
        $parts = explode('/', $text);
        $ip = count($parts) > 2 ? null : self::bytes($parts[0]);
        if ($ip === null or !isset($parts[1])) {
            return $ip === null ? null : [$ip, 128];
        }
        $four = !str_contains($parts[0], ':');
        if (!preg_match('/^\d{1,3}$/', $parts[1]) or (int) $parts[1] > ($four ? 32 : 128)) {
            return null;
        }

        return [$ip, (int) $parts[1] + ($four ? 96 : 0)];
    }

    private static function inNet(string $ip, string $net): bool
    {
        [$base, $bits] = self::net($net) ?? ['', -1];
        if ($bits < 0) {
            return false;
        }
        $whole = intdiv($bits, 8);
        $mask = 0xff00 >> ($bits % 8) & 0xff;

        return strncmp($ip, $base, $whole) === 0 && ($mask === 0 || (ord($ip[$whole]) & $mask) === (ord($base[$whole]) & $mask));
    }

    /**
     * Vì sao không được gọi địa chỉ này, rỗng là được
     *
     * @param string $behind Tên miền dẫn tới địa chỉ, nếu có
     */
    public function ipProblem(string $text, string $behind = ''): string
    {
        if (!$this->on) {
            return '';
        }
        $told = $behind === '' ? $text : $behind . ' resolves to ' . $text;
        $ip = self::bytes($text);
        $in = fn (array $nets) => (bool) array_filter($nets, fn ($net) => self::inNet((string) $ip, $net));
        if ($ip === null or (!$this->private and $in(self::INNER))) {
            return 'private IP address not allowed: ' . $told;
        }
        $listed = $in($this->ips);

        return $this->onlyIps && !$listed ? 'ip not in whitelist: ' . $told : (!$this->onlyIps && $listed ? 'ip in blacklist: ' . $told : '');
    }

    /**
     * Vì sao không được gọi máy này ở cổng này, rỗng là được. Địa chỉ đứng sau tên miền được kiểm tra riêng
     */
    public function hostProblem(string $host, int $port): string
    {
        if (!$this->on) {
            return '';
        }
        $ranges = array_filter(array_map([self::class, 'portRange'], self::words($this->ports)));
        if (self::words($this->ports) and !array_filter($ranges, fn ($r) => $port >= $r[0] && $port <= $r[1])) {
            return 'port ' . $port . ' is not allowed';
        }
        if (self::bytes($host) !== null) {
            return $this->ipProblem($host);
        }
        // Tên có dấu chấm ở cuối là cùng một tên
        $name = preg_replace('/\.$/', '', strtolower($host));
        $listed = false;
        foreach ($this->domains as $d) {
            $rest = str_starts_with($d, '*.') ? substr($d, 2) : '';
            $listed = $listed || $name === $d || ($rest !== '' && ($name === $rest || str_ends_with($name, '.' . $rest)));
        }

        return $this->onlyDomains && !$listed ? 'domain not in whitelist: ' . $name : (!$this->onlyDomains && $listed ? 'domain in blacklist: ' . $name : '');
    }
}
