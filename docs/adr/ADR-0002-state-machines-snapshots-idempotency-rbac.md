# ADR-0002: State Machines, Pricing Snapshots, Idempotency & Ma trận Phân quyền RBAC

- **Trạng thái:** Accepted (Khóa trước khi triển khai GĐ 4 — Checkout & Backoffice)
- **Ngày chốt:** 2026-12-01 (Cập nhật rà soát GĐ 1: bổ sung đường COD, nhận tại quầy HUIT, hoàn một phần vs toàn phần, RMA sau `completed` & giới hạn cộng dồn, quy tắc MOQ/rounding, và cách ly chủ thể Idempotency)
- **Phạm vi:** `orders`, `order_items`, `order_status_history`, `payments`, `rfqs`, `rmas`, `rma_items`, `idempotency_keys`, `roles`, `permissions`, `audit_logs`

---

## 1. State Machines Chính thức

Mọi chuyển trạng thái đều phải đi qua lớp Domain Service/Transition Guard (không update cột `status` trực tiếp từ controller) và ghi lịch sử vào `order_status_history` hoặc `audit_logs`.

### 1.1. Order State Machine (`orders.status`)

| Trạng thái hiện tại | Chuyển hợp lệ sang | Tác nhân / Điều kiện | Ảnh hưởng tồn kho (theo ADR-0001) |
| :--- | :--- | :--- | :--- |
| `pending_payment` | `confirmed` | Payment webhook hợp lệ (`succeeded`) cho VietQR/VNPAY/MoMo | Giữ reservation, xóa `expires_at` |
| `pending_payment` | `expired` | Scheduler expiration job quá TTL | Giải phóng `reserved` chưa xuất |
| `pending_payment` | `cancelled` | Khách/Admin hủy trước xuất kho | Giải phóng `reserved` chưa xuất |
| `pending_confirmation` | `confirmed` | **Đường COD không cần webhook:** tự xác nhận nếu hợp lệ ngưỡng COD hoặc CSKH xác nhận đơn COD | Giữ reservation |
| `pending_confirmation` | `cancelled` | Khách/Admin hủy đơn COD trước xuất kho | Giải phóng `reserved` chưa xuất |
| `pending_po_approval` | `confirmed` | Kế toán/Admin duyệt PO & hạn mức công nợ | Giữ reservation |
| `pending_po_approval` | `cancelled` | Admin từ chối PO hoặc Khách hủy | Giải phóng `reserved` chưa xuất |
| `confirmed` | `picking` | Nhân viên kho tạo Picking List | Không đổi (vẫn `reserved`) |
| `confirmed` | `cancelled` | Khách/Admin hủy trước xuất kho | Giải phóng `reserved` chưa xuất; nếu đã thu tiền -> mở luồng refund |
| `picking` | `packed` | Đã nhặt hàng & đóng gói ESD | Không đổi |
| `picking` | `cancelled` | Admin hủy trước bàn giao vận chuyển | Giải phóng `reserved` chưa xuất; nếu đã thu tiền -> mở luồng refund |
| `packed` | `shipped` | Vận chuyển qua hãng (`express_hcm`, `standard_national`): yêu cầu mã vận đơn | **Atomic Dispatch:** giảm đồng thời `on_hand` & `reserved` đúng 1 lần |
| `packed` | `delivered` | **Nhận trực tiếp tại Quầy HUIT (`shipping_method = huit_pickup`):** bàn giao tại quầy có biên nhận, **không bắt buộc `tracking_number` hãng vận chuyển** | **Atomic Dispatch:** giảm đồng thời `on_hand` & `reserved` đúng 1 lần |
| `packed` | `cancelled` | Admin hủy trước khi bàn giao vận chuyển / giao tại quầy | Giải phóng `reserved` chưa xuất |
| `shipped` | `delivered` | Xác nhận giao thành công (nếu COD -> thu tiền & cập nhật `payment_status = paid`) | Không đổi (đã xuất) |
| `delivered` | `completed` | Quá hạn xác nhận nhận hàng hoặc khách xác nhận hoàn tất | Không đổi |
| `delivered` | `refunded` | RMA **hoàn tiền toàn phần** (`refunded_amount == grand_total`) đã tất toán | Chỉ tăng `on_hand` (`rma_restock` idempotent) nếu hàng hoàn đạt chuẩn |
| `completed` | `refunded` | RMA **hoàn tiền toàn phần** trong hạn bảo hành/đổi trả đã tất toán | Chỉ tăng `on_hand` (`rma_restock` idempotent) nếu hàng hoàn đạt chuẩn |

