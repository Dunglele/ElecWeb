# Báo cáo Xác minh Giai đoạn 6 — Cổng Tài khoản Khách hàng (My ElecWeb HUIT — 9 Menu) Backend

- **Phạm vi thực thi độc lập:** Tạo `app/Services/Account/`, `app/Http/Controllers/Account/`, `routes/account.php` (require từ `routes/web.php`), cập nhật `bootstrap/app.php` (`redirectGuestsTo` cho `/login` và `/admin/login`), `tests/Feature/AccountPortalTest.php`, `docs/verification/phase-6-backend.md`. Không đụng models, migrations, seeders, UI, Core Auth/Cart/Checkout/Payments, hay kế hoạch.
- **Ngày ghi nhận:** 2026-12-01

---

## 1. Hạng mục đã triển khai (Đủ 9 Menu `/account/*`)

| Menu | Route | Controller / Service | Nghiệp vụ & Bảo mật |
| :--- | :--- | :--- | :--- |
| 1. Tổng quan | `GET /account` | `OverviewController` / `AccountOverviewService` | 4 thẻ KPI (`active_orders`, `total_orders`, `saved_boms`, `pending_quotes`), phân hạng tài khoản (`Thành viên` / `HUIT` / `B2B`), 5 đơn gần nhất, 3 BOM gần đây. |
| 2. Hồ sơ & Xác minh | `GET/PATCH /account/profile`, `POST /account/verifications` | `ProfileController` / `VerificationService` | Cập nhật hồ sơ & chuyên ngành; upload thẻ SV HUIT / ĐKKD (`jpg/jpeg/png/pdf <= 5MB`) vào private disk `local`; chế độ `[MOCK]` luôn để `status = pending`, **tuyệt đối không tự duyệt**. |
| 3. Đơn hàng | `GET /account/orders`, `/account/orders/{code}`, `POST .../reorder`, `GET .../invoice`, `POST .../cancel` | `OrderController` / `AccountOrderService` | Lọc theo trạng thái & tìm theo `order_code` hoặc `mpn_snapshot` trong đơn; Reorder đẩy giỏ hàng theo tier pricing hiện hành; tải PDF hóa đơn/phiếu xác nhận gắn nhãn `[MOCK SIMULATION - NOT AN OFFICIAL TAX E-INVOICE]` khi `vat_invoice_is_mock=true`; hủy đơn trước khi xuất kho (`allowsReservationRelease()`) chỉ giải phóng `reserved`, không chạm `on_hand`, ghi `stock_ledger` + `order_status_history`. |
| 4. BOM đã lưu | `GET /account/boms`, `POST .../duplicate`, `DELETE ...` | `BomController` / `BomService` | Danh sách BOM kèm số dòng & ước tính, nhân bản, xóa (kiểm soát chủ sở hữu). |
| 5. Báo giá RFQ | `GET/POST /account/quotes`, `POST /account/quotes/{rfq}/convert` | `QuoteController` / `RfqService` | Gửi RFQ, kiểm tra hiệu lực `valid_until` (tự chuyển `expired` nếu quá hạn), chuyển RFQ `quoted` -> `accepted` -> `converted_to_order` tạo đơn + giữ chỗ kho nguyên tử theo ADR-0001. |
| 6. Địa chỉ & VAT | `GET /account/addresses`, CRUD `/account/addresses/*` & `/account/vat-profiles/*` | `AddressController` | Hai nhóm tách biệt (Địa chỉ giao hàng & Hồ sơ MST VAT), chuyển mặc định nguyên tử trong transaction. |
| 7. Watchlist | `GET/POST /account/watchlist`, `DELETE /account/watchlist/{watchlist}` | `WatchlistController` / `WatchlistService` | Quản lý danh sách theo dõi tồn kho; service `notifyRestockedWatchers()` ghi log `[MOCK][MAIL]` và cập nhật `last_notified_at` khi `available > 0`. |
| 8. Đổi trả RMA | `GET/POST /account/rma` | `RmaController` / `RmaService` | Chỉ chấp nhận đơn thuộc chủ sở hữu ở trạng thái `delivered`/`completed`, upload minh chứng (`jpg/jpeg/png/mp4 <= 10MB`), khóa cứng tổng số lượng RMA cộng dồn (`RmaItem::remainingReturnableQuantity`). |
| 9. Bảo mật & 2FA | `GET /account/security`, `PUT .../password`, `POST/DELETE .../two-factor`, `POST .../logout-others` | `SecurityController` / `SecurityService` | Xác thực mật khẩu hiện tại, quy tắc độ mạnh mật khẩu (`>=8`, hoa/thường/số), bật/tắt 2FA (mã hóa `two_factor_secret`), xem phiên đăng nhập và đăng xuất thiết bị khác. |

- Toàn bộ tuyến `/account/*` áp dụng middleware `auth`, gắn `X-Robots-Tag: noindex, nofollow`, và kiểm soát sở hữu chặt chẽ (chặn IDOR bằng `403`/`404`).

---

## 2. Kết quả Kiểm thử & Định dạng Thực tế

| Kiểm tra | Lệnh thực tế đã chạy | Kết quả thực tế |
| :--- | :--- | :--- |
| Feature Test GĐ 6 | `php artisan test tests/Feature/AccountPortalTest.php --testdox` | **PASS** — `OK (8 tests, 141 assertions)`, `4358ms` (SQLite `:memory:`). |
| Code Style (Pint) | `./vendor/bin/pint --test app/Http/Controllers/Account app/Services/Account routes/account.php bootstrap/app.php tests/Feature/AccountPortalTest.php` | **PASS**. |

---

## 3. Giới hạn / Phần chưa xác minh
1. Kiểm thử chạy trên SQLite `:memory:`; kiểm thử concurrency lock thực tế trên MySQL 8.4 thuộc phiên Core/GĐ 8.
2. Email thông báo Watchlist và xác minh HUIT dùng `[MOCK]` log/manual-review adapter (không tự xác nhận hoặc gửi SMTP thật khi chưa cấu hình).
3. Chưa chạy Browser E2E trên 6 viewport.
