# Hợp đồng Public Service API — Core Commerce, Inventory, PO Credit, PDF & Security (ElecWeb HUIT)

- **Ngày cập nhật:** 2026-12-01
- **Chủ sở hữu:** Core Backend (`Auth`, `Cart`, `Checkout`, `Inventory`, `Orders`, `Payments`, `PoCredit`, `Documents/PdfService`, `Account/Security`)
- **Đối tượng tái sử dụng:** Catalog / BOM / Account / Admin Backoffice / UI Workers
- **Nguyên tắc:** Mọi nghiệp vụ thay đổi tồn kho, đơn hàng, báo giá RFQ sang đơn, công nợ PO, xuất PDF và bảo mật 2FA phải đi qua các public service dưới đây — **không ghi trực tiếp** vào `inventory_balances`, `orders.status`, `credit_accounts.credit_used` hoặc tự xuất HTML đuôi `.pdf`.

---

## 1. `App\Services\Documents\PdfService` (Dompdf — Unicode VI, Không Remote Assets)

- **Thư viện:** `dompdf/dompdf` (`^3.1`, cài trong `composer.json` / `composer.lock`, font mặc định `DejaVu Sans`, `isRemoteEnabled = false`, `isPhpEnabled = false`, `chroot = base_path()`).
- **Public API:**
  - `render(string $html, string $paper = 'A4', string $orientation = 'portrait'): string` -> Trả binary PDF hợp lệ (`%PDF-1.x`).
  - `download(string $html, string $filename, string $paper = 'A4', string $orientation = 'portrait'): Illuminate\Http\Response` -> Trả HTTP `200`, `Content-Type: application/pdf`, `Content-Disposition: attachment; filename="..."`.
- **Tái sử dụng:** Cart Quote PDF, BOM Quote PDF, RFQ Quote PDF, Mock VAT Invoice PDF (luôn gắn nhãn `[MOCK / NON-TAX INVOICE]` nếu chưa kết nối e-invoice thuế).

---

## 2. `App\Services\Cart\CartService`

- **Đồng bộ `session_id`:** `resolveCart()` / `current()` luôn giữ `carts.session_id` đồng bộ với session hiện hành để header cart counter đếm đúng.
- **Public API:**
  - `current(?User $user, string $sessionId, bool $createIfMissing = true, ?int $guestCartId = null): ?Cart` (alias `resolveCart`)
  - `addItem(Cart $cart, Product $product, int $quantity, string $customerReference = ''): CartItem` — kiểm tra MOQ/bội số (`quantity >= moq && quantity % order_multiple === 0`) và tổng tồn kho khả dụng cộng dồn cùng `product_id` trên mọi dòng active (`saved_for_later = false`).
  - `addBySkuOrMpn(Cart $cart, string $code, int $quantity, string $customerReference = ''): CartItem`
  - `addMany(Cart $cart, array $items): Collection<int, CartItem>` — **ALL-OR-NOTHING** trong 1 `DB::transaction`, bảo toàn nguyên vẹn số lượng cũ nếu bất kỳ dòng nào lỗi (dùng cho **BOM Tool** & **Account Reorder**). Mỗi phần tử: `['product_id' => int, 'quantity' => int, 'customer_reference' => string]` (hoặc `'sku' => string`).
  - `updateItem(Cart $cart, CartItem $item, int $quantity, ?string $customerReference = null): CartItem`
  - `quote(Cart $cart, array $checkoutOptions = [], ?User $user = null): array` (alias `evaluateCart`):
    - Lọc `saved_for_later = false`, cộng dồn cùng SKU qua các Designator để kiểm tồn kho & chọn bậc giá.
    - Không ném `500` khi MOQ/tồn kho thay đổi: gắn `is_valid = false`, `warnings`, và `can_checkout = false`.
    - Phân bổ chiết khấu coupon chỉ trên các dòng hợp lệ (`applicable_category_id`), tính VAT riêng từng dòng theo `product.vat_rate` (`DECIMAL` `HALF_UP`), đảm bảo `SUM(line_vat) === totals['vat']`.
    - `totals` keys cố định: `subtotal`, `discount`, `vat`, `shipping`, `esd`, `total`.
  - `mergeGuestCartIntoUser(string $guestSessionId, User $user, ?int $guestCartId = null): void`
  - `exportCsv(Cart $cart, ?User $user = null): string` / `exportPdf(Cart $cart, ?User $user = null): string`

