# Báo cáo Xác minh Backend Giai đoạn 4 — Auth, Cart, Checkout, Inventory, Payments, Scheduler/Queue & Admin Core (ElecWeb HUIT)

- **Ngày ghi nhận:** 2026-12-07
- **Phạm vi:** `Auth`, `Guest Cart Merge`, `Cart`, `Checkout 3-Step`, `Inventory & Stock Reservation`, `Idempotency`, `Payments & HMAC Webhooks`, `Scheduler & Database Queue`, `Admin Login / Orders / Inventory`
- **Tài liệu hợp đồng liên quan:** [Hợp đồng Public Service API (commerce-contract.md)](commerce-contract.md) · [ADR-0001](../../docs/adr/ADR-0001-reserved-stock-model.md) · [ADR-0002](../../docs/adr/ADR-0002-state-machines-snapshots-idempotency-rbac.md)
- **Bằng chứng kiểm thử nguồn:** [Kết quả PHPUnit MySQL 8.4 (core-mysql-test-output.txt)](core-mysql-test-output.txt)

---

## 1. Tổng quan Kiến trúc & Thành phần đã Triển khai

### 1.1. Xác thực, Phân quyền & Guest Cart Merge (`app/Services/Auth/`, `app/Http/Controllers/Auth/`)
- **Đăng ký & Xác minh (`RegisterController`, `AuthService::register`, `EmailVerificationController`):** Hỗ trợ đăng ký tài khoản `individual`, `huit_student` và `b2b` với trạng thái chờ duyệt xác minh hồ sơ; gửi liên kết xác minh email có chữ ký (`signed`) qua `LaravelMailAdapter` (`MailAdapterInterface`).
- **Đăng nhập, Chống brute-force & 2FA (`LoginController`, `TwoFactorChallengeController`, `AuthService::login`, `PasswordResetController`):**
  - Giới hạn tốc độ đăng nhập tối đa `5` lần thất bại (khóa `60` giây theo `config('commerce.auth')`).
  - Lọc URL chuyển hướng nội bộ qua `AuthService::sanitizeRedirect()` để chặn open redirect.
  - Đồng bộ thách thức 2FA (`email` OTP hoặc `authenticator` TOTP RFC 6238) khi tài khoản đã bật `two_factor_enabled`.
- **OAuth mặc định tắt trung thực (`OAuthController`, `DisabledOAuthAdapter`):** Trong lõi Giai đoạn 4, các cổng OAuth chưa cấu hình secret trả trạng thái tắt tường minh (không giả lập đăng nhập). *(Giai đoạn 9 mở rộng thêm luồng Firebase Google OAuth2 có cờ `FIREBASE_GOOGLE_AUTH_ENABLED` tách riêng tại `FirebaseAuthController`.)*
- **Hợp nhất Giỏ hàng Khách (`CartService::mergeGuestCartIntoUser`):** Tự động hợp nhất giỏ hàng vãng lai (`session_id`) vào giỏ hàng của người dùng ngay khi đăng nhập thành công.

### 1.2. Giỏ hàng & Định giá Bậc thang / VAT (`app/Services/Cart/CartService.php`, `CartController`)
- **Quản lý dòng giỏ & Đồng bộ phiên:** `current()` / `resolveCart()` luôn đồng bộ `carts.session_id`; hỗ trợ `addItem`, `addBySkuOrMpn`, `addMany` (giao dịch nguyên tử all-or-nothing), `updateItem` và tách danh sách `saved_for_later`.
- **Ràng buộc kỹ thuật & Cộng dồn đa Designator:** Kiểm tra `quantity >= moq` và `quantity % order_multiple === 0`; cộng dồn số lượng cùng `product_id` qua nhiều `customer_reference` (Designator) để đối chiếu tồn kho khả dụng và chọn đúng bậc giá `product_price_tiers`.
- **Tính giá & Chiết khấu VAT (`quote()` / `evaluateCart()`):**
  - Lọc riêng dòng active (`saved_for_later = false`); gắn `is_valid = false` và `can_checkout = false` khi tồn kho/MOQ thay đổi thay vì ném lỗi `500`.
  - Phân bổ chiết khấu coupon chỉ trên các dòng hợp lệ (`applicable_category_id`), giữ độ chính xác trung gian 4 chữ số thập phân và làm tròn `HALF_UP` tại tổng dòng theo `product.vat_rate` (đảm bảo `SUM(line_vat) === totals['vat']`).
