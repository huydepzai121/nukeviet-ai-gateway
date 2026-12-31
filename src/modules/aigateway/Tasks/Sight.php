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
 * Yêu cầu của người gọi như plugin thấy
 */
final class Sight
{
    /** Header mà plugin được đọc */
    private const SEEN = ['Content-Type', 'Accept', 'X-DashScope-Async', 'X-DashScope-Sse', 'X-DashScope-WorkSpace', 'X-DashScope-DataInspection', 'X-DashScope-OssResourceResolve'];

    /** none, json, form hoặc multipart */
    public string $kind = 'none';
    private array $headers = [];
    private mixed $value = null;
    private array $fields = [];
    /** Tệp gửi kèm */
    public array $files = [];
    /** Mã trạng thái và lý do khi thân không đọc được */
    public int $badStatus = 0;
    public string $problem = '';
    public array $query;

    /**
     * @param array<string, string> $headers Tên viết thường
     * @param array<string, string> $params  Các phần :tên của đường dẫn
     */
    public function __construct(public string $path, public string $method, public array $params, string $query, array $headers, public Sent $sent)
    {
        $this->query = self::lists($query);
        foreach (self::SEEN as $name) {
            $v = $headers[strtolower($name)] ?? '';
            if ($v !== '' or $name === 'Content-Type' or $name === 'Accept') {
                $this->headers[$name] = $v;
            }
        }
        $this->read(strtolower(trim(explode(';', $sent->kind)[0])));
    }

    private function read(string $small): void
    {
        if ($this->sent->parts !== null) {
            if ($this->sent->isBroken()) {
                [$this->badStatus, $this->problem] = [400, 'invalid multipart request body'];
            }
            $this->kind = 'multipart';
            $seen = [];
            foreach ($this->sent->parts as $p) {
                if (!$p['file']) {
                    $this->fields[$p['name']][] = $p['value'];
                    continue;
                }
                $n = $seen[$p['name']] = ($seen[$p['name']] ?? -1) + 1;
                $this->files[] = ['ref' => 'request_file:' . $p['name'] . ($n === 0 ? '' : '#' . $n), 'field' => $p['name'], 'filename' => $p['filename'], 'mimeType' => $p['kind'], 'size' => $p['size']];
            }
        } elseif ($this->sent->raw === '') {
            return;
        } elseif ($small === 'application/x-www-form-urlencoded') {
            $this->kind = 'form';
            $this->fields = self::lists($this->sent->raw);
        } elseif ($small === '' or $small === 'application/json' or str_ends_with($small, '+json')) {
            $this->kind = 'json';
            $this->value = json_decode($this->sent->raw);
            if ($this->value === null and trim($this->sent->raw) !== 'null') {
                [$this->badStatus, $this->problem] = [400, 'invalid JSON request body'];
            }
        } else {
            [$this->badStatus, $this->problem] = [415, 'unsupported request content type ' . json_encode($small, JSON_UNESCAPED_SLASHES)];
        }
    }

    /**
     * Các cặp của một chuỗi truy vấn hoặc biểu mẫu, mỗi tên với mọi giá trị của nó
     *
     * @return array<string, string[]>
     */
    public static function lists(string $text): array
    {
        $out = [];
        foreach (explode('&', $text) as $one) {
            if ($one !== '') {
                [$name, $value] = explode('=', $one, 2) + [1 => ''];
                $out[urldecode($name)][] = urldecode($value);
            }
        }

        return $out;
    }

    /**
     * Thân JSON, null khi thân dạng khác
     */
    public function value(): mixed
    {
        return $this->value;
    }

    /**
     * Tham số thứ nhất của một hàm, kèm các trường thêm
     */
    public function told(array $more = []): array
    {
        $body = match ($this->kind) {
            'json' => ['kind' => 'json', 'value' => $this->value],
            'form' => ['kind' => 'form', 'fields' => (object) $this->fields],
            'multipart' => ['kind' => 'multipart', 'fields' => (object) $this->fields, 'files' => $this->files],
            default => ['kind' => 'none']
        };

        return ['path' => $this->path, 'method' => $this->method, 'params' => (object) $this->params, 'query' => (object) $this->query, 'requestHeaders' => $this->headers, 'body' => $body] + $more;
    }
}
