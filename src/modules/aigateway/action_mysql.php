<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

if (!defined('NV_IS_FILE_MODULES')) {
    exit('Stop!!!');
}

// Bảng dùng chung mọi ngôn ngữ (gateway không phụ thuộc ngôn ngữ)
$_t = $db_config['prefix'] . '_' . $module_data;

$sql_drop_module = [];
// upstreams, models, keys, logs là bảng của các bản trước 5.0.09, site nâng cấp còn giữ làm bản sao
foreach (['upstreams', 'models', 'keys', 'logs', 'channels', 'tokens', 'usage_logs', 'catalogue', 'vendors', 'model_prices', 'holds', 'relay_hits', 'affinity', 'system_tasks', 'nodes', 'perf_metrics', 'audit_logs', 'combos', 'combo_sessions', 'balance', 'transactions', 'topups', 'sticky', 'inflight', 'rate', 'config', 'options', 'members', 'sessions', 'flows', 'redemptions', 'checkins', 'plans', 'subscriptions', 'orders', 'realms', 'bindings', 'passkeys', 'tasks', 'drawings', 'task_plugins', 'notices', 'notice_counts', 'access_tokens'] as $_name) {
    $sql_drop_module[] = 'DROP TABLE IF EXISTS ' . $_t . '_' . $_name;
}

// Việc nền chạy mỗi phút bằng tiến trình tự động của NukeViet. CSDL có một cột tên cho mỗi ngôn ngữ của site
$sql_drop_module[] = 'DELETE FROM ' . NV_CRONJOBS_GLOBALTABLE . " WHERE run_func='cron_aigateway_tasks'";

$sql_create_module = $sql_drop_module;
$sql_create_module[] = 'INSERT INTO ' . NV_CRONJOBS_GLOBALTABLE . ' (start_time, inter_val, run_file, run_func, params, del, is_sys, act, ' . $lang . "_cron_name)
 VALUES (" . NV_CURRENTTIME . ", 1, 'aigateway_tasks.php', 'cron_aigateway_tasks', '', 0, 0, 1, 'AI Gateway: việc nền')";

// Kênh: tài khoản nhà cung cấp mà cổng gọi tới
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_channels (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 type smallint(5) unsigned NOT NULL DEFAULT '1' COMMENT 'Mã loại kênh của New API',
 api_key text NOT NULL COMMENT 'Mã hóa bằng sitekey',
 status tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '1 bật, 2 tắt, 3 cổng tự tắt',
 name varchar(190) NOT NULL DEFAULT '',
 weight int(11) unsigned NOT NULL DEFAULT '0',
 created_time int(11) unsigned NOT NULL DEFAULT '0',
 test_time int(11) unsigned NOT NULL DEFAULT '0',
 response_time int(11) unsigned NOT NULL DEFAULT '0' COMMENT 'Mili giây',
 base_url varchar(255) NOT NULL DEFAULT '',
 models mediumtext NOT NULL COMMENT 'Cách nhau bằng dấu phẩy, * ở cuối là mọi tên bắt đầu như vậy',
 grp varchar(255) NOT NULL DEFAULT 'default' COMMENT 'Các nhóm được dùng kênh, cách nhau bằng dấu phẩy',
 used_quota bigint(20) NOT NULL DEFAULT '0',
 model_mapping text NULL COMMENT 'JSON, tên khách gọi sang tên gửi nhà cung cấp',
 priority bigint(20) NOT NULL DEFAULT '0' COMMENT 'Lớn hơn được ưu tiên',
 auto_ban tinyint(1) unsigned NOT NULL DEFAULT '1',
 tag varchar(190) NULL,
 remark varchar(255) NULL,
 test_model varchar(190) NULL,
 openai_organization varchar(190) NULL,
 param_override text NULL,
 header_override text NULL,
 status_code_mapping text NULL,
 balance decimal(24,6) NOT NULL DEFAULT '0.000000' COMMENT 'USD còn lại ở nhà cung cấp',
 balance_updated_time int(11) unsigned NOT NULL DEFAULT '0',
 balance_error varchar(500) NOT NULL DEFAULT '',
 plugin varchar(100) NOT NULL DEFAULT '',
 settings mediumtext NOT NULL COMMENT 'JSON, theo dõi danh sách model của nhà cung cấp',
 setting mediumtext NOT NULL COMMENT 'JSON, luật riêng của kênh',
 legacy text NULL COMMENT 'JSON, phần khai báo của bản trước 5.0.09 mà New API không có',
 access_token text NULL COMMENT 'Token Google Cloud còn hạn, mã hóa bằng sitekey',
 cooldown_until int(11) unsigned NOT NULL DEFAULT '0',
 backoff_level tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT 'Mức nghỉ tăng dần khi bị giới hạn tốc độ',
 PRIMARY KEY (id),
 KEY status (status, priority),
 KEY tag (tag)
) ENGINE=InnoDB";

