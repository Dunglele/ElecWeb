# ElecWeb HUIT

Nền tảng thương mại điện tử linh kiện điện tử, bán dẫn, thiết bị nhúng và công cụ kỹ thuật **ElecWeb HUIT** (Laravel 13 + Blade + Vite + Tailwind CSS 4 + MySQL 8.4 InnoDB `utf8mb4`).

## 1. Yêu cầu môi trường

- PHP `>= 8.3` kèm extension `pdo_mysql`, `mbstring`, `openssl`, `bcmath`, `fileinfo`, `xml`, `ctype`
- Composer `>= 2.x`, Node.js `>= 20`, npm
- Docker & Docker Compose v2/v5 (hoặc Podman rootless cho kiểm thử container độc lập) để chạy MySQL 8.4

Kiểm tra nhanh `pdo_mysql`:

```bash
php -v
php -m | grep -i pdo_mysql
```

Nếu thiếu `pdo_mysql`, cài đặt extension PHP MySQL tương ứng với bản PHP trên máy trước khi chạy ứng dụng với MySQL 8.4.

## 2. Cài đặt từ bản clone sạch & cấu hình `.env` cục bộ

> Luôn cài phụ thuộc (`composer install` và `npm install`) **trước** khi chạy `php artisan ...` hoặc khởi chạy service `app`.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Thiết lập mật khẩu ngẫu nhiên cục bộ cho `DB_PASSWORD` và `DB_ROOT_PASSWORD` trong `.env` (`.env` đã nằm trong `.gitignore`, tuyệt đối không commit credentials). Để seed tài khoản quản trị mẫu cục bộ mà không hardcode mật khẩu trong mã nguồn, đặt thêm `ELECWEB_ADMIN_EMAIL` và `ELECWEB_ADMIN_PASSWORD` trong `.env` cục bộ nếu cần.

## 3. Hai chế độ Docker MySQL 8.4

### Chế độ 1 (Chính — Laravel chạy trên host / Lerd, MySQL 8.4 chạy trong Docker)

- MySQL 8.4 ánh xạ cục bộ `${DB_BIND_HOST:-127.0.0.1}:${DB_HOST_PORT:-3307} -> 3306` (không mở `0.0.0.0` ra mạng công cộng), có persistent volume `elecweb_huit_mysql_data`, healthcheck và app user riêng (`DB_USERNAME=elecweb_app`, tách khỏi `root`).
- Cấu hình `.env` trên máy phát triển chuẩn (PHP chạy trực tiếp trên host):
  ```env
  DB_CONNECTION=mysql
  DB_HOST=127.0.0.1
  DB_PORT=3307
  DB_BIND_HOST=127.0.0.1
  DB_HOST_PORT=3307
  DB_DATABASE=elecweb_huit
  DB_TEST_DATABASE=elecweb_huit_testing
  DB_USERNAME=elecweb_app
  DB_BACKUP_TARGET=docker-compose
  ```
- **Lưu ý khi dùng Lerd (`lerd-php85-fpm` chạy trong Podman) kết nối tới Docker Desktop MySQL:** bên trong container PHP, `127.0.0.1` là chính container PHP còn `host.containers.internal` trỏ tới interface nội bộ không định tuyến `lerd0` (`192.0.2.1`). Có thể cấu hình `DB_BIND_HOST=192.0.2.1`, `DB_HOST=host.containers.internal`, `DB_PORT=3308`, `DB_HOST_PORT=3308` để cả host và Nginx/PHP-FPM truy cập Docker MySQL mà không bind public `0.0.0.0`.
- Khởi chạy MySQL 8.4 và kiểm tra healthy:
  ```bash
  docker compose up -d mysql
  docker compose ps
  ```

### Chế độ 2 (Mở rộng tùy chọn — Ứng dụng chạy trong cùng mạng Compose)

- Service `app` sử dụng [docker/app/Dockerfile](docker/app/Dockerfile) (PHP 8.4 CLI kèm `pdo_mysql`, `bcmath`, `intl`, `mbstring`, `xml`, `zip`, `opcache` và Composer) trong cùng mạng `elecweb_huit_net` với `mysql`.
- Khi chạy trong mạng Compose, `app` kết nối tới `DB_HOST=mysql`, `DB_PORT=3306` và yêu cầu có `vendor/` (cài trên host trước hoặc tự chạy `composer install` lúc khởi chạy):
  ```bash
  docker compose --profile app up -d --build
  ```

