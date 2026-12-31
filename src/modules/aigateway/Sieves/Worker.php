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

use NukeViet\Module\aigateway\Js\Machine;
use NukeViet\Module\aigateway\Js\Plugin;
use NukeViet\Module\aigateway\Js\Tree;
use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Js\Unfit;
use NukeViet\Module\aigateway\Relay\Intent;

/**
 * Một mục của danh sách, sẵn sàng chạy
 */
final class Worker
{
    /** Header mà plugin không được đụng tới */
    private const KEPT = ['', 'authorization', 'proxy-authorization', 'cookie', 'host', 'content-length', 'content-type', 'content-encoding', 'connection', 'keep-alive', 'proxy-connection', 'proxy-authenticate', 'te', 'trailer', 'transfer-encoding', 'upgrade', 'x-api-key', 'api-key', 'x-goog-api-key'];
    /** Các trường quyết định giá của một yêu cầu */
    private const PRICED = ['model', 'stream', 'stream_options', 'n', 'generationConfig.candidateCount', 'size', 'quality', 'resolution', 'seconds', 'duration', 'service_tier'];
    private const MOST_CHANGES = 20;

    private ?Plugin $run = null;
    private string $trouble = '';
    /** Thiết lập như các hàm của plugin đọc */
    public string $view;
    public bool $optional;
    public ?Tree $ownScope;
    public bool $ran = false;

    public function __construct(public Sieve $sieve, private Strainer $strainer)
    {
        $this->optional = $strainer->about->yes('optional');
        $this->ownScope = $strainer->scope();
        $this->view = $sieve->config;
        try {
            $this->run = $strainer->start();
            $this->view = $strainer->lendWords($this->run, $sieve->config);
        } catch (Trouble $e) {
            $this->trouble = $e->getMessage();
        }
    }

    /**
     * Có xét yêu cầu ở giai đoạn này không. Plugin không đọc được thì chặn ngay từ đầu
     */
    public function works(string $stage): bool
    {
        return in_array($stage, $this->strainer->hooks, true) || ($this->run === null && $stage === 'ingress');
    }

    /**
     * Biết chắc là không đọc câu trả lời
     */
    public function isDeaf(): bool
    {
        return in_array($this->sieve->plugin, ['request-filter', 'request-redact', 'content-moderation'], true) && !Tree::read($this->sieve->config)->yes('replies');
    }

    /**
     * Gọi một hàm của plugin và đọc câu trả lời
     *
     * @throws Mishap
     */
    public function ask(Sift $ask, string $hook, string $input): Tree
    {
        $who = 'plugin ' . $this->sieve->plugin . ' ' . $hook;
        try {
            if ($this->run === null) {
                throw new Trouble($this->trouble);
            }
            $this->run->machine->about = $ask->about();
            $text = $this->run->call($hook, $ask->context($this), $input);
        } catch (Trouble $e) {
            $why = $e->getMessage();
            if ($e->thrown) {
                throw new Mishap('throw', $who . ' threw: ' . $why);
            }
            throw new Mishap(str_contains($why, 'timed out') ? 'timeout' : (str_contains($why, 'memory') ? 'memory' : 'failed'), $who . ' failed: ' . $why);
        }
        try {
            $t = Tree::read($text === '' ? 'null' : $text);
        } catch (Unfit) {
            throw new Mishap('invalid_result', $who . ' returned an invalid result: the result must be an object');
        }

        return $t->shape === Tree::DICT ? $t : throw Mishap::odd('the result must be an object');
    }

    /**
     * Những gì plugin tìm thấy
     *
     * @return array<int, array{0: string, 1: string, 2: int}> Luật, loại, số lần
     */
    public static function findings(Tree $t): array
    {
        $l = $t->member('findings');
        if ($l === null or $l->isNull()) {
            return [];
        }
        if ($l->shape !== Tree::LIST or count($l->v) > 64) {
            throw Mishap::odd('findings must be an array of at most 64 entries');
        }
        $out = [];
        foreach ($l->v as $one) {
            $n = $one->member('count')?->raw ?? '';
            if ($one->words('rule') === '' or !preg_match('/^\d{1,18}$/D', $n)) {
                throw Mishap::odd('findings need a rule and a count');
            }
            $out[] = [$one->words('rule'), $one->words('category'), (int) $n];
        }

        return $out;
    }

