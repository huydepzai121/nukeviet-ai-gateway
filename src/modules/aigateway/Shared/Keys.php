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

/**
 * Khóa có được gọi model này không, theo danh sách model ghi trong khóa
 */
class Keys
{
    /**
     * Danh sách model được phép (mỗi dòng một tên, hỗ trợ dấu * ở cuối)
     */
    public static function modelAllowed(string $allowed, string $model): bool
    {
        $allowed = trim($allowed);
        if ($allowed === '') {
            return true;
        }
        foreach (preg_split('/[\r\n,]+/', $allowed) as $pattern) {
            $pattern = trim($pattern);
            if ($pattern === '') {
                continue;
            }
            if ($pattern === '*' or $pattern === $model) {
                return true;
            }
            if (str_ends_with($pattern, '*') and str_starts_with($model, substr($pattern, 0, -1))) {
                return true;
            }
        }

        return false;
    }
}
