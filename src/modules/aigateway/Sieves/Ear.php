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

use NukeViet\Module\aigateway\Js\Text;
use NukeViet\Module\aigateway\Js\Tree;
use NukeViet\Module\aigateway\Js\Unfit;
use NukeViet\Module\aigateway\Relay\Ask;
use NukeViet\Module\aigateway\Relay\Field;

/**
 * Cho các plugin đọc câu trả lời của model: chúng dừng được nó, hoặc che từng đoạn bằng dấu sao.
 * Luồng được giữ lại đúng bằng mức chúng xin, để một từ bị cắt giữa hai sự kiện vẫn tìm thấy
 */
final class Ear
{
    private const STARS = '***';
    /** Thêm bao nhiêu chữ thì đáng đọc lại một lần */
    private const LOOK_EVERY = 32;
    /** Nhiều nhất một plugin được giữ lại bao nhiêu */
    private const MOST_HELD = 65536;

    public ?Stopped $stop = null;
    /** Chữ mà plugin dừng câu trả lời đang có trước mặt */
    public string $atStop = '';
    /** @var Listener[] */
    private array $who;
    /** @var Outlet[] */
    private array $outlets = [];
    /** Các sự kiện chờ chữ của chúng: raw, lines, data, slots, full, after */
    private array $queue = [];
    private string $buffer = '';
    private string $chunk = '{}';
    private bool $halted = false;
    private bool $passing = false;

    /**
     * @param Worker[] $who
     */
    public function __construct(private Sift $ask, private bool $stream, array $who)
    {
        $this->who = array_map(fn (Worker $w) => new Listener($w), $who);
    }

    // Đọc và che chữ

    /**
     * Byte mà một số đơn vị của JavaScript kết thúc
     *
     * @param bool $up Rơi vào giữa một ký tự đôi thì lấy cả ký tự
     */
    private static function byteOf(string $t, int $units, bool $up): int
    {
        if (Text::plain($t)) {
            return min($units, strlen($t));
        }
        $n = $i = 0;
        for ($end = strlen($t); $i < $end;) {
            if ($n >= $units) {
                return $i;
            }
            $c = ord($t[$i]);
            $size = $c < 0x80 ? 1 : ($c < 0xe0 ? 2 : ($c < 0xf0 ? 3 : 4));
            $wide = $size === 4 ? 2 : 1;
            if ($n + $wide > $units) {
                return $up ? $i + $size : $i;
            }
            $n += $wide;
            $i += $size;
        }

        return $i;
    }

    /**
     * Phần được đi ngay, phần ở lại, đã đi bao xa, và loại của các đoạn đã che
     *
     * @param array<int, array{0: int, 1: int, 2: string}> $masks
     * @return array{0: string, 1: string, 2: int, 3: string[]}
     */
    private static function letGo(string $text, bool $last, int $hold, array $masks): array
    {
        usort($masks, fn ($a, $b) => $a[0] <=> $b[0]);
        $list = [];
        foreach ($masks as $m) {
            $n = count($list) - 1;
            if ($n >= 0 and $m[0] < $list[$n][1]) {
                $list[$n][1] = max($list[$n][1], $m[1]);
            } else {
                $list[] = $m;
            }
        }
        $all = Text::length($text);
        $cut = $last ? $all : max($all - $hold, 0);
        foreach ($list as [$a, $b]) {
            $a < $cut && $cut < $b && $cut = $b;
        }
        $end = self::byteOf($text, $cut, false);
        [$out, $kinds, $from] = ['', [], 0];
        foreach ($list as [$a, $b, $kind]) {
            $stop = self::byteOf($text, $b, true);
            if ($stop > $end) {
                break;
            }
            $out .= substr($text, $from, self::byteOf($text, $a, false) - $from) . self::STARS;
            $from = $stop;
            $kinds[] = $kind;
        }

        return [$out . substr($text, $from, $end - $from), substr($text, $end), Text::length(substr($text, 0, $end)), $kinds];
    }

    private static function whole(Tree $t, string $key): int
    {
        $v = $t->member($key);
        $n = $v?->isNumber() ? (float) $v->raw : -1.0;

        return $n === floor($n) && abs($n) < 1e15 ? (int) $n : -1;
    }

