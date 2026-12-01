# ADR-0001: Mô hình Kho Giữ Chỗ (Reserved Stock Model) & Kiểm soát Tranh chấp

- **Trạng thái:** Accepted (Khóa trước khi triển khai GĐ 4 — Checkout & Kho)
- **Ngày chốt:** 2026-12-01 (Cập nhật rà soát GĐ 1: bổ sung chiều giữ/xuất hàng thay thế RMA và idempotency guard nhập hoàn kho)
- **Phạm vi:** `inventory_balances`, `stock_reservations`, `stock_ledger`, `inventory_receipts`, `orders`, `payments`, `rmas`, `rma_items`

---

## 1. Bối cảnh & Đề xuất thay đổi so với báo cáo cũ

Trong thiết kế cơ bản ở báo cáo cũ, tồn kho được biểu diễn như một cột số lượng đơn lẻ bị trừ trực tiếp hoặc cập nhật rời rạc. Cách làm này tồn tại 4 rủi ro nghiêm trọng trong thương mại điện tử linh kiện điện tử (nơi một mã SKU có thể được nhiều nhóm/BOM mua đồng thời với số lượng lớn):

1. **Bán âm kho (Overselling):** Hai giao dịch checkout đồng thời đọc cùng số tồn cũ và cùng ghi nhận đặt hàng thành công.
2. **Mập mờ giữa tồn vật lý trên kệ và hàng đang giữ cho đơn chờ thanh toán:** Nhân viên kho không phân biệt được số lượng thực tế tại `bin_location` với số lượng khả dụng để bán mới.
3. **Trừ kho 2 lần hoặc hoàn kho sai:** Khi bàn giao vận chuyển hoặc khi đơn hủy/hết hạn, nếu không tách rõ trạng thái `reserved` và mốc xuất kho thực tế thì rất dễ trừ `on_hand` hai lần hoặc hoàn nhầm đơn đã xuất.
4. **Thanh toán đến muộn (Late Payment Race):** Webhook thanh toán tới sau khi job hết hạn đã giải phóng giữ chỗ có thể tự ý phục hồi đơn dù kho đã bán cho khách khác.

**Đề xuất thay đổi chính thức so với báo cáo cũ:** Chuyển sang mô hình **2 bộ đếm tồn kho (`on_hand`, `reserved`) kèm bảng `stock_reservations` và sổ cái bất biến `stock_ledger`**, vận hành trên MySQL 8.4 InnoDB (`REPEATABLE READ`) với khóa dòng `SELECT ... FOR UPDATE`.

---

## 2. Quyết định Kiến trúc

### 2.1. Bất biến tồn kho (Inventory Invariants)

Mỗi SKU trong `inventory_balances` duy trì 2 bộ đếm nguyên không âm:

- `on_hand` (`>= 0`): Số lượng linh kiện **vật lý** đang nằm trong kho tại `bin_location`.
- `reserved` (`>= 0`): Số lượng linh kiện đang được **giữ chỗ** cho các đơn hàng hợp lệ **chưa xuất kho**.
- **Tồn khả dụng (Derived):**
  ```text
  available = on_hand - reserved
  ```
- **Ràng buộc bất biến bắt buộc ở cả DB (`CHECK`) và tầng Service:**
  ```text
  on_hand >= 0
  reserved >= 0
  reserved <= on_hand   (tức available >= 0)
  ```

### 2.2. Quy tắc khóa chống Deadlock

Mọi transaction sửa `inventory_balances` cho nhiều SKU (như đơn hàng/BOM nhiều dòng) **bắt buộc** sắp xếp danh sách `product_id ASC` trước khi chạy `SELECT ... FOR UPDATE` để loại bỏ vòng chờ deadlock.

### 2.3. 6 Nghiệp vụ biến động kho cốt lõi