- **Xuất báo giá thực (`PdfService`, CSV):** Xuất PDF thật (`%PDF-1.x`, font `DejaVu Sans`, tắt remote assets `isRemoteEnabled = false`, `chroot = base_path()`) qua `dompdf/dompdf` và xuất CSV.

### 1.3. Checkout 3 Bước, Khóa Tồn kho & Idempotency (`app/Services/Checkout/`, `app/Services/Inventory/`, `app/Services/Orders/`)
- **Checkout 3 bước (`CheckoutController`, `CheckoutService`):**
  - `placeOrder()` xử lý đặt hàng từ giỏ hàng qua 3 bước (Địa chỉ & Giao nhận → Vận chuyển & Hóa đơn VAT → Thanh toán & Xác nhận) cho các phương thức `vietqr`, `vnpay`, `momo`, `cod` (kiểm tra trần COD `cod_max_order_amount`), và `po_credit` (qua `PoCreditService`).
  - `evaluateApprovedRfq()` và `placeOrderFromApprovedRfq()` chuyển đổi báo giá RFQ đã duyệt sang đơn hàng chỉ bằng giá máy chủ (`rfq_items.quoted_unit_price`), không tin cậy giá từ client.
- **Giữ chỗ & Khóa Tồn kho (`InventoryService` theo ADR-0001):**
  - `reserveForOrder()`: sắp xếp và khóa bản ghi `inventory_balances` theo `product_id ASC` với `SELECT ... FOR UPDATE`, kiểm tra cộng dồn cùng SKU và trừ giữ chỗ nguyên tử all-or-nothing.
  - `dispatchForOrder()`: giảm đồng thời `on_hand` và `reserved` đúng 1 lần trong transaction nhờ `idempotency_guard_key = dispatch:{order_id}:{order_item_id}`.
  - `releaseForOrder()`: giải phóng giữ chỗ idempotent cho đơn chưa xuất kho (`stock_dispatched_at IS NULL`).
  - Các nghiệp vụ `receiveGoods`, `adjustStock`, `restockFromRmaItem` ghi sổ cái `stock_ledger` bất biến và phát `ProductStockBecameAvailable` sau `DB::afterCommit()`.
- **Idempotency nguyên tử & Chống Deadlock `1213` (`IdempotencyService`):**
  - Gắn chặt chủ thể (`scope`, `actor_type`, `actor_identifier`, `key_hash`) và cập nhật `status = 'completed'` cùng `DB::transaction` với side-effect; lỗi giao dịch cuộn ngược cả khóa lẫn đơn hàng để cho phép thử lại an toàn.
  - Tính `request_hash` chuẩn hóa (canonical JSON sorting); phát hiện sai khác payload cùng khóa và trả `IdempotencyConflictException` (`409`), đồng thời hỗ trợ replay đơn đã tạo ngay cả sau khi giỏ hàng chuyển sang `converted`.
  - **Khắc phục Deadlock MySQL `1213`:** Tra cứu non-locking trước khi `create()` bản ghi `idempotency_keys` (chỉ dùng `lockForUpdate()` theo khóa chính `id` nếu bản ghi đã tồn tại và chưa `completed`, và bắt `UniqueConstraintViolationException` khi chèn trùng), tránh khóa khoảng trống InnoDB next-key gap lock khi nhiều request song song dùng các key khác nhau trên cùng một actor.