// Khóa API của thành viên. Hạn mức tính bằng quota, 500000 là 1 USD
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_tokens (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 userid mediumint(8) unsigned NOT NULL DEFAULT '0',
 key_hash char(64) NOT NULL COMMENT 'SHA-256 để tra cứu',
 key_enc varchar(500) NOT NULL DEFAULT '' COMMENT 'Khóa mã hóa bằng sitekey để chủ khóa xem lại, trống với khóa tạo trước 5.0.09',
 key_hint varchar(40) NOT NULL DEFAULT '',
 status tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '1 bật, 2 tắt, 3 hết hạn, 4 hết hạn mức',
 name varchar(190) NOT NULL DEFAULT '',
 created_time int(11) unsigned NOT NULL DEFAULT '0',
 accessed_time int(11) unsigned NOT NULL DEFAULT '0',
 expired_time bigint(20) NOT NULL DEFAULT '-1',
 remain_quota bigint(20) NOT NULL DEFAULT '0',
 unlimited_quota tinyint(1) unsigned NOT NULL DEFAULT '0',
 model_limits_enabled tinyint(1) unsigned NOT NULL DEFAULT '0',
 model_limits text NOT NULL,
 allow_ips text NOT NULL,
 used_quota bigint(20) NOT NULL DEFAULT '0',
 grp varchar(64) NOT NULL DEFAULT '',
 auto_groups text NOT NULL,
 cross_group_retry tinyint(1) unsigned NOT NULL DEFAULT '0',
 rpm_limit int(11) unsigned NOT NULL DEFAULT '0' COMMENT 'Quản trị đặt thêm, 0 là không giới hạn',
 concurrency_limit smallint(5) unsigned NOT NULL DEFAULT '0',
 day_limit bigint(20) NOT NULL DEFAULT '0',
 month_limit bigint(20) NOT NULL DEFAULT '0',
 day_key int(8) unsigned NOT NULL DEFAULT '0',
 day_quota bigint(20) NOT NULL DEFAULT '0',
 month_key int(6) unsigned NOT NULL DEFAULT '0',
 month_quota bigint(20) NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY key_hash (key_hash),
 KEY userid (userid)
) ENGINE=InnoDB";

// Nhật ký gọi API
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_usage_logs (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 userid mediumint(8) unsigned NOT NULL DEFAULT '0',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 type tinyint(1) unsigned NOT NULL DEFAULT '2' COMMENT '1 nạp tiền, 2 dùng, 3 quản lý, 4 hệ thống, 5 lỗi, 6 hoàn tiền',
 content text NOT NULL,
 username varchar(100) NOT NULL DEFAULT '',
 token_name varchar(190) NOT NULL DEFAULT '',
 model_name varchar(190) NOT NULL DEFAULT '',
 quota bigint(20) NOT NULL DEFAULT '0',
 prompt_tokens int(11) unsigned NOT NULL DEFAULT '0',
 completion_tokens int(11) unsigned NOT NULL DEFAULT '0',
 use_time int(11) unsigned NOT NULL DEFAULT '0' COMMENT 'Giây',
 is_stream tinyint(1) unsigned NOT NULL DEFAULT '0',
 channel_id int(11) unsigned NOT NULL DEFAULT '0',
 token_id int(11) unsigned NOT NULL DEFAULT '0',
 grp varchar(64) NOT NULL DEFAULT '',
 ip varchar(64) NOT NULL DEFAULT '',
 request_id varchar(64) NOT NULL DEFAULT '',
 other mediumtext NOT NULL COMMENT 'JSON',
 PRIMARY KEY (id),
 KEY userid (userid, created_at),
 KEY created_at (created_at, type),
 KEY token_id (token_id, created_at),
 KEY model_name (model_name),
 KEY request_id (request_id)
) ENGINE=InnoDB";

