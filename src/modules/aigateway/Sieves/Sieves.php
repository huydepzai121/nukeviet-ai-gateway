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

use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Field;

/**
 * Các plugin xét một yêu cầu, và những gì chúng đã làm
 */
final class Sieves
{
    /** @var Worker[] */
    public array $all = [];
    /** Kể lại cho quản trị */
    public array $steps = [];
    /** Phần chủ của khóa đọc được */
    public array $record = [];
    public ?Ear $ear = null;

    /**
     * Plugin đã gỡ hoặc đang tắt thì bỏ qua. Plugin còn đó mà không đọc được thì chặn mọi yêu cầu nó phải xét
     *
     * @param Sieve[] $list
     */
    public function __construct(Core $core, array $list)
    {
        foreach ($list as $s) {
            $f = $s->enabled ? Strainer::find($core, $s->plugin) : null;
            if ($f !== null and $f->hooks !== [] and ($s->scope === null or $f->scope() !== null)) {
                $this->all[] = new Worker($s, $f);
            }
        }
    }

    public static function live(Core $core): self
    {
        return new self($core, Sieve::all($core));
    }

    /**
     * Các mục xét yêu cầu ở giai đoạn này theo thứ tự: mục cho mọi yêu cầu, mục của nhóm, rồi mục mà kênh gọi thêm
     *
     * @return Worker[]
     */
    public function inScope(Sift $ask): array
    {
        $out = [];
        foreach (range(0, 2) as $round) {
            $turns = array_keys($this->all);
            if ($round === 2) {
                $turns = [];
                foreach ($ask->bound as $id) {
                    foreach ($this->all as $i => $w) {
                        $w->sieve->id === $id && $w->sieve->scope === null && $turns[] = $i;
                    }
                }
            }
            foreach ($turns as $i) {
                $w = $this->all[$i];
                $s = $w->sieve;
                if (isset($out[$i]) or !$w->works($ask->stage)) {
                    continue;
                }
                if ($s->scope !== null) {
                    $here = $round === 0 && Fit::covers($s->scope, $ask->model, $ask->base, $ask->channelType) && Fit::covers($w->ownScope, $ask->model, $ask->base, $ask->channelType);
                } else {
                    $here = ($round === 2 || ($round === 0 ? $s->global : $ask->group !== '' && in_array($ask->group, $s->groups, true))) && Fit::model($s->models, $ask->model, $ask->base);
                }
                $here && $out[$i] = $w;
            }
        }

        return array_values($out);
    }

    /**
     * Chạy một giai đoạn, sửa thẳng vào thân và header của $ask. Dừng ở lời từ chối đầu tiên, hoặc khi hỏng một plugin không được bỏ qua
     *
     * @return string Mức suy nghĩ mà plugin chọn, rỗng khi không đổi
     * @throws Stopped
     */
    public function run(Sift $ask): string
    {
        $effort = '';
        [$body, $heads] = [$ask->body, $ask->heads];
        foreach ($this->inScope($ask) as $w) {
            if ($ask->stage === 'ingress') {
                if ($ask->late and $w->ran) {
                    continue;
                }
                $ask->late || $w->ran = true;
            }
            $began = hrtime(true);
            $ms = fn () => intdiv(hrtime(true) - $began, 1000000);
            try {
                $k = $w->work($ask);
            } catch (Mishap $e) {
                $this->steps[] = $w->step($ask->stage, 'fail', '', 0, [], $ms(), $e);
                if ($w->optional) {
                    continue;
                }
                $this->record[] = $w->entry($ask->stage, ['rejected' => ['code' => 'request_plugin_failed']]);
                [$ask->body, $ask->heads] = [$body, $heads];
                throw Stopped::broken($w->sieve->id, $e);
            }
            $k['record'] && $this->record[] = $w->entry($ask->stage, $k['record']);
            if ($k['refuse'] !== null) {
                $this->steps[] = $w->step($ask->stage, 'reject', $k['rule'], 0, $k['finds'], $ms());
                [$ask->body, $ask->heads] = [$body, $heads];
                throw new Stopped($w->sieve->id, $k['refuse'][0], $k['refuse'][1], false);
            }
            $this->steps[] = $w->step($ask->stage, 'continue', '', $k['effects'], $k['finds'], $ms());
            $ask->body = $k['body'];
            $ask->heads = [...$ask->heads, ...$k['heads']];
            $effort = $k['effort'] ?: $effort;
        }

        return $effort;
    }

    /**
     * Phần mà chủ của khóa đọc được, giữ cho ngắn
     */
    public function publicRecord(): array
    {
        $kept = [];
        $size = 40;
        foreach ($this->record as $r) {
            $n = strlen(Field::encode($r));
            if (count($kept) >= 32 or $size + $n >= 8192) {
                break;
            }
            $size += $n + 1;
            $kept[] = $r;
        }
        $left = count($this->record) - count($kept);

        return $left > 0 ? [...$kept, ['truncated' => $left]] : $kept;
    }

    /**
     * Hai phần kể lại cho mục nhật ký: của quản trị (không kèm lời báo lỗi) và của chủ khóa
     *
     * @return array{0: array, 1: array}
     */
    public function logFields(): array
    {
        $this->closeEar();
        if (!$this->steps) {
            return [[], []];
        }

        return [['request_plugins' => array_map(fn (array $s) => array_diff_key($s, ['error' => 1]), $this->steps)], $this->record ? ['request_plugins' => $this->publicRecord()] : []];
    }

    /**
     * Cho các mục đọc câu trả lời của yêu cầu này bắt đầu nghe
     */
    public function listen(Sift $ask, bool $stream): bool
    {
        $this->closeEar();
        $who = array_values(array_filter($this->inScope($ask), fn (Worker $w) => !$w->isDeaf()));
        $this->ear = $who ? new Ear($ask, $stream, $who) : null;

        return $who !== [];
    }

    /**
     * Ghi lại những gì các mục nghe câu trả lời đã làm
     */
    public function closeEar(): void
    {
        foreach ($this->ear?->report() ?? [] as [$step, $entry]) {
            $this->steps[] = $step;
            $entry === null || $this->record[] = $entry;
        }
        $this->ear = null;
    }
}
