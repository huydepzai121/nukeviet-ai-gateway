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

use NukeViet\Module\aigateway\Js\Tree;
use NukeViet\Module\aigateway\Js\Unfit;
use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Field;

/**
 * Một mục trong danh sách xử lý yêu cầu: dùng plugin nào, cho ai, với thiết lập gì
 */
final class Sieve
{
    public const OPTION = 'request_plugin_setting.instances';

    public string $id = '';
    public string $name = '';
    public string $plugin = '';
    public bool $enabled = false;
    /** Xét mọi yêu cầu */
    public bool $global = false;
    /** @var string[] */
    public array $groups = [];
    /** @var string[] Tên model, hoặc re: và một biểu thức */
    public array $models = [];
    /** Thiết lập, viết bằng JSON */
    public string $config = '{}';
    /** Phạm vi mà quản trị đã xác nhận khi mục chạy ở nơi plugin đề nghị */
    public ?Tree $scope = null;
    public string $hash = '';

    public static function of(Tree $t): self
    {
        $s = new self();
        [$s->id, $s->name, $s->plugin, $s->hash] = [$t->words('id'), $t->words('name'), $t->words('plugin'), $t->words('media_read_hash')];
        [$s->enabled, $s->global] = [$t->yes('enabled'), $t->yes('global')];
        [$s->groups, $s->models] = [self::texts($t, 'groups'), self::texts($t, 'models')];
        $config = $t->member('config');
        $s->config = $config === null || $config->isNull() ? '{}' : $config->write();
        $scope = $t->member('plugin_scope');
        $s->scope = $scope?->shape === Tree::DICT ? $scope : null;

        return $s;
    }

    /**
     * @return string[]
     */
    public static function texts(?Tree $t, string $key): array
    {
        $list = $t?->member($key);

        return $list?->shape === Tree::LIST ? array_values(array_map(fn (Tree $x) => $x->shown(), $list->v)) : [];
    }

    public function tree(bool $whole): Tree
    {
        $flag = fn (bool $on) => new Tree(raw: $on ? 'true' : 'false');
        $list = fn (array $of) => new Tree(Tree::LIST, array_map([Tree::class, 'ofText'], $of));

        return new Tree(Tree::DICT, [
            'id' => Tree::ofText($this->id), 'name' => Tree::ofText($this->name), 'plugin' => Tree::ofText($this->plugin), 'enabled' => $flag($this->enabled), 'global' => $flag($this->global),
            'groups' => $list($this->groups), 'models' => $list($this->models), 'config' => $whole ? Tree::read($this->config) : new Tree()
        ] + ($this->hash === '' ? [] : ['media_read_hash' => Tree::ofText($this->hash)]) + ($this->scope === null ? [] : ['plugin_scope' => $this->scope]));
    }

    /**
     * @return self[]
     */
    public static function all(Core $core): array
    {
        $text = $core->options->get(self::OPTION);
        if ($text === '' or $text === '[]') {
            return [];
        }
        try {
            return array_values(array_map([self::class, 'of'], Tree::read($text)->v));
        } catch (Unfit) {
            return [];
        }
    }

    /**
     * Các mục mà một kênh gọi thêm theo mã
     *
     * @return string[]
     */
    public static function bound(string $setting): array
    {
        return $setting === '' ? [] : array_values(array_filter(Field::items(json_decode($setting), 'request_plugins'), 'is_string'));
    }
}