### 1.4. Cổng Thanh toán Mô phỏng Fail-Closed & Webhook HMAC (`app/Services/Payments/`, `PaymentWebhookController`)
- **Adapter & Bảo vệ Production (`AbstractHmacPaymentGateway`, `VietQrGateway`, `VnpayGateway`, `MomoGateway`, `CodGateway`):**
  - Các adapter stub trả `supportsProduction() === false` và `isMock() === true` (gắn nhãn `[MOCK]`).
  - Khi `config('payments.mode') === 'production'`, cả khởi tạo thanh toán (`assertModeAllowed()`) lẫn xác thực webhook (`verifySignature()`) đều **từ chối cứng (fail-closed)** ngay cả khi có biến môi trường secret.
- **Xử lý Callback & Thanh toán Trễ (`PaymentService::handleWebhook`):**
  - Miễn trừ CSRF cho webhook thanh toán nhưng bắt buộc xác thực chữ ký HMAC-SHA256 (`X-ElecWeb-Signature` hoặc `signature`), kiểm tra trùng `gateway_transaction_id`, khớp chính xác `currency` và số tiền `DECIMAL` (`bccomp`).
  - **Khóa dòng `orders` TRƯỚC (`lockForUpdate()`):** Tuần tự hóa xác định cuộc đua giữa webhook thanh toán và job hết hạn đơn hàng (`ExpirePendingOrdersJob`).
  - **Thanh toán trễ (`late_exception`):** Nếu thanh toán hợp lệ đến sau khi đơn đã chuyển `expired` hoặc `cancelled`, hệ thống **không** khôi phục đơn hay giữ chỗ lại tồn kho mà ghi nhận trạng thái `late_exception` (`exception_code = LATE_PAYMENT_AFTER_TERMINAL_ORDER`) kèm `OrderStatusHistory` và `AuditLog`.

### 1.5. Scheduler In-Process, Database Queue & Retry (`routes/console.php`, `app/Console/Commands/`, `app/Jobs/`)
- **Scheduler (`routes/console.php`):** Đăng ký tác vụ in-process bằng `Schedule::call(fn () => Artisan::call('elecweb:expire-orders'))->name('elecweb:expire-orders')->everyMinute()->withoutOverlapping()->onOneServer()`.
- **Console Command (`ExpirePendingOrdersCommand`):** `php artisan elecweb:expire-orders` đẩy `ExpirePendingOrdersJob` vào hàng đợi (hỗ trợ `--sync` để chạy trực tiếp).
- **Database Queue & Retry (`config/queue.php`, `ExpirePendingOrdersJob`, `SendOrderConfirmationEmailJob`):**
  - Dùng `QUEUE_CONNECTION=database` với bảng `jobs` và `failed_jobs`.
  - `ExpirePendingOrdersJob`: `$tries = 3`, `$backoff = [10, 30, 60]`.
  - `SendOrderConfirmationEmailJob`: `$tries = 3`, `$backoff = [10, 60, 120]`.

### 1.6. Admin Core: Đăng nhập, Đơn hàng & Kho (`app/Http/Controllers/Admin/`)
- **`AdminLoginController`:** Xác thực đăng nhập quản trị (`loginAdmin`), kiểm tra RBAC và ghi `AuditLog` (`admin.logout` khi đăng xuất).
- **`AdminOrderController`:** Quản lý đơn hàng, chuyển trạng thái qua `OrderTransitionService::transition()` (chặn chuyển tay trái phép qua mặt PO/webhook/RMA, yêu cầu `tracking_number` với vận chuyển ngoài trừ `huit_pickup`), xuất phiếu nhặt hàng `pickingList()` PDF, xử lý PO (`approvePo`, `rejectPo`, `settlePo`), tải lên file hóa đơn VAT PDF riêng tư (`uploadVatInvoice` vào disk `local`) hoặc tải bản PDF mô phỏng gắn nhãn `[MOCK / NON-TAX INVOICE]` (`downloadVatInvoice`).
- **`AdminInventoryController`:** Xem tồn kho, nhật ký `stock_ledger`, nhập kho `storeReceipt()` (`InventoryService::receiveGoods`) và điều chỉnh tồn `adjust()` (`InventoryService::adjustStock`).