    /**
     * Hỏi một plugin về các đoạn chữ
     *
     * @param array<int, string> $texts Theo số của đoạn
     * @return array{action: string, masks: array<int, array>, hold: int, finds: array, notice: ?\stdClass, code: string, message: string}
     * @throws Mishap
     */
    private function hear(Listener $l, array $sent, array $texts): array
    {
        $t = $l->worker->ask($this->ask, 'reply', Field::encode(['stream' => $this->stream, 'outputs' => $sent]));
        $out = ['action' => $t->words('action'), 'masks' => [], 'hold' => 0, 'finds' => Worker::findings($t), 'notice' => Worker::notice($t), 'code' => '', 'message' => $t->words('message')];
        if ($out['action'] === 'stop') {
            $out['code'] = Worker::code($t);
        } elseif ($out['action'] === 'continue') {
            $hold = $t->member('hold');
            if ($hold !== null) {
                $n = self::whole($t, 'hold');
                if (!$hold->isNull() and ($n < 0 or $n > self::MOST_HELD)) {
                    throw Mishap::odd('hold must be an integer from 0 to ' . self::MOST_HELD);
                }
                $out['hold'] = max($n, 0);
            }
            foreach ($t->member('mask')->v ?? [] as $one) {
                [$at, $from, $to] = [self::whole($one, 'index'), self::whole($one, 'start'), self::whole($one, 'end')];
                if (!isset($texts[$at]) or $from < 0 or $from >= $to or $to > Text::length($texts[$at])) {
                    throw Mishap::odd('a mask must satisfy 0 <= start < end <= text.length');
                }
                $out['masks'][$at][] = [$from, $to, $one->words('category')];
            }
        } elseif ($out['action'] !== 'pass') {
            throw Mishap::odd('action must be "continue", "pass" or "stop"');
        }

        return $out;
    }

    /**
     * Từng plugin lần lượt đọc phần chữ mới của các đoạn này
     *
     * @param int[] $batch
     * @return bool false khi có plugin dừng câu trả lời
     */
    private function look(array $batch): bool
    {
        $flow = [];
        foreach ($batch as $i) {
            $o = $this->outlets[$i];
            [$flow[$i], $o->pending, $o->fed] = [$o->pending, '', $o->received];
        }
        foreach ($this->who as $n => $l) {
            [$texts, $sent] = [[], []];
            foreach ($batch as $i) {
                $o = $this->outlets[$i];
                $text = $o->held[$n] . $flow[$i];
                if ($l->skipped) {
                    [$flow[$i], $o->held[$n]] = [$text, ''];
                } elseif ($flow[$i] !== '' or $o->ended) {
                    $sent[] = ['index' => $i, 'text' => $text, 'offset' => $o->offset[$n], 'final' => $o->ended];
                    $texts[$i] = $text;
                }
            }
            if (!$texts) {
                continue;
            }
            $id = $l->worker->sieve->id;
            try {
                $r = $this->hear($l, $sent, $texts);
            } catch (Mishap $e) {
                [$l->action, $l->trouble] = ['fail', $e];
                if (!$l->worker->optional) {
                    [$l->rejected, $this->atStop, $this->stop] = ['request_plugin_failed', reset($texts), Stopped::broken($id, $e)];

                    return false;
                }
                $r = ['action' => 'pass', 'finds' => [], 'notice' => null];
            }
            foreach ($r['finds'] as $f) {
                $l->note(...$f);
            }
            $l->notice = $r['notice'] ?? $l->notice;
            if ($r['action'] === 'stop') {
                [$l->action, $l->rejected, $this->atStop, $this->stop] = ['stop', $r['code'], reset($texts), new Stopped($id, $r['code'], $r['message'], false)];

                return false;
            }
            $l->action = $l->action ?: 'continue';
            $l->skipped = $r['action'] === 'pass';
            foreach ($texts as $i => $text) {
                $o = $this->outlets[$i];
                if ($l->skipped) {
                    [$flow[$i], $o->held[$n]] = [$text, ''];
                    continue;
                }
                [$flow[$i], $o->held[$n], $far, $kinds] = self::letGo($text, $o->ended, $r['hold'], $r['masks'][$i] ?? []);
                $o->offset[$n] += $far;
                $l->masked += count($kinds);
                foreach (array_filter($kinds) as $c) {
                    $l->note($c, $c, 1);
                }
            }
        }
        foreach ($batch as $i) {
            $this->outlets[$i]->out .= $flow[$i];
            $this->outlets[$i]->closed = $this->outlets[$i]->closed || $this->outlets[$i]->ended;
        }

        return true;
    }

    // Chữ nằm ở đâu trong câu trả lời

