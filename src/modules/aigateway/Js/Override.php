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
 * Luật sửa tham số của New API, chạy trên cây JSON của một yêu cầu
 */
class Override
{
    private const ON_PATHS = ['delete', 'set', 'prepend', 'append', 'trim_prefix', 'trim_suffix', 'ensure_prefix', 'ensure_suffix', 'trim_space', 'to_lower', 'to_upper', 'replace', 'regex_replace', 'prune_objects'];

    /** @var array<string, string> Header đã đặt, tên viết thường */
    private array $heads = [];
    /** @var array<string, string> Header của người gọi, chỉ luật của kênh được xem */
    private array $asked = [];

    private function __construct(private Tree $doc, private Tree $about)
    {
    }

    /**
     * Kết quả của utils.paramOverride dạng JSON: `{"body":...,"headers":{"set":...}}` hoặc `{"reject":...}`
     *
     * @param string $about Những gì luật đọc được về yêu cầu, như nhóm của người gọi
     */
    public static function run(string $body, string $rules, string $about = ''): string
    {
        $given = Tree::read($rules);
        if ($given->shape !== Tree::DICT) {
            throw new Unfit('utils.paramOverride override must be a JSON object');
        }
        $o = new self(Tree::read($body), $about === '' ? new Tree(Tree::DICT) : Tree::read($about));
        if ($no = $o->all($given)) {
            $code = strtolower($no[0]);

            return '{"reject":{"code":' . Machine::quote(preg_match('/^[a-z\d_.-]{1,64}$/D', $code) ? $code : 'param_override') . ',"message":' . Machine::quote(mb_substr($no[1], 0, 256)) . '}}';
        }
        $heads = '';
        foreach ($o->heads as $name => $value) {
            $heads .= ($heads === '' ? '' : ',') . Machine::quote((string) $name) . ':' . Machine::quote($value);
        }

        return '{"body":' . $o->doc->write() . ($heads === '' ? '' : ',"headers":{"set":{' . $heads . '}}') . '}';
    }

    /**
     * Luật của một kênh. Khác với plugin, luật này đọc và chuyển tiếp được header của người gọi, và chọn được mã lỗi
     *
     * @param array<string, string> $asked Header của người gọi, tên viết thường
     * @return array{body: string, heads: array<string, string>, refused: array{0: string, 1: string, 2: int}|null}
     */
    public static function ofChannel(string $body, string $rules, string $about, array $asked): array
    {
        $o = new self(Tree::read($body), Tree::read($about));
        $o->asked = array_filter(array_map('trim', $asked), 'strlen');
        $o->about->v['request_headers'] = new Tree(Tree::DICT, array_map(Tree::ofText(...), $o->asked));
        $no = $o->all(Tree::read($rules));

        return ['body' => $no ? $body : $o->doc->write(), 'heads' => $o->heads, 'refused' => $no];
    }

    private static function kind(?Tree $n): string
    {
        return match (true) {
            $n === null, $n->isNull() => 'Null',
            $n->shape !== Tree::LEAF => 'JSON',
            $n->isText() => 'String',
            $n->isNumber() => 'Number',
            default => $n->raw === 'true' ? 'True' : 'False'
        };
    }

    // Điều kiện

    /**
     * @return array<int, array{path: string, mode: string, value: Tree, invert: bool, pass: bool}>
     */
    private static function judges(Tree $raw): array
    {
        $out = [];
        if ($raw->shape === Tree::DICT) {
            foreach ($raw->v as $k => $v) {
                if (trim((string) $k) !== '') {
                    $out[] = ['path' => trim((string) $k), 'mode' => 'full', 'value' => $v, 'invert' => false, 'pass' => false];
                }
            }

            return $out ?: throw new Unfit('conditions object must contain at least one key');
        }
        if ($raw->shape !== Tree::LIST) {
            throw new Unfit('conditions must be an array or object');
        }
        foreach ($raw->v as $one) {
            if ($one->shape !== Tree::DICT) {
                throw new Unfit('condition must be object');
            }
            $path = $one->words('path');
            $mode = $one->words('mode');
            if (trim($path) === '' or trim($mode) === '') {
                throw new Unfit('condition path/mode is required');
            }
            $out[] = ['path' => $path, 'mode' => $mode, 'value' => $one->member('value') ?? new Tree(), 'invert' => $one->yes('invert'), 'pass' => $one->yes('pass_missing_key')];
        }

        return $out;
    }