// Thông tin giới thiệu của model và nhà cung cấp, hiện ở bảng giá
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_catalogue (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 model_name varchar(190) COLLATE utf8mb4_bin NOT NULL,
 description text NOT NULL,
 icon varchar(190) NOT NULL DEFAULT '',
 tags varchar(255) NOT NULL DEFAULT '',
 vendor_id int(11) unsigned NOT NULL DEFAULT '0',
 endpoints text NOT NULL,
 status tinyint(1) unsigned NOT NULL DEFAULT '1',
 sync_official tinyint(1) unsigned NOT NULL DEFAULT '1',
 created_time int(11) unsigned NOT NULL DEFAULT '0',
 updated_time int(11) unsigned NOT NULL DEFAULT '0',
 name_rule tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '0 đúng tên, 1 bắt đầu, 2 chứa, 3 kết thúc',
 PRIMARY KEY (id),
 UNIQUE KEY model_name (model_name)
) ENGINE=InnoDB";

$sql_create_module[] = 'CREATE TABLE ' . $_t . "_vendors (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 name varchar(190) NOT NULL,
 description text NOT NULL,
 icon varchar(190) NOT NULL DEFAULT '',
 status tinyint(1) unsigned NOT NULL DEFAULT '1',
 created_time int(11) unsigned NOT NULL DEFAULT '0',
 updated_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY name (name)
) ENGINE=InnoDB";

// Giá do quản trị đặt, model không có ở đây dùng bảng giá đi kèm của New API. Tỷ lệ 1 là 2 USD cho 1 triệu token
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_model_prices (
 model_name varchar(190) COLLATE utf8mb4_bin NOT NULL,
 per_call decimal(20,8) NOT NULL DEFAULT '-1.00000000' COMMENT 'USD mỗi lượt gọi, -1 là tính theo token',
 input decimal(20,8) NOT NULL DEFAULT '-1.00000000',
 completion decimal(20,8) NOT NULL DEFAULT '-1.00000000' COMMENT 'So với đầu vào, -1 là theo quy tắc',
 cache decimal(20,8) NOT NULL DEFAULT '-1.00000000',
 cache_write decimal(20,8) NOT NULL DEFAULT '-1.00000000',
 kind varchar(10) NOT NULL DEFAULT '' COMMENT 'Trống là chat và embeddings, còn lại: image, tts, stt, video, web',
 unit_price decimal(20,8) NOT NULL DEFAULT '0.00000000' COMMENT 'USD mỗi ảnh, phút âm thanh, giây video',
 by_prefix tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '1 là dùng cho cả các tên bắt đầu như vậy',
 PRIMARY KEY (model_name)
) ENGINE=InnoDB";

// Tiền đang giữ cho các lượt gọi chưa xong
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_holds (
 request_id varchar(64) NOT NULL,
 userid mediumint(8) unsigned NOT NULL,
 token_id int(11) unsigned NOT NULL DEFAULT '0',
 sub_id int(11) unsigned NOT NULL DEFAULT '0',
 amount bigint(20) NOT NULL,
 created_at int(11) unsigned NOT NULL,
 PRIMARY KEY (request_id),
 KEY created_at (created_at)
) ENGINE=InnoDB";

// Lượt gọi trong khoảng thời gian giới hạn tần suất
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_relay_hits (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 userid mediumint(8) unsigned NOT NULL,
 at int(11) unsigned NOT NULL,
 ok tinyint(1) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 KEY userid (userid, at),
 KEY at (at)
) ENGINE=InnoDB";

// Kênh đã trả lời các lượt trước của một cuộc trò chuyện
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_affinity (
 hash char(64) NOT NULL,
 channel_id int(11) unsigned NOT NULL,
 expires_at int(11) unsigned NOT NULL,
 PRIMARY KEY (hash),
 KEY expires_at (expires_at)
) ENGINE=InnoDB";

// Việc chạy nền: thử kênh, cập nhật số dư, dọn nhật ký
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_system_tasks (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 task_id varchar(50) NOT NULL,
 type varchar(50) NOT NULL,
 status varchar(20) NOT NULL DEFAULT 'pending',
 payload mediumtext NOT NULL,
 state mediumtext NOT NULL,
 result mediumtext NOT NULL,
 error text NOT NULL,
 locked_by varchar(100) NOT NULL DEFAULT '',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 updated_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY task_id (task_id),
 KEY status (status, type)
) ENGINE=InnoDB";

