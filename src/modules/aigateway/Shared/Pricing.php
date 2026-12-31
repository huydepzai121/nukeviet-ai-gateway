<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Relay\Core;
use NukeViet\Module\aigateway\Relay\Price;

/**
 * Giá theo khuôn của phần Gateway: USD cho 1 triệu token và cho mỗi đơn vị. Nguồn giá là Relay\Prices
 */
class Pricing
{
    /**
     * Tên này có giá của riêng nó, không tính giá tìm theo tiền tố
     */
    public static function named(Core $core, string $model): bool
    {
        return isset($core->prices->own()[$model]) || Price::builtin($model) !== null;
    }

    /**
     * @param string|null $kind Rỗng là chat và embeddings, image|tts|stt|video|web là endpoint ngoài chat, null là loại nào cũng được
     */
    public static function find(Core $core, string $model, ?string $kind = ''): ?array
    {
        $price = $core->prices->find($model);
        $row = $price === null ? null : $price->row($model);

        return $row !== null && self::usable($row, $kind) ? $row : null;
    }

    /**
     * Model có bán được qua loại endpoint này không. Mỗi loại tính tiền một kiểu nên gọi nhầm endpoint
     * có thể thành miễn phí. Model chat dùng cho ảnh, giọng nói phải có giá token hoặc giá mỗi đơn vị.
     */
    private static function usable(array $row, ?string $kind): bool
    {
        if ($kind === null or $row['kind'] === $kind) {
            return true;
        }
        if ($kind === '' or $row['kind'] !== '') {
            return false;
        }

        return $row['price_unit'] > 0 or (in_array($kind, ['image', 'tts', 'stt'], true) and $row['price_input'] + $row['price_output'] > 0);
    }

    /**
     * Chi phí USD của một request, chưa nhân hệ số nhóm
     *
     * @param array|null $price Xem Price::row
     * @param array      $usage input, output, cache_write, cache_read, units (số ảnh, phút, giây hoặc lượt gọi)
     */
    public static function costUsd(?array $price, array $usage): float
    {
        if (empty($price)) {
            return 0.0;
        }
        $units = (float) ($usage['units'] ?? 0);
        if ($units == 0.0 and ($price['per_call'] ?? -1) >= 0) {
            return (float) $price['per_call'];
        }

        return (
            ($usage['input'] ?? 0) * (float) $price['price_input'] +
            ($usage['output'] ?? 0) * (float) $price['price_output'] +
            ($usage['cache_write'] ?? 0) * (float) $price['price_cache_write'] +
            ($usage['cache_read'] ?? 0) * (float) $price['price_cache_read']
        ) / 1000000 + $units * (float) $price['price_unit'];
    }
}
