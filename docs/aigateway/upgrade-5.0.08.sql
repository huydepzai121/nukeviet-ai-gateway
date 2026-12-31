-- Nâng cấp AI Gateway 5.0.07 lên 5.0.08 (nạp và trừ tiền đều qua ví của module wallet).
-- Thứ tự: sao lưu CSDL, bật chế độ đóng cửa site, chép mã mới, cài module wallet trong Quản lý module, rồi mới chạy tệp này.
-- Cài wallet sau khi chạy tệp này sẽ tạo lại bảng và mất số dư vừa chuyển.
-- Đổi nv5_aigateway và nv5_wallet nếu site dùng tiền tố bảng hoặc tên module khác. Tệp chỉ chạy được một lần.
SET NAMES utf8mb4;

-- Số dư cũ ra VND. Site đã dùng chế độ ví từ trước thì tiền đã nằm trong ví, không chuyển nữa
CREATE TEMPORARY TABLE aigw_move AS
SELECT b.userid, ROUND(b.balance * IF(c.config_value='USD', r.config_value, 1)) AS money
FROM nv5_aigateway_balance b
INNER JOIN nv5_aigateway_config c ON c.config_name='currency'
INNER JOIN nv5_aigateway_config r ON r.config_name='usd_rate'
INNER JOIN nv5_aigateway_config m ON m.config_name='billing_mode' AND m.config_value<>'wallet'
WHERE b.balance<>0;

START TRANSACTION;
INSERT IGNORE INTO nv5_wallet_money (userid, created_time, created_userid, status, money_unit, money_in, money_out, money_total, note, tokenkey)
SELECT userid, UNIX_TIMESTAMP(), 0, 1, 'VND', 0, 0, 0, '', '' FROM aigw_move WHERE money<>0;
UPDATE nv5_wallet_money w INNER JOIN aigw_move a ON a.userid=w.userid
SET w.money_in=w.money_in+GREATEST(a.money, 0), w.money_out=w.money_out+GREATEST(-a.money, 0), w.money_total=w.money_total+a.money
WHERE w.money_unit='VND';
INSERT INTO nv5_wallet_transaction (created_time, status, money_unit, money_total, money_net, money_revenue, userid, customer_id, customer_info, transaction_type, transaction_status, transaction_time, transaction_info, transaction_data)
SELECT UNIX_TIMESTAMP(), IF(money>0, 1, -1), 'VND', ABS(money), ABS(money), 0, userid, userid, '', -1, 4, UNIX_TIMESTAMP(), 'AI Gateway: chuyển số dư cũ sang ví', '' FROM aigw_move WHERE money<>0;
UPDATE nv5_aigateway_balance SET balance=0;
COMMIT;
DROP TEMPORARY TABLE aigw_move;

ALTER TABLE nv5_aigateway_balance DROP COLUMN balance, DROP COLUMN total_topup;
UPDATE nv5_aigateway_config SET config_value='wallet' WHERE config_name='billing_mode' AND config_value='balance';

-- Giá bán một đô la số dư, tính bằng VND. Mặc định cũ 7.3 là nhân dân tệ của bản gốc
UPDATE nv5_aigateway_options o INNER JOIN nv5_aigateway_config c ON c.config_name='usd_rate' SET o.value=c.config_value WHERE o.name='Price' AND o.value='7.3';