// Các máy chủ đang chạy site
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_nodes (
 node_name varchar(100) NOT NULL,
 info text NOT NULL COMMENT 'JSON, tình trạng máy tự báo',
 started_at int(11) unsigned NOT NULL DEFAULT '0',
 last_seen_at int(11) unsigned NOT NULL DEFAULT '0',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (node_name)
) ENGINE=InnoDB";

// Tỷ lệ thành công, độ trễ và tốc độ của từng model theo từng khoảng thời gian
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_perf_metrics (
 model_name varchar(190) COLLATE utf8mb4_bin NOT NULL,
 grp varchar(64) NOT NULL,
 bucket_ts int(11) unsigned NOT NULL,
 request_count bigint(20) unsigned NOT NULL DEFAULT '0',
 success_count bigint(20) unsigned NOT NULL DEFAULT '0',
 total_latency_ms bigint(20) unsigned NOT NULL DEFAULT '0',
 ttft_sum_ms bigint(20) unsigned NOT NULL DEFAULT '0',
 ttft_count bigint(20) unsigned NOT NULL DEFAULT '0',
 output_tokens bigint(20) unsigned NOT NULL DEFAULT '0',
 generation_ms bigint(20) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (model_name, grp, bucket_ts),
 KEY bucket_ts (bucket_ts)
) ENGINE=InnoDB";

// Nhật ký thao tác: đăng nhập, đổi khóa, việc của quản trị
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_audit_logs (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 event_id varchar(64) NOT NULL,
 user_id mediumint(8) unsigned NOT NULL DEFAULT '0',
 username varchar(100) NOT NULL DEFAULT '',
 actor_role smallint(5) unsigned NOT NULL DEFAULT '1',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 category varchar(20) NOT NULL DEFAULT '',
 action varchar(60) NOT NULL DEFAULT '',
 token_ref varchar(100) NOT NULL DEFAULT '',
 auth_method varchar(20) NOT NULL DEFAULT '',
 ip varchar(64) NOT NULL DEFAULT '',
 user_agent varchar(512) NOT NULL DEFAULT '',
 method varchar(10) NOT NULL DEFAULT '',
 route varchar(255) NOT NULL DEFAULT '',
 status smallint(5) unsigned NOT NULL DEFAULT '0',
 success tinyint(1) unsigned NOT NULL DEFAULT '0',
 request_id varchar(64) NOT NULL DEFAULT '',
 content text NOT NULL,
 op text NOT NULL,
 admin_info text NOT NULL,
 audit_info text NOT NULL,
 login_method varchar(20) NOT NULL DEFAULT '',
 PRIMARY KEY (id),
 UNIQUE KEY event_id (event_id),
 KEY user_id (user_id, created_at),
 KEY created_at (created_at)
) ENGINE=InnoDB";

// Combo: một tên model đại diện cho nhiều model
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_combos (
 id smallint(5) unsigned NOT NULL AUTO_INCREMENT,
 name varchar(150) NOT NULL DEFAULT '' COMMENT 'Tên model khách gọi',
 title varchar(190) NOT NULL DEFAULT '',
 strategy varchar(20) NOT NULL DEFAULT 'fallback' COMMENT 'fallback|round-robin|fusion|smart',
 models text NOT NULL COMMENT 'Mỗi dòng một model hoặc tên combo khác',
 judge_model varchar(150) NOT NULL DEFAULT '' COMMENT 'Giám khảo của fusion, trống là model đầu tiên',
 router_model varchar(150) NOT NULL DEFAULT '' COMMENT 'Model System One chọn model cho smart',
 smart_policy varchar(20) NOT NULL DEFAULT 'smart' COMMENT 'smart|strict|per-turn|custom',
 smart_threshold tinyint(3) unsigned NOT NULL DEFAULT '80' COMMENT 'Ngưỡng tin cậy (%) của custom',
 rr_seq int(11) unsigned NOT NULL DEFAULT '0' COMMENT 'Bộ đếm xoay vòng',
 is_public tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT 'Hiện trong /v1/models',
 status tinyint(1) unsigned NOT NULL DEFAULT '1',
 weight smallint(5) unsigned NOT NULL DEFAULT '0',
 add_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY name (name)
) ENGINE=InnoDB";