## 4. Quy trình Migration & Seeder (Dev/Test vs Production)

> **Cảnh báo an toàn dữ liệu:**
> - **`php artisan migrate:fresh --seed` CHỈ được phép dùng cho cơ sở dữ liệu dev/test có thể xóa toàn bộ dữ liệu.**
> - **Môi trường production/staging có dữ liệu thật tuyệt đối KHÔNG chạy `migrate:fresh`:** luôn chạy backup trước, sau đó chỉ chạy `php artisan migrate --force`.

### Môi trường phát triển cục bộ (DB dev mới/có thể xóa)

```bash
php artisan migrate:fresh --seed
```

### Môi trường production / có dữ liệu thật

```bash
./scripts/db-backup.sh --target=host
php artisan migrate --force
```

## 5. Backup & Restore (`mysqldump`)

Script yêu cầu chọn tường minh mục tiêu thực thi qua `--target=host|docker-compose|podman` (hoặc `DB_BACKUP_TARGET` trong `.env`, mặc định `host` dùng đúng `DB_HOST`/`DB_PORT`, **không tự ý ưu tiên Compose bỏ qua `DB_HOST`**). File backup tạo với `umask 077`, ghi vào file tạm có cleanup khi lỗi, kiểm tra `gzip -t`, không ghi đè file cũ và đổi tên nguyên tử:

```bash
# Ví dụ sao lưu qua Docker Compose container:
./scripts/db-backup.sh --target=docker-compose

# Ví dụ sao lưu qua Podman container riêng:
./scripts/db-backup.sh --target=podman

# Ví dụ sao lưu bằng mysqldump trên host (dùng đúng DB_HOST/DB_PORT):
./scripts/db-backup.sh --target=host

# Khôi phục thử vào DB kiểm chứng/test riêng (bắt buộc --confirm-restore, không ghi đè DB chính):
./scripts/db-restore.sh --target=docker-compose storage/backups/elecweb_huit_YYYYMMDD_HHMMSS.sql.gz elecweb_huit_testing --confirm-restore
```

## 6. Chạy Kiểm thử (Test Suite)

- Mặc định `phpunit.xml` chạy trên SQLite `:memory:` (tách biệt hoàn toàn với DB dữ liệu chính):
  ```bash
  php artisan test
  ```
- Khi chạy kiểm thử transactions/locks/constraints trên **MySQL 8.4 thực**, luôn dùng cấu hình `phpunit.mysql.xml` để trỏ tuyệt đối vào DB test riêng `elecweb_huit_testing` (khởi tạo bởi `docker/mysql/init/01-create-test-db.sh`), không bao giờ chạm `elecweb_huit`:
  ```bash
  ./vendor/bin/phpunit -c phpunit.mysql.xml
  ```

## 7. Tài khoản Đăng nhập Thử (CHỈ dùng cho Môi trường Local Demo)

> **Cảnh báo bảo mật:** Các tài khoản dưới đây được tạo riêng trên database cục bộ `elecweb_huit` (Docker MySQL 8.4) phục vụ kiểm thử/demo tại chỗ. **Tuyệt đối KHÔNG seed hoặc sử dụng các mật khẩu này ở môi trường production/staging.**

| Vai trò | Email | Mật khẩu | URL Đăng nhập | Ghi chú |
|---|---|---|---|---|
| **Khách hàng thường** (`individual`) | `demo.customer@elecweb-huit.test` | `ElecDemo#Cust2026!` | `http://elecweb-huit.test/login` *(hoặc `http://127.0.0.1:8000/login`)* | Đã xác thực email, không bật 2FA, bị chặn `403` tại `/admin` |
| **Quản trị Super Admin** (`super_admin`) | `demo.admin@elecweb-huit.test` | `ElecDemo#Admin2026!` | `http://elecweb-huit.test/admin/login` *(hoặc `http://127.0.0.1:8000/admin/login`)* | Đã xác thực email, không bật 2FA, toàn quyền `/admin`, `/admin/orders`, `/admin/inventory` |

