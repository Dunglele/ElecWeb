# Báo cáo Xác minh Giai đoạn 6 — Cổng Tài khoản Khách hàng (My ElecWeb HUIT — 9 Menu) Backend

- **Phạm vi thực thi độc lập:** `app/Services/Account/` (trừ `SecurityService.php` đã bàn giao Core Auth), `app/Http/Controllers/Account/` (trừ `SecurityController.php` đã bàn giao Core Auth), `app/Jobs/SendWatchlistRestockAlertJob.php`, `app/Mail/WatchlistRestockAlertMail.php`, `routes/account.php`, `bootstrap/app.php`, `tests/Feature/AccountPortalTest.php`, `docs/verification/phase-6-backend.md`.
- **Ngày cập nhật:** 2026-12-01

---

## 1. Hạng mục đã triển khai & Tích hợp Core Commerce Contract

| Menu | Route | Controller / Service | Nghiệp vụ, Bảo mật & Tích hợp Core |
| :--- | :--- | :--- | :--- |
| 1. Tổng quan | `GET /account` | `OverviewController` / `AccountOverviewService` | 4 thẻ KPI (`active_orders`, `total_orders`, `saved_boms`, `pending_quotes`), phân hạng tài khoản (`Thành viên` / `HUIT` / `B2B`), 5 đơn gần nhất, 3 BOM gần đây. |
| 2. Hồ sơ & Xác minh | `GET/PATCH /account/profile`, `POST /account/verifications`, `GET /account/verifications/{verification}/document` | `ProfileController` / `VerificationService` | Upload tài liệu (`jpg/jpeg/png/pdf <= 5MB`) vào private disk `local`; tải xuống kiểm tra quyền sở hữu (`403` với người khác); luôn đặt `status = pending`, **tuyệt đối không tự duyệt**. |
| 3. Đơn hàng | `GET /account/orders`, `/account/orders/{code}`, `POST .../reorder`, `GET .../invoice`, `POST .../cancel` | `OrderController` / `AccountOrderService` | Hủy đơn chặn `payment_status === 'paid'` và ủy thác Core `OrderTransitionService::cancelOrder()` (tự giải phóng giữ chỗ tồn kho + hạn mức PO). Reorder ủy thác Core `CartService::addItem()` (tôn trọng MOQ và tổng tồn kho SKU). Hóa đơn PDF ủy thác Core `PdfService::render()` kèm nhãn `[MOCK SIMULATION - NOT AN OFFICIAL TAX E-INVOICE]` khi `vat_invoice_is_mock=true`. |
| 4. BOM đã lưu | `GET /account/boms`, `POST .../duplicate`, `DELETE ...` | `BomController` / `BomService` | Danh sách BOM kèm số dòng & ước tính, nhân bản, xóa (kiểm soát chủ sở hữu). |
| 5. Báo giá RFQ | `GET/POST /account/quotes`, **`POST /account/quotes/from-cart`**, `POST /account/quotes/{rfq}/convert` | `QuoteController` / `RfqService` | - `POST /account/quotes/from-cart` (P6-05): Lấy giỏ hàng active do server phân giải thuộc chính user (`saved_for_later = false`), bỏ qua mọi `cart_id` giả mạo từ client, tạo RFQ nhiều dòng (`submitted`) mang đủ số lượng & `customer_reference`, **bảo toàn nguyên vẹn giỏ hàng hiện tại**.<br>- `prepareCheckoutDraft()`: Khóa RFQ `FOR UPDATE`, kiểm tra chủ sở hữu, ngày hiệu lực `valid_until` (lưu `Expired` ngoài transaction để không rollback), giá duyệt `quoted_unit_price` tường minh (không fallback `base_price`), MOQ/bội số, tổng tồn kho cộng gộp; nạp vào **giỏ nháp chuyên biệt (`status = 'rfq_draft'`)** qua Core `CartService::addMany()` để **không xóa giỏ hàng active của khách**, lưu session key `checkout.rfq_draft` (`rfq_id`, `rfq_code`, `draft_cart_id`, `valid_until`, `approved_unit_prices`) và điều hướng `/checkout`.<br>- `convertQuotedRfqWithCheckout()`: Kiểm tra chủ sở hữu **TRƯỚC** khi trả đơn đã chuyển đổi (chống rò rỉ IDOR ở tầng service), ủy thác Core `CheckoutService::placeOrderFromApprovedRfq()`. |
| 6. Địa chỉ & VAT | `GET /account/addresses`, CRUD `/account/addresses/*` & `/account/vat-profiles/*` | `AddressController` | Hai nhóm tách biệt (Địa chỉ giao hàng & Hồ sơ MST VAT), chuyển mặc định nguyên tử + chặn IDOR `403`. |
| 7. Watchlist | `GET/POST /account/watchlist`, `DELETE /account/watchlist/{watchlist}` | `WatchlistController` / `WatchlistService` / `SendWatchlistRestockAlertJob` / `WatchlistRestockAlertMail` | Lắng nghe event Core `ProductStockBecameAvailable` (`afterCommit`), đưa job vào hàng đợi; tuân thủ `email_stock_alerts = false`; `ShouldBeUnique` + khóa nguyên tử `Cache::lock("watchlist_restock_send:{$id}", 30)` chống 2 worker gửi trùng; gửi email thật qua Laravel `Mail::to()->send(new WatchlistRestockAlertMail(...))` (gắn nhãn `[MOCK/LOG]` khi `MAIL_MAILER=log`, gửi SMTP thật khi cấu hình SMTP); chỉ cập nhật `last_notified_at` **SAU KHI** `Mail::send()` thành công (an toàn khi retry). |
| 8. Đổi trả RMA | `GET/POST /account/rma`, `GET /account/rma/{rma}/evidence/{index}` | `RmaController` / `RmaService` | Khóa `Order` và `OrderItem` `FOR UPDATE` trong transaction, kiểm tra quyền sở hữu, trạng thái `allowsRma()`, cửa sổ bảo hành 30 ngày (`delivered_at`), và số lượng cộng dồn (`RmaItem::remainingReturnableQuantity`) **TRƯỚC KHI** lưu tệp minh chứng vào private disk `local`; tự dọn sạch tệp nếu transaction lỗi (0 tệp rác). Tải minh chứng kiểm tra quyền chủ sở hữu (`403` với người khác). |
| 9. Bảo mật & 2FA | `GET /account/security`, `PUT .../password`, `POST/DELETE .../two-factor`, `POST .../logout-others` | **Đã FREEZE / bàn giao hoàn toàn cho Core Auth worker** | Phiên này giữ nguyên tuyến route trong `routes/account.php` và chỉ kiểm tra render `GET /account/security` 200; toàn bộ luồng mật khẩu, OTP 2FA, thách thức đăng nhập 2FA do Core Auth sở hữu và xác minh E2E. |

