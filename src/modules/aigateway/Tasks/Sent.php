<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Tasks;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Thân yêu cầu của người gọi. Với multipart/form-data, PHP đã tách sẵn từng phần nên đọc lại từ đó
 */
final class Sent
{
    /**
     * @param string     $raw   Thân nguyên văn, rỗng khi là multipart
     * @param string     $kind  Content-Type như người gọi gửi
     * @param array|null $parts Các phần của biểu mẫu: name, file, value hoặc path, filename, kind, size
     */
    public function __construct(public readonly string $raw, public readonly string $kind = '', public readonly ?array $parts = null)
    {
    }

    public static function now(array $headers): self
    {
        $kind = trim($headers['content-type'] ?? '');
        if (!str_starts_with(strtolower($kind), 'multipart/form-data')) {
            return new self((string) file_get_contents('php://input'), $kind);
        }
        $parts = [];
        $add = function (string $name, mixed $v) use (&$add, &$parts) {
            if (is_array($v)) {
                foreach ($v as $k => $x) {
                    $add($name . (is_int($k) ? '[]' : '[' . $k . ']'), $x);
                }
            } else {
                $parts[] = ['name' => $name, 'file' => false, 'value' => (string) $v];
            }
        };
        // Lấy chữ nguyên văn: lời nhắc gửi cho model không được lọc như nội dung của trang web
        foreach (filter_input_array(INPUT_POST, FILTER_UNSAFE_RAW) ?: [] as $name => $v) {
            $add((string) $name, $v);
        }
        foreach ($_FILES as $name => $f) {
            $many = is_array($f['name']);
            foreach (array_keys((array) $f['name']) as $i) {
                $at = fn (string $k) => $many ? $f[$k][$i] : $f[$k];
                if ($at('error') === UPLOAD_ERR_OK and is_uploaded_file((string) $at('tmp_name'))) {
                    $parts[] = ['name' => $name . ($many ? '[]' : ''), 'file' => true, 'path' => $at('tmp_name'), 'filename' => (string) $at('name'), 'kind' => (string) $at('type') ?: 'application/octet-stream', 'size' => (int) $at('size')];
                } elseif ($at('error') !== UPLOAD_ERR_NO_FILE) {
                    $parts[] = ['name' => $name, 'file' => true, 'path' => '', 'filename' => (string) $at('name'), 'kind' => '', 'size' => 0, 'lost' => true];
                }
            }
        }

        return new self('', $kind, $parts);
    }

    /**
     * Có tệp không nhận được, ví dụ lớn hơn mức mà PHP cho phép
     */
    public function isBroken(): bool
    {
        return $this->parts !== null && ($this->parts === [] || array_filter($this->parts, fn ($p) => !empty($p['lost'])) !== []);
    }

    public static function bytes(array $part): string
    {
        return $part['value'] ?? (string) file_get_contents($part['path']);
    }

    /**
     * Tệp mà plugin nhắc tới bằng request_file:tên#1
     */
    public function file(string $ref): ?array
    {
        if (!preg_match('/^request_file:(.*?)(?:#(\d{1,6}))?$/Ds', $ref, $m)) {
            return null;
        }
        $found = array_values(array_filter($this->parts ?? [], fn ($p) => $p['file'] && $p['name'] === $m[1]));

        return $found[(int) ($m[2] ?? 0)] ?? null;
    }

    /**
     * Viết các phần thành một thân multipart/form-data
     *
     * @return array{0: string, 1: string} Thân và Content-Type
     */
    public static function form(array $parts): array
    {
        $mark = '----newapi' . bin2hex(random_bytes(12));
        $clean = fn (string $t) => str_replace(['"', "\r", "\n"], ['%22', '', ''], $t);
        $out = '';
        foreach ($parts as $p) {
            $out .= '--' . $mark . "\r\nContent-Disposition: form-data; name=\"" . $clean($p['name']) . '"'
                . ($p['file'] ? '; filename="' . $clean($p['filename']) . "\"\r\nContent-Type: " . $clean($p['kind']) : '') . "\r\n\r\n" . self::bytes($p) . "\r\n";
        }

        return [$out . '--' . $mark . "--\r\n", 'multipart/form-data; boundary=' . $mark];
    }

    /**
     * Tên model trong thân, dạng nào cũng đọc
     */
    public function model(): string
    {
        if ($this->parts === null) {
            return trim(Look::text(json_decode($this->raw), 'model'));
        }
        foreach ($this->parts as $p) {
            if ($p['name'] === 'model' and !$p['file']) {
                return trim($p['value']);
            }
        }

        return '';
    }
}