## 8. Vận hành Scheduler & Database Queue Worker

Ứng dụng sử dụng hàng đợi cơ sở dữ liệu (`QUEUE_CONNECTION=database`, bảng `jobs` và `failed_jobs`) và lịch tác vụ định kỳ trong [routes/console.php](routes/console.php) (`elecweb:expire-orders` chạy mỗi phút với `withoutOverlapping()` và `onOneServer()` để hủy các đơn `pending_payment` quá hạn giữ chỗ và giải phóng tồn kho chưa xuất).

### Chạy Scheduler
- **Môi trường phát triển cục bộ:**
  ```bash
  php artisan schedule:work
  ```
- **Môi trường staging / production (crontab mỗi phút):**
  ```cron
  * * * * * cd /path/to/ElecWeb && php artisan schedule:run >> /dev/null 2>&1
  ```
- Kiểm tra danh sách lịch đã đăng ký hoặc chạy thử thủ công:
  ```bash
  php artisan schedule:list
  php artisan elecweb:expire-orders --sync
  ```

### Chạy & Giám sát Database Queue Worker
- Khởi chạy worker xử lý các job bất đồng bộ (`ExpirePendingOrdersJob` với `$tries = 3`, `$backoff = [10, 30, 60]`; `SendOrderConfirmationEmailJob` với `$tries = 3`, `$backoff = [10, 60, 120]`; `SendWatchlistRestockAlertJob`):
  ```bash
  php artisan queue:work database --tries=3 --backoff=5
  ```
- Kiểm tra và xử lý job lỗi trong `failed_jobs`:
  ```bash
  php artisan queue:failed
  php artisan queue:retry <job_uuid_or_id>
  php artisan queue:retry all
  php artisan queue:flush   # Chỉ xóa lịch sử failed_jobs khi đã xác nhận an toàn
  ```

## 9. Bảng cấu hình External Adapters & Mocks

Các tích hợp ngoài tuân thủ nguyên tắc **trung thực trạng thái và fail-closed ở môi trường `production`** (không giả lập giao dịch thành công khi thiếu cấu hình thật):