---

## 2. Hợp đồng Tích hợp Checkout RFQ (`checkout.rfq_draft`)
Khi người dùng bấm chuyển đổi báo giá đã duyệt (`POST /account/quotes/{rfq}/convert`):
- Session lưu `checkout.rfq_draft`:
  ```json
  {
    "rfq_id": 12,
    "rfq_code": "RFQ-20261201-ABC123",
    "draft_cart_id": 45,
    "valid_until": "2026-12-08T23:59:59+07:00",
    "approved_unit_prices": { "1": "140000.0000" }
  }
  ```
- Giỏ hàng `status = 'active'` của khách được giữ nguyên không bị xóa; giỏ nháp RFQ tách biệt ở `carts.status = 'rfq_draft'`.
- **Phụ thuộc tích hợp Core:** Core `CheckoutController` cần đọc `session('checkout.rfq_draft')` để hiển thị preview giá duyệt và định tuyến submit sang `CheckoutService::placeOrderFromApprovedRfq()` (và kiểm thử hồi quy HTTP đầu cuối `POST /account/quotes/{id}/convert` -> `GET /checkout` -> `POST /checkout` sau khi Core hoàn tất).

---

## 3. Kết quả Kiểm thử & Định dạng Thực tế

| Kiểm tra | Lệnh thực tế đã chạy | Kết quả thực tế |
| :--- | :--- | :--- |
| Feature Test GĐ 6 (`AccountPortalTest`) | `php artisan test tests/Feature/StorefrontCatalogTest.php tests/Feature/ToolsAndBomTest.php tests/Feature/AccountPortalTest.php tests/Feature/BackofficeModulesTest.php --testdox` (lưu tại `docs/verification/catalog-test-output.txt`) | **PASS** — `AccountPortalTest`: **8/8 tests passed** (tổng 4 suite: `OK (38 tests, 793 assertions)`, `EXIT_CODE=0`, SQLite `:memory:`). |
| Code Style (Pint) | `./vendor/bin/pint --test ...` (trừ 2 tệp Security đã đóng băng) | **PASS** (`{"tool":"pint","result":"passed"}`). |

---

## 4. Giới hạn / Phần chưa xác minh
1. **2FA / Security E2E:** Chưa xác minh ở phiên này — thuộc sở hữu và kiểm thử của Core Auth worker.
2. **RFQ HTTP Checkout E2E (`convert -> /checkout -> placeOrder`):** Chờ Core `CheckoutController` nối `session('checkout.rfq_draft')` với `CheckoutService::placeOrderFromApprovedRfq()`.
3. **MySQL 8.4 Concurrency & Browser E2E:** Kiểm thử phiên này chạy cô lập trên SQLite `:memory:`; concurrency lock thực tế trên MySQL 8.4 thuộc Core/GĐ 8, và Browser QA trên 6 viewport chưa chạy.
