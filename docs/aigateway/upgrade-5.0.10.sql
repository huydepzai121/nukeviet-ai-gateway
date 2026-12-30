-- Nâng cấp AI Gateway 5.0.09 lên 5.0.10 (quản lý người dùng, xếp hạng, sân chơi, thông tin hệ thống).
-- Chép mã mới rồi chạy tệp này. Tệp chỉ chạy được một lần.
-- Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
SET NAMES utf8mb4;

CREATE TABLE nv5_aigateway_nodes (
 node_name varchar(100) NOT NULL,
 info text NOT NULL COMMENT 'JSON, tình trạng máy tự báo',
 started_at int(11) unsigned NOT NULL DEFAULT '0',
 last_seen_at int(11) unsigned NOT NULL DEFAULT '0',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (node_name)
) ENGINE=InnoDB;

-- Mã truy cập của console giờ được ký, không lưu vào CSDL nữa
ALTER TABLE nv5_aigateway_sessions DROP KEY access_hash, DROP COLUMN access_hash, DROP COLUMN access_expires_at;