| Thành phần | Biến `.env` chính | Chế độ mặc định / Mock | Quy tắc Production & Fail-Closed |
|---|---|---|---|
| **SMTP Mail** (`LaravelMailAdapter`) | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | `MAIL_MAILER=log` (`isMockMode() === true`, ghi log/array không gửi ra ngoài) | Chuyển `MAIL_MAILER=smtp` kèm thông tin SMTP hợp lệ để gửi email xác minh, đặt lại mật khẩu, 2FA OTP, RFQ PDF và xác nhận đơn |
| **VietQR** (`VietQrGateway`) | `ELECWEB_PAYMENT_MODE`, `VIETQR_WEBHOOK_SECRET`, `VIETQR_BANK_NAME`, `VIETQR_ACCOUNT_NUMBER`, `VIETQR_ACCOUNT_NAME`, `VIETQR_BANK_BIN` | `mock` — tạo SVG QR gắn nhãn `[MOCK VIETQR]`, chữ ký webhook HMAC-SHA256 | `supportsProduction() === false`: khi `ELECWEB_PAYMENT_MODE=production`, khởi tạo thanh toán và xác thực webhook **từ chối cứng (fail-closed)** kể cả khi có secret |
| **VNPAY** (`VnpayGateway`) | `ELECWEB_PAYMENT_MODE`, `VNPAY_HASH_SECRET`, `VNPAY_TMN_CODE`, `VNPAY_ENDPOINT` | `mock` (`[MOCK]`), chữ ký webhook HMAC-SHA256 | `supportsProduction() === false`: fail-closed hoàn toàn khi `ELECWEB_PAYMENT_MODE=production` |
| **MoMo** (`MomoGateway`) | `ELECWEB_PAYMENT_MODE`, `MOMO_SECRET_KEY`, `MOMO_PARTNER_CODE`, `MOMO_ENDPOINT` | `mock` (`[MOCK]`), chữ ký webhook HMAC-SHA256 | `supportsProduction() === false`: fail-closed hoàn toàn khi `ELECWEB_PAYMENT_MODE=production` |
| **Hóa đơn điện tử VAT PDF** (`AdminOrderController`) | *(không dùng khóa ngoài; dùng disk `local` riêng tư)* | `[MOCK / NON-TAX INVOICE]` sinh bởi `PdfService` (`dompdf`) khi chưa tải lên chứng từ thuế | Admin có thể tải lên file PDF hóa đơn VAT thật vào private disk `local` (`vat_invoices/{order_id}`); bản sinh tự động luôn gắn cảnh báo không có giá trị kê khai thuế |
| **Vận chuyển / Carrier** (`OrderTransitionService`) | *(nhập mã vận đơn thủ công hoặc nhận tại HUIT)* | Nhập `carrier_name` + `tracking_number` thủ công trong Admin (`[MOCK]` khi thử nghiệm, trừ `huit_pickup`) | Chưa tích hợp API hãng vận chuyển ngoài; chuyển sang `shipped` với đơn giao ngoài bắt buộc có `tracking_number` |
| **Cloudinary Public Media** (`config/media.php`) | `MEDIA_PUBLIC_DRIVER`, `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`, `CLOUDINARY_FOLDER` | `MEDIA_PUBLIC_DRIVER=local` (lưu ảnh công khai ở disk `public`) | Chỉ dùng cho ảnh công khai (`product_image`, `cms_banner_desktop`, `cms_banner_mobile`, `cms_article_image`). Thiếu credentials khi bật `cloudinary` trả HTTP `503` (`cloudinary_unavailable`), giữ nguyên ảnh cũ; tài liệu nhạy cảm (xác minh HUIT/B2B, PO, RMA) luôn ở disk `local` |
| **Firebase Google OAuth2** (`config/services.php`) | `FIREBASE_GOOGLE_AUTH_ENABLED`, `FIREBASE_PROJECT_ID`, `FIREBASE_WEB_API_KEY`, `FIREBASE_WEB_AUTH_DOMAIN`, `FIREBASE_WEB_APP_ID`, `FIREBASE_CREDENTIALS`, `FIREBASE_CHECK_REVOKED` | `FIREBASE_GOOGLE_AUTH_ENABLED=false` (trả `enabled: false` / HTTP `503`) | Thiếu cấu hình public hoặc bật khi chưa đủ thông tin trả trạng thái tắt trung thực; giữ `FIREBASE_CREDENTIALS` ngoài `public/`, không đưa bí mật vào `VITE_*` |

> **Lưu ý phát triển (`config/commerce.php`):** Các thông số mặc định như `ELECWEB_DEFAULT_VAT_RATE=0.10`, `ELECWEB_HUIT_DISCOUNT_RATE=0.0000`, `ELECWEB_COD_MAX_AMOUNT=5000000.00`, `ELECWEB_ESD_PACKAGING_FEE=10000.00` (hoặc override qua Admin `system_settings`) và `ELECWEB_RESERVATION_TTL_MINUTES=15` là giả định phát triển cục bộ.

## 10. Hướng dẫn Thiết lập & Hoàn tác (Rollback) các Mở rộng Giai đoạn 9

1. **Cloudinary Signed Public Media (`MEDIA_PUBLIC_DRIVER`):**
   - **Thiết lập:** Đặt `MEDIA_PUBLIC_DRIVER=cloudinary` cùng `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`, `CLOUDINARY_FOLDER=elecweb-huit` trong `.env`. Ảnh công khai sẽ tải lên qua `POST /admin/media/upload` (lưu metadata vào `media_assets`) và tối ưu qua `CloudinaryUrlHelper` (`f_auto,q_auto`).
   - **Hoàn tác:** Đổi `MEDIA_PUBLIC_DRIVER=local` và chạy `php artisan config:clear`; hệ thống quay về lưu ảnh công khai trên disk `public` trong khi các URL ảnh cũ vẫn đọc bình thường.
