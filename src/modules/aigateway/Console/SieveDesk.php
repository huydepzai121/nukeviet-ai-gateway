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

use NukeViet\Module\aigateway\Js\Pattern;
use NukeViet\Module\aigateway\Js\Tree;
use NukeViet\Module\aigateway\Js\Unfit;
use NukeViet\Module\aigateway\Sieves\DryRun;
use NukeViet\Module\aigateway\Sieves\Fit;
use NukeViet\Module\aigateway\Sieves\Sieve;
use NukeViet\Module\aigateway\Sieves\Sift;
use NukeViet\Module\aigateway\Sieves\Strainer;

/**
 * Trang xử lý yêu cầu: danh sách mục nào xét yêu cầu, theo thứ tự nào và với thiết lập gì
 */
final class SieveDesk
{
    private const MOST = 3145728;

    public function __construct(private App $app)
    {
    }

    public function route(string $route, Member $me): Reply
    {
        if ($route === 'GET /api/request_plugin/instances') {
            return $me->isAdmin() ? self::shown(self::write(Sieve::all($this->app->core), $me->isRoot())) : Reply::forbidden();
        }
        if (!$me->isRoot()) {
            return Reply::forbidden();
        }
        try {
            $t = Tree::read($this->app->req->raw());
        } catch (Unfit) {
            return Reply::refuse('Invalid parameters', 400);
        }
        try {
            if ($route === 'PUT /api/request_plugin/instances') {
                $text = self::write($this->tidy(array_map([Sieve::class, 'of'], $t->member('instances')->v ?? [])), true);
                if (strlen($text) > self::MOST) {
                    throw new Unfit('Request plugin settings must not exceed ' . self::MOST . ' bytes');
                }
                $this->app->options->save([Sieve::OPTION => $text]);

                return self::shown($text);
            }

            return $route === 'POST /api/request_plugin/dry_run' ? $this->dryRun($t, $me) : Reply::missing($route);
        } catch (Unfit $e) {
            return Reply::refuse($e->getMessage(), 400);
        }
    }

    private static function write(array $list, bool $whole): string
    {
        return '[' . implode(',', array_map(fn (Sieve $s) => $s->tree($whole)->write(), $list)) . ']';
    }

    private static function shown(string $list): Reply
    {
        return new Reply(200, '{"success":true,"message":"","data":{"instances":' . $list . '}}');
    }

    /**
     * Danh sách như sẽ được lưu
     *
     * @param Sieve[] $given
     * @return Sieve[]
     * @throws Unfit
     */
    private function tidy(array $given): array
    {
        $given = array_values($given);
        $saved = [];
        foreach (Sieve::all($this->app->core) as $s) {
            $saved[$s->id] = $s;
        }
        $ids = [];
        foreach ($given as $s) {
            if ($s->id !== '') {
                in_array($s->id, $ids, true) && throw new Unfit('Request plugin instance id ' . $s->id . ' is used more than once');
                $ids[] = $s->id;
            }
        }
        foreach ($given as $s) {
            $s->name = trim($s->name);
            if ($s->name === '' or mb_strlen($s->name) > 64) {
                throw new Unfit('Request plugin instance names must be 1 to 64 characters');
            }
            $no = fn (string $why) => throw new Unfit('Request plugin instance ' . $s->name . ' ' . $why);
            while ($s->id === '') {
                $id = 'rp_' . strtolower(nv_genpass(8));
                in_array($id, $ids, true) || $ids[] = $s->id = $id;
            }
            foreach ($s->groups as $g) {
                trim($g) === '' && $no('has an empty group');
            }
            $models = [];
            foreach ($s->models as $m) {
                $m = trim($m);
                $m === '' && $no('has an empty model name');
                mb_strlen($m) > 128 && $no('has a model name longer than 128 characters');
                if (str_starts_with($m, 're:') and $s->scope === null) {
                    try {
                        $m === 're:' && throw new \InvalidArgumentException();
                        Pattern::of(substr($m, 3));
                    } catch (\InvalidArgumentException) {
                        $no('has an invalid model regex ' . $m);
                    }
                }
                in_array($m, $models, true) || $models[] = $m;
            }
            count($models) > 100 && $no('lists more than 100 models');
            $s->models = $models;
            $old = $saved[$s->id] ?? null;
            $same = $old !== null && $old->plugin === $s->plugin;
            $f = Strainer::find($this->app->core, $s->plugin);
            if ($f !== null and $f->hooks === []) {
                throw new Unfit('Plugin ' . $s->plugin . ' has no request processing hooks');
            }
            if ($s->hash !== '' and !($same and $old->hash === $s->hash)) {
                throw new Unfit('Review media access for ' . $s->plugin . ' again before saving');
            }
            if ($s->scope !== null) {
                $own = $f?->scope();
                if (!($own !== null and Fit::alike($s->scope, $own)) and !($same and $old->scope !== null and Fit::alike($old->scope, $s->scope))) {
                    throw new Unfit('Plugin ' . $s->plugin . ' changed where it runs; review it again before saving');
                }
                $rules = Sieve::texts($s->scope, 'models');
                $s->global = false;
                $s->groups = $s->models = [];
                $s->scope = new Tree(Tree::DICT, [
                    'models' => new Tree(Tree::LIST, array_map([Tree::class, 'ofText'], $rules)),
                    'channel_types' => $s->scope->member('channel_types') ?? new Tree(Tree::LIST)
                ] + (preg_grep('/^re:/', $rules) ? ['model_rule_version' => new Tree(raw: '1')] : []));
            }
            if ($f === null) {
                if ($s->enabled) {
                    throw new Unfit('Plugin ' . $s->plugin . ' is not installed or is turned off');
                }
                continue;
            }
            if ($s->enabled and $f->lacks() !== '') {
                throw new Unfit('Plugin ' . $s->plugin . ' needs ' . $f->lacks() . ', which this gateway does not support yet');
            }
            try {
                $s->config = Fit::config($f, $s->config);
            } catch (Unfit $e) {
                $no('has an invalid config: ' . $e->getMessage());
            }
        }

        return $given;
    }

    /**
     * @throws Unfit
     */
    private function dryRun(Tree $t, Member $me): Reply
    {
        [$format, $model, $body] = [$t->words('format'), $t->words('model'), $t->member('body')];
        if ($format === '' or $model === '' or $body?->shape !== Tree::DICT) {
            throw new Unfit('A dry run needs a format, a model and a JSON object body');
        }
        $reply = $t->member('reply')?->isText() ? $t->words('reply') : null;
        if (strlen((string) $reply) > 16384) {
            throw new Unfit('A dry run reply must not exceed 16384 bytes');
        }
        $core = $this->app->core;
        $one = $t->member('instance');
        if ($one?->shape === Tree::DICT) {
            // Chỉ thử mục đang soạn, và cho nó xét mọi yêu cầu
            $s = Sieve::of($one);
            $s->enabled = true;
            $s->name = trim($s->name) ?: $s->plugin;
            $list = $this->tidy([$s]);
            [$s->global, $s->models, $s->scope] = [true, [], null];
        } else {
            $list = Sieve::all($core);
        }
        $ask = new Sift($format, $t->words('path'), $model, $body->write());
        [$ask->upstream, $ask->base, $ask->group, $ask->userid, $ask->username] = [$model, $core->names->base($model), $t->words('group'), $me->id, $me->username];
        $id = (int) ($t->member('channel_id')?->raw ?? 0);
        $channel = $id > 0 ? ($core->channels->find($id) ?? throw new Unfit('Channel does not exist')) : null;

        return Reply::data(DryRun::run($core, $list, $ask, $channel, $reply));
    }
}