    private function outlet(int $first, int $second = 0): int
    {
        foreach ($this->outlets as $i => $o) {
            if ($o->first === $first and $o->second === $second) {
                return $i;
            }
        }
        $n = count($this->outlets);
        $this->outlets[] = new Outlet($n, $first, $second, count($this->who));

        return $n;
    }

    private function add(int $i, string $text): void
    {
        $o = $this->outlets[$i];
        $o->pending .= $text;
        $o->received += Text::length($text);
        $text === '' || $o->closed = false;
    }

    private static function atIndex(Tree $t, int $i): int
    {
        $n = self::whole($t, 'index');

        return $n >= 0 ? $n : $i;
    }

    /**
     * @return Tree[]
     */
    private static function items(Tree $t, string $path): array
    {
        $l = $t->dig($path);

        return $l?->shape === Tree::LIST ? array_values($l->v) : [];
    }

    private static function plain(Tree $t, string $path): ?string
    {
        $v = $t->dig($path);

        return $v?->isText() ? $v->shown() : null;
    }

    private static function slot(int $outlet, string $path, string $text, bool $present = true): array
    {
        return ['outlet' => $outlet, 'path' => $path, 'text' => $text, 'present' => $present, 'upTo' => 0];
    }

    /**
     * Các đoạn chữ của một mục message trong câu trả lời Responses
     */
    private function messageSlots(Tree $item, int $place, string $prefix): array
    {
        $out = [];
        foreach ($item->words('type') === 'message' ? self::items($item, 'content') : [] as $k => $part) {
            $text = $part->words('type') === 'output_text' ? self::plain($part, 'text') : null;
            $text === null || $out[] = self::slot($this->outlet($place, $k), $prefix . '.content.' . $k . '.text', $text);
        }

        return $out;
    }

    private function geminiSlots(Tree $t): array
    {
        $out = [];
        foreach (self::items($t, 'candidates') as $j => $c) {
            $o = $this->outlet(self::atIndex($c, $j));
            foreach (self::items($c, 'content.parts') as $p => $part) {
                $text = $part->yes('thought') ? null : self::plain($part, 'text');
                $text === null || $out[] = self::slot($o, 'candidates.' . $j . '.content.parts.' . $p . '.text', $text);
            }
        }

        return $out;
    }

    private function answerSlots(Tree $t): array
    {
        $out = [];
        if ($this->ask->format === 'openai') {
            foreach (self::items($t, 'choices') as $j => $c) {
                $text = self::plain($c, 'message.content');
                $text === null || $out[] = self::slot($this->outlet(self::atIndex($c, $j)), 'choices.' . $j . '.message.content', $text);
            }
        } elseif ($this->ask->format === 'openai_responses') {
            foreach (self::items($t, 'output') as $i => $item) {
                array_push($out, ...$this->messageSlots($item, $i, 'output.' . $i));
            }
        } elseif ($this->ask->format === 'claude') {
            foreach (self::items($t, 'content') as $k => $part) {
                $text = $part->words('type') === 'text' ? self::plain($part, 'text') : null;
                $text === null || $out[] = self::slot($this->outlet($k), 'content.' . $k . '.text', $text);
            }
        } elseif ($this->ask->format === 'gemini') {
            return $this->geminiSlots($t);
        }

        return $out;
    }

    /**
     * Đặt chữ được đi vào chỗ nó đã lấy ra
     *
     * @return bool Có gì khác đi không
     */
    private function fill(Tree $t, array $slots): bool
    {
        $changed = false;
        $by = [];
        foreach ($slots as $s) {
            $by[$s['outlet']][] = $s;
        }
        foreach ($by as $i => $own) {
            $o = $this->outlets[$i];
            [$value, $o->out] = [$o->out, ''];
            $o->released .= $value;
            if (implode('', array_column($own, 'text')) === $value) {
                continue;
            }
            // Chỗ đầu tiên nhận hết khi chữ không còn như cũ
            foreach ($own as $n => $s) {
                $now = $n === 0 ? $value : '';
                if (($now === $s['text'] and $s['present']) or ($now === '' and !$s['present'])) {
                    continue;
                }
                $changed = self::plant($t, $s['path'], $now) || $changed;
            }
        }

        return $changed;
    }

    private static function plant(Tree $t, string $path, string $text): bool
    {
        try {
            $t->plant(Tree::dotted($path), Tree::ofText($text));
        } catch (Unfit) {
            // Chỗ này lấy từ chính câu trả lời nên luôn đặt được
        }

        return true;
    }

