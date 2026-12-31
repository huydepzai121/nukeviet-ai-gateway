-- Nâng cấp AI Gateway 5.0.13 lên 5.0.14 (tên phương thức nạp mặc định).
-- Chép mã mới rồi chạy tệp này. Chạy lại nhiều lần cũng không sao.
-- Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
SET NAMES utf8mb4;

-- Chỉ đổi ba tên mặc định bằng tiếng Trung, các tên site đã tự đặt thì giữ nguyên
UPDATE nv5_aigateway_options
 SET value = REPLACE(REPLACE(REPLACE(value, '"name":"支付宝"', '"name":"Alipay"'), '"name":"微信"', '"name":"WeChat Pay"'), '"name":"自定义1"', '"name":"Phương thức khác"')
 WHERE name = 'PayMethods';
