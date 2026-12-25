-- Nâng cấp AI Gateway 5.0.05 lên 5.0.06 (Vertex AI, model dự phòng cho ảnh và PDF, thử lại khi lỗi tạm thời).
-- Chạy trước khi chép mã mới lên site. Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
ALTER TABLE nv5_aigateway_upstreams ADD access_token text NULL COMMENT 'Token Google Cloud còn hạn, mã hóa bằng sitekey' AFTER api_key;
INSERT INTO nv5_aigateway_config (config_name, config_value) VALUES
('upstream_retry', '1'),
('capacity_adapter', '{}');