// Smart Router: model mà mỗi phiên hội thoại đang dùng
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_combo_sessions (
 session_hash char(40) NOT NULL,
 model varchar(150) NOT NULL DEFAULT '',
 last_used int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (session_hash),
 KEY last_used (last_used)
) ENGINE=InnoDB";

// Phần quota đã dùng mà chưa trừ vào ví, và phần đang giữ cho các lượt gọi chưa xong. 500000 quota là 1 USD
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_balance (
 userid int(11) unsigned NOT NULL,
 owed decimal(24,6) NOT NULL DEFAULT '0.000000' COMMENT 'Chờ trừ vào ví',
 held bigint(20) NOT NULL DEFAULT '0' COMMENT 'Đang giữ',
 used_quota bigint(20) NOT NULL DEFAULT '0',
 request_count bigint(20) unsigned NOT NULL DEFAULT '0',
 updated_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (userid)
) ENGINE=InnoDB";

// Giao dịch: nạp tiền, điều chỉnh của admin, quyết toán
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_transactions (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 userid int(11) unsigned NOT NULL DEFAULT '0',
 amount decimal(20,4) NOT NULL DEFAULT '0.0000',
 balance_after decimal(20,4) NOT NULL DEFAULT '0.0000',
 type varchar(20) NOT NULL DEFAULT '' COMMENT 'topup|admin|refund|settle',
 ref varchar(100) DEFAULT NULL COMMENT 'Mã giao dịch bên ngoài, không trùng',
 note varchar(255) NOT NULL DEFAULT '',
 admin_id int(11) unsigned NOT NULL DEFAULT '0',
 add_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY ref (ref),
 KEY userid (userid, add_time)
) ENGINE=InnoDB";

// Yêu cầu nạp tiền qua chuyển khoản (VietQR + SePay)
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_topups (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 userid int(11) unsigned NOT NULL DEFAULT '0',
 code varchar(40) NOT NULL DEFAULT '',
 amount decimal(20,4) NOT NULL DEFAULT '0.0000',
 paid_amount decimal(20,4) NOT NULL DEFAULT '0.0000',
 status tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '0 chờ, 1 đã nhận, 2 hết hạn, 3 hủy',
 gateway_ref varchar(100) NOT NULL DEFAULT '',
 add_time int(11) unsigned NOT NULL DEFAULT '0',
 paid_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY code (code),
 KEY userid (userid, status)
) ENGINE=InnoDB";

// Phiên dính upstream (sticky session)
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_sticky (
 session_hash char(40) NOT NULL,
 upstream_id int(11) unsigned NOT NULL DEFAULT '0',
 expire_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (session_hash),
 KEY expire_time (expire_time)
) ENGINE=InnoDB";

// Request đang chạy (giới hạn đồng thời)
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_inflight (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 key_id int(11) unsigned NOT NULL DEFAULT '0',
 userid int(11) unsigned NOT NULL DEFAULT '0',
 upstream_id int(11) unsigned NOT NULL DEFAULT '0',
 start_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 KEY key_id (key_id, start_time),
 KEY upstream_id (upstream_id, start_time)
) ENGINE=InnoDB";

// Bộ đếm request theo phút
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_rate (
 key_id int(11) unsigned NOT NULL,
 minute int(11) unsigned NOT NULL,
 cnt int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (key_id, minute)
) ENGINE=InnoDB";

$sql_create_module[] = 'CREATE TABLE ' . $_t . "_config (
 config_name varchar(50) NOT NULL,
 config_value mediumtext NOT NULL,
 PRIMARY KEY (config_name)
) ENGINE=InnoDB";

$sql_create_module[] = 'INSERT INTO ' . $_t . "_config (config_name, config_value) VALUES
('gateway_enabled', '1'),
('gateway_url', ''),
('billing_mode', 'wallet'),
('currency', 'VND'),
('usd_rate', '26000'),
('min_balance', '0'),
('free_credit', '0'),
('allowed_groups', ''),
('default_max_tokens', '8192'),
('max_attempts', '3'),
('cooldown_seconds', '60'),
('upstream_retry', '1'),
('combo_sticky_limit', '1'),
('capacity_adapter', '{}'),
('rtk_enabled', '0'),
('caveman_level', ''),
('ponytail_level', ''),
('prompt_preset', ''),
('prompt_presets', '[]'),
('sticky_ttl', '3600'),
('log_retention_days', '90'),
('log_errors_body', '0'),
('topup_enabled', '1'),
('topup_min', '20000'),
('topup_max', '50000000'),
('topup_prefix', 'AIGW'),
('topup_expire_minutes', '60'),
('bank_code', ''),
('bank_account', ''),
('bank_account_name', ''),
('sepay_api_key', ''),
('wallet_module', 'wallet'),
('wallet_settle_amount', '10000')";

