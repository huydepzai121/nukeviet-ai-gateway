<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Relay;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}


/**
 * Giá của một model. Tỷ lệ 1 là 2 USD cho 1 triệu token đầu vào, các phần khác so với đầu vào
 */
final class Price
{
    public const QUOTA_PER_UNIT = 500000;
    /** Ghi vào cache tốn hơn đầu vào bao nhiêu, và giữ lâu ở đó tốn thêm bao nhiêu */
    public const CACHE_WRITE = 1.25;
    public const LONG_WRITE = 1.6;

    /**
     * @param float  $perCall USD mỗi lượt gọi, -1 là tính theo token
     * @param string $kind    Loại endpoint ngoài chat: image, tts, stt, video, web
     * @param float  $unit    USD mỗi ảnh, phút âm thanh, giây video
     */
    public function __construct(public float $perCall, public float $model, public float $completion, public float $cache, public float $write, public string $kind = '', public float $unit = 0.0)
    {
    }

    /**
     * Giá dùng cho model chưa có giá khi site bật chế độ tự dùng
     */
    public static function unknown(): self
    {
        return new self(-1.0, 37.5, 1.0, 1.0, self::CACHE_WRITE);
    }

    private static function tableName(string $model): string
    {
        return str_starts_with($model, 'gpt-4o-gizmo') ? 'gpt-4o-gizmo-*' : (str_starts_with($model, 'gpt-4-gizmo') ? 'gpt-4-gizmo-*' : $model);
    }

    /**
     * Giá trong bảng đi kèm, null khi không có
     */
    public static function builtin(string $model): ?self
    {
        $name = self::tableName($model);
        $perCall = RatioTable::MODEL_PRICES[$name] ?? null;
        $ratio = RatioTable::MODEL_RATIOS[$name] ?? null;
        if ($perCall === null and $ratio === null) {
            return null;
        }

        return new self((float) ($perCall ?? -1), (float) ($ratio ?? 0), self::completionRatio($name), (float) (RatioTable::CACHE_RATIOS[$name] ?? 1), self::CACHE_WRITE);
    }

    /**
     * Đúng những gì bảng đi kèm ghi cho model này: giá mỗi lượt, đầu vào, đầu ra, đọc và ghi cache, -1 với phần để theo quy tắc
     *
     * @return float[]|null
     */
    public static function entry(string $model): ?array
    {
        $perCall = RatioTable::MODEL_PRICES[$model] ?? null;
        $ratio = RatioTable::MODEL_RATIOS[$model] ?? null;
        if ($perCall === null and $ratio === null) {
            return null;
        }
        $out = match ($model) {
            'gpt-4-gizmo-*', 'gpt-4-all' => 2.0,
            'gpt-4o-gizmo-*' => 3.0,
            'gpt-image-1' => 8.0,
            default => -1.0
        };

        return [(float) ($perCall ?? -1), (float) ($ratio ?? -1), $out, (float) (RatioTable::CACHE_RATIOS[$model] ?? -1), (float) (RatioTable::WRITE_RATIOS[$model] ?? -1)];
    }

    /**
     * Tỷ lệ theo quy tắc cho model không khai riêng: đầu ra, đọc cache, ghi cache
     *
     * @return float[]
     */
    public static function usual(string $model): array
    {
        $name = self::tableName($model);

        return [self::completionRatio($name), (float) (RatioTable::CACHE_RATIOS[$name] ?? 1), self::CACHE_WRITE];
    }

