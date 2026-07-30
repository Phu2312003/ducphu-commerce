# Backend API

REST API PHP 8.1+ cho DucPhu Commerce. Backend dùng kiến trúc nhẹ, không phụ thuộc framework:

```text
public/index.php       HTTP entry point
routes/api.php         Route definitions
src/Controllers        HTTP orchestration
src/Services           Business logic, payment, media and audit
src/Repositories       MySQL queries through PDO
src/Middleware         Authentication and Admin authorization
src/Support            JWT, validation, rate limit and image utilities
database/              Schema, seed and safe migration scripts
bin/                   CLI reconciliation
tests/                 Payment, image and transaction tests
```

## Cấu hình local

1. Copy `backend/.env.example` thành `backend/.env`.
2. Cập nhật `APP_URL`, `FRONTEND_URL`, `CORS_ORIGIN` và các biến `DB_*`.
3. Import:

```bash
mysql -u root -p your_local_database < backend/database/schema.sql
mysql -u root -p your_local_database < backend/database/seed.sql
```

4. Seed không tạo credential Admin dùng chung. Copy
   `database/rotate_admin_credentials.example.sql` thành `database/create_admin.sql`, thay
   email và bcrypt hash placeholder, rồi import file riêng tư này. Không commit
   `create_admin.sql`.
5. Chạy từ project root:

```bash
php -S localhost:8000 -t backend/public backend/public/index.php
```

Không dùng credential production trong local và không commit `.env`.

## Authentication và quyền truy cập

- Public endpoint không yêu cầu Bearer token.
- User endpoint dùng JWT Bearer và kiểm tra tài khoản còn active.
- Admin endpoint đi qua cả `AuthMiddleware` và `AdminMiddleware`.
- Phiên Admin lưu token hash, metadata đăng nhập và audit activity; raw token không được lưu trong database.
- Login, checkout, contact, upload và payment status được rate limit.

## Order và tính toàn vẹn dữ liệu

- Backend đọc lại product/price/stock từ database, không tin tổng tiền do frontend gửi.
- Checkout tạo snapshot `order_items` và cập nhật tồn kho trong transaction.
- PayOS checkout dùng idempotency hash và request hash để một key không thể tạo hai nội dung đơn khác nhau.
- Unique constraints bảo vệ order number, provider order code và public status token.
- Các chuyển đổi trạng thái quan trọng dùng transaction/row lock.

## Thanh toán PayOS tự động

PayOS được tắt mặc định trong file mẫu. Để bật:

```env
PAYOS_ENABLED=true
PAYOS_CLIENT_ID=<client-id>
PAYOS_API_KEY=<api-key>
PAYOS_CHECKSUM_KEY=<checksum-key>
PAYOS_RETURN_URL=https://your-domain.example/payment-result
PAYOS_CANCEL_URL=https://your-domain.example/payment-result?cancel=true
PAYOS_EXPIRE_MINUTES=30
PAYOS_RECONCILE_LIMIT=10
```

Webhook:

```text
POST https://your-domain.example/api/v1/payments/payos/webhook
```

Luồng xử lý:

1. Checkout tạo order và payment placeholder có idempotency/public status token hash.
2. Backend tạo payment link PayOS và xác minh response trước khi lưu.
3. PayOS gửi webhook; backend canonicalize dữ liệu và xác minh HMAC bằng `PAYOS_CHECKSUM_KEY`.
4. `payments.status`, `orders.payment_status` và `orders.status` được cập nhật atomically.
5. Webhook lặp có thể sửa trạng thái order còn lệch nhưng không tạo side effect trùng; callback thất bại đến muộn không hạ giao dịch đã `paid`.
6. Frontend có thể đọc trạng thái qua `/api/v1/payments/payos/status` khi cung cấp đúng order code và status token.

Reconciliation cho payment pending:

```bash
php backend/bin/reconcile_payos.php
```

CLI có non-blocking file lock để tránh hai job chạy đồng thời. Trên production nên chạy định kỳ bằng cron và theo dõi PHP error log.