**Quy tắc bắt buộc về Trạng thái Kết thúc, COD, Pickup & Hoàn tiền một phần:**
1. **Đường COD (`payment_method = cod`):** Không đi qua `pending_payment` chờ webhook online; tạo đơn vào `pending_confirmation` (hoặc `confirmed` ngay nếu đạt chính sách), `payment_status = unpaid`, và chỉ chuyển `payment_status = paid` khi xác nhận thu tiền COD thành công lúc giao (`delivered`).
2. **Nhận tại Quầy HUIT (`shipping_method = huit_pickup`):** Cho phép bàn giao thẳng `packed -> delivered` (kèm atomic dispatch kho) mà **không bắt buộc `tracking_number`** từ đơn vị vận chuyển bên ngoài.
3. **Hoàn tiền một phần vs Toàn phần:**
   - **Hoàn tiền một phần (`0 < refunded_amount < grand_total`):** Cập nhật `orders.refunded_amount` tăng thêm, đặt `orders.payment_status = partially_refunded`, **TUYỆT ĐỐI KHÔNG** đổi `orders.status` sang `refunded` (giữ nguyên `delivered` hoặc `completed`).
   - **Hoàn tiền toàn phần (`refunded_amount == grand_total`):** Đặt `orders.payment_status = refunded` và chuyển `orders.status = refunded`.
4. **Bảo vệ trạng thái hủy/hết hạn:** `cancelled`, `expired`, `refunded` là trạng thái kết thúc cứng — **không bao giờ** chuyển ngược về `confirmed`/`picking`/`shipped`. `completed` vẫn mở quyền tạo RMA/hoàn tiền trong thời hạn chính sách.
5. **Tách biệt `orders.payment_status`:** `unpaid`, `pending`, `paid`, `failed`, `late_exception`, `refund_pending`, `partially_refunded`, `refunded`, `po_pending`, `po_approved`.

### 1.2. Payment State Machine (`payments.status`)

```text
initiated -> pending_verification -> succeeded
                                  -> failed    -> late_exception (chỉ qua verified callback)
                                  -> expired   -> late_exception (chỉ qua verified callback)
                                  -> cancelled -> late_exception (chỉ qua verified callback)
                                  -> late_exception -> refund_pending -> refunded
succeeded -> refund_pending -> partially_refunded -> refund_pending -> refunded
                            -> refunded
```

**Ràng buộc bắt buộc cho Payment Callback / Webhook:**
1. Xác thực chữ ký/HMAC theo từng gateway (`VietQR`, `VNPAY`, `MoMo`).
2. Đối khớp chính xác `amount` (`DECIMAL(14,2)`, không dùng float), `currency` (`VND`), và `order_code`.
3. Chống xử lý lặp bằng `idempotency_key` gắn chủ thể `webhook_merchant` và unique `(gateway, gateway_transaction_id)`.
4. **Không coi việc sinh mã VietQR là đã thu tiền** (`initiated`/`pending_verification` không bao giờ làm đơn thành `paid`).
5. Nếu đơn đã `expired`/`cancelled`, chuyển `payments.status = late_exception` theo ADR-0001.

### 1.3. RFQ State Machine (`rfqs.status`)

```text
draft -> submitted -> under_review -> quoted -> accepted -> converted_to_order
                                             -> expired
                                             -> rejected
draft / submitted / under_review / quoted -> cancelled
```

- Báo giá `quoted` bắt buộc có `valid_until`; quá hạn không thể chuyển thành đơn hàng (`expired`).

### 1.4. RMA State Machine (`rmas.status`) & Ràng buộc Nghiệp vụ

```text
submitted -> under_review -> approved_awaiting_return -> item_received -> inspected -> resolved_replaced
                                                                                    -> resolved_refunded
submitted / under_review -> rejected
submitted -> cancelled
```

