-- Nâng cấp AI Gateway 5.0.11 lên 5.0.12 (plugin tác vụ, video, Midjourney, xử lý yêu cầu, io.net, thông báo).
-- Chép mã mới rồi chạy tệp này. Tệp chỉ chạy được một lần.
-- Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
SET NAMES utf8mb4;

-- Tác vụ chạy nền ở nhà cung cấp: video, ảnh, nhạc
CREATE TABLE nv5_aigateway_tasks (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 task_id varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Mã đưa cho người gọi',
 upstream_id varchar(500) NOT NULL DEFAULT '' COMMENT 'Mã của nhà cung cấp',
 platform varchar(50) NOT NULL DEFAULT '' COMMENT 'Mã plugin, hoặc loại kênh khi cổng tự làm',
 userid mediumint(8) unsigned NOT NULL,
 grp varchar(64) NOT NULL DEFAULT '',
 channel_id int(11) unsigned NOT NULL DEFAULT '0',
 quota bigint(20) NOT NULL DEFAULT '0' COMMENT '500000 là 1 USD',
 action varchar(100) NOT NULL DEFAULT '',
 status varchar(20) NOT NULL DEFAULT 'NOT_START',
 fail_reason text NOT NULL,
 result_url text NOT NULL,
 submit_time int(11) unsigned NOT NULL DEFAULT '0',
 start_time int(11) unsigned NOT NULL DEFAULT '0',
 finish_time int(11) unsigned NOT NULL DEFAULT '0',
 progress varchar(30) NOT NULL DEFAULT '0%',
 input text NOT NULL,
 origin_model varchar(190) NOT NULL DEFAULT '',
 upstream_model varchar(190) NOT NULL DEFAULT '',
 data mediumtext NOT NULL COMMENT 'Câu trả lời sau cùng của nhà cung cấp',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 updated_at int(11) unsigned NOT NULL DEFAULT '0',
 token_id int(11) unsigned NOT NULL DEFAULT '0',
 sub_id int(11) unsigned NOT NULL DEFAULT '0' COMMENT 'Gói đã trả tiền, 0 là số dư',
 request_id varchar(64) NOT NULL DEFAULT '',
 request_path varchar(255) NOT NULL DEFAULT '',
 plugin varchar(30) NOT NULL DEFAULT '',
 node varchar(190) NOT NULL DEFAULT '',
 failures smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT 'Số lần hỏi hỏng liên tiếp',
 price double NOT NULL DEFAULT '0' COMMENT 'USD mỗi đơn vị',
 factor double NOT NULL DEFAULT '1' COMMENT 'Hệ số giá của nhóm',
 seconds double NOT NULL DEFAULT '0',
 state mediumtext NOT NULL COMMENT 'Dữ liệu plugin giữ giữa hai lần hỏi, JSON',
 ratios text NOT NULL COMMENT 'Các số nhân vào giá, JSON',
 producer text NOT NULL COMMENT 'Plugin đã làm, JSON',
 native text NOT NULL COMMENT 'Địa chỉ riêng của plugin mà đơn đi vào, JSON',
 PRIMARY KEY (id),
 UNIQUE KEY task_id (task_id),
 KEY userid (userid, id),
 KEY status (status, id)
) ENGINE=InnoDB;

-- Ảnh Midjourney, thời gian tính bằng mili giây
CREATE TABLE nv5_aigateway_drawings (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 code int(11) NOT NULL DEFAULT '0',
 userid mediumint(8) unsigned NOT NULL,
 action varchar(40) NOT NULL DEFAULT '',
 mj_id varchar(190) NOT NULL DEFAULT '' COMMENT 'Mã của midjourney-proxy',
 prompt text NOT NULL,
 prompt_en text NOT NULL,
 description text NOT NULL,
 state varchar(190) NOT NULL DEFAULT '',
 submit_time bigint(20) NOT NULL DEFAULT '0',
 start_time bigint(20) NOT NULL DEFAULT '0',
 finish_time bigint(20) NOT NULL DEFAULT '0',
 image_url text NOT NULL,
 video_url text NOT NULL,
 video_urls text NOT NULL,
 status varchar(20) NOT NULL DEFAULT '',
 progress varchar(30) NOT NULL DEFAULT '0%',
 fail_reason text NOT NULL,
 channel_id int(11) unsigned NOT NULL DEFAULT '0',
 quota bigint(20) NOT NULL DEFAULT '0' COMMENT '500000 là 1 USD',
 buttons mediumtext NOT NULL,
 properties mediumtext NOT NULL,
 token_id int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 KEY userid (userid, id),
 KEY mj_id (mj_id),
 KEY progress (progress)
) ENGINE=InnoDB;

-- Plugin do quản trị tối cao tải lên, mỗi phiên bản một dòng
CREATE TABLE nv5_aigateway_task_plugins (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 plugin_key varchar(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 version varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source mediumtext NOT NULL,
 source_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 icon mediumtext NOT NULL,
 enabled tinyint(1) unsigned NOT NULL DEFAULT '1',
 active tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT 'Phiên bản đang dùng',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 remark varchar(255) NOT NULL DEFAULT '',
 meta mediumtext NOT NULL COMMENT 'Phần tự giới thiệu, JSON',
 hooks varchar(255) NOT NULL DEFAULT '[]',
 PRIMARY KEY (id),
 UNIQUE KEY plugin_key (plugin_key, version)
) ENGINE=InnoDB;

-- Thông báo chờ gửi tới webhook, Bark, Gotify
CREATE TABLE nv5_aigateway_notices (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 userid mediumint(8) unsigned NOT NULL,
 url text NOT NULL,
 body text NOT NULL,
 secret text NOT NULL COMMENT 'Mã hóa bằng sitekey',
 again tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT 'Gửi hỏng thì lần sau nhắc lại',
 PRIMARY KEY (id)
) ENGINE=InnoDB;

-- Số lần đã báo cùng một việc cho một người
CREATE TABLE nv5_aigateway_notice_counts (
 userid mediumint(8) unsigned NOT NULL,
 kind varchar(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 since int(11) unsigned NOT NULL DEFAULT '0',
 n int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (userid, kind),
 KEY since (since)
) ENGINE=InnoDB;

-- Đã nhắc người dùng rằng số dư sắp hết chưa
ALTER TABLE nv5_aigateway_members ADD reminded tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT 'Đã nhắc số dư sắp hết' AFTER stripe_customer;

-- Cài đặt mới
INSERT INTO nv5_aigateway_options (name, value) VALUES
('TaskPluginDisabledFactoryKeys', '[]'),
('request_plugin_setting.instances', '[]'),
('kept.chase', '0');