`bank_qr` vẫn tồn tại như phương thức chuyển khoản dự phòng và cần đối soát thủ công; xác nhận tự động chỉ áp dụng cho phương thức `payos`. `cod` không tạo QR.

## Upload và thư viện ảnh Admin

- `POST /api/v1/admin/uploads` nhận multipart field `file` và `usage`: `general`, `product`, `category`, `banner`, `news`, `page` hoặc `logo`.
- Chỉ nhận JPEG, PNG hoặc WebP. Backend kiểm tra MIME thật, kích thước, số pixel và lưu tên ngẫu nhiên trong `uploads/YYYY/MM/`.
- Khi GD có decoder phù hợp, ảnh được kiểm tra theo `memory_limit`, xoay theo EXIF, thu nhỏ cạnh dài và re-encode.
- Khi thiếu GD/decoder, backend chỉ giữ ảnh an toàn không vượt giới hạn đầu ra và trả hướng dẫn phù hợp cho ảnh lớn.
- `GET /api/v1/admin/media` trả ảnh upload cùng URL ảnh đang được database tham chiếu; server không tải nội dung URL bên ngoài.
- URL ảnh trong database chỉ chấp nhận HTTPS hoặc `/uploads/...` an toàn, tối đa 255 ký tự.
- Gallery sản phẩm tối đa 24 ảnh, khử trùng lặp, ảnh đầu là ảnh chính và được lưu cùng sản phẩm trong transaction.
- Upload có rate limit và storage quota; backend không tự xóa media.

Giới hạn ứng dụng mặc định:

```env
UPLOAD_MAX_BYTES=12582912
UPLOAD_MAX_EDGE=12000
UPLOAD_MAX_PIXELS=20000000
UPLOAD_OUTPUT_MAX_EDGE=2400
UPLOAD_WEBP_QUALITY=84
UPLOAD_RATE_LIMIT_MAX=30
UPLOAD_RATE_LIMIT_WINDOW=60
UPLOAD_STORAGE_QUOTA_BYTES=1073741824
MEDIA_SCAN_MAX_FILES=5000
```

Giới hạn PHP trên hosting phải lớn hơn giới hạn ứng dụng, ví dụ `upload_max_filesize=16M`, `post_max_size=18M`, `memory_limit=256M`. Khuyến nghị bật `fileinfo`, `gd`, `exif` và WEBP support.

## Test

Các test độc lập, không yêu cầu database:

```bash
php backend/tests/run.php
```

Integration tests:

```bash
php backend/tests/product_gallery_integration_test.php
php backend/tests/payos_repository_integration_test.php
```

Integration test sẽ từ chối chạy nếu `APP_ENV` không phải `testing` hoặc tên database không bắt đầu bằng prefix cô lập tương ứng (`codex_media_test_`, `codex_payos_test_`). Không chạy chúng trên database local dùng hằng ngày hoặc production.

PHP syntax check từ project root:

```powershell
Get-ChildItem backend -Recurse -Filter *.php |
  ForEach-Object { php -l $_.FullName }
```

## Deploy

1. Giữ source backend ngoài document root nếu hosting cho phép.
2. Nếu dùng layout `public_html/app-backend`, giữ `.htaccess` bảo vệ thư mục và `.env`.
3. Tạo `.env` trực tiếp trên hosting với `APP_ENV=production`, `APP_DEBUG=false` và JWT secret riêng.
4. Cấp quyền ghi tối thiểu cho `storage/` và thư mục upload; không dùng `0777` nếu không bắt buộc.
5. Đảm bảo request `/api/v1/*` được rewrite vào PHP entry point.
6. Đăng ký webhook PayOS bằng HTTPS và chạy reconciliation cron.
7. Xác nhận URL `.env` trả `403/404`, Admin API trả `401` khi chưa đăng nhập và webhook chữ ký sai bị từ chối.

Xem [hướng dẫn shared hosting](../docs/DEPLOY_SHARED_HOSTING.md) và [go-live checklist](../docs/PRODUCTION_GO_LIVE.md).
