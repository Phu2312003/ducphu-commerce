# Production Go-Live Checklist

Checklist này không chứa credential hoặc thông tin ngân hàng thật. Mọi giá trị trong dấu `<...>` phải được nhập riêng trên hosting và không commit.

## 1. Secret và cấu hình ứng dụng

- [ ] Copy `.env.production.example` thành `.env` trực tiếp trên hosting.
- [ ] `APP_ENV=production`.
- [ ] `APP_DEBUG=false`.
- [ ] `APP_URL`, `FRONTEND_URL` và `CORS_ORIGIN` dùng đúng domain HTTPS.
- [ ] `JWT_SECRET` ngẫu nhiên, tối thiểu 64 ký tự và khác mọi môi trường khác.
- [ ] Credential MySQL chỉ có quyền trên database của ứng dụng.
- [ ] Mail credential, PayOS keys và thông tin tài khoản nhận tiền không xuất hiện trong source, docs hoặc log.
- [ ] Truy cập trực tiếp `app-backend/.env` trả `403` hoặc `404`.

Ví dụ tạo JWT secret bằng PowerShell:

```powershell
-join ((48..57)+(65..90)+(97..122) | Get-Random -Count 80 | ForEach-Object {[char]$_})
```

## 2. Database và tài khoản

- [ ] Backup database trước khi import/migrate.
- [ ] Import [schema.sql](../backend/database/schema.sql) trên database mới.
- [ ] Với database cũ, chạy audit duplicate trước migration PayOS.
- [ ] Dùng [production_cleanup.sql](../backend/database/production_cleanup.sql) để tham khảo quy trình xóa fixture.
- [ ] Với deployment portfolio hiện có, chạy [update_portfolio_profile.sql](../backend/database/update_portfolio_profile.sql) sau khi backup; không import lại schema/seed.
- [ ] Tạo Admin riêng từ `rotate_admin_credentials.example.sql`; không dùng credential dùng chung hoặc commit file đã điền.
- [ ] Không tạo hoặc công bố tài khoản Admin toàn quyền cho public demo.
- [ ] Nếu cần reviewer truy cập, tạo tài khoản chỉ đọc, giới hạn thời gian và reset dữ liệu định kỳ.

Tạo bcrypt hash mà không ghi mật khẩu vào source:

```bash
php -r "echo password_hash(getenv('ADMIN_PASSWORD'), PASSWORD_BCRYPT), PHP_EOL;"
```

Đặt `ADMIN_PASSWORD` tạm thời trong terminal an toàn và xóa khỏi session history theo quy trình vận hành của bạn.

## 3. PayOS tự động

- [ ] `PAYOS_ENABLED=true` ở backend chỉ khi môi trường được phép tạo giao dịch thật.
- [ ] `PAYOS_CLIENT_ID`, `PAYOS_API_KEY`, `PAYOS_CHECKSUM_KEY` đã nhập trực tiếp trên hosting.
- [ ] Return/cancel URL dùng HTTPS và trỏ tới `/payment-result`.
- [ ] Frontend được build với `VITE_PAYOS_ENABLED=true`.
- [ ] Webhook đã đăng ký tại `https://<your-domain>/api/v1/payments/payos/webhook`.
- [ ] Payload sai chữ ký bị từ chối.
- [ ] Payment hợp lệ tự chuyển sang `paid` và order được cập nhật atomically.
- [ ] Gửi webhook lặp không tạo side effect trùng.
- [ ] Callback đến muộn không hạ payment từ `paid` xuống trạng thái thất bại.
- [ ] Cron `backend/bin/reconcile_payos.php` chạy thành công và có single-process lock.
- [ ] Admin sync/force-close chỉ dùng sau khi đã đối chiếu PayOS.

Với public portfolio, ưu tiên tắt PayOS thật hoặc dùng dataset/môi trường tách biệt. Không yêu cầu nhà tuyển dụng chuyển tiền để đánh giá dự án.

## 4. Upload và media

- [ ] `fileinfo`, `gd`, `exif` và WEBP support đã bật nếu hosting hỗ trợ.
- [ ] `uploads/` ghi được nhưng không thực thi PHP/script.
- [ ] Upload thử JPEG, PNG và WEBP.
- [ ] Ảnh kích thước lớn được resize/re-encode đúng giới hạn.
- [ ] File giả MIME, vượt dung lượng hoặc vượt pixel bị từ chối.
- [ ] Media library đọc được ảnh upload và ảnh đang tham chiếu trong database.
- [ ] Không ghi đè/xóa `uploads/` khi deploy frontend.

## 5. Nội dung public

- [ ] Không còn giá kiểm thử như `10.000đ` cho sản phẩm giá trị cao.
- [ ] Không còn email, số điện thoại, địa chỉ hoặc ảnh placeholder ngoài ý muốn.
- [ ] Chính sách giao hàng, đổi trả, bảo hành và quyền riêng tư đã được kiểm tra.
- [ ] Banner, mô tả, slug và tồn kho dùng dữ liệu demo hợp lý.
- [ ] `robots.txt`, `sitemap.xml`, title, description và social preview đúng domain.
- [ ] Repository và website không công bố credential Admin.

## 6. Kiểm thử trước go-live

- [ ] `npm run check`, `npm test` và `npm run build` đều thành công.
- [ ] PHP lint và các test backend không dùng database đều thành công.
- [ ] Test integration chỉ chạy trên database cô lập.
- [ ] Guest cart, authenticated cart và cart merge hoạt động.
- [ ] Checkout COD và PayOS đều tạo đúng snapshot/tổng tiền.
- [ ] Tồn kho không âm khi có request cạnh tranh.
- [ ] Admin CRUD và product gallery rollback đúng khi transaction thất bại.
- [ ] Admin endpoint trả `401/403` khi thiếu hoặc sai quyền.
- [ ] Forgot/reset password không tiết lộ tài khoản tồn tại.

## 7. Vận hành

- [ ] SSL hợp lệ và redirect HTTP sang HTTPS.
- [ ] Backup code/database đã được thử quy trình restore.
- [ ] Cron reconciliation và backup có lịch rõ ràng.
- [ ] PHP/application error log không public và không lưu secret/PII.
- [ ] Rate-limit runtime files, uploads, release ZIP và database dump bị loại khỏi Git.
- [ ] Có health/smoke check sau deploy và quy trình rollback.
- [ ] Credential được rotate sau khi chia sẻ tạm thời cho người đánh giá.