    /**
     * Số âm trong đường dẫn đếm từ cuối mảng
     */
    private static function fromEnd(Tree $doc, string $path): string
    {
        if (!str_contains($path, '.-')) {
            return $path;
        }
        $out = [];
        foreach (Tree::dotted($path) as $t) {
            $step = Tree::undotted($t);
            if ($out and preg_match('/^-(\d{1,9})$/D', $t, $m)) {
                $list = $doc->dig(implode('.', $out));
                if ($list?->shape === Tree::LIST and (int) $m[1] > 0 and (int) $m[1] <= count($list->v)) {
                    $step = (string) (count($list->v) - (int) $m[1]);
                }
            }
            $out[] = $step;
        }

        return implode('.', $out);
    }

    private function holds(array $j, Tree $doc): bool
    {
        $v = $doc->dig(self::fromEnd($doc, $j['path'])) ?? $this->about->dig($j['path']);
        if ($v === null) {
            return $j['pass'];
        }
        $want = $j['value'];
        $mode = strtolower($j['mode']);
        $wrong = 'comparison failed for path ' . $j['path'] . ': ';
        switch ($mode) {
            case 'full':
                if ($v->isNull() or $want->isNull()) {
                    $hit = $v->isNull() && $want->isNull();
                } elseif ($v->isBool() and $want->isBool()) {
                    $hit = $v->raw === $want->raw;
                } else {
                    if (self::kind($v) !== self::kind($want)) {
                        throw new Unfit($wrong . 'compare for different types, got ' . self::kind($v) . ' and ' . self::kind($want));
                    }
                    $hit = $v->isNumber() ? (float) $v->raw === (float) $want->raw : $v->shown() === $want->shown();
                }
                break;
            case 'prefix': $hit = str_starts_with($v->shown(), $want->shown()); break;
            case 'suffix': $hit = str_ends_with($v->shown(), $want->shown()); break;
            case 'contains': $hit = str_contains($v->shown(), $want->shown()); break;
            case 'regex':
                if (!$want->isText()) {
                    throw new Unfit($wrong . 'regex pattern must be a string');
                }
                $hit = self::fits($want->shown(), $v->shown());
                break;
            case 'gt':
            case 'gte':
            case 'lt':
            case 'lte':
                if (!$want->isNumber() or !$v->isNumber()) {
                    throw new Unfit($wrong . 'numeric comparison requires both values to be numbers, got ' . self::kind($v) . ' and ' . self::kind($want));
                }
                $c = (float) $v->raw <=> (float) $want->raw;
                $hit = match ($mode) {
                    'gt' => $c > 0,
                    'gte' => $c >= 0,
                    'lt' => $c < 0,
                    default => $c <= 0
                };
                break;
            default:
                throw new Unfit($wrong . 'unsupported comparison mode: ' . $mode);
        }

        return $hit !== $j['invert'];
    }

    private function allHold(array $list, string $logic, Tree $doc): bool
    {
        if ($list === []) {
            return true;
        }
        $hits = array_map(fn (array $j) => $this->holds($j, $doc), $list);

        return strtoupper($logic) === 'AND' ? !in_array(false, $hits, true) : in_array(true, $hits, true);
    }

    // Biểu thức chính quy viết kiểu Go, cờ có thể đứng trước

    public static function pattern(string $source): Pattern
    {
        $flags = '';
        if (preg_match('/^\(\?([ism]+)\)/', $source, $m)) {
            $flags = implode('', array_unique(str_split($m[1])));
            $source = substr($source, strlen($m[0]));
        }
        try {
            return Pattern::of($source, $flags);
        } catch (\InvalidArgumentException $e) {
            throw new Unfit('error parsing regexp: ' . $e->getMessage());
        }
    }

    public static function fits(string $source, string $text): bool
    {
        try {
            return self::pattern($source)->find($text, 0) !== null;
        } catch (Halt) {
            throw new Unfit('the pattern takes too long');
        }
    }