---

## 3. `App\Services\Inventory\InventoryService` & Event Watchlist

- **Public API (bắt buộc tuân thủ ADR-0001):**
  - `reserveForOrder(Order $order, Collection $orderItems, ?CarbonInterface $expiresAt = null, ?User $actor = null): void` — khóa `inventory_balances` theo `product_id ASC FOR UPDATE`, kiểm tra cộng dồn cùng SKU & ALL-OR-NONE.
  - `releaseForOrder(Order $order, string $reason, ?User $actor = null): int` — idempotent, chỉ giải phóng đơn chưa xuất (`stock_dispatched_at IS NULL`).
  - `dispatchForOrder(Order $order, ?User $actor = null): int` — giảm đồng thời `on_hand` và `reserved` đúng 1 lần trong 1 transaction (`idempotency_guard_key = dispatch:{order_id}:{order_item_id}`).
  - `receiveGoods(array $items, ?int $supplierId = null, ?User $actor = null, ?string $referenceNo = null, ?string $notes = null): InventoryReceipt`
  - `adjustStock(Product $product, int $deltaOnHand, string $reason, ?User $actor = null, ?string $binLocation = null, ?int $lowStockThreshold = null): InventoryBalance` — chặn giảm xuống dưới `reserved`.
  - `restockFromRmaItem(RmaItem $rmaItem, ?User $actor = null): bool` — idempotent qua `rma_items.restocked_at` + unique `idempotency_guard_key = rma_restock:{rma_id}:{rma_item_id}`.
- **Hook cho Watchlist Restock Alert (GĐ 6):**
  - Khi tồn khả dụng (`on_hand - reserved`) chuyển từ `<= 0` sang `> 0` (qua `receiveGoods`, `adjustStock`, `restockFromRmaItem`, hoặc `releaseForOrder`), hệ thống phát event **`App\Events\ProductStockBecameAvailable($productId, $availableAfter, $reason)`** sau `DB::afterCommit()`. Worker Watchlist chỉ cần lắng nghe event này.

---

## 4. `App\Services\Checkout\CheckoutService` & `App\Services\Orders\OrderTransitionService`

- **Checkout từ giỏ hàng (`CheckoutService::placeOrder`):**
  - Idempotency gắn chủ thể (`scope`, `actor_type`, `actor_identifier`, `key_hash`) và lưu `completed` **cùng transaction** với side-effect; hash canonical đầy đủ tất cả trường giao nhận/VAT/lines/coupon. Replay hợp lệ sau khi giỏ đã converted trả lại đúng đơn cũ; đổi payload cùng key trả `IdempotencyConflictException` (`409`).
- **Checkout từ RFQ đã duyệt giá (`CheckoutService::placeOrderFromApprovedRfq`):**
  - Signature: `placeOrderFromApprovedRfq(Rfq $rfq, User $user, array $checkoutDetails, string $paymentMethod, string $idempotencyKey, ?string $poNumber = null, ?UploadedFile $poFile = null): array`
  - **Server-trusted pricing only:** xác minh `rfq.user_id === $user->id`, trạng thái `quoted`/`accepted`, chưa quá `valid_until`, chưa `converted_order_id`, và chỉ dùng `rfq_items.quoted_unit_price` từ DB (không nhận đơn giá do client truyền lên).
