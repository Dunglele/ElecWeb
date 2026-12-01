# Docker MySQL 8.4 Data Migration Verification

- **Date:** 2026-12-01
- **Status:** Verified & Stable (CLI + Nginx/PHP-FPM HTTP verified against new Docker Desktop MySQL 8.4; rollback Podman container & pre-migration backup preserved intact)
- **Conversation ID:** `ca5d7958-29b9-4aaa-9fd1-bf73438e0ffd`

## 1. Environment & Non-Sensitive Connection Mapping

| Parameter | Source (Podman Rollback — Kept Intact) | Target (New Docker Desktop MySQL 8.4) |
|---|---|---|
| Engine / Context | Podman (`lerd` network) | Docker Desktop `29.9.3` (`context=docker-desktop`) |
| Container Name | `elecweb-huit-mysql` | `elecweb-huit-mysql` (`compose.yaml`, project `elecweb-huit`) |
| Image / Version | `docker.io/library/mysql:8.4` (`8.4.13`) | `docker.io/library/mysql:8.4` (`8.4.13`) |
| Persistent Volume | Podman `elecweb_huit_mysql_data` | Docker `elecweb_huit_mysql_data` (newly created, empty before restore) |
| Host Binding | `127.0.0.1:3307->3306/tcp` | `192.0.2.1:3308->3306/tcp` (non-routable local `lerd0` interface; zero `0.0.0.0` exposure) |
| Laravel `.env` (`lerd` PHP-FPM) | *(previous)* `DB_HOST=elecweb-huit-mysql`, `DB_PORT=3306` | `DB_CONNECTION=mysql`, `DB_HOST=host.containers.internal`, `DB_PORT=3308`, `DB_BIND_HOST=192.0.2.1`, `DB_HOST_PORT=3308`, `DB_BACKUP_TARGET=docker-compose` |
| Databases | `elecweb_huit`, `elecweb_huit_testing` | `elecweb_huit`, `elecweb_huit_testing` (auto-initialized by `docker/mysql/init/01-create-test-db.sh`) |
| `APP_KEY` | Preserved verbatim (`base64:...`) | Preserved verbatim (not rotated) |
| Pre-existing Docker Containers/Volumes | Untouched (`mysql-local` on `:3306`, `hadoop-spark-lab-*`, `mysql-docker_mysql_data`) | Untouched |

> **Why `DB_BIND_HOST=192.0.2.1` and `DB_HOST=host.containers.internal`?**
> On this host, `lerd php` executes inside Podman container `lerd-php85-fpm`, where `127.0.0.1` is the PHP container itself and `host.containers.internal` resolves to the host's local non-routable `lerd0` interface (`192.0.2.1/32`). Binding Docker MySQL to `192.0.2.1:3308` (configurable via `DB_BIND_HOST`, default `127.0.0.1` in `compose.yaml`) allows both host tools and `lerd-php85-fpm` (CLI + Nginx/PHP-FPM) to reach Docker MySQL 8.4 without ever binding to public `0.0.0.0` and without modifying any `lerd-*` container.

## 2. Server Identity Proof (`@@hostname` & `@@server_uuid`)

| Endpoint | `@@hostname` | `@@server_uuid` | `VERSION()` | `DATABASE()` |
|---|---|---|---|---|
| **Docker `elecweb-huit-mysql`** | `2212c680bbd1` | `730f819b-ed7b-11f1-b3be-469878dc96dc` | `8.4.13` | `elecweb_huit` |
| **Podman `elecweb-huit-mysql` (rollback)** | `768b73cfe940` | `333b753b-ed2d-11f1-ab9d-7a88e515043d` | `8.4.13` | `elecweb_huit` |
| **Laravel CLI (`lerd php` -> `DB::selectOne`)** | **`2212c680bbd1`** | **`730f819b-ed7b-11f1-b3be-469878dc96dc`** | **`8.4.13`** | **`elecweb_huit`** |

Laravel CLI resolves strictly to Docker container `2212c680bbd1` (`730f819b-ed7b-11f1-b3be-469878dc96dc`), proving runtime traffic hits the new Docker Desktop MySQL 8.4 instance and not the old Podman instance.

## 3. Quiet Backup, Empty-Target Restore & Pending Migrations

1. **Script Hardening (pre-migration):** Added `--protocol=TCP` on the `target=host` branch of `scripts/db-backup.sh` and `scripts/db-restore.sh` (`bash -n` pass + unit regression test in `tests/Unit/DomainInvariantsTest.php`).
2. **Quiet Source Snapshot (Podman):**
   - Command: `./scripts/db-backup.sh --target=podman elecweb_huit storage/backups/elecweb_huit_pre_docker_migration_20261201_182914.sql.gz`
   - Artifact: `storage/backups/elecweb_huit_pre_docker_migration_20261201_182914.sql.gz` (`-rw-------` mode `600`, `32,887` bytes, `gzip -t` PASS, gitignored, preserved intact for rollback).
3. **Pre-Restore Empty Target Check (Docker):**
   - `information_schema.tables` count for `elecweb_huit` before restore: **`0`**.
4. **Restore into Docker MySQL 8.4:**
   - Command: `./scripts/db-restore.sh --target=docker-compose storage/backups/elecweb_huit_pre_docker_migration_20261201_182914.sql.gz elecweb_huit --confirm-restore`
   - Result: `Restore completed (target=docker-compose) into database 'elecweb_huit'`.
