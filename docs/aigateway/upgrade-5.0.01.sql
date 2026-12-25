-- Nâng cấp AI Gateway 5.0.00 lên 5.0.01 (combo model, nghỉ tăng dần khi bị giới hạn tốc độ).
-- Chạy trước khi chép mã mới lên site. Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
CREATE TABLE nv5_aigateway_combos (
 id smallint(5) unsigned NOT NULL AUTO_INCREMENT,
 name varchar(150) NOT NULL DEFAULT '' COMMENT 'Tên model khách gọi',
 title varchar(190) NOT NULL DEFAULT '',
 strategy varchar(20) NOT NULL DEFAULT 'fallback' COMMENT 'fallback|round-robin|fusion',
 models text NOT NULL COMMENT 'Mỗi dòng một model hoặc tên combo khác',
 judge_model varchar(150) NOT NULL DEFAULT '' COMMENT 'Giám khảo của fusion, trống là model đầu tiên',
 rr_seq int(11) unsigned NOT NULL DEFAULT '0' COMMENT 'Bộ đếm xoay vòng',
 is_public tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT 'Hiện trong /v1/models',
 status tinyint(1) unsigned NOT NULL DEFAULT '1',
 weight smallint(5) unsigned NOT NULL DEFAULT '0',
 add_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY name (name)
) ENGINE=InnoDB;
ALTER TABLE nv5_aigateway_upstreams ADD backoff_level tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT 'Mức nghỉ tăng dần khi bị giới hạn tốc độ' AFTER cooldown_until;
ALTER TABLE nv5_aigateway_logs ADD combo varchar(150) NOT NULL DEFAULT '' COMMENT 'Tên combo khách đã gọi' AFTER model;
INSERT INTO nv5_aigateway_config (config_name, config_value) VALUES ('combo_sticky_limit', '1');
