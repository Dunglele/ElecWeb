# Báo cáo Xác minh Giai đoạn 5 — Compare, BOM Tool, Calculators, Guest Tracking & Support Backend (ElecWeb HUIT)

- **Phạm vi thực thi độc lập:** Tạo `app/Services/Tools/`, `app/Http/Controllers/Tools/`, `routes/tools.php` (require từ `routes/web.php`), `tests/Feature/ToolsAndBomTest.php`, `docs/verification/phase-5-backend.md`. Không đụng models, migrations, seeders, UI, Core Auth/Cart/Checkout/Payments, hay kế hoạch.
- **Ngày ghi nhận:** 2026-12-01

---

## 1. Hạng mục đã triển khai

### 1.1. Services (`app/Services/Tools/`)
- `CompareService.php`: Tải `0..5` mã linh kiện active theo đúng thứ tự yêu cầu (`?ids[]=...` hoặc CSV), chặn tối đa 5 mã, eager-load `brand`, `priceTiers`, `inventoryBalance`, `documents`, `attributeValues.attribute`.
- `BomSpreadsheetParser.php`: Phân tích tệp CSV/TXT/XLSX (tối đa `2048 KB`, giới hạn `500` dòng chống DoS) và danh sách dán trực tiếp; xác thực chữ ký ZIP `PK\x03\x04` và dùng `ZipArchive` + `SimpleXMLElement` (`LIBXML_NONET`, chống XXE) cho XLSX; ánh xạ cột theo tên tùy chỉnh (`col_mpn`, `col_qty`, `col_designator`) hoặc vị trí mặc định.
- `BomService.php`:
  - Đối khớp tự động hàng loạt theo `mpn_normalized` / `elecweb_sku` (không N+1), phân loại `matched`, `insufficient_stock`, `out_of_stock`, `unmatched`, tự gợi ý linh kiện thay thế từ `product_cross_references`.
  - Tính đơn giá bậc thang theo `total_qty = quantity_per_board * board_multiplier` qua `Product::resolveTierPricing()`.
  - Lưu dự án BOM, tính lại hệ số mạch, bật link chia sẻ chỉ đọc (`share_token` + `is_public_readonly`), nhân bản BOM.
  - Đẩy dòng `matched` hợp lệ (căn chỉnh MOQ & bội số `order_multiple`) vào `carts`/`cart_items` active.
  - Xuất CSV (UTF-8 BOM + vô hiệu hóa formula injection `=`, `+`, `-`, `@`) và xuất PDF 1.4 báo giá dự toán tự sinh (gắn nhãn rõ `NON-TAX DOCUMENT` / không phải hóa đơn thuế điện tử).
- `OrderTrackingService.php`: Tra cứu đơn khách vãng lai yêu cầu khớp đồng thời `order_code` và `email` hoặc `phone` chuẩn hóa; ẩn `internal_notes`, `shipping_address_snapshot_json`, `vat_profile_snapshot_json`.
- `SupportTicketService.php`: Lưu phiếu tư vấn kỹ thuật vào `support_tickets` theo whitelist chủ đề (`part_replacement`, `bom_order`, `vat_b2b`, `huit_lab`, `esd_rma`) kèm mã MPN tùy chọn.

### 1.2. Controllers & Routes (`app/Http/Controllers/Tools/`, `routes/tools.php`)
- `CompareController@index` (`GET /compare`)
- `BomController` (`GET /bom`, `POST /bom/import`, `POST /bom/recalculate`, `POST /bom/save`, `POST /bom/add-to-cart`, `GET /bom/{bom}/export?format=csv|pdf`, `GET /bom/share/{token}`)
- `ToolsController@index` (`GET /tools`)
- `TrackOrderController@index` (`GET /track-order`)
- `SupportController` (`GET /support`, `POST /support`)

---

## 2. Kết quả Kiểm thử & Định dạng Thực tế

| Kiểm tra | Lệnh thực tế đã chạy | Kết quả thực tế |
| :--- | :--- | :--- |
| Feature Test GĐ 5 | `php artisan test tests/Feature/ToolsAndBomTest.php --testdox` | **PASS** — `OK (4 tests, 61 assertions)`, `2482ms` (SQLite `:memory:`). |
| Code Style (Pint) | `./vendor/bin/pint --test app/Http/Controllers/Tools app/Services/Tools routes/tools.php tests/Feature/ToolsAndBomTest.php` | **PASS**. |

---

## 3. Giới hạn / Phần chưa xác minh
1. Kiểm thử chạy trên SQLite `:memory:`; kiểm thử trên MySQL 8.4 thực thuộc phiên Core/GĐ 8.
2. Nút đẩy từ BOM sang `/cart` tạo bản ghi `carts` / `cart_items` thật và điều hướng sang `/cart` (màn hình `/cart` do phiên Core sở hữu).
3. Chưa thực hiện Browser E2E cho bộ 4 công cụ tính toán client-side trên `/tools`.