5. **Pending Migrations Only (NO `migrate:fresh`, NO full seeder on main):**
   - Command: `php artisan config:clear && php artisan migrate --force`
   - Result: `Nothing to migrate.` (9/9 migrations already recorded from dump).

## 4. Full Data Parity Verification (54/54 Tables & 9 Fingerprints)

`diff -u` between Podman source and Docker target table counts and fingerprints returned **empty (0 differences)** across all 54 tables:

### Key Business Table Counts

| Table | Source (Podman) | Target (Docker) | Match |
|---|---:|---:|:---:|
| Total tables in `elecweb_huit` | 54 | 54 | PASS |
| `users` | 7 | 7 | PASS |
| `roles` / `permissions` / `role_has_permissions` | 4 / 50 / 117 | 4 / 50 / 117 | PASS |
| `categories` / `brands` / `attributes` | 24 / 8 / 10 | 24 / 8 / 10 | PASS |
| `products` / `product_price_tiers` / `product_attribute_values` | 27 / 80 / 145 | 27 / 80 / 145 | PASS |
| `product_cross_references` / `product_documents` | 4 / 27 | 4 / 27 | PASS |
| `inventory_balances` / `inventory_receipts` / `inventory_receipt_items` | 27 / 1 / 27 | 27 / 1 / 27 | PASS |
| `stock_ledger` / `stock_reservations` | 28 / 1 | 28 / 1 | PASS |
| `carts` / `cart_items` | 6 / 2 | 6 / 2 | PASS |
| `orders` / `order_items` / `order_status_history` / `payments` | 1 / 1 / 1 / 1 | 1 / 1 / 1 / 1 | PASS |
| `rfqs` / `rfq_items` | 1 / 1 | 1 / 1 | PASS |
| `idempotency_keys` / `audit_logs` / `jobs` | 1 / 6 / 1 | 1 / 6 / 1 | PASS |
| `coupons` / `cms_contents` / `system_settings` / `suppliers` | 2 / 2 / 7 / 1 | 2 / 2 / 7 / 1 | PASS |
| `migrations` | 9 | 9 | PASS |
| `sessions` (at snapshot time) | 41 | 41 | PASS |

### Aggregate Data Fingerprints (`diff -u` = 0 diffs)

| Metric | Rows | Val 1 | Val 2 |
|---|---:|---:|---:|
| `products_fp` (`SUM(base_price)`, `SUM(id)`) | 27 | `4916000.0000` | `378.00` |
| `inventory_fp` (`SUM(on_hand)`, `SUM(reserved)`) | 27 | `65011.0000` | `1.00` |
| `users_fp` (`SUM(id)`) | 7 | `34.0000` | `0.00` |
| `orders_fp` (`SUM(grand_total)`, `SUM(id)`) | 1 | `371000.0000` | `1.00` |
| `order_items_fp` (`SUM(quantity)`, `SUM(line_total)`) | 1 | `1.0000` | `341000.00` |
| `stock_ledger_fp` (`SUM(delta_on_hand)`, `SUM(delta_reserved)`) | 28 | `65011.0000` | `1.00` |
| `credit_accounts_fp` (`SUM(credit_limit)`, `SUM(credit_used)`) | 0 | `0.0000` | `0.00` |
| `po_credit_tx_fp` (`SUM(amount)`, `SUM(id)`) | 0 | `0.0000` | `0.00` |
| `product_docs_fp` (`manufacturer_page`, `datasheet`) | 27 | `0.0000` | `27.00` |

*(Note: After live HTTP verification below, volatile `sessions` rows naturally grow when new browser/curl requests open sessions; business tables remain untouched.)*

## 5. Real Nginx + PHP-FPM HTTP & Docker Backup Round-Trip Checks

### Live HTTP via Nginx + PHP-FPM (`curl --resolve elecweb-huit.test:80:127.0.0.1`)

| Route | HTTP Status | Response Size |
|---|---:|---:|
| `GET http://elecweb-huit.test/` | `200` | `136,446 B` |
| `GET http://elecweb-huit.test/search` | `200` | `564,311 B` |
| `GET http://elecweb-huit.test/c/semiconductors-mcu` | `200` | `169,368 B` |
| `GET http://elecweb-huit.test/login` | `200` | `12,049 B` |
| `GET http://elecweb-huit.test/cart` | `200` | `49,378 B` |
| `GET http://elecweb-huit.test/admin/login` | `200` | `7,445 B` |

### Docker Compose Backup/Restore Round-Trip (into isolated `elecweb_huit_testing`)

- `./scripts/db-backup.sh --target=docker-compose elecweb_huit ...` -> mode `600`, `33,111 B`, `gzip -t` PASS.
- `./scripts/db-restore.sh --target=docker-compose ... elecweb_huit_testing --confirm-restore` -> verified `products=27`, `users=7`, `orders=1`, `stock_ledger=28` inside `elecweb_huit_testing`.

## 6. Rollback Plan (Preserved Intact)

- Podman container `elecweb-huit-mysql` (`127.0.0.1:3307`, volume `elecweb_huit_mysql_data`) and pre-migration snapshot `storage/backups/elecweb_huit_pre_docker_migration_20261201_182914.sql.gz` (mode `600`) were NOT modified or deleted.
- To roll back if ever needed, set `DB_HOST=elecweb-huit-mysql`, `DB_PORT=3306`, `DB_BACKUP_TARGET=podman` in `.env` and run `php artisan config:clear`.
