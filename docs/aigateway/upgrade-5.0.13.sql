-- Nâng cấp AI Gateway 5.0.12 lên 5.0.13 (token truy cập, cài đặt hệ thống, tiến trình chạy nền).
-- Chép mã mới rồi chạy tệp này. Tệp chỉ chạy được một lần.
-- Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
SET NAMES utf8mb4;

-- Token truy cập cho script gọi API của console
CREATE TABLE nv5_aigateway_access_tokens (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 userid mediumint(8) unsigned NOT NULL,
 name varchar(64) NOT NULL DEFAULT '',
 token_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 của token',
 token_hint varchar(8) NOT NULL DEFAULT '' COMMENT '4 ký tự cuối',
 scopes varchar(2048) NOT NULL DEFAULT '[]' COMMENT 'Các quyền, JSON',
 expires_at int(11) unsigned NOT NULL DEFAULT '0' COMMENT '0 là không hết hạn',
 last_used_at int(11) unsigned NOT NULL DEFAULT '0',
 last_used_ip varchar(64) NOT NULL DEFAULT '',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY token_hash (token_hash),
 KEY userid (userid)
) ENGINE=InnoDB;

INSERT INTO nv5_aigateway_options (name, value) VALUES ('kept.mail_stand_in', '');

-- Việc nền chạy mỗi phút bằng tiến trình tự động của NukeViet. Site không dùng tiếng Việt thì đổi vi_cron_name theo ngôn ngữ của site
INSERT INTO nv5_cronjobs (start_time, inter_val, run_file, run_func, params, del, is_sys, act, vi_cron_name)
 VALUES (UNIX_TIMESTAMP(), 1, 'aigateway_tasks.php', 'cron_aigateway_tasks', '', 0, 0, 1, 'AI Gateway: việc nền');

-- Tùy chọn nâng cao của kênh
ALTER TABLE nv5_aigateway_channels
 ADD COLUMN param_override text NULL AFTER openai_organization,
 ADD COLUMN header_override text NULL AFTER param_override,
 ADD COLUMN status_code_mapping text NULL AFTER header_override;
