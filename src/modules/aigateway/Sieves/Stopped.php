<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Sieves;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Relay\Ask;
use NukeViet\Module\aigateway\Relay\Field;
use NukeViet\Module\aigateway\Relay\Voice;

/**
 * Lý do một yêu cầu hoặc một câu trả lời bị dừng
 */
final class Stopped extends \RuntimeException
{
    /**
     * @param string $by     Mã của mục đã dừng
     * @param bool   $failed Plugin hỏng, không phải nó từ chối
     * @param int    $status Mã trạng thái khi từ chối, luật của kênh tự chọn được
     */
    public function __construct(public string $by, public string $why, public string $words, public bool $failed, public string $detail = '', private int $status = 400)
    {
        parent::__construct($words);
    }

    public static function broken(string $by, Mishap $e): self
    {
        return new self($by, 'request_plugin_failed', '', true, $e->class . ': ' . $e->getMessage());
    }

    public function status(): int
    {
        return $this->failed ? 500 : $this->status;
    }

    /**
     * @param bool $reply Dừng câu trả lời, không phải yêu cầu
     */
    public function told(bool $reply): string
    {
        if ($this->failed) {
            return 'A request plugin failed';
        }

        return ($this->words ?: ($reply ? 'Response stopped by policy' : 'Request rejected by policy')) . ' (code: ' . $this->why . ')';
    }

    /**
     * Câu trả lời cho bên gọi. Như bản gốc, chỉ định dạng của Claude có dạng lỗi riêng
     */
    public function answer(string $way, bool $reply, string $rid): string
    {
        $kind = $this->failed ? 'request_plugin_failed' : ($reply ? 'response_rejected' : 'request_rejected');
        $text = $this->told($reply) . ' (request id: ' . $rid . ')';

        return $way === Ask::CLAUDE ? Voice::error($way, $this->status(), $kind, $text) : Field::encode(['error' => ['message' => $text, 'type' => 'new_api_error', 'param' => '', 'code' => $kind]]);
    }

    /**
     * Cách phần chạy thử báo lại
     */
    public function shown(): array
    {
        return $this->failed ? ['instance' => $this->by, 'error' => $this->detail] : ['instance' => $this->by, 'code' => $this->why, 'message' => $this->words];
    }
}