    /**
     * Đọc cả một câu trả lời
     *
     * @return string|null null khi bị dừng
     */
    public function all(string $body): ?string
    {
        try {
            $t = Tree::read($body);
        } catch (Unfit) {
            return $body;
        }
        $slots = $this->answerSlots($t);
        foreach ($slots as $s) {
            $this->add($s['outlet'], $s['text']);
            $this->outlets[$s['outlet']]->ended = true;
        }
        if (!$slots) {
            return $body;
        }

        return $this->look(array_values(array_unique(array_column($slots, 'outlet')))) ? ($this->fill($t, $slots) ? $t->write() : $body) : null;
    }

    // Luồng

    /**
     * Các đoạn chữ của một sự kiện
     *
     * @return array{0: array, 1: array, 2: int[], 3: bool} Chữ mới, chữ nhắc lại cả đoạn, các đoạn kết thúc ở đây, và mọi đoạn có kết thúc không
     */
    private function eventSlots(Tree $t, string $data): array
    {
        [$slots, $full, $ends] = [[], [], []];
        $kind = $t->words('type');
        if ($this->ask->format === 'openai') {
            $t->member('choices') !== null && $this->chunk = $data;
            foreach (self::items($t, 'choices') as $j => $c) {
                $o = $this->outlet(self::atIndex($c, $j));
                $f = $c->member('finish_reason');
                $done = $f !== null && !$f->isNull() && $f->shown() !== '';
                $text = self::plain($c, 'delta.content');
                if ($text !== null or ($done and $c->member('delta') !== null)) {
                    $text === null || $this->outlets[$o]->deltas = true;
                    $slots[] = self::slot($o, 'choices.' . $j . '.delta.content', $text ?? '', $text !== null);
                }
                $done && $ends[] = $o;
            }
        } elseif ($this->ask->format === 'openai_responses') {
            [$a, $b] = [self::whole($t, 'output_index'), self::whole($t, 'content_index')];
            $part = self::plain($t, 'part.text');
            $begin = function (string $path, string $text) use (&$slots, $a, $b, $t) {
                $o = $this->outlet($a, $b);
                [$this->outlets[$o]->deltas, $this->outlets[$o]->item] = [true, $t->words('item_id')];
                $slots[] = self::slot($o, $path, $text);
            };
            if ($kind === 'response.output_text.delta') {
                $begin('delta', $t->words('delta'));
            } elseif ($kind === 'response.content_part.added') {
                (string) $part === '' || $begin('part.text', $part);
            } elseif ($kind === 'response.output_text.done') {
                $full[] = self::slot($this->outlet($a, $b), 'text', $t->words('text'));
            } elseif ($kind === 'response.content_part.done') {
                $part === null || $full[] = self::slot($this->outlet($a, $b), 'part.text', $part);
            } elseif ($kind === 'response.output_item.done') {
                $full = $t->member('item') === null ? [] : $this->messageSlots($t->member('item'), $a, 'item');
            } elseif (in_array($kind, ['response.completed', 'response.incomplete', 'response.failed', 'response.done'], true)) {
                foreach (self::items($t, 'response.output') as $i => $item) {
                    array_push($full, ...$this->messageSlots($item, $i, 'response.output.' . $i));
                }

                return [$slots, $full, $ends, true];
            }
        } elseif ($this->ask->format === 'claude') {
            $at = max(self::whole($t, 'index'), 0);
            if ($kind === 'content_block_start' and self::plain($t, 'content_block.type') === 'text') {
                $o = $this->outlet($at);
                $this->outlets[$o]->deltas = true;
                $text = (string) self::plain($t, 'content_block.text');
                $text === '' || $slots[] = self::slot($o, 'content_block.text', $text);
            } elseif ($kind === 'content_block_delta' and self::plain($t, 'delta.type') === 'text_delta') {
                $o = $this->outlet($at);
                $this->outlets[$o]->deltas = true;
                $slots[] = self::slot($o, 'delta.text', (string) self::plain($t, 'delta.text'));
            } elseif ($kind === 'content_block_stop') {
                $ends = array_keys(array_filter($this->outlets, fn (Outlet $o) => $o->first === $at));
            }

            return [$slots, $full, $ends, $kind === 'message_delta' || $kind === 'message_stop'];
        } elseif ($this->ask->format === 'gemini') {
            $slots = $this->geminiSlots($t);
            foreach ($slots as $s) {
                $this->outlets[$s['outlet']]->deltas = true;
            }
            foreach (self::items($t, 'candidates') as $j => $c) {
                $c->words('finishReason') === '' || $ends[] = $this->outlet(self::atIndex($c, $j));
            }
        }

        return [$slots, $full, $ends, false];
    }

