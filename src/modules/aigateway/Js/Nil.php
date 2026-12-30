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
 * Các giá trị của JavaScript mà PHP không có sẵn. `undefined` là null của PHP
 */
enum Nil
{
    /** null của JavaScript */
    case Null;
    /** Chỗ trống của mảng, biến chưa khởi tạo, hoặc phần sau `?.` bị bỏ qua */
    case Unset;
}
