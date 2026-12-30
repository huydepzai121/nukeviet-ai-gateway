-- Nâng cấp AI Gateway 5.0.10 lên 5.0.11 (gói đăng ký, mã đổi thưởng, điểm danh, cổng thanh toán, đăng nhập bằng dịch vụ khác).
-- Chép mã mới rồi chạy tệp này. Tệp chỉ chạy được một lần.
-- Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
SET NAMES utf8mb4;

-- Mã đổi thưởng
CREATE TABLE nv5_aigateway_redemptions (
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
) ENGINE=InnoDB;

-- Điểm danh, mỗi người mỗi ngày một dòng
CREATE TABLE nv5_aigateway_checkins (
 userid mediumint(8) unsigned NOT NULL,
 checkin_date char(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 quota_awarded bigint(20) NOT NULL DEFAULT '0',
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (userid, checkin_date)
) ENGINE=InnoDB;

-- Các gói đăng ký đang bán
CREATE TABLE nv5_aigateway_plans (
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
) ENGINE=InnoDB;

-- Gói đã cho từng người
CREATE TABLE nv5_aigateway_subscriptions (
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
) ENGINE=InnoDB;

-- Đơn nạp và đơn mua gói qua các cổng của console
CREATE TABLE nv5_aigateway_orders (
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
) ENGINE=InnoDB;

-- Nhà cung cấp đăng nhập do quản trị thêm
CREATE TABLE nv5_aigateway_realms (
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
) ENGINE=InnoDB;

-- Tài khoản ở dịch vụ khác đã liên kết để đăng nhập
CREATE TABLE nv5_aigateway_bindings (
 userid mediumint(8) unsigned NOT NULL,
 provider varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'github, discord... hoặc realm:id',
 account_id varchar(256) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 created_at int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (userid, provider),
 UNIQUE KEY account (provider, account_id)
) ENGINE=InnoDB;

-- Phần của passkey mà bảng của module users không ghi
CREATE TABLE nv5_aigateway_passkeys (
 passkey_id int(11) unsigned NOT NULL COMMENT 'id trong bảng passkey của module users',
 userid mediumint(8) unsigned NOT NULL,
 rp_id varchar(253) NOT NULL DEFAULT '' COMMENT 'Tên miền mà khóa thuộc về',
 transports varchar(190) NOT NULL DEFAULT '',
 can_copy tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT 'Khóa có đồng bộ sang máy khác được không',
 PRIMARY KEY (passkey_id),
 KEY userid (userid)
) ENGINE=InnoDB;

-- Khách hàng ở Stripe, để lần sau không phải nhập lại
ALTER TABLE nv5_aigateway_members ADD stripe_customer varchar(100) NOT NULL DEFAULT '' COMMENT 'Khách hàng ở Stripe' AFTER inviter_id;