// Cài đặt của console, mỗi tên một dòng
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_options (
 name varchar(100) NOT NULL,
 value mediumtext NOT NULL,
 PRIMARY KEY (name)
) ENGINE=InnoDB";

// Phần riêng của cổng cho mỗi tài khoản, phần chung nằm ở bảng users
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_members (
 userid mediumint(8) unsigned NOT NULL,
 display_name varchar(190) NOT NULL DEFAULT '',
 grp varchar(64) NOT NULL DEFAULT 'default' COMMENT 'Nhóm giá',
 setting text NOT NULL COMMENT 'Tùy chọn cá nhân, JSON',
 remark varchar(255) NOT NULL DEFAULT '' COMMENT 'Ghi chú của quản trị',
 aff_code varchar(32) NOT NULL DEFAULT '' COMMENT 'Mã giới thiệu',
 aff_count int(11) unsigned NOT NULL DEFAULT '0',
 aff_quota bigint(20) NOT NULL DEFAULT '0' COMMENT 'Thưởng giới thiệu chưa chuyển, 500000 là 1 USD',
 aff_history bigint(20) NOT NULL DEFAULT '0',
 inviter_id mediumint(8) unsigned NOT NULL DEFAULT '0',
 stripe_customer varchar(100) NOT NULL DEFAULT '' COMMENT 'Khách hàng ở Stripe',
 reminded tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT 'Đã nhắc số dư sắp hết',
 add_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (userid),
 KEY aff_code (aff_code)
) ENGINE=InnoDB";

// Token truy cập cho script gọi API của console
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_access_tokens (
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
) ENGINE=InnoDB";

// Phiên console, gắn với phiên đăng nhập NukeViet
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_sessions (
 sid char(32) NOT NULL,
 userid mediumint(8) unsigned NOT NULL,
 clid char(32) NOT NULL COMMENT 'Trình duyệt, như bảng users_login',
 logtime int(11) unsigned NOT NULL DEFAULT '0' COMMENT 'Lần đăng nhập trong users_login, 0 là phiên quản trị',
 is_admin tinyint(1) unsigned NOT NULL DEFAULT '0',
 expires_at int(11) unsigned NOT NULL DEFAULT '0',
 login_method varchar(30) NOT NULL DEFAULT '',
 ip varchar(64) NOT NULL DEFAULT '',
 user_agent varchar(255) NOT NULL DEFAULT '',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 last_active_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (sid),
 KEY userid (userid, clid),
 KEY expires_at (expires_at)
) ENGINE=InnoDB";

// Mã dùng một lần: bước 2 khi đăng nhập, xác nhận thao tác nhạy cảm, mã gửi qua email
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_flows (
 hash char(64) NOT NULL,
 kind varchar(30) NOT NULL DEFAULT '',
 userid mediumint(8) unsigned NOT NULL DEFAULT '0',
 sid varchar(32) NOT NULL DEFAULT '',
 data text NOT NULL,
 tries smallint(5) unsigned NOT NULL DEFAULT '0',
 expires_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (hash),
 KEY kind (kind, userid),
 KEY expires_at (expires_at)
) ENGINE=InnoDB";

// Mã đổi thưởng
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_redemptions (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 userid mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT 'Quản trị đã tạo',
 code char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '1 dùng được, 2 tắt, 3 đã dùng',
 name varchar(190) NOT NULL DEFAULT '',
 quota bigint(20) NOT NULL DEFAULT '0' COMMENT '500000 là 1 USD',
 created_time int(11) unsigned NOT NULL DEFAULT '0',
 redeemed_time int(11) unsigned NOT NULL DEFAULT '0',
 used_userid mediumint(8) unsigned NOT NULL DEFAULT '0',
 expired_time bigint(20) NOT NULL DEFAULT '0' COMMENT '0 là không hết hạn',
 PRIMARY KEY (id),
 UNIQUE KEY code (code)
) ENGINE=InnoDB";

