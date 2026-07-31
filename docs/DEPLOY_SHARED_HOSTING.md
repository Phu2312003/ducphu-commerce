# Triển khai trên cPanel/shared hosting

Tài liệu này mô tả cách triển khai source hiện tại lên Apache hoặc LiteSpeed khi domain trỏ vào `public_html`. Không commit hoặc gửi kèm `.env`, database dump, ảnh khách hàng hay credential cPanel trong release.

## 1. Chuẩn bị

- Domain đã trỏ DNS về hosting và có SSL hợp lệ.
- PHP 8.1+ với `pdo_mysql`, `fileinfo`, `curl`; khuyến nghị `gd`, `exif` và WEBP support.
- MySQL 8+ hoặc MariaDB tương thích.
- Apache/LiteSpeed cho phép rewrite bằng `.htaccess`.
- Có bản backup mã nguồn và database trước khi cập nhật.

Không đưa URL đăng nhập cPanel, username, password, API key hoặc thông tin tài khoản ngân hàng vào issue, chat công khai hay repository.

## 2. Build frontend

Tạo `.env.production.local` ở máy build và không commit file này:

```env
VITE_API_BASE_URL=/api/v1
VITE_PAYOS_ENABLED=true
```

Nếu môi trường demo không cho phép thanh toán thật, đặt `VITE_PAYOS_ENABLED=false`.

```bash
npm ci
npm run check
npm test
npm run build
```

Chỉ đóng gói nội dung mới sinh trong `dist/`; không đưa `node_modules/` vào hosting.

## 3. Layout cho `public_html`

Với layout production đang dùng, kết quả triển khai có dạng:

```text
public_html/
  .htaccess
  index.html
  index.php
  assets/
  images/
  uploads/
    .htaccess
  app-backend/
    .env
    .htaccess
    bin/
    bootstrap/
    config/
    routes/
    src/
    storage/
```

- Copy frontend build vào `public_html`.
- Copy backend application vào `public_html/app-backend`.
- Giữ `public_html/index.php` và `.htaccess` đúng với entry point/rewrite của release hiện tại.
- Không ghi đè ảnh trong `uploads/` khi cập nhật frontend.
- Đảm bảo truy cập trực tiếp `app-backend/.env` bị từ chối.

Nếu hosting cho phép đổi document root, có thể đặt backend ngoài `public_html` và chỉ expose entry point cùng static assets. Đây là layout an toàn hơn, nhưng cần điều chỉnh `PUBLIC_PATH` theo hạ tầng thực tế.

## 4. Database

1. Tạo database và user riêng cho ứng dụng trong cPanel.
2. Cấp đúng quyền trên duy nhất database đó.
3. Import [schema.sql](../backend/database/schema.sql).
4. Chỉ import [seed.sql](../backend/database/seed.sql) khi cần dữ liệu khởi tạo.
5. Với database đã có dữ liệu, đọc và chạy đúng migration cần thiết; luôn thực hiện truy vấn audit trước các unique index.
6. Xóa dữ liệu demo và tạo credential Admin mới trước khi public.

Với bản production DucPhu Commerce đã tồn tại, sau khi backup hãy import riêng
[update_portfolio_profile.sql](../backend/database/update_portfolio_profile.sql) để cập nhật tên dự án,
thông tin tác giả và nội dung About/Contact. Script này có thể chạy lại, không đổi schema và không
được thay thế bằng việc import lại `schema.sql` hoặc toàn bộ `seed.sql`.

Không chạy test integration trên database production. Các test này có guard nhưng vẫn phải dùng database cô lập.

## 5. Cấu hình backend

Copy `backend/.env.production.example` thành `public_html/app-backend/.env`, sau đó nhập giá trị thật trực tiếp trên hosting:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.example
FRONTEND_URL=https://your-domain.example
CORS_ORIGIN=https://your-domain.example
PUBLIC_PATH=../

JWT_SECRET=<random-secret-at-least-64-characters>

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=<cpanel-database>
DB_USERNAME=<cpanel-database-user>
DB_PASSWORD=<strong-database-password>
```

Tạo JWT secret bằng nguồn ngẫu nhiên an toàn. Ví dụ PowerShell:

```powershell
-join ((48..57)+(65..90)+(97..122) | Get-Random -Count 80 | ForEach-Object {[char]$_})
```

Đặt quyền file `.env` hạn chế nhất mà PHP vẫn đọc được; thông thường là `0600` hoặc `0640` tùy cấu hình hosting.

## 6. Cấu hình PayOS

Trong `app-backend/.env`:

```env
PAYOS_ENABLED=true
PAYOS_CLIENT_ID=<payos-client-id>
PAYOS_API_KEY=<payos-api-key>
PAYOS_CHECKSUM_KEY=<payos-checksum-key>
PAYOS_RETURN_URL=https://your-domain.example/payment-result
PAYOS_CANCEL_URL=https://your-domain.example/payment-result?cancel=true
PAYOS_EXPIRE_MINUTES=30
PAYOS_RECONCILE_LIMIT=10
```

Đăng ký webhook trong PayOS:

```text
https://your-domain.example/api/v1/payments/payos/webhook
```

Backend xác minh HMAC trước khi cập nhật payment/order. Không dùng một endpoint khác để “giả lập” webhook và không log request chứa secret.

Tạo cron reconciliation theo tần suất phù hợp với hosting, ví dụ mỗi 5 phút:

```cron
*/5 * * * * /usr/local/bin/php -q /home/<cpanel-user>/public_html/app-backend/bin/reconcile_payos.php >/dev/null 2>&1
```

Đường dẫn PHP/home thay đổi theo nhà cung cấp. Chạy lệnh thủ công một lần và kiểm tra PHP error log trước khi bật cron.

## 7. Upload và permission

- Directory thường dùng `0755`, file dùng `0644`; không dùng `0777` nếu hosting không bắt buộc.
- PHP cần quyền ghi vào `public_html/uploads/` và `app-backend/storage/`.
- Giữ `.htaccess` trong `uploads/` để chặn thực thi script.
- Đồng bộ giới hạn `upload_max_filesize`, `post_max_size`, `memory_limit` với các biến `UPLOAD_*`.

## 8. Smoke test

Sau mỗi lần deploy:

```text
GET  /                              -> 200
GET  /api/v1/bootstrap              -> 200 JSON
GET  /api/v1/admin/media            -> 401 khi chưa đăng nhập
GET  /app-backend/.env              -> 403/404
POST /api/v1/payments/payos/webhook -> từ chối payload/chữ ký không hợp lệ
```

Kiểm tra thêm:

- Refresh trực tiếp một route SPA như `/products`.
- Đăng ký/đăng nhập, cart và checkout COD.
- Upload JPEG/PNG/WebP ở Admin và mở lại gallery.
- Tạo một giao dịch PayOS giá trị kiểm thử được phê duyệt; xác nhận webhook tự đổi trạng thái.
- Thử callback lặp để xác nhận không tạo side effect trùng.
- Kiểm tra HTTPS, CORS và cookie/header trên production.

## 9. Rollback

1. Bật maintenance hoặc tạm dừng mutation nếu cần.
2. Khôi phục bản backup code gần nhất.
3. Chỉ rollback database bằng backup/migration đã kiểm thử; không xóa thủ công order/payment.
4. Kiểm tra lại schema version, bootstrap API, checkout và reconciliation.
5. Ghi lại nguyên nhân, phạm vi và thời điểm rollback mà không ghi secret/PII.
