# Project Blueprint

## A. Phân tích hệ thống

### 1. Phân tích nghiệp vụ

- Hệ thống là website bán hàng fullstack với 2 vùng nghiệp vụ chính: khu vực mua sắm public/user và khu vực quản trị admin.
- Toàn bộ dữ liệu hiển thị ngoài website phải lấy từ backend/API và database, không hardcode trong React.
- Admin là nguồn cập nhật duy nhất cho sản phẩm, danh mục, banner, bài viết, nội dung trang, tài khoản, đơn hàng và cấu hình website.
- Hệ thống hỗ trợ COD, QR chuyển khoản dự phòng và PayOS tự động. Luồng PayOS có checkout idempotency, HMAC webhook, polling trạng thái và reconciliation cho giao dịch pending.

### 2. Luồng User

1. User truy cập `Home`, xem banner, danh mục, sản phẩm nổi bật, tin tức.
2. User tìm kiếm, lọc, sắp xếp sản phẩm ở `Product Listing`.
3. User mở `Product Detail`, xem gallery ảnh và thêm sản phẩm vào giỏ.
4. User vào `Cart`, cập nhật số lượng hoặc xóa sản phẩm.
5. User sang `Checkout`, nhập thông tin giao hàng, chọn PayOS, QR chuyển khoản hoặc COD.
6. Backend khóa/kiểm tra tồn kho, tính lại tổng tiền và tạo `orders`, `order_items`, `payments` trong luồng transaction.
7. Với PayOS, backend tạo payment link có idempotency key; user thanh toán trên checkout URL của PayOS.
8. PayOS gửi webhook đã ký. Backend xác minh HMAC và cập nhật `payment_status`/`order.status` atomically; polling và reconciliation xử lý trường hợp callback chậm.
9. User đăng nhập có thể xem `Profile`, `Order History`, trạng thái đơn hàng.

### 3. Luồng Admin

1. Admin đăng nhập bằng JWT.
2. Admin vào dashboard để xem tổng doanh thu, số đơn, số user, tồn kho thấp.
3. Admin CRUD danh mục, sản phẩm, ảnh, banner, tin tức, nội dung trang, cấu hình website.
4. Admin quản lý tài khoản user/admin và khóa hoặc mở tài khoản.
5. Admin mở chi tiết đơn hàng, cập nhật trạng thái giao vận và thanh toán.
6. Dữ liệu public tự đổi theo DB khi frontend gọi lại API hoặc reload bootstrap context.

## B. Kiến trúc dự án

### 1. Frontend

```text
src/
  app/
    components/
      admin/
      shared/
      user/
    lib/
      api.ts
      storage.ts
    pages/
      admin/
      auth/
      user/
    routes.tsx
    services/
      account.ts
      admin.ts
      auth.ts
      storefront.ts
    utils/
      error.ts
      events.ts
      format.ts
  contexts/
    AuthContext.tsx
    CartContext.tsx
    SiteContext.tsx
  styles/
  types/
```

### 2. Backend

```text
backend/
  bootstrap/
  config/
  database/
    schema.sql
    seed.sql
  public/
    index.php
    .htaccess
    uploads/
  routes/
    api.php
  src/
    Controllers/
      Admin/
      Auth/
      Public/
      User/
    Core/
    Middleware/
    Repositories/
    Services/
    Support/
```

### 3. Mô hình kết nối

- React gọi API REST qua `fetch` ở `src/app/lib/api.ts`.
- PHP Router nhận request tại `backend/public/index.php`.
- Controller gọi Service/Repository.
- Repository dùng PDO prepared statements để thao tác MySQL.
- Auth dùng JWT Bearer.
- Admin sau khi mutate dữ liệu sẽ bắn event `app:bootstrap-refresh` để refresh context public trong cùng tab.

## C. Thiết kế database

### 1. Danh sách bảng

- `roles`
- `users`
- `admin_sessions`
- `admin_activity_logs`
- `password_resets`
- `settings`
- `pages`
- `categories`
- `products`
- `product_images`
- `banners`
- `news`
- `contacts`
- `contact_replies`
- `carts`
- `cart_items`
- `orders`
- `order_items`
- `payments`

### 2. Quan hệ chính

