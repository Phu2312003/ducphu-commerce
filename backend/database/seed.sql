SET NAMES utf8mb4;

INSERT INTO roles (id, name, slug, description) VALUES
  (1, 'Administrator', 'admin', 'Quản trị toàn bộ hệ thống'),
  (2, 'Customer', 'user', 'Khách hàng mua sắm');

-- Seed intentionally does not publish reusable Admin credentials.
-- Create a private Admin after import with rotate_admin_credentials.example.sql.

INSERT INTO settings (setting_key, setting_value, setting_group, input_type, label, updated_at) VALUES
  ('site_name', 'DucPhu Commerce', 'general', 'text', 'Tên website', NOW()),
  ('site_logo', 'https://images.unsplash.com/photo-1599305445671-ac291c95aaa9?w=200&h=200&fit=crop', 'general', 'text', 'Logo website', NOW()),
  ('site_description', 'Dự án thương mại điện tử full-stack do Lương Đức Phú xây dựng với React, TypeScript, PHP và MySQL.', 'general', 'textarea', 'Mô tả website', NOW()),
  ('contact_phone', '+84 917 829 075', 'general', 'text', 'Số điện thoại', NOW()),
  ('contact_email', 'luongducphucv@gmail.com', 'general', 'email', 'Email liên hệ', NOW()),
  ('contact_address', 'Bến Cát, Bình Dương', 'general', 'text', 'Địa chỉ', NOW()),
  ('facebook_url', '', 'social', 'text', 'Facebook', NOW()),
  ('instagram_url', '', 'social', 'text', 'Instagram', NOW()),
  ('youtube_url', '', 'social', 'text', 'Youtube', NOW()),
  ('hero_title', 'Thiết bị chính hãng, dữ liệu vận hành thật, sẵn sàng triển khai thực tế.', 'general', 'text', 'Tiêu đề hero', NOW()),
  ('hero_subtitle', 'Từ danh mục, sản phẩm đến đơn hàng và thanh toán QR đều được quản lý tập trung bằng Admin.', 'general', 'textarea', 'Mô tả hero', NOW());

INSERT INTO pages (slug, title, summary, content, banner_url, is_active, created_at, updated_at) VALUES
  ('about', 'DucPhu Commerce — Full-Stack E-Commerce Platform', 'Dự án cá nhân do Lương Đức Phú thiết kế, phát triển, kiểm thử và triển khai trên shared hosting.', 'DucPhu Commerce kết hợp React và TypeScript cho storefront và Admin CMS, PHP REST API theo kiến trúc Controller–Service–Repository cùng MySQL cho dữ liệu quan hệ.\n\nDự án tập trung vào tính toàn vẹn của checkout, quản lý tồn kho, JWT và phân quyền, upload ảnh an toàn, PayOS webhook, idempotency, reconciliation và các quality gates tự động.', 'https://images.unsplash.com/photo-1520607162513-77705c0f0d4a?w=1400&h=500&fit=crop', 1, NOW(), NOW()),
  ('contact', 'Liên hệ với Lương Đức Phú', 'Trao đổi cơ hội Full-stack Developer, Front-End Developer hoặc các dự án phát triển ứng dụng web.', 'Bạn có thể liên hệ với tôi qua email luongducphucv@gmail.com, số điện thoại +84 917 829 075 hoặc gửi nội dung qua biểu mẫu này. Yêu cầu sẽ được lưu trong Admin để tôi theo dõi và phản hồi.', 'https://images.unsplash.com/photo-1521791136064-7986c2920216?w=1400&h=500&fit=crop', 1, NOW(), NOW());

