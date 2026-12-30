-- Nâng cấp AI Gateway 5.0.08 lên 5.0.09 (kênh, khóa API, giá và nhật ký theo cách của New API).
-- Cần MariaDB 10.2 trở lên hoặc MySQL 8.0 trở lên.
-- Thứ tự: sao lưu CSDL, bật chế độ đóng cửa site, chép mã mới, chạy tệp này rồi mở lại site. Tệp chỉ chạy được một lần.
-- Đổi nv5_aigateway và nv5_users nếu site dùng tiền tố bảng hoặc tên module khác.
-- Khóa API đang dùng giữ nguyên, khách không phải đổi gì. Bốn bảng cũ _upstreams, _models, _keys, _logs không bị sửa, giữ làm bản sao.
SET NAMES utf8mb4;

CREATE TABLE nv5_aigateway_channels (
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
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_tokens (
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
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_usage_logs (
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
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_catalogue (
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
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_vendors (
 id int(11) unsigned NOT NULL AUTO_INCREMENT,
 name varchar(190) NOT NULL,
 description text NOT NULL,
 icon varchar(190) NOT NULL DEFAULT '',
 status tinyint(1) unsigned NOT NULL DEFAULT '1',
 created_time int(11) unsigned NOT NULL DEFAULT '0',
 updated_time int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 UNIQUE KEY name (name)
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_model_prices (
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
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_holds (
 request_id varchar(64) NOT NULL,
 userid mediumint(8) unsigned NOT NULL,
 token_id int(11) unsigned NOT NULL DEFAULT '0',
 sub_id int(11) unsigned NOT NULL DEFAULT '0',
 amount bigint(20) NOT NULL,
 created_at int(11) unsigned NOT NULL,
 PRIMARY KEY (request_id),
 KEY created_at (created_at)
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_relay_hits (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 userid mediumint(8) unsigned NOT NULL,
 at int(11) unsigned NOT NULL,
 ok tinyint(1) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (id),
 KEY userid (userid, at),
 KEY at (at)
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_affinity (
 hash char(64) NOT NULL,
 channel_id int(11) unsigned NOT NULL,
 expires_at int(11) unsigned NOT NULL,
 PRIMARY KEY (hash),
 KEY expires_at (expires_at)
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_system_tasks (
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
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_perf_metrics (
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
) ENGINE=InnoDB;

CREATE TABLE nv5_aigateway_audit_logs (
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
) ENGINE=InnoDB;

-- Tỷ giá, và số quota ứng với một đơn vị tiền của site (500000 quota là 1 USD)
SET @rate = (SELECT GREATEST(CAST(config_value AS DECIMAL(20,6)), 0.000001) FROM nv5_aigateway_config WHERE config_name='usd_rate');
SET @quota = 500000 / IF((SELECT config_value FROM nv5_aigateway_config WHERE config_name='currency')='USD', 1, @rate);
SET @markup = (SELECT IF(CAST(config_value AS DECIMAL(20,6))>0, CAST(config_value AS DECIMAL(20,6)), 1) FROM nv5_aigateway_config WHERE config_name='price_markup');

-- Kênh. Trước đây số ưu tiên nhỏ được chọn trước, nay số lớn được chọn trước
INSERT INTO nv5_aigateway_channels (id, type, api_key, status, name, weight, created_time, base_url, models, model_mapping, priority, settings, setting, legacy, access_token, cooldown_until, backoff_level, used_quota)
SELECT id,
 CASE
  WHEN catalog='openrouter' THEN 20 WHEN catalog='deepseek' THEN 43 WHEN catalog='siliconflow' THEN 40 WHEN catalog='mistral' THEN 42 WHEN catalog='xai' THEN 48
  WHEN catalog IN ('perplexity', 'perplexity-agent') THEN 27 WHEN catalog IN ('glm', 'glm-cn') THEN 26 WHEN catalog IN ('minimax', 'minimax-cn') THEN 35 WHEN catalog IN ('volcengine-ark', 'byteplus') THEN 45
  WHEN catalog='cohere' THEN 34 WHEN catalog='cloudflare-ai' THEN 39 WHEN catalog IN ('jina-ai', 'jina-reader') THEN 38 WHEN catalog='azure' THEN 3 WHEN catalog IN ('vertex', 'vertex-partner') THEN 41
  WHEN catalog IN ('ollama', 'ollama-local') THEN 4 WHEN catalog IN ('alicode', 'alicode-intl', 'alims-intl', 'alitp-intl', 'qwencloud') THEN 17 WHEN catalog='baidu' THEN 46 WHEN catalog='tencent' THEN 23
  WHEN catalog<>'' THEN 8 WHEN provider='bedrock' THEN 33 WHEN api_format='anthropic' THEN 14 WHEN provider='gemini' THEN 24 ELSE 1
 END,
 api_key, IF(status=1, 1, 2), title, IF(weight>1, weight-1, 0), add_time,
 CASE
  WHEN catalog<>'' OR provider='bedrock' THEN base_url
  WHEN provider='gemini' THEN REGEXP_REPLACE(base_url, '/v1beta/openai/?$', '')
  ELSE REGEXP_REPLACE(base_url, '/v1/?$', '')
 END,
 TRIM(BOTH ',' FROM REGEXP_REPLACE(REGEXP_REPLACE(models, '[ \t]*=[^\r\n,]*', ''), '[ \t]*[\r\n,]+[ \t\r\n,]*', ',')),
 IF(models LIKE '%=%', CONCAT('{"', REPLACE(REPLACE(REGEXP_REPLACE(TRIM(BOTH '\n' FROM REGEXP_REPLACE(REGEXP_REPLACE(CONCAT('\n', models), '[\r\n,]+[^=\r\n,]*(?=[\r\n,]|$)', '\n'), '[\r\n,]+', '\n')), '[ \t]*=[ \t]*', '='), '=', '":"'), '\n', '","'), '"}'), NULL),
 1000-priority, '', '',
 JSON_OBJECT('provider', provider, 'catalog', catalog, 'api_format', api_format, 'aws_region', aws_region, 'aws_access_key', aws_access_key, 'aws_secret_key', aws_secret_key, 'extra_headers', extra_headers, 'max_concurrency', max_concurrency, 'timeout', timeout,
  'tail', CASE WHEN catalog<>'' OR provider='bedrock' THEN '' WHEN provider='gemini' THEN IF(base_url REGEXP '/v1beta/openai/?$', '/v1beta/openai', '') ELSE IF(base_url REGEXP '/v1/?$', '/v1', '') END),
 access_token, cooldown_until, backoff_level,
 COALESCE((SELECT ROUND(SUM(l.charged)*@quota) FROM nv5_aigateway_logs l WHERE l.upstream_id=u.id), 0)
FROM nv5_aigateway_upstreams u;

-- Khóa API
INSERT INTO nv5_aigateway_tokens (id, userid, key_hash, key_hint, status, name, created_time, accessed_time, expired_time, remain_quota, unlimited_quota, model_limits_enabled, model_limits, allow_ips, used_quota, auto_groups,
 rpm_limit, concurrency_limit, day_limit, month_limit, day_key, day_quota, month_key, month_quota)
SELECT id, userid, key_hash, REPLACE(REPLACE(key_hint, 'sk-', ''), '…', '**********'), IF(status=1, 1, 2), title, add_time, last_used, IF(expire_time=0, -1, expire_time),
 IF(total_limit>0, GREATEST(ROUND((total_limit-total_cost)*@quota), 0), 0), total_limit=0, TRIM(allowed_models)<>'',
 TRIM(BOTH ',' FROM REGEXP_REPLACE(allowed_models, '[ \t]*[\r\n,]+[ \t\r\n,]*', ',')), '', ROUND(total_cost*@quota), '',
 rpm_limit, concurrency_limit, ROUND(daily_limit*@quota), ROUND(monthly_limit*@quota), day_key, ROUND(day_cost*@quota), month_key, ROUND(month_cost*@quota)
FROM nv5_aigateway_keys;

-- Giá bán. Hệ số giá bán (price_markup) được nhân sẵn vào từng model, từ nay chỉnh bằng hệ số của nhóm.
-- Tỷ lệ 1 là 2 USD cho 1 triệu token đầu vào, đầu ra và cache tính theo đầu vào
INSERT INTO nv5_aigateway_model_prices (model_name, per_call, input, completion, cache, cache_write, kind, unit_price, by_prefix)
SELECT model, -1, base*@markup/2, IF(base>0, price_output/base, 0), IF(base>0, price_cache_read/base, 0), IF(base>0, price_cache_write/base, 0), kind, price_unit*@markup, kind<>'web'
FROM (SELECT m.*, IF(price_input=0 AND price_output+price_cache_read+price_cache_write>0, 0.0001, price_input) AS base FROM nv5_aigateway_models m WHERE status=1) p;
INSERT INTO nv5_aigateway_vendors (name, description, created_time, updated_time)
SELECT DISTINCT vendor, '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP() FROM nv5_aigateway_models WHERE vendor<>'' AND status=1;
INSERT INTO nv5_aigateway_catalogue (model_name, description, vendor_id, endpoints, status, created_time, updated_time)
SELECT m.model, m.title, COALESCE(v.id, 0), '', m.is_public, m.add_time, UNIX_TIMESTAMP()
FROM nv5_aigateway_models m LEFT JOIN nv5_aigateway_vendors v ON BINARY v.name=BINARY m.vendor WHERE m.status=1;

-- Nhật ký
INSERT INTO nv5_aigateway_usage_logs (userid, created_at, type, content, username, token_name, model_name, quota, prompt_tokens, completion_tokens, use_time, is_stream, channel_id, token_id, grp, ip, other)
SELECT l.userid, l.add_time, IF(l.status_code<400, 2, 5), l.error, COALESCE(u.username, ''), COALESCE(k.title, ''), l.model, ROUND(l.charged*@quota), l.input_tokens+l.cache_read_tokens+l.cache_write_tokens, l.output_tokens,
 FLOOR(l.duration_ms/1000), l.is_stream, l.upstream_id, l.key_id, 'default', l.client_ip,
 JSON_OBJECT('admin_info', JSON_OBJECT('use_channel', JSON_ARRAY(CAST(l.upstream_id AS CHAR))), 'cache_tokens', l.cache_read_tokens, 'frt', IF(l.ttft_ms>0, l.ttft_ms, -1000), 'group_ratio', 1, 'request_path', CONCAT('/v1/', l.endpoint), 'combo', l.combo)
FROM nv5_aigateway_logs l LEFT JOIN nv5_users u ON u.userid=l.userid LEFT JOIN nv5_aigateway_keys k ON k.id=l.key_id ORDER BY l.id;

-- Số dư: phần chờ trừ vào ví giữ nguyên, phần đã dùng đổi sang quota
ALTER TABLE nv5_aigateway_balance
 ADD owed decimal(24,6) NOT NULL DEFAULT '0.000000' COMMENT 'Chờ trừ vào ví' AFTER userid,
 ADD held bigint(20) NOT NULL DEFAULT '0' COMMENT 'Đang giữ' AFTER owed,
 ADD used_quota bigint(20) NOT NULL DEFAULT '0' AFTER held,
 ADD request_count bigint(20) unsigned NOT NULL DEFAULT '0' AFTER used_quota;
UPDATE nv5_aigateway_balance b SET owed=wallet_pending, used_quota=ROUND(total_spent*@quota),
 request_count=COALESCE((SELECT SUM(k.total_requests) FROM nv5_aigateway_keys k WHERE k.userid=b.userid), 0);
ALTER TABLE nv5_aigateway_balance DROP COLUMN wallet_pending, DROP COLUMN total_spent;
ALTER TABLE nv5_aigateway_inflight MODIFY upstream_id int(11) unsigned NOT NULL DEFAULT '0';
ALTER TABLE nv5_aigateway_sticky MODIFY upstream_id int(11) unsigned NOT NULL DEFAULT '0';

-- Số lần đổi kênh khi lỗi và số khóa tối đa của mỗi thành viên chuyển sang cài đặt của console
UPDATE nv5_aigateway_options o INNER JOIN nv5_aigateway_config c ON c.config_name='max_attempts' SET o.value=GREATEST(CAST(c.config_value AS SIGNED)-1, 0) WHERE o.name='RetryTimes' AND o.value='0';
UPDATE nv5_aigateway_options o INNER JOIN nv5_aigateway_config c ON c.config_name='max_keys_per_user' SET o.value=c.config_value WHERE o.name='token_setting.max_user_tokens' AND CAST(c.config_value AS SIGNED)>0;
INSERT IGNORE INTO nv5_aigateway_options (name, value) VALUES ('kept.tick', '0');
DELETE FROM nv5_aigateway_config WHERE config_name IN ('price_markup', 'allow_unknown_models', 'max_keys_per_user', 'default_rpm', 'default_concurrency', 'default_daily_limit', 'default_monthly_limit');