- `roles 1-n users`
- `users 1-n admin_sessions`
- `users 1-n admin_activity_logs`
- `categories 1-n products`
- `categories 1-n categories` qua `parent_id`
- `products 1-n product_images`
- `users 1-1 carts`
- `carts 1-n cart_items`
- `users 1-n orders`
- `orders 1-n order_items`
- `orders 1-1 payments`
- `users 1-n news` qua `author_id`
- `users 1-n payments` qua `confirmed_by`
- `contacts 1-n contact_replies`

### 3. File SQL

- [schema.sql](../backend/database/schema.sql)
- [seed.sql](../backend/database/seed.sql)

## D. API specification

### Public API

| Endpoint | Method | Mô tả | Quyền |
|---|---|---|---|
| `/api/v1/bootstrap` | `GET` | settings, banners, categories, featured products, news | Public |
| `/api/v1/categories` | `GET` | danh mục active | Public |
| `/api/v1/products` | `GET` | listing + filter/search/sort | Public |
| `/api/v1/products/{slug}` | `GET` | chi tiết sản phẩm + related | Public |
| `/api/v1/news` | `GET` | danh sách bài viết | Public |
| `/api/v1/news/{slug}` | `GET` | chi tiết bài viết | Public |
| `/api/v1/pages/{slug}` | `GET` | nội dung trang `about`, `contact` | Public |
| `/api/v1/contact` | `POST` | gửi form liên hệ | Public |
| `/api/v1/payments/payos/status` | `GET` | kiểm tra payment bằng order code + status token | Public có token |
| `/api/v1/payments/payos/webhook` | `POST` | nhận và xác minh webhook PayOS | PayOS |

### Auth API

| Endpoint | Method | Mô tả | Quyền |
|---|---|---|---|
| `/api/v1/auth/register` | `POST` | đăng ký | Public |
| `/api/v1/auth/login` | `POST` | đăng nhập | Public |
| `/api/v1/auth/me` | `GET` | lấy profile hiện tại | User/Admin |
| `/api/v1/auth/forgot-password` | `POST` | tạo yêu cầu reset | Public |
| `/api/v1/auth/reset-password` | `POST` | đặt mật khẩu mới | Public |
| `/api/v1/auth/change-password` | `POST` | đổi mật khẩu | User/Admin |

### User API

| Endpoint | Method | Mô tả | Quyền |
|---|---|---|---|
| `/api/v1/profile` | `GET/PUT` | xem/cập nhật hồ sơ | User/Admin |
| `/api/v1/cart` | `GET/DELETE` | lấy/xóa giỏ hàng server | User/Admin |
| `/api/v1/cart/items` | `POST` | thêm item | User/Admin |
| `/api/v1/cart/items/{productId}` | `PUT/DELETE` | cập nhật/xóa item | User/Admin |
| `/api/v1/orders` | `GET` | lịch sử đơn hàng | User/Admin |
| `/api/v1/orders/{id}` | `GET` | chi tiết đơn hàng | User/Admin |
| `/api/v1/orders` | `POST` | tạo đơn hàng, sinh payment | Public/User |

### Admin API

| Endpoint | Method | Mô tả |
|---|---|---|
| `/api/v1/admin/dashboard` | `GET` | overview dashboard |
| `/api/v1/admin/activity` | `GET` | phiên và audit activity |
| `/api/v1/admin/activity/logout` | `POST` | kết thúc phiên Admin hiện tại |
| `/api/v1/admin/categories` | `GET/POST` | list/create category |
| `/api/v1/admin/categories/{id}` | `PUT/DELETE` | update/delete category |
| `/api/v1/admin/products` | `GET/POST` | list/create product |
| `/api/v1/admin/products/{id}` | `GET` | product detail kèm gallery |
| `/api/v1/admin/products/{id}` | `PUT/DELETE` | update/delete product |
| `/api/v1/admin/banners` | `GET/POST` | list/create banner |
| `/api/v1/admin/banners/{id}` | `PUT/DELETE` | update/delete banner |
| `/api/v1/admin/news` | `GET/POST` | list/create news |
| `/api/v1/admin/news/{id}` | `PUT/DELETE` | update/delete news |
| `/api/v1/admin/pages/{slug}` | `GET/PUT` | quản trị nội dung trang |
| `/api/v1/admin/settings` | `GET/PUT` | cấu hình site |
| `/api/v1/admin/contacts` | `GET` | danh sách liên hệ |
| `/api/v1/admin/contacts/{id}` | `PATCH` | cập nhật trạng thái liên hệ |
| `/api/v1/admin/contacts/{id}/reply` | `POST` | lưu/gửi phản hồi liên hệ |
| `/api/v1/admin/users` | `GET/POST` | list/create user |
| `/api/v1/admin/users/{id}` | `PUT/DELETE` | update/delete user |
| `/api/v1/admin/orders` | `GET` | list orders |
| `/api/v1/admin/orders/{id}` | `GET` | order detail |
| `/api/v1/admin/orders/{id}/payos-sync` | `POST` | đồng bộ trạng thái trực tiếp từ PayOS |
| `/api/v1/admin/orders/{id}/payos-force-close` | `POST` | đóng giao dịch sau đối soát có xác nhận |
| `/api/v1/admin/orders/{id}/status` | `PATCH` | cập nhật trạng thái đơn hàng |
| `/api/v1/admin/orders/{id}/payment` | `PATCH` | cập nhật thanh toán |
| `/api/v1/admin/orders/{id}` | `DELETE` | xóa đơn nếu trạng thái cho phép |
| `/api/v1/admin/media` | `GET` | thư viện upload và ảnh được DB tham chiếu |
| `/api/v1/admin/uploads` | `POST` | upload ảnh |