---

## 2. Kết quả Xác minh Kiểm thử trên Docker MySQL 8.4

Toàn bộ bộ kiểm thử lõi đã chạy thực tế trên **Docker MySQL 8.4** qua cấu hình cô lập `phpunit.mysql.xml` (DB test riêng `elecweb_huit_testing`), ghi nhận nguyên văn tại [core-mysql-test-output.txt](core-mysql-test-output.txt):

- **Môi trường thực thi:** PHP `8.5.9`, PHPUnit `12.5.33`, cấu hình `phpunit.mysql.xml`
- **Tổng thời gian:** `06:23.503` (`383,506 ms`), bộ nhớ `83.00 MB`
- **Kết quả chung:** **`OK (44 tests, 719 assertions)`** — 0 lỗi, 0 test bị bỏ qua.

| Nhóm kiểm thử (Suite) | Số test | Nội dung đã xác minh trên MySQL 8.4 |
|---|---:|---|
| `Tests\Feature\AuthFlow` | 5 | Web routes thật không bypass; đăng ký HUIT/B2B + xác minh email có chữ ký; khóa sau 5 lần sai + chặn open redirect; hợp nhất giỏ khách tự động + reset mật khẩu; OAuth tắt mặc định + RBAC/audit đăng nhập Admin |
| `Tests\Feature\CommerceCheckoutAndAdminFlow` | 3 | Quick-add MOQ/coupon/BOM + xuất PDF/CSV thật; checkout 3 bước + xác thực webhook + xuất kho 1 lần; luồng COD nhận tại HUIT + thanh toán trễ sau hết hạn + đăng ký scheduler |
| `Tests\Feature\CoreHardeningPoAndSecurity` | 13 | Idempotency rollback nguyên tử & replay canonical hash; `409` khi đổi payload; cộng dồn SKU qua designator & coupon theo danh mục; fail-closed cổng stub ở production; vòng đời PO Credit; chuyển đổi RFQ giá server; bảo mật tài khoản 2FA TOTP & thu hồi `remember_token`; CSRF web vs miễn trừ webhook HMAC; transition guards; kho/VAT invoice mock; `RuntimeSettings` wiring; tương thích ngược idempotency hash |
| `Tests\Unit\DomainInvariants` | 7 | State machine đơn hàng/thanh toán/RFQ/RMA; bất biến tồn kho khả dụng; MOQ & bội số; làm tròn VAT `HALF_UP` giữ 4 chữ số trung gian; cách ly chủ thể idempotency; script backup/restore kiểm tra `--protocol=TCP`, `umask 077`, `gzip -t` |
| `Tests\Feature\MysqlConcurrencyAndLocking` | 6 | Tiến trình song song tranh tồn kho cuối cùng không bán âm trên MySQL 8.4; xuất kho & hoàn giữ chỗ idempotent; cuộc đua song song webhook vs expiration job nhất quán; database queue worker chạy job hết hạn & ghi nhận `failed_jobs`; checkout song song cùng giỏ khác key chỉ tạo 1 đơn; đơn PO song song tranh hạn mức tín dụng không vượt giới hạn |
| `Tests\Feature\SchemaAndSeederVerification` | 10 | Đầy đủ bảng Phase 1; seeder idempotent; lọc & sắp xếp tham số số học; unique constraints & ledger guards; đa SKU theo quy cách đóng gói cùng MPN; chặn tự tham chiếu cross-reference; ma trận RBAC & đối chiếu sổ kho đầu kỳ; MySQL `CHECK` constraints; rollback & remigrate sạch |