    /**
     * Bản đầy đủ cho quản trị, hoặc chỉ số lượng theo loại cho bên gọi
     */
    public static function told(array $finds, bool $admin): array
    {
        return array_map(fn (array $f) => ($admin ? ['rule' => $f[0]] : []) + ($f[1] === '' ? [] : ['category' => $f[1]]) + ['count' => $f[2]], $finds);
    }

    /**
     * Lời nhắn của plugin theo từng ngôn ngữ
     */
    public static function notice(Tree $t): ?\stdClass
    {
        $n = $t->member('notice');

        return $n?->isText() ? (object) ['en' => $n->shown()] : ($n?->shape === Tree::DICT ? json_decode($n->write()) : null);
    }

    /**
     * Mã từ chối viết đúng quy định
     */
    public static function code(Tree $t): string
    {
        return preg_match('/^[a-z0-9_.-]{1,64}$/D', $t->words('code')) ? $t->words('code') : throw Mishap::odd('code must match ^[a-z0-9_.-]{1,64}$');
    }

    private static function headName(string $name): string
    {
        $n = strtolower(trim($name));
        if (preg_match('~[\x00-\x20\x7f-\xff:(),"/]~', $n)) {
            throw Mishap::effect('header name ' . Machine::quote($name) . ' is invalid');
        }

        return in_array($n, self::KEPT, true) ? throw Mishap::effect('header ' . Machine::quote($name) . ' is protected') : $n;
    }

    /**
     * Một đường dẫn JSON Pointer viết theo cách dễ đọc: messages[0].content
     */
    private static function readable(string $pointer, Tree $before): string
    {
        $out = '';
        $now = $before;
        foreach (Tree::pointer($pointer) as $t) {
            if ($now === null ? ($t === '-' || ctype_digit($t)) : $now->shape === Tree::LIST) {
                $out .= '[' . $t . ']';
            } else {
                $out .= ($out === '' ? '' : '.') . $t;
            }
            try {
                $now = $now?->step($t);
            } catch (Unfit) {
                $now = null;
            }
        }

        return $out;
    }

    /**
     * Một phép đã đổi gì, để ghi nhật ký. Giá trị dài chỉ ghi độ dài
     */
    private static function change(Tree $op, Tree $before): array
    {
        $name = $op->words('op');
        $out = ['op' => $name] + ($name === 'move' || $name === 'copy' ? ['from' => self::readable($op->words('from'), $before)] : []) + ['path' => self::readable($op->words('path'), $before)];
        if ($name === 'add' or $name === 'replace') {
            $v = $op->member('value') ?? new Tree();
            $n = $v->isText() ? mb_strlen($v->shown(), 'UTF-8') : count($v->v);
            $out += $v->shape === Tree::LEAF && (!$v->isText() || $n <= 64) ? ['value' => json_decode($v->raw)] : ['type' => $v->isText() ? 'string' : ($v->shape === Tree::LIST ? 'array' : 'object'), 'length' => $n];
        }

        return $out;
    }

    private static function guard(Tree $a, Tree $b, array $fields, string $why): void
    {
        foreach ($fields as $path) {
            [$x, $y] = [$a->dig($path), $b->dig($path)];
            if (($x === null) !== ($y === null) or ($x !== null and !$x->equals($y))) {
                throw new Mishap('guard', $why . $path);
            }
        }
    }