### Request/response mẫu

#### Login

```json
POST /api/v1/auth/login
{
  "email": "developer@example.test",
  "password": "<local-password>"
}
```

```json
{
  "success": true,
  "message": "Đăng nhập thành công.",
  "data": {
    "token": "<redacted-jwt>",
    "user": {
      "id": "1",
      "email": "developer@example.test",
      "full_name": "Local Admin",
      "role": "admin"
    },
    "expires_in": 86400
  }
}
```

#### Create order with PayOS

```json
POST /api/v1/orders
{
  "customer_name": "Nguyen Van A",
  "customer_phone": "0900000000",
  "customer_email": "user@example.com",
  "shipping_address": "Địa chỉ kiểm thử",
  "shipping_city": "TP. Ho Chi Minh",
  "shipping_district": "Quan 1",
  "payment_method": "payos",
  "items": [
    { "product_id": "1", "quantity": 1 },
    { "product_id": "5", "quantity": 1 }
  ]
}
```

```json
{
  "success": true,
  "message": "Đặt hàng thành công.",
  "data": {
    "order": { "...": "..." },
    "payment": {
      "provider": "payos",
      "status": "pending",
      "provider_order_code": "123456789",
      "checkout_url": "https://pay.payos.vn/web/...",
      "status_token": "<one-time-public-status-token>"
    }
  }
}
```

## E. Giao diện frontend

### 1. Danh sách trang

- Home
- About
- Product Listing
- Product Detail
- News Listing
- News Detail
- Contact
- Login
- Register
- Forgot Password
- Cart
- Checkout
- Profile
- Order History
- Admin Dashboard
- Admin Products
- Admin Categories
- Admin Orders
- Admin Users
- Admin News
- Admin Pages
- Admin Contacts
- Admin Banners
- Admin Settings

### 2. Layout và component chính

- `Header`, `Footer`, `UserLayout`
- `AdminLayout`
- `BannerSlider`
- `ProductCard`
- `Modal`
- `ImageUploader`
- `ProtectedRoute`
- `PageLoader`

### 3. Router

- Định nghĩa trong [routes.tsx](../src/app/routes.tsx)
- Public và admin dùng layout riêng
- Route admin được bọc `ProtectedRoute adminOnly`

### 4. State management

- `AuthContext`: user/token/login/logout/change password
- `CartContext`: guest cart localStorage + server cart khi đăng nhập
- `SiteContext`: bootstrap data dùng cho header/footer/home

## F. Chức năng admin và đồng bộ dữ liệu

### 1. Module quản trị

- `ProductsManagePage`: CRUD sản phẩm, giá, tồn kho, ảnh, trạng thái
- `CategoriesManagePage`: CRUD danh mục cha/con
- `BannersManagePage`: CRUD banner/slider
- `NewsManagePage`: CRUD bài viết
- `PagesManagePage`: chỉnh nội dung `about` và `contact`
- `UsersManagePage`: CRUD tài khoản, role, active/inactive
- `OrdersManagePage`: cập nhật trạng thái giao vận, đồng bộ PayOS và force-close có xác nhận sau đối soát
- `ContactsManagePage`: xử lý lead từ form liên hệ
- `SettingsPage`: cấu hình website, contact, social, hero

### 2. Luồng đồng bộ dữ liệu

