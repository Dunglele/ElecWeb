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

### Chế độ 1 (Chính — Laravel chạy trên host, MySQL 8.4 chạy trong Docker)

- MySQL 8.4 ánh xạ loopback `127.0.0.1:3307 -> 3306`, có persistent volume `elecweb_huit_mysql_data`, healthcheck và app user riêng (`DB_USERNAME=elecweb_app`, tách khỏi `root`).
- Cấu hình `.env`:
  ```env
  DB_CONNECTION=mysql
  DB_HOST=127.0.0.1
  DB_PORT=3307
  DB_DATABASE=elecweb_huit
  DB_TEST_DATABASE=elecweb_huit_testing
  DB_USERNAME=elecweb_app
  ```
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
- Khi chạy kiểm thử transactions/locks/constraints trên **MySQL 8.4 thực**, luôn trỏ vào DB test riêng `elecweb_huit_testing` (khởi tạo bởi `docker/mysql/init/01-create-test-db.sh`), không trỏ vào `elecweb_huit`:
  ```bash
  DB_CONNECTION=mysql_testing php artisan test
  ```

## 7. Tài liệu Kiến trúc (ADR)

- [ADR-0001: Mô hình kho giữ chỗ (Reserved Stock Model)](docs/adr/ADR-0001-reserved-stock-model.md)
- [ADR-0002: State Machine, Pricing Snapshots, Idempotency & Ma trận RBAC](docs/adr/ADR-0002-state-machines-snapshots-idempotency-rbac.md)