    /**
     * Cho plugin làm việc với yêu cầu ở giai đoạn này
     *
     * @return array{body: string, heads: array, effort: string, effects: int, finds: array, rule: string, record: array, refuse: ?array} refuse là mã và lời từ chối
     * @throws Mishap
     */
    public function work(Sift $ask): array
    {
        $t = $this->ask($ask, $ask->stage, $ask->input());
        $out = ['body' => $ask->body, 'heads' => [], 'effort' => '', 'effects' => 0, 'finds' => self::findings($t), 'rule' => '', 'record' => [], 'refuse' => null];
        $record = $out['finds'] ? ['findings' => self::told($out['finds'], false)] : [];
        $notice = self::notice($t);
        $action = $t->words('action');
        if ($action === 'reject') {
            $code = self::code($t);

            return ['rule' => $t->words('ruleId'), 'record' => $record + ($notice ? ['notice' => $notice] : []) + ['rejected' => ['code' => $code]], 'refuse' => [$code, $t->words('message')]] + $out;
        }
        if ($action !== 'continue') {
            throw Mishap::odd('action must be "continue" or "reject"');
        }
        $list = $t->member('effects');
        if ($list !== null and $list->shape !== Tree::LIST and !$list->isNull()) {
            throw Mishap::odd('effects must be an array');
        }
        [$before, $doc, $changes, $more, $set, $gone] = [null, null, [], 0, [], []];
        foreach ($list->v ?? [] as $i => $e) {
            $kind = $e->words('type');
            if (!in_array($kind, ['ingress' => ['json.patch'], 'request' => ['reasoning.set'], 'outbound' => ['json.patch', 'header.patch']][$ask->stage] ?? [], true)) {
                throw Mishap::effect('effects[' . $i . '].type ' . Machine::quote($kind) . ' is not supported at ' . $ask->stage);
            }
            if ($kind === 'json.patch') {
                if ($doc === null) {
                    try {
                        $before = Tree::read($ask->body);
                    } catch (Unfit) {
                        throw Mishap::effect('json.patch needs a JSON body');
                    }
                    $doc = clone $before;
                }
                foreach ($e->member('ops')->v ?? [] as $j => $op) {
                    try {
                        $doc->patch($op);
                    } catch (Unfit $x) {
                        throw Mishap::effect('effects[' . $i . ']: ops[' . $j . '] ' . $op->words('op') . ' ' . $op->words('path') . ': ' . $x->getMessage());
                    }
                    if ($op->words('op') === 'test') {
                        continue;
                    }
                    count($changes) < self::MOST_CHANGES ? $changes[] = self::change($op, $before) : ++$more;
                }
            } elseif ($kind === 'header.patch') {
                foreach (Sieve::texts($e, 'remove') as $name) {
                    $gone[] = $n = self::headName($name);
                    $out['heads'][] = [$n, null];
                }
                foreach ($e->member('set')->v ?? [] as $name => $v) {
                    $n = self::headName((string) $name);
                    $v = $v->shown();
                    if (strlen($v) > 8192 or preg_match('/[\r\n\x00]/', $v)) {
                        throw Mishap::effect('header ' . Machine::quote($n) . ' has an invalid or oversized value');
                    }
                    $set[] = $n;
                    $out['heads'][] = [$n, $v];
                }
            } else {
                $effort = $e->words('effort');
                if ($effort === '' or Intent::effort($effort) === null) {
                    throw Mishap::effect('effects[' . $i . '].effort is not a reasoning effort');
                }
                ($ask->effort === '' || $e->yes('override')) && $out['effort'] = $effort;
            }
        }
        $out['effects'] = count($list->v ?? []);
        if ($doc !== null) {
            $ask->stage === 'ingress' && self::guard($before, $doc, ['model', 'stream'], 'ingress effects must not change ');
            ($ask->stage === 'outbound' || $ask->late) && self::guard($before, $doc, self::PRICED, 'effects must not change the billing field ');
            $out['body'] = $doc->write();
        }
        sort($set);
        sort($gone);
        $told = ($changes ? ['changes' => $changes] + ($more ? ['more_changes' => $more] : []) : [])
            + ($set || $gone ? ['headers' => ($set ? ['set' => $set] : []) + ($gone ? ['remove' => $gone] : [])] : [])
            + ($out['effort'] === '' ? [] : ['reasoning_effort' => $out['effort']]) + $record;
        // Chỉ một lời nhắn thì chưa đáng ghi lại
        $out['record'] = $told && $notice ? $told + ['notice' => $notice] : $told;

        return $out;
    }

    /**
     * Một dòng trong phần kể lại cho quản trị
     */
    public function step(string $stage, string $action, string $rule, int $effects, array $finds, int $ms, ?Mishap $e = null): array
    {
        return ['instance' => $this->sieve->id, 'name' => $this->sieve->name, 'plugin' => $this->sieve->plugin, 'version' => $this->strainer->version, 'stage' => $stage, 'action' => $action]
            + ($rule === '' ? [] : ['rule' => $rule]) + ['effects' => $effects] + ($finds ? ['findings' => self::told($finds, true)] : []) + ['duration_ms' => $ms]
            + ($e ? ['error_class' => $e->class, 'error' => $e->class . ': ' . $e->getMessage()] : []);
    }

    /**
     * Một dòng trong phần mà chủ của khóa đọc được
     */
    public function entry(string $stage, array $what): array
    {
        return ['plugin' => $this->sieve->plugin, 'name' => $this->strainer->label(), 'stage' => $stage] + $what;
    }
}
