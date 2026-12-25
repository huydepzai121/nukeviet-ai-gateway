-- Nâng cấp AI Gateway 5.0.03 lên 5.0.04 (danh mục nhà cung cấp). Upstream đang có giữ nguyên cách chạy.
-- Chạy trước khi chép mã mới lên site. Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
ALTER TABLE nv5_aigateway_upstreams ADD catalog varchar(40) NOT NULL DEFAULT '' COMMENT 'Mã trong danh mục nhà cung cấp, trống là tự khai báo' AFTER provider;