**Ràng buộc bắt buộc cho RMA:**
1. **Đơn hợp lệ:** Được mở cho đơn ở trạng thái **`delivered` hoặc `completed`** còn trong thời hạn RMA/bảo hành.
2. **Giới hạn số lượng cộng dồn:** Tổng `SUM(rma_items.quantity)` cho cùng một `order_item_id` trên mọi RMA không thuộc `{rejected, cancelled}` **không bao giờ vượt quá `order_items.quantity`** (kiểm tra trong transaction lock `order_items` trước khi tạo/duyệt RMA).
3. **Nhập hoàn kho Idempotent (`rma_restock`):** Mỗi `rma_item` đạt chuẩn tái nhập kho (`restockable = true`) chỉ được cộng lại `on_hand` **tối đa 1 lần** nhờ `rma_items.restocked_at` và unique `stock_ledger.idempotency_guard_key = rma_restock:{rma_id}:{rma_item_id}`.
4. **Đổi hàng mới (`resolved_replaced`):** Phải tạo chiều giữ chỗ & xuất kho cho hàng thay thế thông qua đơn thay thế liên kết (`rmas.replacement_order_id`) hoặc transaction Reserve -> Dispatch có `idempotency_guard_key = rma_replace_dispatch:{rma_id}:{rma_item_id}` (theo ADR-0001).

---

## 2. Quy chuẩn Giá, MOQ/Bội số, Làm tròn VAT & Snapshots

1. **Quy tắc MOQ & Bội số (`order_multiple`):**
   - Số lượng đặt hợp lệ của một dòng linh kiện phải thỏa đồng thời:
     ```text
     quantity >= moq   AND   (quantity % order_multiple) == 0
     ```
   - Yêu cầu cấu hình sản phẩm chuẩn: `moq >= 1`, `order_multiple >= 1` (và khuyến nghị `moq % order_multiple == 0`).
2. **Phạm vi định danh SKU / MPN:**
   - `elecweb_sku` là khóa duy nhất toàn cục (phân biệt rõ từng quy cách đóng gói như Cut Tape vs Tape & Reel).
   - `(brand_id, mpn, packaging_type)` là khóa duy nhất theo hãng + mã MPN + quy cách đóng gói, cho phép bán cùng một MPN dưới nhiều SKU đóng gói khác nhau (VD Cut Tape MOQ 10 và Full Reel MOQ 3000) trong khi vẫn ngăn trùng lặp dữ liệu.
3. **Độ chính xác DECIMAL & Quy tắc làm tròn (Rounding Policy):**
   - Đơn giá bậc thang (`product_price_tiers.unit_price`, `products.base_price`, `order_items.unit_price_snapshot`): `DECIMAL(14,4)` để giữ chính xác giá linh kiện lẻ nhỏ (tụ/trở).
   - Thuế suất VAT (`vat_rate`): `DECIMAL(5,4)` (VD `0.1000`).
   - **Không cắt bớt (truncate) về 2 chữ số thập phân ở đơn giá trung gian:** đơn giá có VAT giữ đủ độ chính xác 4 chữ số thập phân (`HALF_UP` tại scale 4).
   - **Làm tròn tiền tệ (`HALF_UP` về 2 chữ số thập phân `DECIMAL(14,2)`)** chỉ thực hiện tại **tổng dòng** (`line_subtotal`, `vat_amount_snapshot`, `line_total`) và **tổng hóa đơn** (`subtotal_amount`, `discount_amount`, `vat_amount`, `shipping_fee`, `esd_packaging_fee`, `grand_total`, `refunded_amount`).
4. **Đóng băng Immutable Snapshots lúc tạo đơn:** Mọi thay đổi giá/VAT/địa chỉ sau khi đặt đơn không ảnh hưởng đơn cũ.

---

## 3. Chuẩn Idempotency Keys & Cách ly Chủ thể (`idempotency_keys`)