// Điểm danh, mỗi người mỗi ngày một dòng
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_checkins (
 userid mediumint(8) unsigned NOT NULL,
 checkin_date char(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 quota_awarded bigint(20) NOT NULL DEFAULT '0',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (userid, checkin_date)
) ENGINE=InnoDB";

// Các gói đăng ký đang bán
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_plans (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 title varchar(190) NOT NULL DEFAULT '',
 subtitle varchar(190) NOT NULL DEFAULT '',
 price_amount decimal(10,6) NOT NULL DEFAULT '0.000000' COMMENT 'USD',
 duration_unit varchar(10) NOT NULL DEFAULT 'month' COMMENT 'year, month, day, hour, custom',
 duration_value bigint(20) NOT NULL DEFAULT '1',
 custom_seconds bigint(20) NOT NULL DEFAULT '0',
 enabled tinyint(1) unsigned NOT NULL DEFAULT '1',
 sort_order bigint(20) NOT NULL DEFAULT '0',
 allow_balance_pay tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT 'Mua được bằng số dư ví',
 allow_wallet_overflow tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT 'Hết gói thì dùng tiếp ví',
 stripe_price_id varchar(190) NOT NULL DEFAULT '',
 creem_product_id varchar(190) NOT NULL DEFAULT '',
 waffo_pancake_product_id varchar(190) NOT NULL DEFAULT '',
 max_purchase_per_user bigint(20) NOT NULL DEFAULT '0' COMMENT '0 là không giới hạn',
 upgrade_group varchar(64) NOT NULL DEFAULT '',
 downgrade_group varchar(64) NOT NULL DEFAULT '',
 total_amount bigint(20) NOT NULL DEFAULT '0' COMMENT 'Quota của gói, 0 là không giới hạn',
 quota_reset_period varchar(16) NOT NULL DEFAULT 'never',
 quota_reset_custom_seconds bigint(20) NOT NULL DEFAULT '0',
 created_at bigint(20) NOT NULL DEFAULT '0',
 updated_at bigint(20) NOT NULL DEFAULT '0',
 PRIMARY KEY (id)
) ENGINE=InnoDB";

// Gói đã cho từng người
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_subscriptions (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 userid mediumint(8) unsigned NOT NULL,
 plan_id int(11) unsigned NOT NULL,
 amount_total bigint(20) NOT NULL DEFAULT '0',
 amount_used bigint(20) NOT NULL DEFAULT '0',
 start_time bigint(20) NOT NULL DEFAULT '0',
 end_time bigint(20) NOT NULL DEFAULT '0',
 status varchar(16) NOT NULL DEFAULT 'active' COMMENT 'active, expired, cancelled',
 source varchar(16) NOT NULL DEFAULT 'order',
 last_reset_time bigint(20) NOT NULL DEFAULT '0',
 next_reset_time bigint(20) NOT NULL DEFAULT '0',
 upgrade_group varchar(64) NOT NULL DEFAULT '',
 prev_user_group varchar(64) NOT NULL DEFAULT '',
 downgrade_group varchar(64) NOT NULL DEFAULT '',
 allow_wallet_overflow tinyint(1) unsigned NOT NULL DEFAULT '1',
 created_at bigint(20) NOT NULL DEFAULT '0',
 updated_at bigint(20) NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 KEY userid (userid, status, end_time),
 KEY ends (status, end_time),
 KEY resets (status, next_reset_time),
 KEY plan_id (plan_id)
) ENGINE=InnoDB";

// Đơn nạp và đơn mua gói qua các cổng của console
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_orders (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 kind varchar(8) NOT NULL DEFAULT 'topup' COMMENT 'topup hoặc plan',
 trade_no varchar(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 userid mediumint(8) unsigned NOT NULL,
 plan_id int(11) unsigned NOT NULL DEFAULT '0',
 credit_quota bigint(20) NOT NULL DEFAULT '0' COMMENT 'Quota được cộng khi trả xong',
 money decimal(18,6) NOT NULL DEFAULT '0.000000' COMMENT 'Số tiền theo loại tiền của cổng',
 payment_method varchar(50) NOT NULL DEFAULT '',
 payment_provider varchar(50) NOT NULL DEFAULT '',
 status varchar(16) NOT NULL DEFAULT 'pending',
 create_time int(11) unsigned NOT NULL DEFAULT '0',
 complete_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY trade_no (trade_no),
 KEY userid (userid, create_time),
 KEY waiting (kind, status, create_time)
) ENGINE=InnoDB";

// Nhà cung cấp đăng nhập do quản trị thêm
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_realms (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 name varchar(190) NOT NULL DEFAULT '',
 slug varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 icon varchar(255) NOT NULL DEFAULT '',
 enabled tinyint(1) unsigned NOT NULL DEFAULT '0',
 client_id varchar(255) NOT NULL DEFAULT '',
 client_secret text NOT NULL COMMENT 'Mã hóa bằng sitekey',
 authorization_endpoint varchar(500) NOT NULL DEFAULT '',
 token_endpoint varchar(500) NOT NULL DEFAULT '',
 user_info_endpoint varchar(500) NOT NULL DEFAULT '',
 scopes varchar(255) NOT NULL DEFAULT '',
 user_id_field varchar(190) NOT NULL DEFAULT '',
 username_field varchar(190) NOT NULL DEFAULT '',
 display_name_field varchar(190) NOT NULL DEFAULT '',
 email_field varchar(190) NOT NULL DEFAULT '',
 well_known varchar(500) NOT NULL DEFAULT '',
 auth_style tinyint(1) unsigned NOT NULL DEFAULT '0',
 access_policy text NOT NULL,
 access_denied_message text NOT NULL,
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 updated_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY slug (slug)
) ENGINE=InnoDB";

// Tài khoản ở dịch vụ khác đã liên kết để đăng nhập
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_bindings (
 userid mediumint(8) unsigned NOT NULL,
 provider varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'github, discord... hoặc realm:id',
 account_id varchar(256) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (userid, provider),
 UNIQUE KEY account (provider, account_id)
) ENGINE=InnoDB";

// Phần của passkey mà bảng của module users không ghi
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_passkeys (
 passkey_id int(11) unsigned NOT NULL COMMENT 'id trong bảng passkey của module users',
 userid mediumint(8) unsigned NOT NULL,
 rp_id varchar(253) NOT NULL DEFAULT '' COMMENT 'Tên miền mà khóa thuộc về',
 transports varchar(190) NOT NULL DEFAULT '',
 can_copy tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT 'Khóa có đồng bộ sang máy khác được không',
 PRIMARY KEY (passkey_id),
 KEY userid (userid)
) ENGINE=InnoDB";

// Tác vụ chạy nền ở nhà cung cấp: video, ảnh, nhạc
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_tasks (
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
) ENGINE=InnoDB";

// Ảnh Midjourney, thời gian tính bằng mili giây
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_drawings (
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
) ENGINE=InnoDB";

// Plugin do quản trị tối cao tải lên, mỗi phiên bản một dòng
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_task_plugins (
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
) ENGINE=InnoDB";

// Thông báo chờ gửi tới webhook, Bark, Gotify
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_notices (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 userid mediumint(8) unsigned NOT NULL,
 url text NOT NULL,
 body text NOT NULL,
 secret text NOT NULL COMMENT 'Mã hóa bằng sitekey',
 again tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT 'Gửi hỏng thì lần sau nhắc lại',
 PRIMARY KEY (id)
) ENGINE=InnoDB";

// Số lần đã báo cùng một việc cho một người
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_notice_counts (
 userid mediumint(8) unsigned NOT NULL,
 kind varchar(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 since int(11) unsigned NOT NULL DEFAULT '0',
 n int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (userid, kind),
 KEY since (since)
) ENGINE=InnoDB";

// Mỗi cài đặt một dòng, vì trang cài đặt chỉ UPDATE. Thêm cài đặt mới thì thêm cả vào tệp SQL nâng cấp
require_once NV_ROOTDIR . '/modules/aigateway/Console/OptionDefaults.php';
$_values = [];
foreach (\NukeViet\Module\aigateway\Console\OptionDefaults::ALL as $_name => $_value) {
    $_values[] = '(' . $db->quote($_name) . ', ' . $db->quote($_value) . ')';
}
$sql_create_module[] = 'INSERT INTO ' . $_t . '_options (name, value) VALUES ' . implode(', ', $_values);
