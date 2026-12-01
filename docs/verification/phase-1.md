# Báo cáo Kiểm chứng Giai đoạn 1 (P1-01..P1-10) — ElecWeb HUIT

- **Ngày cập nhật:** 2026-12-01
- **Phạm vi:** Hạ tầng container MySQL 8.4, `compose.yaml` + `docker/app/Dockerfile`, `.env.example`/`.gitignore`, tài liệu ADR (`ADR-0001`, `ADR-0002`), 6 schema migrations (45 bảng), core Eloquent models/enums, seeders kỹ thuật, script backup/restore (`umask 077`, atomic rename, pre-restore `gzip -t`) và kiểm thử trên **MySQL 8.4.13 thực**.
- **Runtime thực tế đã sử dụng:**
  - **Docker Desktop daemon:** **Không hoạt động** trên host (`Cannot connect to the Docker daemon at unix:///home/qdung/.docker/desktop/docker.sock`); `compose.yaml` đã được xác thực cú pháp & nội suy bằng `docker compose config -q` (Mode 1 & Mode 2 `--profile app`).
  - **MySQL 8.4 thực (Podman rootless 5.7.0):** Đã khởi chạy container độc lập **`elecweb-huit-mysql`** (`docker.io/library/mysql:8.4`, phiên bản máy chủ **MySQL `8.4.13`** InnoDB `utf8mb4`), persistent volume riêng `elecweb_huit_mysql_data`, cổng loopback `127.0.0.1:3307->3306` + cầu nối mạng `lerd` cho `lerd php` (`elecweb-huit-mysql:3306`), app user riêng `elecweb_app`, không sửa/xóa bất kỳ container `lerd-*` cũ nào.

---

## 1. Kiểm tra Runtime Host & Container

| Thành phần | Lệnh kiểm tra | Kết quả thực tế |
| :--- | :--- | :--- |
| PHP & Extensions | `php -v && php -m \| grep -iE 'pdo\|mysql\|bcmath\|mbstring\|openssl\|sqlite'` | PHP `8.5.9 (cli)` (chạy qua `lerd` container `lerd-php85-fpm`) — có `PDO`, `pdo_mysql`, `mysqli`, `mysqlnd`, `pdo_sqlite`, `bcmath`, `mbstring`, `openssl`, `ctype`, `fileinfo`, `xml`. |
| Composer / Node / npm | `composer --version && node -v && npm -v` | Composer `2.10.2`, Node `v24.23.0`, npm `11.21.3`. |
| Docker CLI / Daemon | `docker compose config -q && docker compose --profile app config -q`; `docker info` | `compose.yaml` hợp lệ cả 2 chế độ; **Docker Desktop daemon chưa bật** (`docker.sock` refused). |
| Podman MySQL 8.4 | `podman ps --filter name=elecweb-huit-mysql` | `elecweb-huit-mysql Up (healthy) 127.0.0.1:3307->3306/tcp`; TCP OK cả từ host `127.0.0.1:3307` lẫn `lerd-php -> elecweb-huit-mysql:3306`. |

---

## 2. Kết quả Kiểm chứng Thực tế trên MySQL 8.4.13 (Không chứa bí mật)

| Hạng mục | Lệnh thực tế | Kết quả |
| :--- | :--- | :--- |
| Bảo vệ `.env` cục bộ | `git check-ignore -v .env` | **PASS** — `.gitignore:10:.env` (`.env` tạo cục bộ, quyền `600`, không commit). |
| Kiểm tra cú pháp script | `bash -n scripts/db-backup.sh scripts/db-restore.sh docker/mysql/init/01-create-test-db.sh` | **PASS** — 3/3 script hợp lệ. |
| Khởi tạo DB dev lần đầu (`elecweb_huit`) | `php artisan migrate:fresh --seed --no-interaction` | **PASS** — 9/9 migrations + 3/3 seeders (`RbacSeeder`, `CatalogSeeder`, `CatalogMetaSeeder`) chạy sạch trên **MySQL 8.4.13**. Sau bước seed ban đầu này **không** chạy `migrate:fresh` lại trên `elecweb_huit`. |
| Kiểm thử Schema/CHECK/Seeder trên DB test riêng (`elecweb_huit_testing`) | `./vendor/bin/phpunit -c phpunit.mysql.xml --filter=SchemaAndSeederVerificationTest --testdox` | **PASS** — **10/10 tests (226 assertions, 0 skipped)** trên MySQL 8.4.13 thực, bao gồm kiểm chứng `CHECK` constraint `reserved <= on_hand`, `product_cross_references` không vi phạm MySQL Error 3823, unique `(brand_id, mpn, packaging_type)`, idempotency gắn chủ thể và `migrate:reset -> migrate`. |
| Backup & Restore thực + Cổng chặn file hỏng | `./scripts/db-backup.sh --target=podman elecweb_huit <file>` -> test file `.sql.gz` hỏng với `./scripts/db-restore.sh` -> `./scripts/db-restore.sh --target=podman <file> elecweb_huit_testing --confirm-restore` | **PASS** — file tạo với quyền `600` (`24,463 bytes`); file `.sql.gz` hỏng bị chặn ngay tại `gzip -t` **trước** khi truyền SQL vào MySQL; khôi phục vào `elecweb_huit_testing` kiểm đếm khớp **MySQL 8.4.13: 27 products, 8 root categories, 8 brands, 4 roles**. |
| Sửa lỗi SQL / Review đã ghi nhận | - Fix `users` rollback drop index trước `dropColumn`.<br>- Bỏ DB `CHECK` trên cột FK `CASCADE/SET NULL` ở `product_cross_references` (MySQL 8.4 Error 3823) và chuyển guard vào `ProductCrossReference::saving()` có test.<br>- Đổi unique `products` thành `(brand_id, mpn, packaging_type)` cho phép nhiều SKU Cut Tape/Reel cùng MPN.<br>- Sửa `PaymentStatus` cho phép `Failed/Expired/Cancelled -> LateException` (chỉ qua verified callback).<br>- Thêm `docker/app/Dockerfile` (PHP 8.4 + `pdo_mysql`/`bcmath`/`intl`/`mbstring`/`xml`/`zip`/`opcache` + Composer) cho Mode 2. | Tất cả đã sửa và kiểm chứng lại sạch trên cả SQLite và MySQL 8.4.13 thực. |

---

## 3. Phần Chưa Xác Minh / Giới hạn Môi trường

- **Docker Desktop daemon:** Do Docker Desktop daemon chưa bật trên host, container `elecweb-huit-mysql` được xác minh thực tế bằng **Podman rootless 5.7.0** (cùng image `mysql:8.4`, cùng `my.cnf` và `01-create-test-db.sh`). Chưa chạy trực tiếp `docker compose up -d mysql` hay `docker compose --profile app up -d --build` trên Docker Desktop daemon; khi bật Docker Desktop, chỉ cần chạy lại `docker compose up -d mysql && docker compose ps` để xác nhận parity trên Docker Desktop.
