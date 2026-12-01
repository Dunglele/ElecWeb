# Báo cáo Xác minh Giai đoạn 6 — Cổng Tài khoản Khách hàng đủ 9 Menu UI (ElecWeb HUIT)

- **Phạm vi thực thi độc lập:** Chỉ tạo mới trong `resources/views/account/` và `docs/verification/phase-6-ui.md` (cùng `public/build/` từ `npm run build`). Không sửa backend/routes/models/tests/plan.
- **Ngày ghi nhận:** 2026-12-01

---

## 1. Hạng mục đã xây dựng (Đủ 9 menu `/account/*` trên `layouts.account`)
1. `resources/views/account/overview.blade.php` (`/account`): 4 thẻ KPI (`$stats`), huy hiệu phân hạng (`$tierLabel`), bảng 5 đơn gần nhất (`$recentOrders`) và 3 BOM gần đây (`$recentBoms`).
2. `resources/views/account/profile.blade.php` (`/account/profile`): Form cập nhật thông tin (`PATCH /account/profile`) + form gửi hồ sơ xác minh SV/GV HUIT hoặc B2B (`POST /account/verifications`, `enctype="multipart/form-data"`), hiển thị trạng thái `$latestVerification` (không tự xác nhận khi chưa có kết nối ngoài).
3. `resources/views/account/orders/index.blade.php` (`/account/orders`) & `show.blade.php` (`/account/orders/{code}`): Tab lọc trạng thái, tìm theo mã đơn/MPN, bảng chi tiết có `Designator`, nút Reorder (`POST .../reorder`), tải PDF (`GET .../invoice` gắn nhãn `[MOCK]` nếu `vat_invoice_is_mock`), Hủy đơn (`POST .../cancel`), link gửi RMA.
4. `resources/views/account/boms.blade.php` (`/account/boms`): Danh sách BOM đã lưu (`$boms`), mở chỉnh sửa, nhân bản (`POST /account/boms/{id}/duplicate`), đẩy vào giỏ (`POST /bom/add-to-cart`), xóa (`DELETE /account/boms/{id}`).
5. `resources/views/account/quotes.blade.php` (`/account/quotes`): Tạo RFQ (`POST /account/quotes`), xem danh sách `$quotes`, chuyển báo giá đã duyệt thành đơn (`POST /account/quotes/{id}/convert`).
6. `resources/views/account/addresses.blade.php` (`/account/addresses`): 2 khu vực tách biệt Địa chỉ giao hàng (`$addresses`) và Hồ sơ VAT MST (`$vatProfiles`) kèm đặt mặc định & xóa.
7. `resources/views/account/watchlist.blade.php` (`/account/watchlist`): Danh sách `$watchlist`, tồn kho hiện tại, mua ngay (`POST /cart/items`), bỏ theo dõi (`DELETE /account/watchlist/{id}`).
8. `resources/views/account/rma.blade.php` (`/account/rma`): Form gửi yêu cầu RMA (`POST /account/rma`, `enctype="multipart/form-data"`, upload ảnh/video) + lịch sử `$rmas`.
9. `resources/views/account/security.blade.php` (`/account/security`): Đổi mật khẩu (`PUT /account/security/password`), bật/tắt 2FA (`POST`/`DELETE /account/security/two-factor`), danh sách phiên (`$sessions`) & đăng xuất thiết bị khác (`POST /account/security/logout-others`).

---

## 2. Kiểm tra đã chạy & Giới hạn
- `npm run build`: **PASS** (242ms) — `app-liQ1HNuD.css` (72.51 kB / gzip 15.96 kB), `app-DiLxEftv.js` (31.87 kB / gzip 9.53 kB).
- Kiểm tra tĩnh: 0 lời gọi named `route()`, 0 lệnh gán `innerHTML`.
- **Chưa xác minh:** Chưa chạy Browser QA thực tế trên 6 viewport, chưa chạy PHP/Laravel runtime hoặc kiểm tra quyền sở hữu IDOR (phần backend).