- Sửa category trong admin -> public listing dùng API category mới.
- Sửa product -> home featured, listing, detail, cart snapshot mới và checkout dùng cùng data source.
- Sửa banner/settings/page -> `SiteContext` được refresh bằng custom event, đồng thời public sẽ tự lấy data mới khi reload hoặc mount.
- Webhook PayOS cập nhật tự động trạng thái thanh toán/đơn hàng; Admin có thể sync lại từ PayOS khi callback chậm.

## G. Code mẫu / module trọng yếu

### 1. Các file đã triển khai

- Auth context: [AuthContext.tsx](../src/contexts/AuthContext.tsx)
- Cart context: [CartContext.tsx](../src/contexts/CartContext.tsx)
- Storefront API client: [api.ts](../src/app/lib/api.ts)
- Checkout + QR: [CheckoutPage.tsx](../src/app/pages/user/CheckoutPage.tsx)
- PHP router: [Router.php](../backend/src/Core/Router.php)
- Auth service PHP: [AuthService.php](../backend/src/Services/AuthService.php)
- Payment service PHP: [PaymentService.php](../backend/src/Services/PaymentService.php)
- Product repository PHP: [ProductRepository.php](../backend/src/Repositories/ProductRepository.php)
- Admin products page: [ProductsManagePage.tsx](../src/app/pages/admin/ProductsManagePage.tsx)

### 2. Module theo yêu cầu

- Đăng nhập/đăng ký: React auth pages + `AuthService.php`
- Sản phẩm/danh mục: admin CRUD + public listing/detail
- Giỏ hàng: guest local + server cart cho user đăng nhập
- Đặt hàng: `OrderController.php` + `OrderRepository.php`
- Thanh toán PayOS/QR: `PaymentService.php` + `PaymentWebhookController.php` + reconciliation CLI
- Upload/media: `UploadController.php` + `ImageProcessor.php` + `MediaLibraryService.php`
- Quản trị tài khoản/phân quyền: `UsersManagePage.tsx` + `UserRepository.php`

## H. Hướng dẫn chạy dự án

### Frontend local

```bash
npm install
npm run dev
```

Tạo `.env`:

```env
VITE_API_BASE_URL=http://localhost:8000/api/v1
```

### Backend local

1. Cài PHP 8.1+ và MySQL 8.
2. Copy `backend/.env.example` -> `backend/.env`
3. Import:

```sql
SOURCE backend/database/schema.sql;
SOURCE backend/database/seed.sql;
```

4. Trỏ web server vào `backend/public`.

### Build production frontend

```bash
npm run build
```

### Deploy lên hosting sẵn có

1. Build frontend với `VITE_API_BASE_URL=/api/v1`; chỉ bật `VITE_PAYOS_ENABLED=true` trên môi trường thanh toán được kiểm soát.
2. Copy frontend build vào document root và backend vào vị trí không public hoặc `public_html/app-backend` theo layout shared hosting.
3. Tạo `.env` trực tiếp trên hosting; giữ `APP_DEBUG=false`, sinh JWT secret riêng và không upload credential từ máy local.
4. Import MySQL schema/migration cần thiết, xóa fixture và rotate Admin credential.
5. Kiểm tra rewrite, quyền ghi uploads/storage và chặn truy cập `.env`.
6. Đăng ký webhook PayOS qua HTTPS và cấu hình cron chạy `backend/bin/reconcile_payos.php`.
7. Thực hiện smoke test theo [DEPLOY_SHARED_HOSTING.md](DEPLOY_SHARED_HOSTING.md).

## I. Hướng dẫn mở rộng

- Mã giảm giá: thêm bảng `coupons`, `coupon_usages`, áp vào `orders.discount_amount`
- Đánh giá sản phẩm: thêm `product_reviews`, `review_images`
- Wishlist: thêm `wishlists`, `wishlist_items`
- Chat hỗ trợ: gắn websocket hoặc provider live chat
- Đa ngôn ngữ: thêm `locale` cho `pages`, `news`, `categories`, `products`
- Nhiều cổng thanh toán: chuẩn hóa `PaymentGatewayInterface` cho PayOS, MoMo, ZaloPay hoặc VNPay

## Ghi chú chất lượng code

- Frontend và backend đều tách lớp rõ ràng theo responsibility.
- Public site không dùng mock data ở runtime.
- Admin là nguồn thay đổi dữ liệu duy nhất cho phần nội dung nghiệp vụ.
- Kiến trúc đã có webhook payment và reconciliation; có thể nâng cấp tiếp lên queue, review module hoặc phân quyền chi tiết.
