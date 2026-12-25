-- Nâng cấp AI Gateway 5.0.01 lên 5.0.02 (Smart Router).
-- Chạy trước khi chép mã mới lên site. Đổi nv5_aigateway nếu site dùng tiền tố bảng hoặc tên module khác.
ALTER TABLE nv5_aigateway_combos
 MODIFY strategy varchar(20) NOT NULL DEFAULT 'fallback' COMMENT 'fallback|round-robin|fusion|smart',
 ADD router_model varchar(150) NOT NULL DEFAULT '' COMMENT 'Model System One chọn model cho smart' AFTER judge_model,
 ADD smart_policy varchar(20) NOT NULL DEFAULT 'smart' COMMENT 'smart|strict|per-turn|custom' AFTER router_model,
 ADD smart_threshold tinyint(3) unsigned NOT NULL DEFAULT '80' COMMENT 'Ngưỡng tin cậy (%) của custom' AFTER smart_policy;
CREATE TABLE nv5_aigateway_combo_sessions (
 session_hash char(40) NOT NULL,
 model varchar(150) NOT NULL DEFAULT '',
 last_used int(11) unsigned NOT NULL DEFAULT '0',
 PRIMARY KEY (session_hash),
 KEY last_used (last_used)
) ENGINE=InnoDB;
