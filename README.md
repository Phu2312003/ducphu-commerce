# DucPhu Commerce

[![CI](https://github.com/Phu2312003/ducphu-commerce/actions/workflows/ci.yml/badge.svg)](https://github.com/Phu2312003/ducphu-commerce/actions/workflows/ci.yml)

Ứng dụng thương mại điện tử full-stack được xây dựng như một portfolio project, bao gồm storefront, tài khoản khách hàng, Admin CMS, quản lý tồn kho, thư viện ảnh và thanh toán PayOS tự động.

> Full-stack commerce portfolio built with React, TypeScript, PHP and MySQL. The project focuses on payment integrity, transactional order processing and production deployment on shared hosting.

[Live demo](https://ducphupersonal.io.vn/) · [Kiến trúc và API](docs/PROJECT_BLUEPRINT.md) · [Hướng dẫn triển khai](docs/DEPLOY_SHARED_HOSTING.md) · [Changelog](CHANGELOG.md) · [Security](SECURITY.md)

> **Phạm vi demo:** Website công khai chỉ phục vụ mục đích trình diễn. Thông tin đăng nhập Admin và thông tin thanh toán thật không được công bố trong repository. Tài khoản Admin chỉ đọc hoặc video walkthrough có thể được cung cấp riêng khi cần đánh giá.

## Điểm nổi bật

- Storefront động: banner, danh mục, tìm kiếm/lọc sản phẩm, gallery, tin tức và nội dung trang đều lấy từ REST API.
- Giỏ hàng cho khách và người dùng đã đăng nhập; checkout tạo snapshot sản phẩm và kiểm tra lại tồn kho ở backend.
- PayOS tự động: tạo payment link, xác minh chữ ký HMAC của webhook, cập nhật trạng thái thanh toán/đơn hàng trong transaction và hỗ trợ reconciliation.
- Checkout idempotency và unique constraints giúp hạn chế tạo đơn hoặc ghi nhận giao dịch trùng.
- Admin CMS quản lý sản phẩm, danh mục, banner, bài viết, trang nội dung, người dùng, liên hệ, đơn hàng và cấu hình website.
- Media library hỗ trợ JPEG/PNG/WebP, kiểm tra MIME và số pixel, xoay EXIF, resize/re-encode, quota, rate limit và gallery nhiều ảnh.
- JWT authentication, Admin authorization, bảo vệ Admin cuối cùng, phiên quản trị, audit log, PDO prepared statements và rate limiting cho các endpoint nhạy cảm.
- Đã triển khai HTTPS trên cPanel/shared hosting với frontend và API chạy cùng domain.

## Công nghệ

| Khu vực | Công nghệ |
|---|---|
| Frontend | React 18, TypeScript, Vite, Tailwind CSS, React Router |
| Backend | PHP 8.1+, REST API, kiến trúc Controller/Service/Repository |
| Database | MySQL 8, PDO, foreign keys, transactions, row locking |
| Payment | PayOS API, HMAC webhook, polling trạng thái, reconciliation CLI |
| Deployment | Apache/LiteSpeed, `.htaccess`, cPanel shared hosting |

## Quy mô đã kiểm chứng

- 66 REST API routes trên 19 bảng MySQL quan hệ.
- 19 frontend unit/component tests trong 9 test files và 2 Playwright browser-smoke flows.
- 8 backend test suites không phụ thuộc MySQL và 2 MySQL integration suites cô lập.
- 4 GitHub Actions quality gates cho frontend, browser smoke, backend và MySQL integration; bản phát hành công khai hiện tại là [v1.0.0](https://github.com/Phu2312003/ducphu-commerce/releases/tag/v1.0.0).

## Kiến trúc

```mermaid
flowchart LR
    B[Browser] --> F[React + TypeScript SPA]
    F -->|REST /api/v1| R[PHP Router]
    R --> M[Auth/Admin Middleware]
    M --> C[Controllers]
    C --> S[Services]
    C --> P[Repositories]
    S --> P
    P -->|PDO + transactions| D[(MySQL)]
    S -->|Create payment link / query status| Y[PayOS API]
    Y -->|Signed webhook| R
    C --> U[(Uploads / Media Library)]
```

Các quyết định đáng chú ý:

- Backend tính lại giá và tồn kho; frontend không được quyết định tổng tiền cuối cùng.
- Order và payment được cập nhật atomically; các hàng quan trọng được khóa khi thay đổi trạng thái.
- Webhook PayOS được xác minh chữ ký và xử lý idempotently; trạng thái `paid` không bị hạ cấp bởi callback đến muộn.
- Endpoint tra cứu thanh toán công khai yêu cầu token ngẫu nhiên đã được hash trong database.
- Upload không tin MIME do trình duyệt gửi lên và không dùng tên file gốc để lưu trên server.

Chi tiết endpoint, schema và luồng nghiệp vụ nằm trong [Project Blueprint](docs/PROJECT_BLUEPRINT.md).

## Vai trò và đóng góp

Đây là dự án cá nhân. Phạm vi triển khai bao gồm:

- Phân tích nghiệp vụ, thiết kế database và REST API.
- Xây dựng frontend người dùng và khu vực Admin.
- Xây dựng backend PHP theo các lớp Controller, Service và Repository.
- Thiết kế luồng checkout, đồng bộ tồn kho và thanh toán PayOS.
- Xử lý ảnh an toàn, triển khai lên hosting và kiểm tra các luồng production quan trọng.

## Tác giả

**Lương Đức Phú** — Full-Stack Developer

- [Portfolio](https://ducphu-cv-main.vercel.app/)
- [GitHub](https://github.com/Phu2312003)
- [Email](mailto:luongducphucv@gmail.com)

## Chạy local

### Yêu cầu

- Node.js 20+
- PHP 8.1+ với `pdo_mysql`, `fileinfo`, `curl`; khuyến nghị `gd` và `exif`
- MySQL 8+

### 1. Frontend

```bash
npm install
copy .env.example .env
npm run dev
```

Trên macOS/Linux, thay `copy` bằng `cp`. Giá trị local thường dùng:

```env
VITE_API_BASE_URL=http://localhost:8000/api/v1
VITE_PAYOS_ENABLED=false
```

### 2. Database và backend

```bash
copy backend\.env.example backend\.env
mysql -u root -p your_local_database < backend/database/schema.sql
mysql -u root -p your_local_database < backend/database/seed.sql
php -S localhost:8000 -t backend/public backend/public/index.php
```

Cập nhật thông tin database trong `backend/.env` trước khi chạy server. Không tái sử dụng secret, mật khẩu hoặc tài khoản thanh toán production ở môi trường local.

Seed không tạo sẵn tài khoản Admin dùng chung. Để tạo Admin local, copy
`backend/database/rotate_admin_credentials.example.sql` thành
`backend/database/create_admin.sql`, thay email và bcrypt hash placeholder, rồi import file
đó vào database. `create_admin.sql` đã được ignore và không được commit.

Seed chỉ dành cho phát triển. Trước khi public một môi trường, hãy tạo credential Admin
riêng, xóa dữ liệu thử và không ghi credential vào README.

## Kiểm tra chất lượng

Frontend:

```bash
npm run validate
npm run audit
npm run test:e2e
```

`validate` chạy lần lượt TypeScript typecheck, ESLint, Vitest và production build.
Playwright smoke test chặn toàn bộ API bằng dữ liệu mock, vì vậy không tạo đơn hoặc giao
dịch trên production.

Các test backend không cần database:

```bash
php backend/tests/run.php
```

Hai test integration dưới đây chỉ chạy với database MySQL cô lập có tên bắt đầu bằng `codex_media_test_` hoặc `codex_payos_test_`; test sẽ chủ động từ chối database khác:

```bash
php backend/tests/product_gallery_integration_test.php
php backend/tests/payos_repository_integration_test.php
```

## Cấu hình PayOS

PayOS được tắt mặc định trong file mẫu. Để kích hoạt trên một môi trường được kiểm soát:

1. Đặt `PAYOS_ENABLED=true` và cấu hình `PAYOS_CLIENT_ID`, `PAYOS_API_KEY`, `PAYOS_CHECKSUM_KEY` trong `backend/.env`.
2. Cấu hình `PAYOS_RETURN_URL` và `PAYOS_CANCEL_URL` dùng HTTPS.
3. Build frontend với `VITE_PAYOS_ENABLED=true`.
4. Đăng ký webhook: `https://your-domain.example/api/v1/payments/payos/webhook`.
5. Chạy định kỳ `php backend/bin/reconcile_payos.php` để đối soát các giao dịch pending quá hạn.

Không commit credential PayOS hoặc thông tin tài khoản ngân hàng. Xem checklist chi tiết tại [Production Go-Live](docs/PRODUCTION_GO_LIVE.md).

## Cấu trúc thư mục

```text
src/                  React application
backend/
  database/           Schema, seed and safe migration scripts
  public/             PHP entry point and protected upload directory
  routes/             REST route definitions
  src/                Controllers, middleware, repositories and services
  tests/              Payment, media and transaction tests
docs/                 Architecture and deployment documentation
public/               Static frontend assets
```

`dist/`, release ZIP, runtime rate-limit data và ảnh người dùng upload không thuộc source control.

## Screenshots

### Storefront

![Trang chủ DucPhu Commerce](docs/screenshots/home.png)

### Admin

![Trang đăng nhập Admin](docs/screenshots/admin-login.png)

Nên bổ sung ảnh checkout/PayOS và Admin media library sau khi đã ẩn toàn bộ dữ liệu giao dịch, credential và thông tin cá nhân. Video walkthrough 60–90 giây cũng không nên hiển thị cPanel hoặc secret.

## Giới hạn và hướng phát triển

- SPA hiện cần cải thiện metadata theo từng route, structured data và prerendering cho SEO.
- Authentication phía trình duyệt đang dùng Bearer token; một phiên bản tiếp theo có thể chuyển sang cookie `HttpOnly`, `Secure`, `SameSite`.
- Shared hosting giới hạn background workers; reconciliation PayOS phụ thuộc cron.
- Cần tiếp tục mở rộng test UI/E2E, accessibility audit, pagination và quan sát production.
- Public portfolio nên sử dụng dataset có thể reset và payment demo thay vì cho phép giao dịch thật.

## Bảo mật

Nếu phát hiện lỗ hổng, không tạo issue công khai kèm dữ liệu khai thác hoặc credential. Hãy liên hệ riêng với chủ repository. Không có secret hợp lệ nào được yêu cầu để chạy test cơ bản.

## Attribution và license

Thông tin thư viện và tài nguyên bên thứ ba nằm tại [ATTRIBUTIONS.md](ATTRIBUTIONS.md). Repository chưa chọn license chung; trước khi public chính thức, chủ dự án nên quyết định license phù hợp (MIT là lựa chọn phổ biến cho portfolio) và thêm file `LICENSE`.
