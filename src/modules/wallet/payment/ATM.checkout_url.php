<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2018-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet/module-wallet Module wallet 4.6.00, chỉnh cho NukeViet 5
 */

if (!defined('NV_IS_MOD_WALLET')) {
    exit('Stop!!!');
}

/*
 * Quy trình thanh toán ATM:
 * - Người dùng chọn hình thức nạp, thanh toán
 * - Người dùng xem hướng dẫn và ấn nút tiếp tục
 * - Người dùng điền thông tin (nếu nạp tiền), trong trang điền thông tin có các thông tin về ATM
 * - Thông báo để người dùng đến để nộp tiền và kết thúc
 * - Tự quay về phần lịch sử giao dịch
 */

$checksum_str = $post['transaction_code'] . $post['money_net'] . $post['money_unit'] . $post['transaction_info'] . $post['tokenkey'];
$checksum = hash('sha256', $checksum_str);

// Tạo URL để chuyển ngay về phần complete
$url = $post['ReturnURL'];
$url .= '&code=' . $post['transaction_code'] . '&money=' . $post['money_net'] . '&unit=' . $post['money_unit'] . '&info=' . urlencode($post['transaction_info']) . '&checksum=' . $checksum;
