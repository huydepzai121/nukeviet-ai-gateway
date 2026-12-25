-- Nâng cấp AI Gateway 5.0.04 lên 5.0.05 (ảnh, giọng nói, video, tìm kiếm web). Model đang có giữ nguyên loại và giá.
-- Chạy trước khi chép mã mới lên site. Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
ALTER TABLE nv5_aigateway_models
 ADD kind varchar(10) NOT NULL DEFAULT '' COMMENT 'Trống là chat và embeddings, còn lại: image, tts, stt, video, web' AFTER title,
 ADD price_unit decimal(12,6) NOT NULL DEFAULT '0.000000' COMMENT 'Giá mỗi ảnh, mỗi phút âm thanh, mỗi giây video hoặc mỗi lượt gọi' AFTER price_cache_read;
ALTER TABLE nv5_aigateway_logs ADD units decimal(12,3) NOT NULL DEFAULT '0.000' COMMENT 'Số ảnh, phút, giây hoặc lượt gọi' AFTER cache_read_tokens;