2. **Admin CMS Carousel (`hero_banner`):**
   - **Thiết lập:** Tạo/xuất bản bản ghi `type = 'hero_banner'` tại `/admin/cms` (hỗ trợ ảnh desktop/mobile, `alt`, `focal_point`, CTA chính/phụ và kéo-thả sắp xếp thứ tự qua `POST /admin/cms/reorder`).
   - **Hoàn tác:** Chuyển trạng thái các slide `hero_banner` về `draft`/`archived`; trang chủ tự động quay về hiển thị 3 slide kỹ thuật curated mặc định.
3. **PDP Related Products Slider:**
   - **Hoạt động:** `RelatedProductsService::forProduct()` tự động hiển thị tối đa 12 sản phẩm liên quan trên trang chi tiết sản phẩm (ưu tiên còn hàng trước hết hàng, loại trừ sản phẩm nháp/ngừng hoạt động và tách biệt khỏi `product_cross_references`). Khi không có sản phẩm phù hợp, khối slider tự ẩn sạch.
4. **Địa chỉ Hành chính Việt Nam 2 Cấp 2026 (`VN_ADDRESS_TWO_LEVEL_ENABLED`):**
   - **Thiết lập:** Bật mặc định `VN_ADDRESS_TWO_LEVEL_ENABLED=true`; chạy migration và `VnAdminUnitSeeder` để nạp danh mục cục bộ (`34` Tỉnh/TP và `3.321` Xã/Phường/Đặc khu từ `database/data/vn-admin-units-2026.json`, không phụ thuộc API ngoài lúc checkout). Xem chi tiết tại [ADR-0003](docs/adr/ADR-0003-vn-2026-two-level-administrative-address.md).
   - **Hoàn tác nhanh (không mất dữ liệu):** Đặt `VN_ADDRESS_TWO_LEVEL_ENABLED=false` và chạy `php artisan config:clear` — `/api/vn-addresses/*` trả `enabled: false, items: []`, UI hạ cấp về nhập tay văn bản trong khi toàn bộ địa chỉ `legacy_3level`, `vn_2level` và snapshot bất biến trên `orders` vẫn giữ nguyên. Nếu cần hoàn tác schema, migration có sẵn `down()` cho `php artisan migrate:rollback`.
5. **Firebase Google OAuth2 (`FIREBASE_GOOGLE_AUTH_ENABLED`):**
   - **Thiết lập:** Đặt `FIREBASE_GOOGLE_AUTH_ENABLED=true` kèm các biến `FIREBASE_PROJECT_ID`, `FIREBASE_WEB_API_KEY`, `FIREBASE_WEB_AUTH_DOMAIN`, `FIREBASE_WEB_APP_ID` (và `FIREBASE_CREDENTIALS` ngoài `public/` nếu bật `FIREBASE_CHECK_REVOKED=true`). Đăng xuất (`POST /logout`, `POST /admin/logout`) đồng bộ thu hồi phiên Laravel và gửi tín hiệu `firebase_sign_out` cho client.
   - **Hoàn tác:** Đặt `FIREBASE_GOOGLE_AUTH_ENABLED=false` và chạy `php artisan config:clear`; nút Google bị ẩn/trả `enabled: false` còn luồng đăng nhập email/mật khẩu chuẩn, 2FA và đặt lại mật khẩu vẫn hoạt động bình thường.

## 11. Tài liệu Kiến trúc (ADR) & Xác minh

- [ADR-0001: Mô hình kho giữ chỗ (Reserved Stock Model)](docs/adr/ADR-0001-reserved-stock-model.md)
- [ADR-0002: State Machine, Pricing Snapshots, Idempotency & Ma trận RBAC](docs/adr/ADR-0002-state-machines-snapshots-idempotency-rbac.md)
- [ADR-0003: Địa chỉ Hành chính Việt Nam 2 Cấp 2026](docs/adr/ADR-0003-vn-2026-two-level-administrative-address.md)
- [Báo cáo Migrate Docker MySQL 8.4](docs/verification/docker-migration.md)
- [Báo cáo Xác minh Backend Giai đoạn 4](docs/verification/phase-4-backend.md)
- [Hợp đồng Public Service API (Core Commerce)](docs/verification/commerce-contract.md)
- [Hợp đồng & Kiểm thử Giai đoạn 9](docs/verification/phase-9-contract.md)
