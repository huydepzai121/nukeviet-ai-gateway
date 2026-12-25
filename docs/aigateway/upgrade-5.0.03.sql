-- Nâng cấp AI Gateway 5.0.02 lên 5.0.03 (tiết kiệm token, lời nhắc riêng). Mọi mục đều tắt cho tới khi bật trong quản trị.
-- Chạy trước khi chép mã mới lên site. Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
ALTER TABLE nv5_aigateway_config MODIFY config_value mediumtext NOT NULL;
INSERT INTO nv5_aigateway_config (config_name, config_value) VALUES
('rtk_enabled', '0'),
('caveman_level', ''),
('ponytail_level', ''),
('prompt_preset', ''),
('prompt_presets', '[]');
