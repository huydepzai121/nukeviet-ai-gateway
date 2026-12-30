<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Js;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Một plugin đã đọc và chạy xong phần đầu, sẵn sàng để gọi
 */
class Plugin
{
    private function __construct(public readonly Machine $machine)
    {
    }

    /**
     * Đọc mã nguồn thành cây, giữ lại được để lần sau khỏi đọc lại
     *
     * @return array<string, mixed>
     */
    public static function read(string $source): array
    {
        try {
            return Source::read($source);
        } catch (BadSource $e) {
            throw new Trouble('compile plugin: ' . $e->getMessage() . ' (line ' . $e->atLine . ', column ' . $e->atColumn . ')', $e->atLine);
        }
    }

    /**
     * @param array<string, mixed> $program Kết quả của read()
     */
    public static function start(array $program, int $now, string $seed = ''): self
    {
        try {
            return new self(new Machine($program, $now, $seed));
        } catch (Thrown | Halt $e) {
            throw self::trouble($e, null);
        }
    }

    public static function load(string $source, int $now): self
    {
        return self::start(self::read($source), $now);
    }

    private static function trouble(Thrown|Halt $e, ?Machine $m): Trouble
    {
        $message = $e->getMessage();
        if ($e instanceof Thrown) {
            $v = $e->value instanceof Obj ? ($e->value->p['message'] ?? $e->value) : $e->value;
            try {
                $message = is_string($v) ? $v : ($m?->text($v) ?? 'plugin hook failed');
            } catch (Halt) {
                $message = '';
            }
            $message = mb_substr((string) preg_replace('/[\x00-\x1f]|\xc2[\x80-\x9f]/', ' ', Text::mended($message)), 0, 512);
        }

        return new Trouble($message === '' ? 'plugin hook failed' : $message, 0, $e instanceof Thrown);
    }

    /**
     * Một thứ được xuất ra, hoặc thành viên của nó, có gọi được không: `protocols.openai_video.decodeRequest`
     */
    public function has(string $path): bool
    {
        return $this->machine->exported($path) instanceof Func;
    }

    /**
     * Một thứ được xuất ra dưới dạng JSON, chuỗi rỗng khi không có
     */
    public function json(string $path): string
    {
        try {
            $v = $this->machine->exported($path);

            return $v === null ? '' : ($this->machine->written($v) ?? '');
        } catch (Thrown | Halt $e) {
            throw self::trouble($e, $this->machine);
        }
    }

    /**
     * Gọi một hàm bằng các đoạn JSON, trả về JSON. Chuỗi rỗng là undefined
     */
    public function call(string $path, string ...$args): string
    {
        $m = $this->machine;
        $m->renew();
        try {
            $f = $m->exported($path);
            if (!$f instanceof Func) {
                throw new Trouble('plugin hook "' . $path . '" not found');
            }

            return $m->written($m->call($f, null, array_map(fn (string $a) => $a === '' ? null : $m->parsed($a), $args))) ?? '';
        } catch (Thrown | Halt $e) {
            throw self::trouble($e, $m);
        }
    }

    /**
     * Gọi một hàm bằng giá trị PHP, trả về giá trị của json_decode, null khi hàm không trả gì
     */
    public function ask(string $path, mixed ...$args): mixed
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
        $out = $this->call($path, ...array_map(fn ($a) => (string) json_encode($a, $flags), $args));

        return $out === '' ? null : json_decode($out);
    }
}
