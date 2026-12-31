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


/**
 * Theo dõi danh sách model ở nhà cung cấp: cột settings của kênh viết như New API
 */
final class Watch
{
    private const NAMES = [
        'on' => 'upstream_model_update_check_enabled', 'sync' => 'upstream_model_update_auto_sync_enabled', 'checked' => 'upstream_model_update_last_check_time',
        'found' => 'upstream_model_update_last_detected_models', 'gone' => 'upstream_model_update_last_removed_models', 'ignored' => 'upstream_model_update_ignored_models'
    ];

    public bool $on = false;
    public bool $sync = false;
    public int $checked = 0;
    /** @var string[] Model nhà cung cấp có mà kênh chưa có */
    public array $found = [];
    /** @var string[] Model kênh có mà nhà cung cấp không còn */
    public array $gone = [];
    /** @var string[] */
    public array $ignored = [];

    public static function read(string $text): self
    {
        $w = new self();
        $v = json_decode($text, true);
        foreach (is_array($v) ? self::NAMES : [] as $own => $name) {
            if (gettype($v[$name] ?? null) === gettype($w->{$own})) {
                $w->{$own} = is_array($v[$name]) ? array_values(array_filter($v[$name], 'is_string')) : $v[$name];
            }
        }

        return $w;
    }

    /**
     * Phần trống được bỏ đi như New API
     */
    public function text(): string
    {
        $out = [];
        foreach (self::NAMES as $own => $name) {
            if ($this->{$own}) {
                $out[$name] = $this->{$own};
            }
        }

        return $out ? Reply::encode($out) : '';
    }

    /**
     * Phần mà biểu mẫu của kênh được đổi. Kết quả các lần kiểm tra giữ nguyên, trừ khi ngừng theo dõi
     */
    public static function edited(string $sent, string $old): string
    {
        $was = self::read($old);
        $w = self::read($sent);
        $w->ignored = self::tidy($w->ignored);
        $w->sync = $w->on && $w->sync;
        $w->checked = $was->checked;
        $w->gone = $was->gone;
        $w->found = $w->on ? $was->found : [];

        return $w->text();
    }

    /**
     * @return string[]
     */
    public static function tidy(array $list): array
    {
        return array_values(array_unique(array_filter(array_map('trim', $list), 'strlen')));
    }

    /**
     * Luật là một tên, hoặc một biểu thức sau regex: hay re:. Biểu thức hỏng thì không khớp gì
     */
    private static function fits(string $rule, string $name): bool
    {
        if (!preg_match('/^(regex:|re:)(.*)$/s', $rule, $m)) {
            return $rule === $name;
        }
        $body = $m[1] === 'regex:' ? trim($m[2]) : $m[2];

        return $body !== '' && @preg_match("\x01" . str_replace("\x01", '', $body) . "\x01u", $name) === 1;
    }

    /**
     * So danh sách của kênh với của nhà cung cấp
     *
     * @param array<string, string> $mapping Bảng đổi tên của kênh
     * @return array{0: string[], 1: string[]} Tên nên thêm và tên không còn
     */
    public static function changes(array $have, array $there, array $ignored, array $mapping): array
    {
        $there = self::tidy($there);
        $have = self::tidy($have);
        $from = $to = [];
        foreach ($mapping as $k => $v) {
            if (is_string($v) and trim((string) $k) !== '' and trim($v) !== '') {
                $from[] = trim((string) $k);
                $to[] = trim($v);
            }
        }
        $skipped = fn (string $n) => (bool) array_filter(self::tidy($ignored), fn ($rule) => self::fits($rule, $n));
        // Tên có dấu * ở cuối đã gồm mọi tên bắt đầu như vậy
        $known = fn (string $n) => \NukeViet\Module\aigateway\Relay\Channel::matches(implode(',', $have), $n);
        $add = array_filter($there, fn ($n) => !$known($n) && !in_array($n, $to, true) && !$skipped($n));
        // Tên được đổi là tên của riêng kênh, nhà cung cấp không cần biết
        $gone = array_filter($have, fn ($n) => !str_ends_with($n, '*') && !in_array($n, $from, true) && !in_array($n, $there, true));

        return [array_values($add), array_values($gone)];
    }
}