    private function allPass(): bool
    {
        return !array_filter($this->who, fn (Listener $l) => !$l->skipped);
    }

    /**
     * Một sự kiện mới cho phần chữ không sự kiện nào của nhà cung cấp chở
     */
    private function delta(Outlet $o, string $text): string
    {
        $data = fn (array $d) => 'data: ' . Field::encode($d) . "\n\n";
        if ($this->ask->format === 'openai') {
            $c = json_decode($this->chunk);

            return $data(['id' => $c->id ?? null, 'object' => 'chat.completion.chunk', 'created' => $c->created ?? null, 'model' => $c->model ?? null, 'choices' => [['index' => $o->first, 'delta' => ['content' => $text], 'finish_reason' => null]]]);
        }
        if ($this->ask->format === 'openai_responses') {
            return "event: response.output_text.delta\n" . $data(['type' => 'response.output_text.delta', 'item_id' => $o->item, 'output_index' => $o->first, 'content_index' => $o->second, 'delta' => $text]);
        }

        return $this->ask->format === 'claude'
            ? "event: content_block_delta\n" . $data(['type' => 'content_block_delta', 'index' => $o->first, 'delta' => ['type' => 'text_delta', 'text' => $text]])
            : $data(['candidates' => [['index' => $o->first, 'content' => ['role' => 'model', 'parts' => [['text' => $text]]]]]]);
    }

    private function freeText(): string
    {
        $said = '';
        foreach ($this->outlets as $o) {
            if ($o->out !== '') {
                [$text, $o->out] = [$o->out, ''];
                $o->released .= $text;
                $o->deltas && $said .= $this->delta($o, $text);
            }
        }

        return $said;
    }

    private function isReady(array $w): bool
    {
        foreach ($w['slots'] as $s) {
            if ($this->outlets[$s['outlet']]->fed < $s['upTo']) {
                return false;
            }
        }
        foreach ($w['after'] as $i => $n) {
            if ($n > 0 and ($this->outlets[$i]->fed < $n or $this->outlets[$i]->isHolding())) {
                return false;
            }
        }

        return true;
    }

    /**
     * Cho đi các sự kiện đã có đủ chữ
     */
    private function drain(bool $every): string
    {
        $said = '';
        while ($this->queue and ($every or $this->isReady($this->queue[0]))) {
            $w = array_shift($this->queue);
            $w['slots'] || $said .= $this->freeText();
            if ($w['data'] === '') {
                $said .= $w['raw'];
                continue;
            }
            $t = Tree::read($w['data']);
            $changed = $this->fill($t, $w['slots']);
            foreach ($w['full'] as $f) {
                $own = $this->outlets[$f['outlet']]->released;
                $changed = ($own !== $f['text'] && self::plant($t, $f['path'], $own)) || $changed;
            }
            $said .= $changed ? implode('', array_map(fn (string $line) => ($line === '' ? 'data: ' . $t->write() : $line) . "\n", $w['lines'])) . "\n" : $w['raw'];
        }

        return $said;
    }

