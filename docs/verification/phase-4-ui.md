# Báo cáo Xác minh Giai đoạn 4 — Auth, Cart, Checkout 3 bước, Order Confirmation & Admin tối thiểu UI (ElecWeb HUIT)

- **Phạm vi thực thi độc lập:** Chỉ chỉnh sửa/tạo mới trong `resources/`, `docs/verification/phase-4-ui.md` (và `public/build/` từ `npm run build`). Không đụng `app/`, `routes/`, `config/`, `database/`, `tests/`, `package.json`, `KE_HOACH_TRIEN_KHAI.md`.
- **Ngày ghi nhận:** 2026-12-01

---

## 1. Hạng mục đã xây dựng

### 1.1. Auth Views (`resources/views/auth/`)
- `login.blade.php`: `POST /login` (`email`, `password`, `remember`, optional `redirect`), hiển thị `session('status')` & `$errors`, OAuth Google/Microsoft HUIT gắn nhãn `[Chưa bật]` (disabled).
- `register.blade.php`: `POST /register` (`account_type` radio cards `individual`/`huit_student`/`b2b`, `name`, `phone`, `email`, `student_or_staff_code`, `company_name`, `tax_code`, `password` kèm thanh đo độ mạnh 4 mức, `password_confirmation`, `terms`).
- `forgot-password.blade.php`: `POST /forgot-password` (`email`).
- `reset-password.blade.php`: `POST /reset-password` (`token`, `email`, `password`, `password_confirmation`).
- `verify-email.blade.php`: `POST /email/verification-notification` + `POST /logout`.
- `two-factor.blade.php`: `POST /two-factor-challenge` (`code`).
- `admin-login.blade.php`: `POST /admin/login` (`email`, `password`, `remember`), giao diện tách biệt Admin Backoffice.

### 1.2. Storefront Cart, Checkout & Order Confirmation (`resources/views/storefront/`)
- `cart.blade.php`: Bố cục 70/30 (1 cột + Summary Accordion trên `< 1024px`), cảnh báo inline `$warnings` từ máy chủ, cập nhật dòng `PATCH /cart/items/{id}` (`quantity`, `customer_reference`), xóa dòng `DELETE /cart/items/{id}`, xóa giỏ `DELETE /cart`, Quick Add `POST /cart/items` (`sku`, `quantity`, `customer_reference`), mã giảm giá `POST /cart/coupon` (`code`), lưu BOM `POST /cart/save-bom` (`name`), xuất `GET /cart/export?format=csv|pdf` (chỉ link backend), nút RFQ tạm khóa GĐ 6.
- `checkout.blade.php`: 3 bước `GET /checkout?step=1..3` dùng `layouts.checkout` stepper; Bước 1 & 2 gửi `POST /checkout/details` (`step`, `next_step`, `address_id`, `address_name`, `address_phone`, `address_email`, `address_line1`, `ward`, `district`, `province`, `shipping_method`, `esd_packaging`, `vat_invoice_requested`, `vat_company_name`, `vat_tax_code`, `vat_address`, `vat_email`); Bước 3 gửi `POST /checkout/order` (`enctype="multipart/form-data"`, `idempotency_key`, `payment_method`, `po_number`, `po_file`).
- `order-confirmation.blade.php`: Hiển thị `$order`, `$payment`, `$paymentData`, gắn nhãn tường minh `[MOCK / SANDBOX PAYMENT]` khi `$isMock` true, **không có nút tự đánh dấu đã thanh toán giả ở frontend**, đồng hồ đếm ngược 15 phút + polling `GET /orders/{code}/status` (chỉ owner/session, tự dừng khi thanh toán/kết thúc), form thử lại `POST /orders/{code}/payment`, gắn nhãn `[MOCK / Không phải hóa đơn thuế hợp lệ]` khi `$order->vat_invoice_is_mock` true.

### 1.3. Admin tối thiểu (`resources/views/admin/`)
- `orders/index.blade.php`: Bảng lọc đơn hàng (`q`, `status`, `payment_status`) kèm phân trang và link chi tiết + Picking List.
- `orders/show.blade.php`: Chi tiết đơn, vị trí kệ `bin_location_snapshot`, lịch sử chuyển trạng thái, form `POST /admin/orders/{id}/transition` (`status` lấy từ `allowedTransitions()`, `tracking_number`, `note`), link `GET /admin/orders/{id}/picking-list`, cảnh báo `[MOCK / NON-TAX INVOICE]` nếu áp dụng.
- `inventory/index.blade.php`: Bảng tồn kho `on_hand`, `reserved`, `available`, `bin_location`, `low_stock_threshold` kèm lọc tồn thấp.

### 1.4. JS Module
- `resources/js/modules/auth-checkout.js`: Điều khiển chuyển phân loại tài khoản đăng ký, đo độ mạnh mật khẩu 4 mức, tự điền địa chỉ/hồ sơ VAT ở Checkout, toggle trường PO, đếm ngược và polling trạng thái đơn hàng với cleanup `AbortController` + `clearInterval`.

---

## 2. Hợp đồng Tích hợp (Backend Contract GĐ 4)

| View | Biến Controller | Endpoints / Form Fields |
| :--- | :--- | :--- |
| `auth.*` | `$token`/`$email` (reset-password) | `POST /login`, `/register`, `/forgot-password`, `/reset-password`, `/email/verification-notification`, `/logout`, `/two-factor-challenge`, `/admin/login` |
| `storefront.cart` | `$cart`, `$items` (`CartItem` + `product.brand/priceTiers/inventoryBalance`), `$totals` (`subtotal`,`discount`,`vat`,`shipping`,`esd`,`total`), `$warnings` | `POST /cart/items`, `PATCH/DELETE /cart/items/{id}`, `DELETE /cart`, `POST /cart/coupon`, `POST /cart/save-bom`, `GET /cart/export?format=csv\|pdf` |
| `storefront.checkout` | `$checkout`, `$addresses`, `$vatProfiles`, `$totals`, `$items`, `$step` (1..3), `$idempotencyKey`, `$paymentOptions` | `GET /checkout?step=1..3`, `POST /checkout/details`, `POST /checkout/order` |
| `storefront.order-confirmation` | `$order` (`items`,`payments`,`statusHistory`), `$payment` (`?Payment`), `$paymentData` (array), `$isMock` (bool) | `GET /orders/{code}/status` (JSON `{order_status, payment_status}`), `POST /orders/{code}/payment` |
| `admin.orders.index` / `show` | `$orders` (paginator) / `$order`, optional `$allowedTransitions` | `GET /admin/orders`, `POST /admin/orders/{id}/transition` (`status`,`tracking_number`,`note`), `GET /admin/orders/{id}/picking-list` |
| `admin.inventory.index` | `$inventory` (paginator `InventoryBalance` + `product`) | `GET /admin/inventory?q=&low_stock=` |

---

## 3. Kiểm tra đã chạy & Giới hạn
- `npm run build`: **PASS** (517ms) — `app-DcIjmip4.css` (72.16 kB / gzip 15.91 kB), `app-DiLxEftv.js` (31.87 kB / gzip 9.53 kB).
- Kiểm tra tĩnh: 0 lời gọi named `route()` chưa tồn tại, 0 lệnh gán `innerHTML` trong `resources/js/`.
- **Chưa xác minh:** Chưa chạy Browser QA trên 6 viewport, chưa chạy PHP/Laravel runtime hoặc kiểm thử giao dịch MySQL thực (do 2 worker backend đang triển khai song song).
