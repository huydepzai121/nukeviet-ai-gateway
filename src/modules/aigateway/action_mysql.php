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
foreach (['upstreams', 'models', 'combos', 'combo_sessions', 'keys', 'logs', 'balance', 'transactions', 'topups', 'sticky', 'inflight', 'rate', 'config', 'options', 'members', 'sessions', 'flows'] as $_name) {
    $sql_drop_module[] = 'DROP TABLE IF EXISTS ' . $_t . '_' . $_name;
}

$sql_create_module = $sql_drop_module;

// Upstream: nguồn API chính thức (key Anthropic, OpenAI, Gemini, Bedrock hoặc Base URL tương thích)
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_upstreams (
 id smallint(5) unsigned NOT NULL AUTO_INCREMENT,
 title varchar(190) NOT NULL DEFAULT '',
 provider varchar(20) NOT NULL DEFAULT 'openai' COMMENT 'anthropic|openai|gemini|bedrock',
 catalog varchar(40) NOT NULL DEFAULT '' COMMENT 'Mã trong danh mục nhà cung cấp, trống là tự khai báo',
 api_format varchar(20) NOT NULL DEFAULT 'openai' COMMENT 'anthropic|openai|responses',
 base_url varchar(255) NOT NULL DEFAULT '',
 api_key text NOT NULL COMMENT 'Mã hóa bằng sitekey',
 access_token text NULL COMMENT 'Token Google Cloud còn hạn, mã hóa bằng sitekey',
 aws_region varchar(30) NOT NULL DEFAULT '',
 aws_access_key varchar(190) NOT NULL DEFAULT '',
 aws_secret_key text NOT NULL COMMENT 'Mã hóa bằng sitekey',
 extra_headers text NOT NULL COMMENT 'JSON',
 models text NOT NULL COMMENT 'Mỗi dòng: model hoặc model=model_upstream, * là tất cả',
 priority smallint(5) NOT NULL DEFAULT '10' COMMENT 'Nhỏ hơn được ưu tiên',
 weight smallint(5) unsigned NOT NULL DEFAULT '1' COMMENT 'Trọng số chia tải cùng mức ưu tiên',
 max_concurrency smallint(5) unsigned NOT NULL DEFAULT '0',
 timeout smallint(5) unsigned NOT NULL DEFAULT '600',
 status tinyint(1) unsigned NOT NULL DEFAULT '1',
 fail_count int(11) unsigned NOT NULL DEFAULT '0',
 cooldown_until int(11) unsigned NOT NULL DEFAULT '0',
 backoff_level tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT 'Mức nghỉ tăng dần khi bị giới hạn tốc độ',
 last_error varchar(255) NOT NULL DEFAULT '',
 last_error_time int(11) unsigned NOT NULL DEFAULT '0',
 last_used int(11) unsigned NOT NULL DEFAULT '0',
 total_requests bigint(20) unsigned NOT NULL DEFAULT '0',
 total_errors bigint(20) unsigned NOT NULL DEFAULT '0',
 add_time int(11) unsigned NOT NULL DEFAULT '0',
 edit_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 KEY status (status, priority)
) ENGINE=InnoDB";