- **Chuyển trạng thái & Hủy đơn (`OrderTransitionService`):**
  - `transition(Order $order, OrderStatus $targetStatus, ?User $actor = null, ?string $trackingNumber = null, ?string $note = null, string $actorType = 'admin', ?string $carrierName = null): Order`
  - `cancelOrder(Order $order, ?User $actor = null, ?string $reason = null, string $actorType = 'customer'): Order` — dùng chung cho Account (`/account/orders/{code}/cancel`) và Admin, tự động giải phóng tồn kho chưa xuất và hạn mức PO (nếu đơn PO).

---

## 5. `App\Services\Checkout\PoCreditService` (P6-09)

- **Chính sách mặc định:** `credit_limit = 0.00` cho tới khi Admin duyệt và kích hoạt `credit_accounts.status = 'active'` (không tự cấp hạn mức).
- **Public API:**
  - `checkEligibility(?User $user, string $orderTotal): array{eligible: bool, reason: ?string, account: ?CreditAccount}`
  - `holdCreditForOrder(User $user, Order $order, string $amount): CreditAccount` (lock `credit_accounts FOR UPDATE`)
  - `approvePoOrder(Order $order, User $approver, ?string $note = null): Order` (yêu cầu quyền `orders.approve_po`, route `POST /admin/orders/{id}/po/approve`)
  - `rejectPoOrder(Order $order, User $actor, string $reason): Order` (route `POST /admin/orders/{id}/po/reject`, giải phóng kho + công nợ đúng 1 lần)
  - `releaseCreditForOrder(Order $order, string $reason, ?User $actor = null): bool` (idempotent)
  - `settlePoOrder(Order $order, User $actor, string $amount, ?string $note = null): Order` (route `POST /admin/orders/{id}/po/settle`, ghi `payment_settled` không double-debit)

---

## 6. `App\Services\Account\SecurityService` & `SecurityController` (P6-10 — Handoff Contract cho UI)

- **Routes hiện hữu trong `routes/account.php`:**
  - `GET /account/security` -> truyền `$twoFactorEnabled`, `$twoFactorChannel`, `$sessions`, kèm flash `session('two_factor_setup')` khi đang chờ xác nhận mã 2FA.
  - `PUT /account/security/password` -> `current_password`, `password`, `password_confirmation`.
  - `POST /account/security/two-factor` -> **bắt buộc `current_password`**, `channel` (`email`|`authenticator`), tùy chọn `code`:
    - Không có `code`: khởi tạo pending setup trong Cache (10 phút) — gửi OTP email hoặc trả `secret` + `provisioning_uri` (CHƯA bật `two_factor_enabled`).
    - Có `code`: xác thực TOTP RFC 6238 (±30s) hoặc OTP email (có brute-force rate-limit 5 lần/60s) rồi mới bật `two_factor_enabled = true`.
  - `DELETE /account/security/two-factor` -> **bắt buộc `current_password`**.
  - `POST /account/security/logout-others` -> **bắt buộc `current_password`**, xóa các phiên `sessions` khác VÀ xoay vòng `remember_token`.
- **Đồng bộ Login Challenge:** `AuthService::login()` gọi `SecurityService::issueLoginChallenge()` và `verifyTwoFactorChallenge()` gọi `SecurityService::verifyLoginChallenge()`.

---

## 7. Cấu hình Dev Assumptions (`config/commerce.php` & `config/payments.php`)

- Các giá trị mặc định trong `config/commerce.php` (VAT lấy từ sản phẩm fallback `10%`, chiết khấu HUIT mặc định `0%` chờ chốt chính sách, ngưỡng COD `5.000.000 VND`, phí vận chuyển `0 / 30.000 / 60.000 VND`, ESD `10.000 VND`, TTL giữ chỗ `15 phút`) đều là **giả định phát triển (dev assumptions)**, không đại diện chính sách kinh doanh chính thức.
- Các cổng `VietQrGateway`, `VnpayGateway`, `MomoGateway` là stub HMAC **fail-closed** ở chế độ `production` (`supportsProduction() === false`, luôn `isMock() === true` và gắn nhãn `[MOCK]`).