| Nghiệp vụ | Điều kiện tiên quyết (Guards) | Tác động `on_hand` | Tác động `reserved` | Tác động `available` | Bản ghi `stock_reservations` & `stock_ledger` |
| :--- | :--- | :---: | :---: | :---: | :--- |
| **1. Tạo đơn (Reserve)** | Trong `DB::transaction`, lock `inventory_balances` theo `product_id ASC`; kiểm tra `available >= qty`; kiểm tra `idempotency_key` gắn chủ thể | `0` | `+qty` | `-qty` | Tạo `stock_reservations` (`status = active`, `expires_at` theo phương thức thanh toán); ghi `stock_ledger` (`movement_type = reserve`). |
| **2. Hết hạn / Hủy đơn CHƯA xuất kho (Release)** | Lock `orders` -> lock `stock_reservations` (`status = active`) -> lock `inventory_balances`. Chỉ thực hiện khi `orders.stock_dispatched_at IS NULL` và reservation đang `active` | `0` | `-qty` | `+qty` | Cập nhật `stock_reservations` sang `released` (`released_at`, `release_reason = expired\|cancelled`); ghi `stock_ledger` (`movement_type = release`). **Idempotent:** gọi lại trên đơn đã giải phóng là no-op. |
| **3. Bàn giao vận chuyển / Quầy HUIT (Dispatch)** | Lock `orders` -> lock `stock_reservations` (`status = active`) -> lock `inventory_balances`. Bắt buộc `orders.stock_dispatched_at IS NULL` và trạng thái đơn ở `packed` (vận chuyển qua hãng yêu cầu vận đơn; `huit_pickup` nhận trực tiếp tại quầy **không** bắt buộc mã vận đơn hãng) | `-qty` | `-qty` | `0` | **Trong cùng 1 transaction duy nhất:** giảm đồng thời `on_hand` và `reserved` đúng **1 lần duy nhất**; đánh dấu `stock_reservations.status = consumed`, cập nhật `orders.stock_dispatched_at = NOW()`, ghi `stock_ledger` (`movement_type = dispatch`, unique `idempotency_guard_key = dispatch:{order_id}:{order_item_id}`). |
| **4. Nhập kho (Receipt) / Điều chỉnh (Adjustment)** | Phiếu nhập `inventory_receipts` hoặc điều chỉnh có lý do & người duyệt; với điều chỉnh giảm bắt buộc `on_hand + delta >= reserved` | `+qty` hoặc `+/-delta` | `0` | `+qty` hoặc `+/-delta` | Ghi `stock_ledger` (`receipt` / `adjustment`) + `audit_logs`. |
| **5. Nhập hoàn kho sau RMA (RMA Restock — Idempotent)** | Chỉ sau khi RMA ở trạng thái `inspected`, `rma_items.restockable = true` và `rma_items.restocked_at IS NULL` | `+qty` | `0` | `+qty` | Ghi `stock_ledger` (`movement_type = rma_restock`, unique `idempotency_guard_key = rma_restock:{rma_id}:{rma_item_id}`), cập nhật `rma_items.restocked_at = NOW()`. Gọi lặp lại bị chặn hoàn toàn ở cả service và DB unique key. |
| **6. Đổi linh kiện mới sau RMA (RMA Replacement)** | RMA ở trạng thái `inspected` chọn `resolution_type = replace`. Phải tạo đơn thay thế 0đ (`rmas.replacement_order_id`) hoặc giữ chỗ & xuất kho cho hàng thay thế theo đúng chuẩn Reserve -> Dispatch | Reserve: `0`<br>Dispatch: `-qty` | Reserve: `+qty`<br>Dispatch: `-qty` | Reserve: `-qty`<br>Dispatch: `0` | Bắt buộc kiểm tra `available >= qty` trước khi giữ chỗ hàng đổi mới; không tự ý trừ `on_hand` không qua reservation/guard key (`rma_replace_dispatch:{rma_id}:{rma_item_id}` hoặc luồng đơn thay thế chuẩn). |

### 2.4. Xử lý Thanh toán đến muộn (Late Payment Exception) & Tranh chấp với Expiration Job

Xét tình huống webhook thanh toán từ VietQR/VNPAY/MoMo tới sau khi đơn đã chuyển sang `expired` hoặc `cancelled`, hoặc chạy **đồng thời** với job tự giải phóng `reserved`:

1. **Thứ tự khóa xác định (Deterministic Locking):** Cả Webhook Handler lẫn Expiration Job đều phải khóa dòng `orders` bằng `SELECT ... FOR UPDATE` **trước tiên**.
   - Nếu Webhook khóa được trước khi đơn hết hạn: đơn chuyển `paid/confirmed`, reservation được giữ nguyên (`expires_at = NULL`), job hết hạn chạy sau sẽ thấy trạng thái không còn `pending_payment` nên bỏ qua.
   - Nếu Expiration Job khóa được trước: đơn chuyển `expired`, reservation chuyển `released`, `reserved` được giảm.
2. **Khi Webhook thấy đơn đã `expired` hoặc `cancelled`:**
   - **TUYỆT ĐỐI KHÔNG** tự động tạo lại reservation, **KHÔNG** tự chuyển đơn về `confirmed/picking`, **KHÔNG** xuất kho.
   - Ghi nhận giao dịch tiền thực nhận vào bảng `payments` với `status = late_exception`, `exception_code = LATE_PAYMENT_AFTER_TERMINAL_ORDER`, cập nhật `orders.payment_status = late_exception`, ghi `audit_logs` và đưa vào hàng đợi xử lý ngoại lệ để Kế toán/CSKH thực hiện **hoàn tiền (refund)** theo chính sách hoặc liên hệ khách tạo đơn mới theo tồn kho/giá hiện hành.

---

## 3. Hệ quả & Yêu cầu kiểm chứng

- **Ưu điểm:** Loại bỏ bán âm kho; minh bạch tồn vật lý vs tồn giữ chỗ trên Admin Picking/Inventory; chống trừ kho/nhập hoàn 2 lần bằng transaction nguyên tử + unique `idempotency_guard_key`; bao phủ cả đổi mới RMA và xử lý an toàn late payment.
- **Đánh đổi:** Cần chạy Scheduler/Queue Worker ổn định cho expiration job (sẽ kiểm chứng ở GĐ 4 & GĐ 8) và mọi test transactions/locks/constraints phải chạy trên **MySQL 8.4 thực**.
