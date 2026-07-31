SET NAMES utf8mb4;

START TRANSACTION;

-- Idempotent portfolio profile update for an existing production database.
-- This script does not alter the schema or remove business data.
INSERT INTO settings (setting_key, setting_value, setting_group, input_type, label, updated_at) VALUES
  ('site_name', 'DucPhu Commerce', 'general', 'text', 'Tên website', NOW()),
  ('site_description', 'Dự án thương mại điện tử full-stack do Lương Đức Phú xây dựng với React, TypeScript, PHP và MySQL.', 'general', 'textarea', 'Mô tả website', NOW()),
  ('contact_phone', '+84 917 829 075', 'general', 'text', 'Số điện thoại', NOW()),
  ('contact_email', 'luongducphucv@gmail.com', 'general', 'email', 'Email liên hệ', NOW()),
  ('contact_address', 'Bến Cát, Bình Dương', 'general', 'text', 'Địa chỉ', NOW())
ON DUPLICATE KEY UPDATE
  setting_value = VALUES(setting_value),
  setting_group = VALUES(setting_group),
  input_type = VALUES(input_type),
  label = VALUES(label),
  updated_at = VALUES(updated_at);

INSERT INTO pages (slug, title, summary, content, banner_url, is_active, created_at, updated_at) VALUES
  ('about', 'DucPhu Commerce — Full-Stack E-Commerce Platform', 'Dự án cá nhân do Lương Đức Phú thiết kế, phát triển, kiểm thử và triển khai trên shared hosting.', 'DucPhu Commerce kết hợp React và TypeScript cho storefront và Admin CMS, PHP REST API theo kiến trúc Controller–Service–Repository cùng MySQL cho dữ liệu quan hệ.\n\nDự án tập trung vào tính toàn vẹn của checkout, quản lý tồn kho, JWT và phân quyền, upload ảnh an toàn, PayOS webhook, idempotency, reconciliation và các quality gates tự động.', 'https://images.unsplash.com/photo-1520607162513-77705c0f0d4a?w=1400&h=500&fit=crop', 1, NOW(), NOW()),
  ('contact', 'Liên hệ với Lương Đức Phú', 'Trao đổi cơ hội Full-stack Developer, Front-End Developer hoặc các dự án phát triển ứng dụng web.', 'Bạn có thể liên hệ với tôi qua email luongducphucv@gmail.com, số điện thoại +84 917 829 075 hoặc gửi nội dung qua biểu mẫu này. Yêu cầu sẽ được lưu trong Admin để tôi theo dõi và phản hồi.', 'https://images.unsplash.com/photo-1521791136064-7986c2920216?w=1400&h=500&fit=crop', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
  title = VALUES(title),
  summary = VALUES(summary),
  content = VALUES(content),
  updated_at = VALUES(updated_at);

-- Remove only the three known placeholder social links currently used in production.
-- Real social links added later are left untouched.
UPDATE settings
SET setting_value = '',
    updated_at = NOW()
WHERE (setting_key = 'facebook_url' AND setting_value = 'https://facebook.com/shoppedducphu')
   OR (setting_key = 'instagram_url' AND setting_value = 'https://instagram.com/shoppedducphu')
   OR (setting_key = 'youtube_url' AND setting_value = 'https://youtube.com/@shoppedducphu');

COMMIT;
