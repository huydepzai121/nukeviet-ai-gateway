<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Bedrock;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Giải mã AWS event stream (application/vnd.amazon.eventstream) của
 * InvokeModelWithResponseStream thành các sự kiện JSON của Anthropic
 */
class EventStreamDecoder
{
    private string $buffer = '';

    /**
     * @return array Danh sách ['type' => 'chunk'|'exception', 'data' => array, 'raw' => JSON gốc]
     */
    public function feed(string $chunk): array
    {
        $this->buffer .= $chunk;
        $out = [];
        while (strlen($this->buffer) >= 12) {
            $prelude = unpack('Ntotal/Nheaders', substr($this->buffer, 0, 8));
            $total = $prelude['total'];
            if ($total < 16 or $total > 16777216) {
                // Dữ liệu hỏng
                $this->buffer = '';
                break;
            }
            if (strlen($this->buffer) < $total) {
                break;
            }
            $frame = substr($this->buffer, 0, $total);
            $this->buffer = substr($this->buffer, $total);
            $headers = $this->parseHeaders(substr($frame, 12, $prelude['headers']));
            $payload = substr($frame, 12 + $prelude['headers'], $total - 16 - $prelude['headers']);
            $messageType = $headers[':message-type'] ?? 'event';
            $json = json_decode($payload, true);
            if ($messageType !== 'event') {
                $out[] = [
                    'type' => 'exception',
                    'data' => [
                        'type' => $headers[':exception-type'] ?? ($headers[':error-code'] ?? 'exception'),
                        'message' => is_array($json) ? ($json['message'] ?? $json['Message'] ?? $payload) : $payload
                    ]
                ];
                continue;
            }
            if (is_array($json) and isset($json['bytes'])) {
                $raw = (string) base64_decode($json['bytes']);
                $inner = json_decode($raw, true);
                if (is_array($inner)) {
                    $out[] = ['type' => 'chunk', 'data' => $inner, 'raw' => $raw];
                }
            }
        }

        return $out;
    }

    private function parseHeaders(string $raw): array
    {
        $headers = [];
        $i = 0;
        $len = strlen($raw);
        while ($i < $len) {
            $nameLen = ord($raw[$i]);
            $name = substr($raw, $i + 1, $nameLen);
            $i += 1 + $nameLen;
            $type = ord($raw[$i]);
            $i++;
            switch ($type) {
                case 0:
                case 1:
                    $value = $type === 0;
                    break;
                case 2:
                    $value = ord($raw[$i]);
                    $i += 1;
                    break;
                case 3:
                    $value = unpack('n', substr($raw, $i, 2))[1];
                    $i += 2;
                    break;
                case 4:
                    $value = unpack('N', substr($raw, $i, 4))[1];
                    $i += 4;
                    break;
                case 5:
                case 8:
                    $value = substr($raw, $i, 8);
                    $i += 8;
                    break;
                case 6:
                case 7:
                    $l = unpack('n', substr($raw, $i, 2))[1];
                    $value = substr($raw, $i + 2, $l);
                    $i += 2 + $l;
                    break;
                case 9:
                    $value = substr($raw, $i, 16);
                    $i += 16;
                    break;
                default:
                    return $headers;
            }
            $headers[$name] = $value;
        }

        return $headers;
    }

    /**
     * Tạo một frame (dùng cho upstream giả khi test)
     */
    public static function encodeFrame(array $headers, string $payload): string
    {
        $h = '';
        foreach ($headers as $name => $value) {
            $h .= chr(strlen($name)) . $name . chr(7) . pack('n', strlen($value)) . $value;
        }
        $total = 12 + strlen($h) + strlen($payload) + 4;
        $prelude = pack('NN', $total, strlen($h));
        $prelude .= pack('N', crc32($prelude));
        $msg = $prelude . $h . $payload;

        return $msg . pack('N', crc32($msg));
    }
}
