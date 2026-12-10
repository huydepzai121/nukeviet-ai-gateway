<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Bộ tách Server-Sent Events theo từng đoạn dữ liệu nhận được
 */
class SseDecoder
{
    private string $buffer = '';

    /**
     * @return array Danh sách [event|null, data]
     */
    public function feed(string $chunk): array
    {
        $this->buffer .= $chunk;
        $events = [];
        while (preg_match('/\r?\n\r?\n/', $this->buffer, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1];
            $raw = substr($this->buffer, 0, $pos);
            $this->buffer = substr($this->buffer, $pos + strlen($m[0][0]));
            $ev = $this->parse($raw);
            if ($ev !== null) {
                $events[] = $ev;
            }
        }

        return $events;
    }

    public function finish(): array
    {
        $raw = trim($this->buffer);
        $this->buffer = '';
        if ($raw === '') {
            return [];
        }
        $ev = $this->parse($raw);

        return $ev === null ? [] : [$ev];
    }

    private function parse(string $raw): ?array
    {
        $event = null;
        $data = [];
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            if ($line === '' or $line[0] === ':') {
                continue;
            }
            $p = strpos($line, ':');
            $field = $p === false ? $line : substr($line, 0, $p);
            $value = $p === false ? '' : ltrim(substr($line, $p + 1), ' ');
            if ($field === 'event') {
                $event = $value;
            } elseif ($field === 'data') {
                $data[] = $value;
            }
        }
        if ($event === null and empty($data)) {
            return null;
        }

        return [$event, implode("\n", $data)];
    }
}