    private static function swapped(string $text, string $source, string $to): string
    {
        $p = self::pattern($source);
        $out = '';
        $at = $from = 0;
        try {
            while ($from <= strlen($text) and $m = $p->find($text, $from)) {
                $start = $m[0][1];
                $out .= substr($text, $at, $start - $at) . preg_replace_callback('/\$(?:(\$)|\{(\w+)\}|(\w+))/', fn (array $x) => $x[0] === '$$' ? '$' : (string) ($m[ctype_digit($k = $x[3] ?? $x[2]) ? (int) $k : $k][0] ?? ''), $to);
                $at = $start + strlen($m[0][0]);
                $from = $at;
                if ($m[0][0] === '') {
                    ++$from;
                    while ($from < strlen($text) and (ord($text[$from]) & 0xc0) === 0x80) {
                        ++$from;
                    }
                }
            }
        } catch (Halt) {
            throw new Unfit('the pattern takes too long');
        }

        return $out . substr($text, $at);
    }

    // Header

    /**
     * @return string[]
     */
    private static function parts(string $t): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $t)), fn (string $p) => $p !== '')));
    }

    /**
     * @return string[]
     */
    private static function tokens(Tree $v): array
    {
        if ($v->isNull()) {
            return [];
        }
        if ($v->isText()) {
            return self::parts($v->shown());
        }
        if ($v->shape === Tree::DICT) {
            throw new Unfit('header replacement value must be string, array or null');
        }

        return $v->shape === Tree::LEAF ? [$v->shown()] : array_values(array_unique(array_merge(...array_map(self::tokens(...), $v->v))));
    }

    private function putHead(string $name, string $value): void
    {
        unset($this->heads[$name]);
        if ($value !== '') {
            $this->heads[$name] = $value;
        }
    }

    private function setHead(string $given, Tree $value, bool $keep): void
    {
        $name = trim(strtolower($given));
        if ($name === '') {
            throw new Unfit('header name is required');
        }
        $old = $this->heads[$name] ?? '';
        if ($keep and $old !== '') {
            return;
        }
        if ($value->isNull()) {
            throw new Unfit('header value is required');
        }
        if ($value->shape !== Tree::DICT) {
            $this->putHead($name, trim($value->shown()));

            return;
        }
        if ($value->v === []) {
            throw new Unfit('header value mapping cannot be empty');
        }
        $out = [];
        foreach (self::parts($old) as $t) {
            if ($v = $value->member($t)) {
                array_push($out, ...self::tokens($v));
            } elseif (!$value->yes('$keep_only_declared')) {
                $v = $value->member('*');
                array_push($out, ...($v ? self::tokens($v) : [$t]));
            }
        }
        if ($v = $value->member('$append')) {
            array_push($out, ...self::tokens($v));
        }
        $this->putHead($name, implode(',', array_unique($out)));
    }

    /**
     * Tên các header mà pass_headers kể ra, viết thường
     *
     * @return string[]
     */
    private static function passed(Tree $v): array
    {
        self::checkPassed($v);
        $names = [];
        if ($v->shape === Tree::LEAF) {
            $t = trim($v->shown());
            if ($t[0] === '[' or $t[0] === '{') {
                try {
                    return self::passed(Tree::read($t));
                } catch (Unfit) {
                    // Không phải JSON thì là danh sách cách nhau bằng dấu phẩy
                }
            }
            $names = explode(',', $t);
        } elseif ($v->shape === Tree::LIST) {
            $names = array_map(fn (Tree $x) => $x->shown(), $v->v);
        } else {
            foreach (['headers', 'names'] as $key) {
                if ($x = $v->member($key)) {
                    return self::passed($x);
                }
            }
            $x = $v->member('header') and $names = [$x->shown()];
        }

        return array_values(array_unique(array_filter(array_map(fn ($n) => trim(strtolower($n)), $names), 'strlen')));
    }

    private static function checkPassed(Tree $v): void
    {
        if ($v->shape === Tree::LEAF) {
            if ($v->isNull() or ($v->isText() and trim($v->shown()) === '')) {
                throw new Unfit('pass_headers value is required');
            }
            if (!$v->isText()) {
                throw new Unfit('pass_headers value must be string, array or object');
            }
        } elseif ($v->v === []) {
            throw new Unfit('pass_headers value is invalid');
        }
    }

    /**
     * Một bên của sync_fields: header, hoặc đường dẫn trong thân
     *
     * @return array{0: bool, 1: string}
     */
    private static function side(string $spec): array
    {
        $raw = trim($spec);
        if ($raw === '') {
            throw new Unfit('sync_fields target is required');
        }
        if (!str_contains($raw, ':')) {
            return [false, $raw];
        }
        [$kind, $key] = array_map('trim', explode(':', $raw, 2));
        if ($key === '') {
            throw new Unfit('sync_fields target key is required: ' . $raw);
        }

        return match (strtolower($kind)) {
            'json', 'body' => [false, $key],
            'header' => [true, $key],
            'context' => throw new Unfit('unsupported sync_fields context source: ' . $key),
            default => throw new Unfit('sync_fields target prefix is invalid: ' . $raw)
        };
    }

    // Bỏ các đối tượng khớp điều kiện

    private function prune(Tree $n, array $list, string $logic, bool $deep, bool $root): bool
    {
        if ($n->shape === Tree::LEAF) {
            return false;
        }
        if ($n->shape === Tree::DICT) {
            if (!$root and $this->allHold($list, $logic, $n)) {
                return true;
            }
            if (!$deep) {
                return false;
            }
        }
        foreach ($n->v as $k => $x) {
            if ($this->prune($x, $list, $logic, $deep, false)) {
                unset($n->v[$k]);
            }
        }
        if ($n->shape === Tree::LIST) {
            $n->v = array_values($n->v);
        }

        return false;
    }

    /**
     * @return array{0: array, 1: string, 2: bool}
     */
    private static function pruneRules(Tree $v): array
    {
        $full = fn (string $path, Tree $value) => ['path' => $path, 'mode' => 'full', 'value' => $value, 'invert' => false, 'pass' => false];
        if ($v->isText() and trim($v->shown()) !== '') {
            return [[$full('type', Tree::ofText(trim($v->shown())))], 'AND', true];
        }
        if ($v->isNull() or $v->isText()) {
            throw new Unfit('prune_objects value is required');
        }
        if ($v->shape !== Tree::DICT) {
            throw new Unfit('prune_objects value must be string or object');
        }
        $list = ($c = $v->member('conditions')) ? self::judges($c) : [];
        if ($w = $v->member('where')) {
            if ($w->shape !== Tree::DICT) {
                throw new Unfit('prune_objects where must be object');
            }
            foreach ($w->v as $k => $x) {
                if (trim((string) $k) !== '') {
                    $list[] = $full(trim((string) $k), $x);
                }
            }
        }
        if ($t = $v->member('type')) {
            $list[] = $full('type', $t);
        }
        if ($list === []) {
            throw new Unfit('prune_objects conditions are required');
        }

        return [$list, trim($v->words('logic')) === '' ? 'AND' : $v->words('logic'), $v->member('recursive')?->raw !== 'false'];
    }

    // Sửa một chỗ

    private static function newText(string $mode, string $t, Tree $v, string $from, string $to): string
    {
        $word = $v->shown();
        if (str_starts_with($mode, 'trim_') and $mode !== 'trim_space' and $v->isNull()) {
            throw new Unfit('trim value is required');
        }
        if (str_starts_with($mode, 'ensure_') and ($v->isNull() or $word === '')) {
            throw new Unfit('ensure value is required');
        }
        switch ($mode) {
            case 'trim_prefix': return str_starts_with($t, $word) ? substr($t, strlen($word)) : $t;
            case 'trim_suffix': return $word !== '' && str_ends_with($t, $word) ? substr($t, 0, -strlen($word)) : $t;
            case 'ensure_prefix': return str_starts_with($t, $word) ? $t : $word . $t;
            case 'ensure_suffix': return str_ends_with($t, $word) ? $t : $t . $word;
            case 'trim_space': return Text::trim($t);
            case 'to_lower': return mb_strtolower($t, 'UTF-8');
            case 'to_upper': return mb_strtoupper($t, 'UTF-8');
            case 'replace': return $from === '' ? throw new Unfit('replace from is required') : str_replace($from, $to, $t);
        }

        return $from === '' ? throw new Unfit('regex pattern is required') : self::swapped($t, $from, $to);
    }

    private function changeAt(string $mode, string $path, Tree $op): void
    {
        $steps = Tree::dotted($path);
        $v = clone ($op->member('value') ?? new Tree());
        $old = $this->doc->dig($path);
        switch ($mode) {
            case 'delete':
                if (trim($path) !== '' and $old) {
                    $this->doc->dropSteps($steps);
                }

                return;
            case 'set':
                if (!$old or !$op->yes('keep_origin')) {
                    $this->doc->plant($steps, $v);
                }

                return;
            case 'prune_objects':
                [$list, $logic, $deep] = self::pruneRules($v);
                $part = $path === '' ? $this->doc : $old;
                $part && $this->prune($part, $list, $logic, $deep, true);

                return;
        }
        $wrong = 'operation not supported for type: ' . self::kind($old);
        if (!$old) {
            throw new Unfit($wrong);
        }
        if ($mode !== 'prepend' and $mode !== 'append') {
            if (!$old->isText()) {
                throw new Unfit($wrong);
            }
            $old->raw = Tree::ofText(self::newText($mode, $old->shown(), $v, $op->words('from'), $op->words('to')))->raw;

            return;
        }
        $first = $mode === 'prepend';
        if ($old->isText()) {
            $old->raw = Tree::ofText($first ? $v->shown() . $old->shown() : $old->shown() . $v->shown())->raw;
        } elseif ($old->shape === Tree::LIST) {
            $more = $v->shape === Tree::LIST ? $v->v : [$v];
            $old->v = $first ? [...$more, ...$old->v] : [...$old->v, ...$more];
        } elseif ($old->shape === Tree::DICT) {
            if ($v->shape !== Tree::DICT) {
                throw new Unfit('the value to merge must be an object');
            }
            foreach ($v->v as $k => $x) {
                if (!$op->yes('keep_origin') or !isset($old->v[$k]) or $old->v[$k]->isNull()) {
                    $old->v[$k] = $x;
                }
            }
        } else {
            throw new Unfit($wrong);
        }
    }

    /**
     * Các đường dẫn mà `*` đại diện
     *
     * @param string[] $steps
     * @param string[] $before
     * @return string[]
     */
    private static function spread(Tree $n, array $steps, array $before): array
    {
        if ($steps === []) {
            return [implode('.', $before)];
        }
        $t = trim(array_shift($steps));
        if ($t === '' or $n->shape === Tree::LEAF) {
            return [];
        }
        if ($t === '*') {
            $names = array_map('strval', array_keys($n->v));
            if ($n->shape === Tree::DICT) {
                sort($names, SORT_STRING);
            }
            $out = [];
            foreach ($names as $name) {
                array_push($out, ...self::spread($n->v[$name], $steps, [...$before, $n->shape === Tree::DICT ? Tree::undotted($name) : $name]));
            }

            return $out;
        }
        $before[] = Tree::undotted($t);
        try {
            return self::spread($n->step($t), $steps, $before);
        } catch (Unfit) {
            return $steps === [] && $n->shape === Tree::DICT ? [implode('.', $before)] : [];
        }
    }

    /**
     * @return array{0: string, 1: string, 2: int} Mã, lời nhắn, mã trạng thái
     */
    private static function refusal(Tree $v): array
    {
        if ($v->isNull()) {
            throw new Unfit('return_error value is required');
        }
        $code = 'invalid_request';
        $status = 400;
        if ($v->isText()) {
            $message = trim($v->shown());
        } elseif ($v->shape === Tree::DICT) {
            $message = trim($v->words('message')) ?: trim($v->words('msg'));
            $code = trim($v->member('code')?->shown() ?? '') ?: $code;
            foreach (['status_code', 'status'] as $key) {
                if ($s = $v->member($key)) {
                    if (!$s->isNumber() or floor((float) $s->raw) !== (float) $s->raw) {
                        throw new Unfit('return_error ' . $key . ' must be an integer');
                    }
                    if ((float) $s->raw < 100 or (float) $s->raw > 511) {
                        throw new Unfit('return_error status code out of range: ' . $s->raw);
                    }
                    $status = (int) $s->raw;
                    break;
                }
            }
        } else {
            throw new Unfit('return_error value must be string or object');
        }

        return $message === '' ? throw new Unfit('return_error message is required') : [$code, $message, $status];
    }

    /**
     * Chạy lần lượt từng luật, trả về [mã, lời nhắn] khi một luật từ chối yêu cầu
     *
     * @return array{0: string, 1: string, 2: int}|null
     */
    private function all(Tree $rules): ?array
    {
        $list = [];
        $ops = $rules->member('operations');
        $ruled = $ops?->shape === Tree::LIST;
        foreach ($ruled ? $ops->v : [] as $op) {
            try {
                $ruled = $ruled && $op->shape === Tree::DICT && $op->words('mode') !== '' && (!($c = $op->member('conditions')) || self::judges($c));
            } catch (Unfit) {
                $ruled = false;
            }
        }
        if ($ruled) {
            $list = $ops->v;
        }
        foreach ($rules->v as $k => $v) {
            if (!$ruled or strtolower(trim((string) $k)) !== 'operations') {
                $this->doc->plant([(string) $k], clone $v);
            }
        }
        foreach ($list as $op) {
            $this->about->v['header_override'] = new Tree(Tree::DICT, array_map(Tree::ofText(...), $this->heads));
            if (!$this->allHold(($c = $op->member('conditions')) ? self::judges($c) : [], $op->words('logic'), $this->doc)) {
                continue;
            }
            $mode = $op->words('mode');
            $path = self::fromEnd($this->doc, $op->words('path'));
            if (in_array($mode, self::ON_PATHS, true)) {
                try {
                    foreach (str_contains($path, '*') ? self::spread($this->doc, Tree::dotted($path), []) : [$path] as $p) {
                        $this->changeAt($mode, $p, $op);
                    }
                } catch (Unfit $e) {
                    throw new Unfit('operation ' . $mode . ' failed: ' . $e->getMessage());
                }
                continue;
            }
            if ($mode === 'return_error') {
                return self::refusal($op->member('value') ?? new Tree());
            }
            $this->other($mode, $op);
        }

        return null;
    }

    private function other(string $mode, Tree $op): void
    {
        $v = $op->member('value') ?? new Tree();
        $from = $op->words('from');
        $to = $op->words('to');
        switch ($mode) {
            case 'move':
            case 'copy':
                if ($mode === 'copy' and ($from === '' or $to === '')) {
                    throw new Unfit('copy from/to is required');
                }
                $a = self::fromEnd($this->doc, $from);
                $b = self::fromEnd($this->doc, $to);
                $x = $this->doc->dig($a) ?? throw new Unfit('operation ' . $mode . ' failed: source path does not exist: ' . $a);
                $this->doc->plant(Tree::dotted($b), clone $x);
                if ($mode === 'move' and $a !== $b) {
                    $this->doc->dropSteps(Tree::dotted($a));
                }

                return;
            case 'set_header':
                try {
                    $this->setHead($op->words('path'), $v, $op->yes('keep_origin'));
                } catch (Unfit $e) {
                    throw new Unfit('operation ' . $mode . ' failed: ' . $e->getMessage());
                }

                return;
            case 'delete_header':
                $n = trim(strtolower($op->words('path')));
                if ($n === '') {
                    throw new Unfit('operation ' . $mode . ' failed: header name is required');
                }
                unset($this->heads[$n]);

                return;
            case 'copy_header':
            case 'move_header':
                $a = trim(strtolower(trim($from) === '' ? $op->words('path') : $from));
                $b = trim(strtolower(trim($to) === '' ? $op->words('path') : $to));
                if ($a === '' or $b === '') {
                    throw new Unfit('operation ' . $mode . ' failed: ' . $mode . ' from/to is required');
                }
                $t = $this->heads[$a] ?? $this->asked[$a] ?? '';
                if ($t !== '') {
                    $this->setHead($b, Tree::ofText($t), $op->yes('keep_origin'));
                    if ($mode === 'move_header' and $a !== $b) {
                        unset($this->heads[$a]);
                    }
                }

                return;
            case 'pass_headers':
                // Plugin không được xem header của người gọi nên với nó không có gì để chuyển tiếp
                foreach (self::passed($v) as $n) {
                    $t = $this->heads[$n] ?? $this->asked[$n] ?? '';
                    $t === '' || $this->setHead($n, Tree::ofText($t), $op->yes('keep_origin'));
                }

                return;
            case 'sync_fields':
                $sides = [self::side($from), self::side($to)];
                $got = [];
                foreach ($sides as $i => [$inHead, $key]) {
                    if ($inHead) {
                        $n = trim(strtolower($key));
                        $t = $this->heads[$n] ?? $this->asked[$n] ?? '';
                        $got[$i] = $t === '' ? null : Tree::ofText($t);
                    } else {
                        $x = $this->doc->dig(self::fromEnd($this->doc, $key));
                        $got[$i] = !$x || $x->isNull() || ($x->isText() && trim($x->shown()) === '') ? null : clone $x;
                    }
                }
                if (($got[0] === null) === ($got[1] === null)) {
                    return;
                }
                $x = $got[0] ?? $got[1];
                [$inHead, $key] = $sides[$got[0] ? 1 : 0];
                if ($inHead) {
                    $this->setHead($key, $x, false);
                } else {
                    $this->doc->plant(Tree::dotted(self::fromEnd($this->doc, $key)), $x);
                }

                return;
        }

        throw new Unfit('unknown operation: ' . $mode);
    }
}