INSERT INTO categories (id, parent_id, name, slug, description, image_url, is_active, display_order, created_at, updated_at) VALUES
  (1, NULL, 'Điện thoại', 'dien-thoai', 'Điện thoại chính hãng, flagship và tầm trung.', 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=800&h=500&fit=crop', 1, 1, NOW(), NOW()),
  (2, NULL, 'Laptop', 'laptop', 'Laptop văn phòng, sáng tạo nội dung và gaming.', 'https://images.unsplash.com/photo-1496181133206-80ce9b88a853?w=800&h=500&fit=crop', 1, 2, NOW(), NOW()),
  (3, NULL, 'Tai nghe', 'tai-nghe', 'Tai nghe true wireless và over-ear chống ồn.', 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=800&h=500&fit=crop', 1, 3, NOW(), NOW()),
  (4, NULL, 'Đồng hồ thông minh', 'dong-ho-thong-minh', 'Smartwatch thể thao và lifestyle.', 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?w=800&h=500&fit=crop', 1, 4, NOW(), NOW());

INSERT INTO products (id, category_id, name, slug, sku, short_description, long_description, price, sale_price, stock, status, is_featured, meta_title, meta_description, created_at, updated_at) VALUES
  (1, 1, 'iPhone 15 Pro Max 256GB', 'iphone-15-pro-max-256gb', 'IP15PM-256', 'Flagship Apple với khung titan, camera 48MP và pin bền bỉ.', 'iPhone 15 Pro Max mang lại hiệu năng cao với chip A17 Pro, màn hình sáng, khả năng quay video chuyên nghiệp và trải nghiệm iOS tối ưu cho người dùng cao cấp.', 34990000, 29990000, 25, 'published', 1, 'iPhone 15 Pro Max 256GB', 'iPhone 15 Pro Max chính hãng, giao nhanh toàn quốc.', NOW(), NOW()),
  (2, 1, 'Samsung Galaxy S24 Ultra 512GB', 'samsung-galaxy-s24-ultra-512gb', 'SS-S24U-512', 'Màn hình lớn, bút S Pen tích hợp và AI hỗ trợ đa tác vụ.', 'Galaxy S24 Ultra sở hữu camera 200MP, khung bền bỉ và hệ sinh thái Android tối ưu cho công việc lẫn giải trí.', 32990000, 28990000, 18, 'published', 1, 'Samsung Galaxy S24 Ultra 512GB', 'Galaxy S24 Ultra chính hãng, giá tốt.', NOW(), NOW()),
  (3, 2, 'MacBook Pro 14 M3 Pro', 'macbook-pro-14-m3-pro', 'MBP14-M3PRO', 'Laptop sáng tạo nội dung với màn hình XDR và hiệu năng mạnh.', 'MacBook Pro 14 inch M3 Pro phù hợp cho nhà phát triển, editor và designer cần hiệu năng ổn định, pin tốt và màn hình chuẩn màu.', 58990000, 52990000, 12, 'published', 1, 'MacBook Pro 14 M3 Pro', 'MacBook Pro 14 inch M3 Pro chính hãng.', NOW(), NOW()),
  (4, 2, 'Dell XPS 15 9530', 'dell-xps-15-9530', 'DL-XPS15-9530', 'Laptop Windows cao cấp cho công việc và sáng tạo.', 'Dell XPS 15 9530 có thiết kế premium, cấu hình mạnh và phù hợp môi trường doanh nghiệp cần laptop Windows linh hoạt.', 45990000, NULL, 9, 'published', 0, 'Dell XPS 15 9530', 'Dell XPS 15 chính hãng.', NOW(), NOW()),
  (5, 3, 'AirPods Pro 2 USB-C', 'airpods-pro-2-usbc', 'APRO2-USBC', 'Tai nghe không dây chống ồn chủ động và xuyên âm thông minh.', 'AirPods Pro 2 phù hợp người dùng iPhone cần trải nghiệm kết nối ổn định, âm thanh cân bằng và thao tác tiện lợi.', 6490000, 5790000, 40, 'published', 1, 'AirPods Pro 2 USB-C', 'AirPods Pro 2 chính hãng.', NOW(), NOW()),
  (6, 3, 'Sony WH-1000XM5', 'sony-wh-1000xm5', 'SONY-XM5', 'Over-ear chống ồn tốt, pin dài và đeo êm.', 'Sony WH-1000XM5 phù hợp cho người làm việc tập trung, hay di chuyển hoặc cần chất âm cân bằng để nghe hàng ngày.', 8990000, NULL, 14, 'published', 0, 'Sony WH-1000XM5', 'Sony WH-1000XM5 chống ồn cao cấp.', NOW(), NOW()),
  (7, 4, 'Apple Watch Series 9 45mm', 'apple-watch-series-9-45mm', 'AWS9-45', 'Smartwatch đồng bộ iPhone, theo dõi sức khỏe và luyện tập.', 'Apple Watch Series 9 hỗ trợ theo dõi vận động, nhịp tim, giấc ngủ và mang lại trải nghiệm liền mạch cho người dùng Apple.', 11990000, 10490000, 16, 'published', 1, 'Apple Watch Series 9 45mm', 'Apple Watch Series 9 chính hãng.', NOW(), NOW()),
  (8, 4, 'Samsung Galaxy Watch 6 Classic', 'samsung-galaxy-watch-6-classic', 'SS-WATCH6C', 'Thiết kế sang, vòng bezel xoay và theo dõi sức khỏe toàn diện.', 'Galaxy Watch 6 Classic phù hợp người dùng Android cần đồng hồ thời trang nhưng vẫn đủ tính năng thể thao và công việc.', 7990000, 7390000, 11, 'published', 0, 'Samsung Galaxy Watch 6 Classic', 'Samsung Galaxy Watch 6 Classic.', NOW(), NOW());

INSERT INTO product_images (product_id, image_url, alt_text, is_primary, display_order, created_at) VALUES
  (1, 'https://images.unsplash.com/photo-1592286927505-2fd0dc7a3b90?w=1000&h=1000&fit=crop', 'iPhone 15 Pro Max front', 1, 1, NOW()),
  (1, 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=1000&h=1000&fit=crop', 'iPhone 15 Pro Max lifestyle', 0, 2, NOW()),
  (2, 'https://images.unsplash.com/photo-1610945415295-d9bbf067e59c?w=1000&h=1000&fit=crop', 'Samsung Galaxy S24 Ultra', 1, 1, NOW()),
  (2, 'https://images.unsplash.com/photo-1598327105666-5b89351aff97?w=1000&h=1000&fit=crop', 'Samsung Galaxy S24 Ultra secondary', 0, 2, NOW()),
  (3, 'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?w=1000&h=1000&fit=crop', 'MacBook Pro 14', 1, 1, NOW()),
  (3, 'https://images.unsplash.com/photo-1496181133206-80ce9b88a853?w=1000&h=1000&fit=crop', 'MacBook Pro 14 workspace', 0, 2, NOW()),
  (4, 'https://images.unsplash.com/photo-1593642632823-8f785ba67e45?w=1000&h=1000&fit=crop', 'Dell XPS 15', 1, 1, NOW()),
  (5, 'https://images.unsplash.com/photo-1606841837239-c5a1a4a07af7?w=1000&h=1000&fit=crop', 'AirPods Pro 2', 1, 1, NOW()),
  (6, 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=1000&h=1000&fit=crop', 'Sony WH-1000XM5', 1, 1, NOW()),
  (7, 'https://images.unsplash.com/photo-1434493789847-2f02dc6ca35d?w=1000&h=1000&fit=crop', 'Apple Watch Series 9', 1, 1, NOW()),
  (8, 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?w=1000&h=1000&fit=crop', 'Samsung Galaxy Watch 6 Classic', 1, 1, NOW());

INSERT INTO banners (title, subtitle, image_url, link_url, position, is_active, display_order, created_at, updated_at) VALUES
  ('Siêu sale flagship', 'Ưu đãi mạnh cho dòng máy cao cấp', 'https://images.unsplash.com/photo-1556656793-08538906a9f8?w=1400&h=500&fit=crop', '/products?category=dien-thoai', 'home_hero', 1, 1, NOW(), NOW()),
  ('Laptop cho dân sáng tạo', 'Cấu hình mạnh, màu sắc chuẩn, pin bền', 'https://images.unsplash.com/photo-1484788984921-03950022c9ef?w=1400&h=500&fit=crop', '/products?category=laptop', 'home_hero', 1, 2, NOW(), NOW()),
  ('Tai nghe chống ồn', 'Làm việc tập trung hơn mỗi ngày', 'https://images.unsplash.com/photo-1590658268037-6bf12165a8df?w=1400&h=500&fit=crop', '/products?category=tai-nghe', 'home_hero', 1, 3, NOW(), NOW());

INSERT INTO news (author_id, title, slug, excerpt, content, thumbnail_url, status, published_at, created_at, updated_at) VALUES
  (NULL, '5 tiêu chí chọn laptop cho doanh nghiệp vừa và nhỏ', '5-tieu-chi-chon-laptop-cho-doanh-nghiep', 'Kinh nghiệm chọn laptop bền, dễ bảo trì và phù hợp ngân sách thực tế cho team vận hành.', 'Bài viết tổng hợp cách chọn laptop theo nhu cầu kế toán, vận hành, bán hàng và quản lý. Nội dung được tối ưu để dùng cho blog bán hàng hoặc tư vấn SEO.', 'https://images.unsplash.com/photo-1496181133206-80ce9b88a853?w=1000&h=600&fit=crop', 'published', NOW(), NOW(), NOW()),
  (NULL, 'QR thanh toán trong ecommerce hoạt động như thế nào?', 'qr-thanh-toan-trong-ecommerce-hoat-dong-nhu-the-nao', 'Giải thích luồng tạo đơn hàng, sinh QR, đối soát và xác nhận thanh toán trong website bán hàng.', 'Khi khách hàng tạo đơn, hệ thống lưu order và payment record rồi khởi tạo link PayOS. Webhook được xác minh chữ ký HMAC và xử lý idempotent để tự động xác nhận thanh toán mà không cập nhật tồn kho hai lần.', 'https://images.unsplash.com/photo-1556742049-0cfed4f6a45d?w=1000&h=600&fit=crop', 'published', NOW(), NOW(), NOW());
