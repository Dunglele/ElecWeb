# Báo cáo Kiểm chứng Giai đoạn 1 (P1-01..P1-10) — ElecWeb HUIT

- **Ngày thực hiện:** 2026-12-01
- **Phạm vi:** Hạ tầng Docker MySQL 8.4, `.env.example`/`.gitignore`, tài liệu ADR (`ADR-0001`, `ADR-0002`), toàn bộ schema migrations, core Eloquent models/enums, seeders kỹ thuật, script backup/restore và kiểm thử tự động.
- **Trạng thái GĐ 1:** **Đang thực hiện / Cần xác minh MySQL 8.4 thực** (toàn bộ mã nguồn, ADR, schema, seeders, script và 14/14 test độc lập đã hoàn tất; phần chạy container MySQL 8.4 thực đang bị chặn vì Docker Desktop daemon trên host chưa chạy).

---

## 1. Kiểm tra Runtime Host

| Thành phần | Lệnh kiểm tra | Kết quả thực tế |
| :--- | :--- | :--- |
| PHP & Extensions | `php -v && php -m \| grep -iE 'pdo\|mysql\|bcmath\|mbstring\|openssl\|sqlite'` | PHP `8.5.9 (cli)` — có đầy đủ `PDO`, `pdo_mysql`, `mysqli`, `mysqlnd`, `pdo_sqlite`, `bcmath`, `mbstring`, `openssl`, `ctype`, `fileinfo`, `xml`. |
| Composer / Node / npm | `composer --version && node -v && npm -v` | Composer `2.10.2`, Node `v24.23.0`, npm `11.21.3`. |
| Docker CLI & Compose | `docker --version && docker compose version` | Docker `29.10.1`, Docker Compose `v5.7.1`, context `desktop-linux`. |
| Docker Daemon | `docker info --format '{{.ServerVersion}}'` | **BLOCKED:** `Cannot connect to the Docker daemon at unix:///home/qdung/.docker/desktop/docker.sock. Is the docker daemon running?` |
| Local MySQL / Port 3306, 3307 | `which mysql mysqldump; ss -tln \| grep -E ':3306\|:3307'` | Không có `mysql`/`mysqldump` trên host và không có dịch vụ lắng nghe cổng `3306`/`3307`. |

---

## 2. Kết quả Kiểm chứng Thực tế (Không chứa bí mật/credentials)

| Hạng mục | Lệnh thực tế | Kết quả |
| :--- | :--- | :--- |
| Bảo vệ `.env` cục bộ | `git check-ignore -v .env` | **PASS** — `.gitignore:10:.env` (`.env` tạo cục bộ với mật khẩu ngẫu nhiên, quyền `600`, không theo dõi bởi git). |
| Kiểm tra cú pháp script | `bash -n scripts/db-backup.sh && bash -n scripts/db-restore.sh && bash -n docker/mysql/init/01-create-test-db.sh` | **PASS** — 3/3 script hợp lệ cú pháp Bash. |
| Xác thực `compose.yaml` | `docker compose config -q && docker compose --profile app config -q` | **PASS** — hợp lệ cho cả Chế độ 1 (host `127.0.0.1:3307`) và Chế độ 2 (`--profile app`, `mysql:3306`). |
| Automated Tests (SQLite `:memory:`) | `php artisan test` | **PASS** — `14 passed (259 assertions)` trong `3420ms` (không trỏ vào DB dữ liệu chính). |
| Code Style (Laravel Pint) | `./vendor/bin/pint --test` | **PASS** — đạt chuẩn PSR-12 / Laravel Pint. |
| Frontend Build (Vite + Tailwind 4) | `npm run build` | **PASS** — Vite v8.2.2 build thành công trong `337ms`. |

### Nội dung kiểm chứng trong 14 PHPUnit Tests
- `tests/Unit/DomainInvariantsTest.php`:
  - State machines (`OrderStatus`, `PaymentStatus`, `RfqStatus`, `RmaStatus`), chặn phục hồi đơn `cancelled`/`expired`.
  - Bất biến kho `InventoryBalance` (`available = on_hand - reserved`, `0 <= reserved <= on_hand`).
  - Chuẩn hóa MPN, kiểm tra MOQ & `order_multiple`, tính bậc giá `resolveTierPricing()` và tính VAT bằng `bcmath` DECIMAL chính xác.
- `tests/Feature/SchemaAndSeederVerificationTest.php`:
  - Xác nhận đủ 45 bảng schema GĐ 1 (Catalog, Parametric, Suppliers/Receipts/Inventory/Reservations/Ledger, Cart/Order/Payment/CouponUsages/PO Credit/Idempotency, Account/HUIT/B2B/NotificationPrefs/BOM/RFQ/RMA/Watchlist/Support/CMS/RBAC/Audit).
  - Xác nhận `DatabaseSeeder` idempotent (chạy 2 lần liên tiếp): 8 danh mục gốc (16 danh mục con), 8 hãng, 27 linh kiện kỹ thuật, mỗi linh kiện `>= 3` thuộc tính số chuẩn hóa, có bậc giá & tồn kho khớp `stock_ledger`, 4 vai trò RBAC và **0 user admin mặc định hardcode mật khẩu**.
  - Xác nhận lọc đồng thời `>= 3` bộ lọc số học và sắp xếp số học điện dung (`100 nF` đứng trước `10 µF`).
  - Xác nhận phạm vi unique (`elecweb_sku` toàn cục, `(brand_id, mpn)` theo hãng, `dispatch_guard_key` chống xuất kho 2 lần, `(scope, key_hash)` idempotency).
  - Xác nhận `migrate:reset` -> `migrate` sạch không lỗi ràng buộc khóa ngoại.

---

## 3. Blocker & Phần Chưa Xác Minh trên MySQL 8.4 Thực

Do **Docker Desktop daemon chưa khởi động** trên máy host, các thao tác sau **chưa được xác minh trực tiếp trên MySQL 8.4 thực**:
1. `docker compose up -d mysql` và xác nhận container `elecweb-huit-mysql` đạt trạng thái `healthy` qua `127.0.0.1:3307`.
2. Chạy `php artisan migrate:fresh --seed` trên DB `elecweb_huit` (MySQL 8.4 thực) và chạy `DB_CONNECTION=mysql_testing php artisan test` trên DB test riêng `elecweb_huit_testing` để xác minh thêm các `CHECK` constraints cấp MySQL 8.4.
3. Chạy vòng lặp backup/restore thực tế (`./scripts/db-backup.sh` -> `./scripts/db-restore.sh <file> elecweb_huit_testing --confirm-restore`).

## 4. Lệnh chạy lại ngay khi bật Docker Desktop

```bash
cd project/ElecWeb
docker compose up -d mysql
docker compose ps
php artisan migrate:fresh --seed
DB_CONNECTION=mysql_testing php artisan test
./scripts/db-backup.sh
# Sau đó khôi phục thử vào DB test riêng elecweb_huit_testing (không ghi đè elecweb_huit):
./scripts/db-restore.sh storage/backups/<ten_file_backup>.sql.gz elecweb_huit_testing --confirm-restore
```