    /**
     * Nhận một sự kiện
     *
     * @return bool false khi câu trả lời dừng ở đây
     */
    private function take(string $block, string &$said): bool
    {
        $w = ['raw' => $block, 'lines' => [], 'data' => '', 'slots' => [], 'full' => [], 'after' => []];
        [$any, $data] = [false, []];
        foreach (explode("\n", rtrim($block)) as $line) {
            $l = str_ends_with($line, "\r") ? substr($line, 0, -1) : $line;
            if ($l === '') {
                continue;
            }
            if (str_starts_with($l, 'data:')) {
                $data || $w['lines'][] = '';
                $data[] = substr($l, str_starts_with($l, 'data: ') ? 6 : 5);
                continue;
            }
            $any = $any || $l[0] !== ':';
            $w['lines'][] = $l;
        }
        if (!$data and !$any) {
            $said .= $block;

            return true;
        }
        $text = implode("\n", $data);
        $over = $text === '[DONE]';
        $ends = [];
        try {
            $t = $over ? null : Tree::read($text);
        } catch (Unfit) {
            $t = null;
        }
        if ($t !== null) {
            if ($this->ask->format === 'claude' and $t->words('type') === 'ping') {
                $said .= $block;

                return true;
            }
            $w['data'] = $text;
            [$w['slots'], $w['full'], $ends, $over] = $this->eventSlots($t, $text);
        }
        foreach ($w['slots'] as $n => $s) {
            $this->add($s['outlet'], $s['text']);
            $w['slots'][$n]['upTo'] = $this->outlets[$s['outlet']]->received;
        }
        foreach ($w['full'] as $f) {
            $o = $this->outlets[$f['outlet']];
            $o->received === 0 && !$o->closed && $this->add($f['outlet'], $f['text']);
            $o->ended = true;
        }
        foreach ($ends as $i) {
            $this->outlets[$i]->ended = true;
        }
        $passed = $this->allPass();
        $batch = [];
        foreach ($this->outlets as $i => $o) {
            $o->ended = $o->ended || $over;
            $new = $o->pending !== '';
            if (($o->ended and (!$o->closed or $new)) or ($new and ($passed or $o->fed === 0 or $o->received - $o->fed >= self::LOOK_EVERY or !$w['slots']))) {
                $batch[] = $i;
            }
        }
        if ($batch and !$this->look($batch)) {
            return false;
        }
        if (!$passed and $this->allPass()) {
            $rest = array_keys(array_filter($this->outlets, fn (Outlet $o) => $o->pending !== '' || $o->isHolding()));
            $rest && $this->look($rest);
        }
        $w['slots'] || $w['after'] = array_map(fn (Outlet $o) => $o->received, $this->outlets);
        $this->queue[] = $w;
        $said .= $this->drain(false);
        if ($this->allPass() and !array_filter($this->who, fn (Listener $l) => $l->masked > 0)) {
            $said .= $this->drain(true) . $this->freeText();
            $this->passing = true;
        }

        return true;
    }

    /**
     * Cho một mẩu của luồng đi qua. Khi bị dừng thì bên gọi nhận một câu báo lỗi rồi không nhận gì nữa
     */
    public function flow(string $chunk, bool $done, string $way, string $rid): string
    {
        if ($this->passing) {
            return $chunk;
        }
        if ($this->halted) {
            return '';
        }
        $this->buffer .= $chunk;
        [$said, $fine] = ['', true];
        while ($fine and !$this->passing and preg_match('/\n\r?\n/', $this->buffer, $m, PREG_OFFSET_CAPTURE)) {
            $end = $m[0][1] + strlen($m[0][0]);
            $block = substr($this->buffer, 0, $end);
            $this->buffer = substr($this->buffer, $end);
            $fine = $this->take($block, $said);
        }
        if ($fine and $done and !$this->passing) {
            $last = [];
            foreach ($this->outlets as $i => $o) {
                $o->ended = true;
                (!$o->closed || $o->pending !== '') && $last[] = $i;
            }
            $fine = !$last || $this->look($last);
            $fine && $said .= $this->drain(true) . $this->freeText();
        }
        if ($fine and ($done or $this->passing)) {
            $said .= $this->buffer;
            $this->buffer = '';
        }
        if (!$fine) {
            $this->halted = true;
            $told = $this->stop->answer($way, true, $rid);
            $said .= $way === Ask::CLAUDE ? "event: error\ndata: " . $told . "\n\n" : 'data: ' . $told . "\n\ndata: [DONE]\n\n";
        }

        return $said;
    }

    /**
     * Những gì từng plugin đã làm với câu trả lời
     *
     * @return array<int, array{0: array, 1: ?array}>
     */
    public function report(): array
    {
        $out = [];
        foreach ($this->who as $l) {
            if ($l->action === '') {
                continue;
            }
            $what = $l->masked > 0 ? ['masked' => $l->masked] : [];
            if ($l->finds) {
                $sums = [];
                foreach ($l->finds as [, $category, $n]) {
                    $sums['c' . $category] = ['', $category, ($sums['c' . $category][2] ?? 0) + $n];
                }
                $what['findings'] = Worker::told(array_values($sums), false);
            }
            $l->rejected === '' || $what['rejected'] = ['code' => $l->rejected];
            $entry = $what ? $l->worker->entry('reply', $what + ($l->notice ? ['notice' => $l->notice] : [])) : null;
            $out[] = [$l->worker->step('reply', $l->action, '', $l->masked, $l->finds, 0, $l->trouble), $entry];
        }

        return $out;
    }
}