// Bảng giá model, giá tính bằng USD cho 1 triệu token
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_models (
 id smallint(5) unsigned NOT NULL AUTO_INCREMENT,
 model varchar(150) NOT NULL DEFAULT '' COMMENT 'Tên model, khớp theo tiền tố dài nhất',
 title varchar(190) NOT NULL DEFAULT '',
 kind varchar(10) NOT NULL DEFAULT '' COMMENT 'Trống là chat và embeddings, còn lại: image, tts, stt, video, web',
 vendor varchar(30) NOT NULL DEFAULT '',
 price_input decimal(12,6) NOT NULL DEFAULT '0.000000',
 price_output decimal(12,6) NOT NULL DEFAULT '0.000000',
 price_cache_write decimal(12,6) NOT NULL DEFAULT '0.000000',
 price_cache_read decimal(12,6) NOT NULL DEFAULT '0.000000',
 price_unit decimal(12,6) NOT NULL DEFAULT '0.000000' COMMENT 'Giá mỗi ảnh, mỗi phút âm thanh, mỗi giây video hoặc mỗi lượt gọi',
 context_window int(11) unsigned NOT NULL DEFAULT '0',
 is_public tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT 'Hiện trong /v1/models',
 status tinyint(1) unsigned NOT NULL DEFAULT '1',
 weight smallint(5) unsigned NOT NULL DEFAULT '0',
 add_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY model (model)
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

// Key của người dùng
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_keys (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 userid int(11) unsigned NOT NULL DEFAULT '0',
 title varchar(190) NOT NULL DEFAULT '',
 key_hash char(64) NOT NULL DEFAULT '',
 key_hint varchar(40) NOT NULL DEFAULT '',
 status tinyint(1) unsigned NOT NULL DEFAULT '1',
 allowed_models text NOT NULL,
 rpm_limit int(11) unsigned NOT NULL DEFAULT '0',
 concurrency_limit smallint(5) unsigned NOT NULL DEFAULT '0',
 daily_limit decimal(20,4) NOT NULL DEFAULT '0.0000' COMMENT 'Hạn mức chi tiêu theo ngày, 0 là không giới hạn',
 monthly_limit decimal(20,4) NOT NULL DEFAULT '0.0000',
 total_limit decimal(20,4) NOT NULL DEFAULT '0.0000',
 expire_time int(11) unsigned NOT NULL DEFAULT '0',
 day_key int(8) unsigned NOT NULL DEFAULT '0',
 day_cost decimal(20,4) NOT NULL DEFAULT '0.0000',
 month_key int(6) unsigned NOT NULL DEFAULT '0',
 month_cost decimal(20,4) NOT NULL DEFAULT '0.0000',
 total_requests bigint(20) unsigned NOT NULL DEFAULT '0',
 total_input bigint(20) unsigned NOT NULL DEFAULT '0',
 total_output bigint(20) unsigned NOT NULL DEFAULT '0',
 total_cost decimal(20,4) NOT NULL DEFAULT '0.0000',
 last_used int(11) unsigned NOT NULL DEFAULT '0',
 last_ip varchar(64) NOT NULL DEFAULT '',
 add_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY key_hash (key_hash),
 KEY userid (userid)
) ENGINE=InnoDB";

// Nhật ký request
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_logs (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 key_id int(11) unsigned NOT NULL DEFAULT '0',
 userid int(11) unsigned NOT NULL DEFAULT '0',
 upstream_id smallint(5) unsigned NOT NULL DEFAULT '0',
 endpoint varchar(30) NOT NULL DEFAULT '',
 model varchar(150) NOT NULL DEFAULT '',
 combo varchar(150) NOT NULL DEFAULT '' COMMENT 'Tên combo khách đã gọi',
 upstream_model varchar(190) NOT NULL DEFAULT '',
 is_stream tinyint(1) unsigned NOT NULL DEFAULT '0',
 status_code smallint(5) unsigned NOT NULL DEFAULT '0',
 attempts tinyint(3) unsigned NOT NULL DEFAULT '1',
 input_tokens int(11) unsigned NOT NULL DEFAULT '0',
 output_tokens int(11) unsigned NOT NULL DEFAULT '0',
 cache_write_tokens int(11) unsigned NOT NULL DEFAULT '0',
 cache_read_tokens int(11) unsigned NOT NULL DEFAULT '0',
 units decimal(12,3) NOT NULL DEFAULT '0.000' COMMENT 'Số ảnh, phút, giây hoặc lượt gọi',
 cost_usd decimal(16,8) NOT NULL DEFAULT '0.00000000',
 charged decimal(20,4) NOT NULL DEFAULT '0.0000',
 duration_ms int(11) unsigned NOT NULL DEFAULT '0',
 ttft_ms int(11) unsigned NOT NULL DEFAULT '0',
 client_ip varchar(64) NOT NULL DEFAULT '',
 user_agent varchar(190) NOT NULL DEFAULT '',
 error varchar(255) NOT NULL DEFAULT '',
 add_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 KEY user_time (userid, add_time),
 KEY key_time (key_id, add_time),
 KEY add_time (add_time),
 KEY model (model)
) ENGINE=InnoDB";

// Số dư (chế độ ví nội bộ) và số tiền chờ quyết toán sang module wallet
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_balance (
 userid int(11) unsigned NOT NULL,
 balance decimal(20,4) NOT NULL DEFAULT '0.0000',
 total_topup decimal(20,4) NOT NULL DEFAULT '0.0000',
 total_spent decimal(20,4) NOT NULL DEFAULT '0.0000',
 wallet_pending decimal(20,4) NOT NULL DEFAULT '0.0000',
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
 upstream_id smallint(5) unsigned NOT NULL DEFAULT '0',
 expire_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (session_hash),
 KEY expire_time (expire_time)
) ENGINE=InnoDB";

// Request đang chạy (giới hạn đồng thời)
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_inflight (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 key_id int(11) unsigned NOT NULL DEFAULT '0',
 userid int(11) unsigned NOT NULL DEFAULT '0',
 upstream_id smallint(5) unsigned NOT NULL DEFAULT '0',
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
('billing_mode', 'balance'),
('currency', 'VND'),
('usd_rate', '26000'),
('price_markup', '1.2'),
('min_balance', '0'),
('free_credit', '0'),
('allow_unknown_models', '0'),
('allowed_groups', ''),
('max_keys_per_user', '10'),
('default_rpm', '60'),
('default_concurrency', '5'),
('default_daily_limit', '0'),
('default_monthly_limit', '0'),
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

// Bảng giá mẫu, admin chỉnh lại theo giá thực tế của nhà cung cấp
$sql_create_module[] = 'INSERT INTO ' . $_t . "_models (model, title, vendor, price_input, price_output, price_cache_write, price_cache_read, context_window, is_public, status, weight, add_time) VALUES
('claude-opus-4-5', 'Claude Opus 4.5', 'anthropic', 5, 25, 6.25, 0.5, 200000, 1, 1, 1, " . NV_CURRENTTIME . "),
('claude-sonnet-4-5', 'Claude Sonnet 4.5', 'anthropic', 3, 15, 3.75, 0.3, 200000, 1, 1, 2, " . NV_CURRENTTIME . "),
('claude-haiku-4-5', 'Claude Haiku 4.5', 'anthropic', 1, 5, 1.25, 0.1, 200000, 1, 1, 3, " . NV_CURRENTTIME . "),
('gpt-5', 'GPT-5', 'openai', 1.25, 10, 0, 0.125, 400000, 1, 1, 4, " . NV_CURRENTTIME . "),
('gpt-5-mini', 'GPT-5 mini', 'openai', 0.25, 2, 0, 0.025, 400000, 1, 1, 5, " . NV_CURRENTTIME . "),
('gemini-2.5-pro', 'Gemini 2.5 Pro', 'google', 1.25, 10, 0, 0.31, 1000000, 1, 1, 6, " . NV_CURRENTTIME . "),
('gemini-2.5-flash', 'Gemini 2.5 Flash', 'google', 0.3, 2.5, 0, 0.075, 1000000, 1, 1, 7, " . NV_CURRENTTIME . ")";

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
 add_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (userid),
 KEY aff_code (aff_code)
) ENGINE=InnoDB";

// Phiên console, gắn với phiên đăng nhập NukeViet
$sql_create_module[] = 'CREATE TABLE ' . $_t . "_sessions (
 sid char(32) NOT NULL,
 userid mediumint(8) unsigned NOT NULL,
 clid char(32) NOT NULL COMMENT 'Trình duyệt, như bảng users_login',
 logtime int(11) unsigned NOT NULL DEFAULT '0' COMMENT 'Lần đăng nhập trong users_login, 0 là phiên quản trị',
 is_admin tinyint(1) unsigned NOT NULL DEFAULT '0',
 access_hash char(64) NOT NULL DEFAULT '',
 access_expires_at int(11) unsigned NOT NULL DEFAULT '0',
 expires_at int(11) unsigned NOT NULL DEFAULT '0',
 login_method varchar(30) NOT NULL DEFAULT '',
 ip varchar(64) NOT NULL DEFAULT '',
 user_agent varchar(255) NOT NULL DEFAULT '',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 last_active_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (sid),
 KEY access_hash (access_hash),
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

// Mỗi cài đặt một dòng, vì trang cài đặt chỉ UPDATE. Thêm cài đặt mới thì thêm cả vào tệp SQL nâng cấp
require_once NV_ROOTDIR . '/modules/aigateway/Console/OptionDefaults.php';
$_values = [];
foreach (\NukeViet\Module\aigateway\Console\OptionDefaults::ALL as $_name => $_value) {
    $_values[] = '(' . $db->quote($_name) . ', ' . $db->quote($_value) . ')';
}
$sql_create_module[] = 'INSERT INTO ' . $_t . '_options (name, value) VALUES ' . implode(', ', $_values);
