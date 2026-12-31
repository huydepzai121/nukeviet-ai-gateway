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

use NukeViet\Module\aigateway\Js\Keywords;
use NukeViet\Module\aigateway\Js\Plugin;
use NukeViet\Module\aigateway\Js\Tree;
use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Field;
use NukeViet\Module\aigateway\Tasks\Gears;
use NukeViet\Module\aigateway\Tasks\Look;

/**
 * Một plugin xử lý yêu cầu dùng được. Không phụ thuộc việc plugin tác vụ có bật hay không
 */
final class Strainer
{
    /** Phần tự giới thiệu, dưới dạng cây */
    public Tree $about;

    /**
     * @param string[] $hooks
     */
    private function __construct(public string $key, public string $version, public \stdClass $meta, public array $hooks, public string $source)
    {
        $this->about = Tree::read(Field::encode($meta));
    }

    public static function find(Core $core, string $key): ?self
    {
        $gears = new Gears($core);
        $r = $core->sql->row('SELECT version, meta, hooks, source, enabled FROM ' . $gears->table . ' WHERE plugin_key=? AND active=1', [$key]);
        if ($r !== null) {
            return $r['enabled'] ? new self($key, $r['version'], json_decode($r['meta']), json_decode($r['hooks'], true) ?: [], $r['source']) : null;
        }
        $b = Gears::builtins()[$key] ?? null;

        return $b === null || in_array($key, $gears->off(), true) ? null : new self($key, $b->version, $b->meta, $b->hooks, Gears::builtinSource($key));
    }

    /**
     * Thứ plugin cần mà cổng này chưa có
     */
    public function lacks(): string
    {
        return str_contains($this->source, 'utils.fetch') ? 'calls to other services' : (str_contains($this->source, '"media.reencode"') ? 'converting pictures' : '');
    }

    /**
     * Tên theo từng ngôn ngữ
     */
    public function label(): \stdClass
    {
        $all = $this->meta->name_i18n ?? null;

        return $all instanceof \stdClass ? $all : (object) ['en' => Look::text($this->meta, 'name')];
    }

    /**
     * @throws Trouble
     */
    public function start(): Plugin
    {
        return Plugin::start(Plugin::read($this->source), time(), bin2hex(random_bytes(12)));
    }

    /**
     * Phạm vi mà plugin đề nghị
     */
    public function scope(): ?Tree
    {
        $s = $this->about->member('scope');

        return $s?->shape === Tree::DICT ? $s : null;
    }

    /**
     * Đưa các danh sách từ dài cho plugin, trả về thiết lập như các hàm của nó đọc
     */
    public function lendWords(Plugin $p, string $config): string
    {
        $t = null;
        foreach ($this->about->member('configSchema')?->member('properties')?->v ?? [] as $name => $field) {
            if ($field->words('format') !== 'keywords') {
                continue;
            }
            $t ??= Tree::read($config);
            $v = $t->member((string) $name);
            if ($v?->isText()) {
                $list = new Keywords($v->shown());
                $t->v[$name] = Tree::read('{"count":' . count($list->words) . ',"longest":' . $list->longest . '}');
                $p->machine->lists[$name] = $list;
            }
        }

        return $t === null ? $config : $t->write();
    }
}