    /**
     * Giá đầu ra so với đầu vào theo họ model
     */
    private static function completionRatio(string $m): float
    {
        $starts = fn (string ...$list) => Intent::startsAny($m, $list);

        return match (true) {
            $m === 'gpt-4o-gizmo-*' => 3.0,
            $m === 'gpt-image-1' => 8.0,
            str_ends_with($m, '-all'), str_ends_with($m, '-gizmo-*') => 2.0,
            $m === 'chatgpt-4o-latest', $m === 'gpt-4o-2024-05-13' => 3.0,
            $starts('gpt-4o-mini-tts') => 20.0,
            $starts('gpt-4o') => 4.0,
            $starts('gpt-5') => !str_contains($m, '.') ? 8.0 : ($starts('gpt-5.4-nano') ? 6.25 : 6.0),
            $starts('gpt-4-turbo'), str_ends_with($m, 'gpt-4-1106'), str_ends_with($m, 'gpt-4-1105') => 3.0,
            $starts('gpt-') => 2.0,
            $starts('o1', 'o3') => 4.0,
            str_contains($m, 'claude-3'), str_contains($m, 'claude-sonnet-4'), str_contains($m, 'claude-opus-4'), str_contains($m, 'claude-haiku-4') => 5.0,
            $starts('mistral-') => 3.0,
            $starts('gemini-2.5-pro') => 8.0,
            $starts('gemini-2.5-flash-preview') => 3.5 / 0.15,
            $starts('gemini-2.5-flash-lite') => 4.0,
            $starts('gemini-2.5-flash', 'gemini-robotics-er-1.5') => 2.5 / 0.3,
            $starts('gemini-3-pro-image') => 60.0,
            $starts('gemini-3-pro') => 6.0,
            $starts('gemini-') => 4.0,
            $m === 'command-r' => 3.0,
            $m === 'command-r-plus' => 5.0,
            $starts('command') => 4.0,
            $m === 'llama2-70b-4096' => 0.8 / 0.64,
            $m === 'llama3-8b-8192' => 2.0,
            $m === 'llama3-70b-8192' => 0.79 / 0.59,
            $starts('ERNIE-Speed-', 'ERNIE-Lite-', 'ERNIE-Character', 'ERNIE-Functions') => 2.0,
            default => 1.0
        };
    }

    /**
     * Số quota phải trả: làm tròn gần nhất, có dùng thì tối thiểu là 1
     *
     * @param float $factor Hệ số của nhóm
     */
    public function quota(Usage $u, float $factor = 1.0): int
    {
        if ($this->perCall >= 0) {
            return (int) ($this->perCall * $factor * self::QUOTA_PER_UNIT + 0.5);
        }
        $ratio = $this->model * $factor;
        if ($u->prompt + $u->completion === 0 or $ratio == 0.0) {
            return 0;
        }
        $cached = min($u->cached, $u->prompt);
        // Nhà cung cấp có thể tính cùng số token vào cả phần đọc và phần ghi, nên phần còn lại không bao giờ dưới 0
        $long = min($u->writtenLong, $u->written);
        $input = max($u->prompt - $cached - $u->written, 0) + $cached * $this->cache + (($u->written - $long) + $long * self::LONG_WRITE) * $this->write;

        return max((int) (($input + $u->completion * $this->completion) * $ratio + 0.5), 1);
    }

    /**
     * Số quota giữ trước cho một yêu cầu: phần đầu vào nhân hệ số trong cài đặt, hoặc giá một lượt gọi
     */
    public function estimate(int $prompt, float $factor, float $margin): int
    {
        return $this->perCall >= 0 ? (int) ($this->perCall * $factor * self::QUOTA_PER_UNIT + 0.5) : (int) ($prompt * $margin * $this->model * $factor);
    }

    /**
     * Giá theo khuôn của lõi cũ (combo, ảnh, giọng nói, video): USD cho 1 triệu token và mỗi đơn vị
     */
    public function row(string $model): array
    {
        $input = max($this->model, 0) * 2;

        return [
            'model' => $model, 'title' => $model, 'kind' => $this->kind, 'vendor' => '', 'add_time' => 0, 'context_window' => 0, 'is_public' => 1, 'status' => 1,
            'price_input' => $input, 'price_output' => $input * $this->completion, 'price_cache_read' => $input * $this->cache, 'price_cache_write' => $input * $this->write,
            'price_unit' => $this->unit > 0 ? $this->unit : max($this->perCall, 0), 'per_call' => $this->perCall
        ];
    }
}
