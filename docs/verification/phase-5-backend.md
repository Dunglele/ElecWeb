# Báo cáo Xác minh Giai đoạn 5 — Compare, BOM Tool, Calculators, Guest Tracking & Support Backend (ElecWeb HUIT)

- **Phạm vi thực thi độc lập:** `app/Services/Tools/`, `app/Http/Controllers/Tools/`, `routes/tools.php` (require từ `routes/web.php`), `tests/Feature/ToolsAndBomTest.php`, `docs/verification/phase-5-backend.md`. Không sửa models, migrations, seeders, UI, Core Auth/Cart/Checkout/Payments, `composer.json`/`composer.lock`, hay kế hoạch.
- **Ngày cập nhật:** 2026-12-01

---

## 1. Hạng mục đã triển khai & Các bản sửa theo Supervisor Review

### 1.1. Services (`app/Services/Tools/`)
- `CompareService.php`: Tải `0..5` mã linh kiện active (chỉ thương hiệu active) theo đúng thứ tự yêu cầu (`?ids[]=...` hoặc CSV), chặn tối đa 5 mã, eager-load `brand`, `priceTiers`, `inventoryBalance`, `documents`, `attributeValues.attribute`.
- `BomSpreadsheetParser.php`:
  - Phân tích CSV/TXT/XLSX và dán văn bản trực tiếp; xử lý an toàn khi thiếu tham số tùy chọn `col_mpn`/`col_qty`/`col_designator` (`?? ''`).
  - **Chống Zip Bomb / XXE / Quá tải XLSX trước khi giải nén (`getFromIndex`):** Giới hạn `MAX_ZIP_ENTRIES = 100`, chặn file ZIP mã hóa, tối đa `5 MB/entry`, `10 MB` tổng dung lượng giải nén, tỷ lệ nén `<= 100x`, chặn `<!DOCTYPE`/`<!ENTITY` (`LIBXML_NONET`), giới hạn `MAX_COLUMNS = 64`, `MAX_CELLS = 35_000`, và từ chối tường minh tệp vượt `MAX_ROWS = 500` (không cắt bỏ âm thầm).
  - **Kiểm tra số lượng nghiêm ngặt:** Chỉ chấp nhận số nguyên dương `/^\d+$/` trong khoảng `1..1_000_000`; từ chối số âm (`-5`), số `0`, số thập phân (`1.5`), ký hiệu khoa học (`1e18`), và chuỗi không hợp lệ (`abc`).
- `BomService.php`:
  - **Chống tràn số trước khi nhân:** Kiểm tra `1 <= board_multiplier <= 10_000` và `qty * multiplier <= 10_000_000` (`MAX_TOTAL_LINE_QTY`) trước khi đối khớp hoặc lưu DB.
  - **Đối khớp & định giá 2 pha cộng gộp theo SKU (Aggregate SKU Matching & Tier Pricing):**
    - Pha 1: Cộng gộp nhu cầu theo MPN chuẩn hóa để chọn biến thể đóng gói có mức dư đặt hàng nhỏ nhất (tránh chọn Reel `MOQ=3000` khi nhu cầu `2` có thể dùng Cut Tape `MOQ=10`), căn chỉnh `effective_qty` theo MOQ/`order_multiple` tương đồng luật `CartService`, và tính tổng `aggregate_effective_qty` trên cùng `product_id` qua nhiều designator.
    - Pha 2: Áp dụng bậc giá `resolveTierPricing($aggregateEffectiveQty)` đồng nhất với Core `CartService` và kiểm tra tồn kho trên tổng `aggregate_effective_qty` (VD: 2 dòng `U1:6 + U2:6 = 12 > tồn 10` bị đánh dấu `insufficient_stock`, không báo giả `matched`).
  - **Đẩy giỏ hàng nguyên tử qua Core `CartService::addMany()`:** All-or-nothing, cộng gộp SKU với giỏ hàng đang có, rollback giữ nguyên số lượng giỏ cũ nếu vượt tồn kho.
  - **Xuất CSV & PDF:** CSV UTF-8 BOM vô hiệu hóa formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`); PDF ủy thác cho Core `App\Services\Documents\PdfService` (Dompdf Unicode tiếng Việt, phân trang nhiều trang đủ toàn bộ dòng, không cắt ở 40 dòng, gắn nhãn `[BÁO GIÁ DỰ TOÁN / NON-TAX DOCUMENT]`).
- `OrderTrackingService.php`: Tra cứu đơn khách vãng lai khớp `order_code` + `email`/`phone`; ẩn `internal_notes`, `shipping_address_snapshot_json`, `vat_profile_snapshot_json`.
- `SupportTicketService.php`: Lưu phiếu tư vấn kỹ thuật vào `support_tickets` theo whitelist chủ đề.

### 1.2. Controllers & Routes (`app/Http/Controllers/Tools/`, `routes/tools.php`)
- `GET /compare` (`CompareController@index`)
- `GET /bom`, `POST /bom/import`, `POST /bom/recalculate`, `POST /bom/save`, `POST /bom/add-to-cart`, `GET /bom/{bom}/export?format=csv|pdf`, `GET /bom/share/{token}` (`BomController` — owner/share-token check nghiêm ngặt)
- `GET /tools` (`ToolsController@index`), `GET /track-order` (`TrackOrderController@index`), `GET/POST /support` (`SupportController`)

---

## 2. Kết quả Kiểm thử & Định dạng Thực tế

| Kiểm tra | Lệnh thực tế đã chạy | Kết quả thực tế |
| :--- | :--- | :--- |
| Feature Test GĐ 5 (`ToolsAndBomTest`) | `php artisan test tests/Feature/StorefrontCatalogTest.php tests/Feature/ToolsAndBomTest.php tests/Feature/AccountPortalTest.php tests/Feature/BackofficeModulesTest.php --testdox` (lưu tại `docs/verification/catalog-test-output.txt`) | **PASS** — `ToolsAndBomTest`: **9/9 tests passed** (tổng 4 suite: `OK (38 tests, 793 assertions)`, `EXIT_CODE=0`, SQLite `:memory:`). |
| Code Style (Pint) | `./vendor/bin/pint --test ...` (toàn bộ tệp sở hữu) | **PASS** (`{"tool":"pint","result":"passed"}`). |

---

## 3. Giới hạn / Phần chưa xác minh
1. Kiểm thử chạy trên SQLite `:memory:`; kiểm thử trên MySQL 8.4 thực thuộc phiên Core/GĐ 8.
2. Chưa chạy Browser E2E cho bộ 4 công cụ tính toán client-side trên `/tools` và màn hình `/bom`.