Áp dụng bắt buộc cho các thao tác tạo tác dụng phụ tài chính hoặc kho:
- Tạo đơn hàng (`order.create`)
- Khởi tạo thanh toán (`payment.initiate`)
- Nhận webhook/callback thanh toán (`payment.webhook`)
- Xuất kho / bàn giao (`order.dispatch`) & nhập hoàn kho RMA (`rma.restock`)

**Quy tắc an toàn & chống lộ dữ liệu chéo:**
1. **Gắn chặt chủ thể (Subject Binding):** Mọi bản ghi `idempotency_keys` bắt buộc lưu `actor_type` (`user` | `guest_cart` | `webhook_merchant` | `system`) và `actor_identifier` (VD `user:42`, `guest_cart:105`, `merchant:vietqr`).
2. **Khóa duy nhất theo chủ thể:** `UNIQUE (scope, actor_type, actor_identifier, key_hash)` (`key_hash = SHA-256(raw_key)`).
3. **Kiểm tra quyền trước khi trả cache:** Trước khi trả `response_payload` đã lưu, hệ thống bắt buộc xác thực người gọi hiện tại khớp đúng `(actor_type, actor_identifier)` (và `user_id` nếu là tài khoản đăng nhập) — ngăn hoàn toàn việc khách B đoán/trùng `Idempotency-Key` để đọc đơn hàng cache của khách A.
4. **Kiểm tra payload:** Cùng khóa + cùng `request_hash` -> trả kết quả đã lưu (`completed`) hoặc `409/425` (`in_progress`); cùng khóa + khác `request_hash` -> trả ngay `409 Conflict`.

---

## 4. Ma trận Phân quyền RBAC

### 4.1. Phân tách Tài khoản Khách hàng vs Nhân sự Quản trị

- Khách hàng Storefront phân loại qua `users.account_type` (`individual`, `huit_student`, `b2b`) và trạng thái duyệt ở `user_verifications`. Tài khoản khách hàng mặc định **không có bất kỳ vai trò Admin nào** và bị chặn hoàn toàn tại `/admin/*` (`403`).
- Nhân sự vận hành được gán vai trò qua bảng `roles`, `permissions`, `role_has_permissions`, `user_has_roles`.
- Mọi quyền phải được kiểm tra **ở tầng Backend (Middleware + Laravel Policy)**, ẩn trên UI chỉ mang tính hỗ trợ UX. Mọi thao tác nhạy cảm (đổi giá, điều chỉnh kho, duyệt PO/HUIT, hủy đơn, hoàn tiền, sửa RBAC) bắt buộc ghi vào `audit_logs` bất biến.

### 4.2. Ma trận quyền 4 vai trò mẫu trên 9 Module Admin

| Module Admin | `super_admin` | `catalog_inventory_manager` | `order_cs_staff` | `accountant` |
| :--- | :---: | :---: | :---: | :---: |
| **1. Dashboard KPI** | `view` | `view` (Kho/Catalog) | `view` (Đơn/CSKH) | `view` (Tài chính) |
| **2. Sản phẩm & Bậc giá** | `view, create, update, delete, export` | `view, create, update, delete, export` | `view` | `view, export` |
| **3. Danh mục, Thuộc tính & Hãng** | `view, create, update, delete` | `view, create, update, delete` | `view` | `view` |
| **4. Kho hàng, Phiếu nhập & Ledger** | `view, create, update, export` | `view, create, update, export` | `view` | `view, export` |
| **5. Đơn hàng, Picking & Vận đơn** | `view, update, export, approve_po` | `view` (Picking/Kho) | `view, update, export` | `view, export, approve_po` |
| **6. Báo giá RFQ & Đổi trả RMA** | `view, update, approve` | `view` (Restock RMA) | `view, update, approve` | `view, approve` (Hoàn tiền) |
| **7. Khách hàng & Duyệt HUIT/B2B** | `view, update, approve` | — | `view, update, approve` | `view, update` (Hạn mức PO) |
| **8. Khuyến mãi & CMS** | `view, create, update, delete` | `view, create, update` (CMS) | `view` | `view, create, update` (Coupon) |
| **9. RBAC, Cấu hình & Audit Logs** | `view, create, update, delete` (Audit: read-only) | — | — | `view` (Audit logs, cài đặt VAT/TT) |
