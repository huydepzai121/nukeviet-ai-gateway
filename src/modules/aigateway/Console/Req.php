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
 * Yêu cầu từ giao diện console
 */
final class Req
{
    private ?array $json = null;
    private array $headers = [];

    /**
     * @param \NukeViet\Core\Request $request
     */
    public function __construct(private $request, public string $method, public string $path)
    {
        foreach (getallheaders() as $k => $v) {
            $this->headers[strtolower((string) $k)] = (string) $v;
        }
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    public function bearer(): string
    {
        $value = $this->header('Authorization');

        return preg_match('/^Bearer\s+([A-Za-z0-9.]{32,160})$/', $value, $m) ? $m[1] : '';
    }

    /**
     * Token truy cập mà người dùng tạo cho script, khác với mã truy cập của phiên đăng nhập
     */
    public function accessToken(): string
    {
        return preg_match('/^Bearer\s+(nap_[A-Za-z0-9]{43})$/', $this->header('Authorization'), $m) ? $m[1] : '';
    }

    public function query(string $name, string $default = ''): string
    {
        return $this->request->get_string($name, 'get', $default, false, false);
    }

    public function queryInt(string $name, int $default = 0): int
    {
        $value = trim($this->query($name));

        return preg_match('/^-?\d{1,18}$/', $value) ? (int) $value : $default;
    }

    /**
     * Thân yêu cầu nguyên văn, dùng để kiểm tra chữ ký của dịch vụ gọi tới
     */
    public function raw(): string
    {
        return (string) file_get_contents('php://input');
    }

    /**
     * Phần tham số trên địa chỉ, nguyên văn. Lấy từ địa chỉ mà bên gọi dùng vì quy tắc viết lại địa chỉ có thể thêm tham số
     */
    public function rawQuery(): string
    {
        return explode('?', (string) ($_SERVER['REQUEST_URI'] ?? ''), 2)[1] ?? '';
    }

    /**
     * Thân yêu cầu dạng JSON
     */
    public function body(): array
    {
        if ($this->json === null) {
            $raw = $this->raw();
            $value = $raw === '' ? [] : json_decode($raw, true, 64);
            if (!is_array($value)) {
                Stop::refuse('Invalid parameters');
            }
            $this->json = $value;
        }

        return $this->json;
    }

    /**
     * Một phần của thân yêu cầu, đọc bằng cùng các hàm
     */
    public function part(mixed $value): self
    {
        is_array($value) || Stop::refuse('Invalid parameters');
        $part = clone $this;
        $part->json = $value;

        return $part;
    }

    /**
     * Số có thể có phần lẻ, null khi không gửi
     */
    public function number(string $name): ?float
    {
        $value = $this->body()[$name] ?? null;
        if ($value !== null and !is_int($value) and !is_float($value)) {
            Stop::refuse('Invalid parameters');
        }

        return $value === null ? null : (float) $value;
    }

    /**
     * Thân yêu cầu có trường này, null coi như không có
     */
    public function has(string $name): bool
    {
        return isset($this->body()[$name]);
    }

    public function str(string $name, string $default = ''): string
    {
        $value = $this->body()[$name] ?? null;
        if ($value === null) {
            return $default;
        }
        if (!is_string($value)) {
            Stop::refuse('Invalid parameters');
        }

        return $value;
    }

    public function int(string $name, int $default = 0): int
    {
        $value = $this->body()[$name] ?? null;
        if ($value === null) {
            return $default;
        }
        if (!is_int($value)) {
            Stop::refuse('Invalid parameters');
        }

        return $value;
    }

    public function bool(string $name, bool $default = false): bool
    {
        $value = $this->body()[$name] ?? null;
        if ($value === null) {
            return $default;
        }
        if (!is_bool($value)) {
            Stop::refuse('Invalid parameters');
        }

        return $value;
    }

    /**
     * Chuỗi được làm sạch đúng như get_title của NukeViet, dùng cho tên đăng nhập và mật khẩu để khớp với dữ liệu mà module users đã lưu
     */
    public function title(string $name, int $max = 0): string
    {
        $value = $this->str($name);
        if ($value !== '' and !is_numeric($value)) {
            $value = strip_tags((string) $this->request->security_post(\NukeViet\Core\Request::compound_unicode($value)));
        }

        return trim($max ? mb_substr($value, 0, $max) : $value);
    }
}
