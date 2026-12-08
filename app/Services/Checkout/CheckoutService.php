<?php

namespace App\Services\Checkout;

use App\Enums\OrderStatus;
use App\Enums\RfqStatus;
use App\Jobs\SendOrderConfirmationEmailJob;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Rfq;
use App\Models\User;
use App\Services\Address\VnAddressService;
use App\Services\Audit\AuditLogger;
use App\Services\Cart\CartService;
use App\Services\Inventory\InventoryService;
use App\Services\Payments\PaymentService;
use App\Services\Settings\RuntimeSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly InventoryService $inventoryService,
        private readonly IdempotencyService $idempotencyService,
        private readonly PaymentService $paymentService,
        private readonly PoCreditService $poCreditService,
        private readonly AuditLogger $auditLogger,
        private readonly RuntimeSettings $runtimeSettings,
        private readonly VnAddressService $vnAddressService,
    ) {}

    /**
     * Build payment options metadata for Checkout Step 3 UI.
     *
     * @return array<string, array{enabled: bool, label: string, reason?: ?string}>
     */
    public function getPaymentOptions(string $grandTotal, ?User $user = null): array
    {
        $codMax = $this->resolveCodMaxAmount();
        $codAllowed = bccomp($grandTotal, $codMax, 2) <= 0;
        $poCheck = $this->poCreditService->checkEligibility($user, $grandTotal);

        return [
            'vietqr' => [
                'enabled' => true,
                'label' => (string) config('payments.gateways.vietqr.label', 'Chuyển khoản ngân hàng qua VietQR (Khuyên dùng)'),
            ],
            'vnpay' => [
                'enabled' => true,
                'label' => (string) config('payments.gateways.vnpay.label', 'Cổng thanh toán VNPAY'),
            ],
            'momo' => [
                'enabled' => true,
                'label' => (string) config('payments.gateways.momo.label', 'Ví điện tử MoMo'),
            ],
            'cod' => [
                'enabled' => $codAllowed,
                'label' => (string) config('payments.gateways.cod.label', 'Thanh toán khi nhận hàng (COD)'),
                'reason' => $codAllowed ? null : "COD chỉ áp dụng cho đơn từ {$codMax} VND trở xuống (giả định dev).",
            ],
            'po' => [
                'enabled' => $poCheck['eligible'],
                'label' => 'Đặt hàng theo Purchase Order (PO) / Công nợ',
                'reason' => $poCheck['reason'],
            ],
        ];
    }

    /**
     * Deterministic cart snapshot fingerprint used in canonical idempotency hashing
     * so changing cart quantities, designators, or coupons with the same key triggers 409 Conflict.
     *
     * @return list<array{product_id: int, quantity: int, customer_reference: string}>
     */
    public function computeCartLinesSnapshot(Cart $cart): array
    {
        return $cart->items()
            ->where('saved_for_later', false)
            ->orderBy('product_id')
            ->orderBy('customer_reference')
            ->get(['product_id', 'quantity', 'customer_reference'])
            ->map(static fn ($item): array => [
                'product_id' => (int) $item->product_id,
                'quantity' => (int) $item->quantity,
                'customer_reference' => (string) $item->customer_reference,
            ])
            ->values()
            ->all();
    }

    /**
     * Atomically place an order with full canonical subject-bound idempotency, locked inventory
     * reservation (ALL-OR-NONE), PO credit hold (when `po`/`po_credit`), frozen DECIMAL snapshots,
     * and payment initiation.
     *
     * @param  array<string, mixed>  $checkoutDetails
     * @return array{order: Order, payment: ?Payment, payment_data: array<string, mixed>, replayed: bool}
     */
    public function placeOrder(
        Cart $cart,
        array $checkoutDetails,
        string $paymentMethod,
        string $idempotencyKey,
        ?User $user,
        string $sessionId,
        ?string $poNumber = null,
        ?UploadedFile $poFile = null,
        ?array $expectedCartLinesSnapshot = null,
    ): array {
        $paymentMethod = strtolower(trim($paymentMethod));
        if ($paymentMethod === 'po') {
            $paymentMethod = 'po_credit';
        }

        if (! in_array($paymentMethod, ['vietqr', 'vnpay', 'momo', 'cod', 'po_credit'], true)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Phương thức thanh toán không hợp lệ.',
            ]);
        }

        $actorType = $user ? 'user' : 'guest_cart';
        $actorIdentifier = $user ? "user:{$user->id}" : "guest_cart:{$cart->id}";

        // Capture full immutable canonical request payload BEFORE side-effects.
        // If cart is already converted on a valid retry, reuse `$expectedCartLinesSnapshot` or stored snapshot
        // so valid retry replays cleanly without demanding a fresh cart, while ANY mutation triggers 409 Conflict.
        $liveLinesSnapshot = $this->computeCartLinesSnapshot($cart);
        $effectiveLinesSnapshot = $liveLinesSnapshot !== []
            ? $liveLinesSnapshot
            : ($expectedCartLinesSnapshot ?? []);

        $canonicalPayload = $this->buildCanonicalCheckoutPayload(
            cartId: $cart->id,
            couponCode: (string) ($cart->coupon_code ?? ''),
            linesSnapshot: $effectiveLinesSnapshot,
            checkoutDetails: $checkoutDetails,
            paymentMethod: $paymentMethod,
            poNumber: $poNumber,
        );

        // If the cart was already converted by the original successful request and caller retries with the same key,
        // verify the caller still matches the exact canonical request_hash (using stored lines snapshot if cart is now empty).
        if ($liveLinesSnapshot === [] && $expectedCartLinesSnapshot === null) {
            $completed = $this->idempotencyService->findCompletedForActor(
                'order.create',
                $actorType,
                $actorIdentifier,
                $user?->id,
                $idempotencyKey,
            );

            if ($completed !== null && is_array($completed->response_payload) && isset($completed->response_payload['lines_snapshot'])) {
                $canonicalPayload = $this->buildCanonicalCheckoutPayload(
                    cartId: (int) ($completed->response_payload['cart_id'] ?? $cart->id),
                    couponCode: (string) ($completed->response_payload['coupon_code'] ?? ''),
                    linesSnapshot: (array) $completed->response_payload['lines_snapshot'],
                    checkoutDetails: $checkoutDetails,
                    paymentMethod: $paymentMethod,
                    poNumber: $poNumber,
                );
            }
        }

        $idem = $this->idempotencyService->execute(
            scope: 'order.create',
            actorType: $actorType,
            actorIdentifier: $actorIdentifier,
            userId: $user?->id,
            rawKey: $idempotencyKey,
            canonicalPayload: $canonicalPayload,
            operation: function () use ($cart, $checkoutDetails, $paymentMethod, $idempotencyKey, $user, $poNumber, $poFile, $actorType, $actorIdentifier): array {
                // Supervisor Blocker 5: lock Cart row FOR UPDATE inside the same transaction BEFORE
                // evaluating cart lines so two concurrent checkouts on the same cart with different
                // idempotency keys can NEVER create 2 orders even when inventory is abundant.
                /** @var Cart $lockedCart */
                $lockedCart = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();
                if ($lockedCart->status !== 'active') {
                    throw ValidationException::withMessages([
                        'cart' => 'Giỏ hàng này đã được chuyển thành đơn hàng hoặc không còn hoạt động.',
                    ]);
                }

                $liveLinesSnapshot = $this->computeCartLinesSnapshot($lockedCart);
                $eval = $this->cartService->evaluateCart($lockedCart, $checkoutDetails, $user);

                if (count($eval['lines']) === 0) {
                    throw ValidationException::withMessages([
                        'cart' => 'Giỏ hàng đang trống, không thể tạo đơn hàng.',
                    ]);
                }

                if (! $eval['can_checkout']) {
                    throw ValidationException::withMessages([
                        'cart' => $eval['warnings'][0] ?? 'Một số dòng trong giỏ hàng không hợp lệ về MOQ/bội số hoặc tồn kho.',
                    ]);
                }

                $totals = $eval['totals'];

                if ($paymentMethod === 'cod') {
                    $codMax = $this->resolveCodMaxAmount();
                    if (bccomp($totals['total'], $codMax, 2) > 0) {
                        throw ValidationException::withMessages([
                            'payment_method' => "COD chỉ áp dụng cho đơn từ {$codMax} VND trở xuống.",
                        ]);
                    }
                }

                $poDocumentPath = null;
                if ($paymentMethod === 'po_credit') {
                    if (! $user) {
                        throw ValidationException::withMessages(['payment_method' => 'Vui lòng đăng nhập tài khoản B2B / Lab HUIT để đặt hàng PO.']);
                    }
                    if (trim((string) $poNumber) === '') {
                        throw ValidationException::withMessages(['po_number' => 'Bắt buộc nhập Số Purchase Order (PO Number).']);
                    }
                    if ($poFile !== null) {
                        // Store PO PDF strictly in private disk (never public)
                        $poDocumentPath = $poFile->store('po_documents/'.$user->id, 'local');
                    }
                }

                $coupon = null;
                if ($eval['coupon'] instanceof Coupon) {
                    $coupon = Coupon::query()->whereKey($eval['coupon']->id)->lockForUpdate()->first();
                    if ($coupon) {
                        $this->cartService->validateCouponEligibility($coupon, $eval['lines'], $totals['subtotal'], $user);
                    }
                }

                $isCod = $paymentMethod === 'cod';
                $isPo = $paymentMethod === 'po_credit';
                $ttlMinutes = (int) config('commerce.reservation_ttl_minutes', 15);
                $paymentExpiresAt = ($isCod || $isPo) ? null : now()->addMinutes($ttlMinutes);

                $initialStatus = match (true) {
                    $isPo => OrderStatus::PendingPoApproval,
                    $isCod => OrderStatus::PendingConfirmation,
                    default => OrderStatus::PendingPayment,
                };
                $initialPaymentStatus = match (true) {
                    $isPo => 'po_pending',
                    $isCod => 'unpaid',
                    default => 'pending',
                };

                $shippingAddressSnapshot = $this->extractShippingAddressSnapshot($checkoutDetails);
                $vatRequested = (bool) ($checkoutDetails['vat_invoice_requested'] ?? false);
                $vatProfileSnapshot = $vatRequested ? $this->extractVatProfileSnapshot($checkoutDetails) : null;

                $order = Order::create([
                    'order_code' => $this->generateOrderCode(),
                    'user_id' => $user?->id,
                    'guest_name' => $shippingAddressSnapshot['recipient_name'],
                    'guest_email' => $shippingAddressSnapshot['email'],
                    'guest_phone' => $shippingAddressSnapshot['phone'],
                    'status' => $initialStatus,
                    'payment_status' => $initialPaymentStatus,
                    'payment_method' => $paymentMethod,
                    'shipping_method' => (string) ($checkoutDetails['shipping_method'] ?? 'standard_national'),
                    'esd_packaging' => (bool) ($checkoutDetails['esd_packaging'] ?? false),
                    'requires_vat_invoice' => $vatRequested,
                    'currency' => (string) config('commerce.currency', 'VND'),
                    'vat_mode' => (string) ($cart->vat_mode ?: 'excl_vat'),
                    'vat_rate' => $this->resolveDefaultVatRate(),
                    'subtotal_amount' => $totals['subtotal'],
                    'discount_amount' => $totals['discount'],
                    'vat_amount' => $totals['vat'],
                    'shipping_fee' => $totals['shipping'],
                    'esd_packaging_fee' => $totals['esd'],
                    'grand_total' => $totals['total'],
                    'refunded_amount' => '0.00',
                    'coupon_id' => $coupon?->id,
                    'coupon_code_snapshot' => $coupon?->code,
                    'po_number' => $isPo ? trim((string) $poNumber) : null,
                    'po_document_path' => $poDocumentPath,
                    'vat_invoice_is_mock' => true,
                    'pricing_snapshot_json' => [
                        'totals' => $totals,
                        'coupon_discount' => $eval['coupon_discount'],
                        'huit_discount' => $eval['huit_discount'],
                        'huit_discount_rate_config' => (string) config('commerce.huit_discount_rate', '0.0000'),
                        'captured_at' => now()->toIso8601String(),
                    ],
                    'shipping_address_snapshot_json' => $shippingAddressSnapshot,
                    'vat_profile_snapshot_json' => $vatProfileSnapshot,
                    'idempotency_key' => hash('sha256', "order.create|{$actorType}|{$actorIdentifier}|{$idempotencyKey}"),
                    'payment_expires_at' => $paymentExpiresAt,
                ]);

                $createdItems = collect();
                foreach ($eval['lines'] as $line) {
                    /** @var Product $product */
                    $product = $line['product'];
                    $cartItem = $line['cart_item'];
                    $p = $line['pricing'];

                    $createdItems->push(OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'sku_snapshot' => $product->elecweb_sku,
                        'mpn_snapshot' => $product->mpn,
                        'product_name_snapshot' => $product->name,
                        'packaging_type_snapshot' => $product->packaging_type,
                        'quantity' => (int) $line['quantity'],
                        'unit_price_snapshot' => $p['unit_price_excl_vat'],
                        'tier_min_qty_snapshot' => $p['tier_min_qty'],
                        'vat_rate_snapshot' => $p['vat_rate'],
                        'vat_amount_snapshot' => $p['line_vat'],
                        'line_subtotal' => $p['line_subtotal'],
                        'line_total' => $p['line_total'],
                        'customer_reference' => (string) $cartItem->customer_reference,
                        'bin_location_snapshot' => $product->inventoryBalance?->bin_location,
                    ]));
                }

                // Atomic stock reservation (ALL-OR-NONE)
                $this->inventoryService->reserveForOrder($order, $createdItems, $paymentExpiresAt, $user);

                // Atomic PO credit hold when payment_method === po_credit
                if ($isPo && $user !== null) {
                    $this->poCreditService->holdCreditForOrder($user, $order, (string) $order->grand_total);
                }

                if ($coupon !== null) {
                    CouponUsage::create([
                        'coupon_id' => $coupon->id,
                        'order_id' => $order->id,
                        'user_id' => $user?->id,
                        'discount_applied' => $eval['coupon_discount'],
                        'used_at' => now(),
                    ]);
                    $coupon->increment('used_count');
                }

                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'from_status' => null,
                    'to_status' => $initialStatus->value,
                    'from_payment_status' => null,
                    'to_payment_status' => $initialPaymentStatus,
                    'changed_by' => $user?->id,
                    'actor_type' => 'customer',
                    'reason' => match (true) {
                        $isPo => "Khách tạo đơn Purchase Order (PO# {$order->po_number}) chờ duyệt công nợ.",
                        $isCod => 'Khách tạo đơn COD (không qua webhook thanh toán online).',
                        default => 'Khách tạo đơn và giữ chỗ kho chờ thanh toán.',
                    },
                ]);

                $initiatedPaymentId = null;
                if (! $isPo) {
                    $initiated = $this->paymentService->initiatePayment($order, $paymentMethod);
                    $initiatedPaymentId = $initiated['payment']->id;
                }

                $couponBeforeClear = (string) ($lockedCart->coupon_code ?? '');
                $lockedCart->items()->where('saved_for_later', false)->delete();
                $lockedCart->update([
                    'status' => 'converted',
                    'coupon_code' => null,
                ]);

                $this->auditLogger->log('order.created', 'orders', $user, Order::class, $order->id, null, [
                    'order_code' => $order->order_code,
                    'payment_method' => $paymentMethod,
                    'grand_total' => (string) $order->grand_total,
                ]);

                $recipientEmail = $shippingAddressSnapshot['email'] ?: ($user?->email ?? '');
                if ($recipientEmail !== '') {
                    SendOrderConfirmationEmailJob::dispatch($order->id, $recipientEmail)->afterCommit();
                }

                return [
                    'response_code' => 201,
                    'resource_type' => 'order',
                    'resource_id' => $order->id,
                    'payload' => [
                        'order_id' => $order->id,
                        'order_code' => $order->order_code,
                        'payment_id' => $initiatedPaymentId,
                        'cart_id' => $cart->id,
                        'coupon_code' => $couponBeforeClear,
                        'lines_snapshot' => $liveLinesSnapshot,
                    ],
                ];
            }
        );

        /** @var Order $order */
        $order = Order::with(['items', 'payments', 'statusHistory', 'reservations'])
            ->findOrFail((int) $idem['payload']['order_id']);
        $payment = $order->payments->sortByDesc('id')->first();

        return [
            'order' => $order,
            'payment' => $payment,
            'payment_data' => ($payment && is_array($payment->raw_request_json)) ? $payment->raw_request_json : [],
            'replayed' => $idem['replayed'],
        ];
    }

    /**
     * Evaluate a server-trusted approved RFQ for Checkout display (never trusting client/session prices).
     *
     * @param  array<string, mixed>  $checkoutDetails
     * @return array{
     *   rfq: Rfq,
     *   items: Collection<int, object>,
     *   totals: array{subtotal: string, discount: string, vat: string, shipping: string, esd: string, total: string}
     * }
     */
    public function evaluateApprovedRfq(Rfq $rfq, User $user, array $checkoutDetails = []): array
    {
        $rfq->loadMissing(['items.product.brand', 'items.product.inventoryBalance']);

        if ((int) $rfq->user_id !== (int) $user->id) {
            abort(403, 'Bạn không có quyền truy cập báo giá RFQ của khách hàng khác.');
        }

        if ($rfq->converted_order_id !== null) {
            throw ValidationException::withMessages(['rfq' => 'Báo giá RFQ này đã được chuyển thành đơn hàng.']);
        }

        $rfqStatus = $rfq->status instanceof RfqStatus ? $rfq->status : RfqStatus::from((string) $rfq->status);
        if (! in_array($rfqStatus, [RfqStatus::Quoted, RfqStatus::Accepted], true)) {
            throw ValidationException::withMessages(['rfq' => 'Chỉ báo giá đã được duyệt giá (quoted/accepted) mới có thể thanh toán.']);
        }

        if ($rfq->valid_until !== null && $rfq->valid_until->isPast()) {
            throw ValidationException::withMessages(['rfq' => 'Báo giá RFQ đã quá hạn hiệu lực.']);
        }

        if ($rfq->items->isEmpty()) {
            throw ValidationException::withMessages(['rfq' => 'Báo giá RFQ không có dòng linh kiện nào.']);
        }

        $subtotal = '0.00';
        $vatTotal = '0.00';
        $displayItems = collect();

        foreach ($rfq->items as $rfqItem) {
            $product = $rfqItem->product;
            if (! $product || ! $product->is_active || $rfqItem->quoted_unit_price === null) {
                throw ValidationException::withMessages(['rfq' => "Dòng {$rfqItem->requested_mpn} chưa có sản phẩm hoặc đơn giá duyệt hợp lệ."]);
            }

            $qty = (int) $rfqItem->requested_qty;
            $unitPrice = Product::roundDecimalHalfUp((string) $rfqItem->quoted_unit_price, 4);
            $vatRate = Product::roundDecimalHalfUp((string) ($product->vat_rate ?? $this->resolveDefaultVatRate()), 4);
            $lineSubtotal = Product::roundDecimalHalfUp(bcmul($unitPrice, (string) $qty, 6), 2);
            $lineVat = Product::roundDecimalHalfUp(bcmul($lineSubtotal, $vatRate, 6), 2);

            $subtotal = bcadd($subtotal, $lineSubtotal, 2);
            $vatTotal = bcadd($vatTotal, $lineVat, 2);

            $displayItems->push((object) [
                'product' => $product,
                'quantity' => $qty,
                'unit_price_cached' => $unitPrice,
                'customer_reference' => "RFQ {$rfq->rfq_code}",
            ]);
        }

        $shippingMethod = (string) ($checkoutDetails['shipping_method'] ?? '');
        $shippingFees = (array) config('commerce.shipping_fees', []);
        $shippingFee = $shippingMethod !== ''
            ? Product::roundDecimalHalfUp((string) ($shippingFees[$shippingMethod] ?? '0.00'), 2)
            : '0.00';
        $esdFee = ! empty($checkoutDetails['esd_packaging'])
            ? $this->resolveEsdPackagingFee()
            : '0.00';
        $grandTotal = bcadd(bcadd(bcadd($subtotal, $vatTotal, 2), $shippingFee, 2), $esdFee, 2);

        return [
            'rfq' => $rfq,
            'items' => $displayItems,
            'totals' => [
                'subtotal' => $subtotal,
                'discount' => '0.00',
                'vat' => $vatTotal,
                'shipping' => $shippingFee,
                'esd' => $esdFee,
                'total' => $grandTotal,
            ],
        ];
    }

    /**
     * Trusted server-side conversion of an approved/quoted RFQ into an Order.
     * NEVER accepts arbitrary user-supplied unit prices: reads exclusively from server-approved
     * `rfq_items.quoted_unit_price` after verifying RFQ owner, status, and expiry!
     *
     * @param  array<string, mixed>  $checkoutDetails
     * @return array{order: Order, payment: ?Payment, payment_data: array<string, mixed>, replayed: bool}
     */
    public function placeOrderFromApprovedRfq(
        Rfq $rfq,
        User $user,
        array $checkoutDetails,
        string $paymentMethod,
        string $idempotencyKey,
        ?string $poNumber = null,
        ?UploadedFile $poFile = null,
    ): array {
        $paymentMethod = strtolower(trim($paymentMethod));
        if ($paymentMethod === 'po') {
            $paymentMethod = 'po_credit';
        }
        if (! in_array($paymentMethod, ['vietqr', 'vnpay', 'momo', 'cod', 'po_credit'], true)) {
            throw ValidationException::withMessages(['payment_method' => 'Phương thức thanh toán không hợp lệ.']);
        }

        $canonicalPayload = [
            'rfq_id' => $rfq->id,
            'payment_method' => $paymentMethod,
            'po_number' => trim((string) ($poNumber ?? '')),
            'shipping_method' => (string) ($checkoutDetails['shipping_method'] ?? 'standard_national'),
            'esd_packaging' => (bool) ($checkoutDetails['esd_packaging'] ?? false),
            'vat_invoice_requested' => (bool) ($checkoutDetails['vat_invoice_requested'] ?? false),
            'address' => $this->extractShippingAddressSnapshot($checkoutDetails),
        ];

        $idem = $this->idempotencyService->execute(
            scope: 'rfq.convert_to_order',
            actorType: 'user',
            actorIdentifier: "user:{$user->id}",
            userId: $user->id,
            rawKey: $idempotencyKey,
            canonicalPayload: $canonicalPayload,
            operation: function () use ($rfq, $user, $checkoutDetails, $paymentMethod, $idempotencyKey, $poNumber, $poFile): array {
                /** @var Rfq $lockedRfq */
                $lockedRfq = Rfq::query()
                    ->whereKey($rfq->id)
                    ->with('items.product.inventoryBalance')
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $lockedRfq->user_id !== (int) $user->id) {
                    abort(403, 'Bạn không có quyền chuyển đổi báo giá RFQ của khách hàng khác.');
                }

                if ($lockedRfq->converted_order_id !== null) {
                    throw ValidationException::withMessages(['rfq' => 'Báo giá RFQ này đã được chuyển thành đơn hàng.']);
                }

                $rfqStatus = $lockedRfq->status instanceof RfqStatus ? $lockedRfq->status : RfqStatus::from((string) $lockedRfq->status);
                if (! in_array($rfqStatus, [RfqStatus::Quoted, RfqStatus::Accepted], true)) {
                    throw ValidationException::withMessages(['rfq' => 'Chỉ báo giá đã được duyệt giá (quoted/accepted) mới có thể tạo đơn hàng.']);
                }

                if ($lockedRfq->valid_until !== null && $lockedRfq->valid_until->isPast()) {
                    $lockedRfq->update(['status' => RfqStatus::Expired]);
                    throw ValidationException::withMessages(['rfq' => 'Báo giá RFQ đã quá hạn hiệu lực.']);
                }

                if ($lockedRfq->items->isEmpty()) {
                    throw ValidationException::withMessages(['rfq' => 'Báo giá RFQ không có dòng linh kiện nào.']);
                }

                $subtotal = '0.00';
                $vatTotal = '0.00';
                $preparedItems = [];

                foreach ($lockedRfq->items as $rfqItem) {
                    $product = $rfqItem->product;
                    if (! $product || ! $product->is_active) {
                        throw ValidationException::withMessages(['rfq' => "Linh kiện {$rfqItem->requested_mpn} không còn tồn tại hoặc ngừng kinh doanh."]);
                    }
                    if ($rfqItem->quoted_unit_price === null || bccomp((string) $rfqItem->quoted_unit_price, '0.0000', 4) < 0) {
                        throw ValidationException::withMessages(['rfq' => "Dòng {$rfqItem->requested_mpn} chưa có đơn giá được duyệt từ bộ phận bán hàng."]);
                    }

                    $qty = (int) $rfqItem->requested_qty;
                    $unitPrice = Product::roundDecimalHalfUp((string) $rfqItem->quoted_unit_price, 4);
                    $vatRate = Product::roundDecimalHalfUp((string) ($product->vat_rate ?? $this->resolveDefaultVatRate()), 4);
                    $lineSubtotal = Product::roundDecimalHalfUp(bcmul($unitPrice, (string) $qty, 6), 2);
                    $lineVat = Product::roundDecimalHalfUp(bcmul($lineSubtotal, $vatRate, 6), 2);
                    $lineTotal = bcadd($lineSubtotal, $lineVat, 2);

                    $subtotal = bcadd($subtotal, $lineSubtotal, 2);
                    $vatTotal = bcadd($vatTotal, $lineVat, 2);

                    $preparedItems[] = [
                        'product' => $product,
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'vat_rate' => $vatRate,
                        'line_subtotal' => $lineSubtotal,
                        'line_vat' => $lineVat,
                        'line_total' => $lineTotal,
                    ];
                }

                $shippingMethod = (string) ($checkoutDetails['shipping_method'] ?? 'standard_national');
                $shippingFees = (array) config('commerce.shipping_fees', []);
                $shippingFee = Product::roundDecimalHalfUp((string) ($shippingFees[$shippingMethod] ?? '0.00'), 2);
                $esdFee = ! empty($checkoutDetails['esd_packaging'])
                    ? $this->resolveEsdPackagingFee()
                    : '0.00';
                $grandTotal = bcadd(bcadd(bcadd($subtotal, $vatTotal, 2), $shippingFee, 2), $esdFee, 2);

                $isCod = $paymentMethod === 'cod';
                $isPo = $paymentMethod === 'po_credit';

                if ($isCod && bccomp($grandTotal, $this->resolveCodMaxAmount(), 2) > 0) {
                    throw ValidationException::withMessages(['payment_method' => 'Tổng đơn RFQ vượt ngưỡng COD cho phép.']);
                }

                $poDocumentPath = null;
                if ($isPo) {
                    if (trim((string) $poNumber) === '') {
                        throw ValidationException::withMessages(['po_number' => 'Bắt buộc nhập Số PO.']);
                    }
                    if ($poFile !== null) {
                        $poDocumentPath = $poFile->store('po_documents/'.$user->id, 'local');
                    }
                }

                $ttlMinutes = (int) config('commerce.reservation_ttl_minutes', 15);
                $paymentExpiresAt = ($isCod || $isPo) ? null : now()->addMinutes($ttlMinutes);
                $initialStatus = match (true) {
                    $isPo => OrderStatus::PendingPoApproval,
                    $isCod => OrderStatus::PendingConfirmation,
                    default => OrderStatus::PendingPayment,
                };
                $initialPaymentStatus = match (true) {
                    $isPo => 'po_pending',
                    $isCod => 'unpaid',
                    default => 'pending',
                };

                $addr = $this->extractShippingAddressSnapshot($checkoutDetails);
                $vatRequested = (bool) ($checkoutDetails['vat_invoice_requested'] ?? false);

                $order = Order::create([
                    'order_code' => $this->generateOrderCode(),
                    'user_id' => $user->id,
                    'guest_name' => $addr['recipient_name'] ?: $user->name,
                    'guest_email' => $addr['email'] ?: $user->email,
                    'guest_phone' => $addr['phone'] ?: $user->phone,
                    'status' => $initialStatus,
                    'payment_status' => $initialPaymentStatus,
                    'payment_method' => $paymentMethod,
                    'shipping_method' => $shippingMethod,
                    'esd_packaging' => (bool) ($checkoutDetails['esd_packaging'] ?? false),
                    'requires_vat_invoice' => $vatRequested,
                    'currency' => $lockedRfq->currency ?: (string) config('commerce.currency', 'VND'),
                    'vat_mode' => 'excl_vat',
                    'vat_rate' => $this->resolveDefaultVatRate(),
                    'subtotal_amount' => $subtotal,
                    'discount_amount' => '0.00',
                    'vat_amount' => $vatTotal,
                    'shipping_fee' => $shippingFee,
                    'esd_packaging_fee' => $esdFee,
                    'grand_total' => $grandTotal,
                    'refunded_amount' => '0.00',
                    'po_number' => $isPo ? trim((string) $poNumber) : null,
                    'po_document_path' => $poDocumentPath,
                    'vat_invoice_is_mock' => true,
                    'pricing_snapshot_json' => [
                        'source' => 'rfq',
                        'rfq_id' => $lockedRfq->id,
                        'rfq_code' => $lockedRfq->rfq_code,
                        'captured_at' => now()->toIso8601String(),
                    ],
                    'shipping_address_snapshot_json' => $addr,
                    'vat_profile_snapshot_json' => $vatRequested ? $this->extractVatProfileSnapshot($checkoutDetails) : null,
                    'idempotency_key' => hash('sha256', "rfq.convert|user|user:{$user->id}|{$idempotencyKey}"),
                    'payment_expires_at' => $paymentExpiresAt,
                ]);

                $createdItems = collect();
                foreach ($preparedItems as $p) {
                    /** @var Product $product */
                    $product = $p['product'];
                    $createdItems->push(OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'sku_snapshot' => $product->elecweb_sku,
                        'mpn_snapshot' => $product->mpn,
                        'product_name_snapshot' => $product->name,
                        'packaging_type_snapshot' => $product->packaging_type,
                        'quantity' => $p['quantity'],
                        'unit_price_snapshot' => $p['unit_price'],
                        'tier_min_qty_snapshot' => $p['quantity'],
                        'vat_rate_snapshot' => $p['vat_rate'],
                        'vat_amount_snapshot' => $p['line_vat'],
                        'line_subtotal' => $p['line_subtotal'],
                        'line_total' => $p['line_total'],
                        'customer_reference' => '',
                        'bin_location_snapshot' => $product->inventoryBalance?->bin_location,
                    ]));
                }

                // Uses core InventoryService::reserveForOrder (handles multiple lines with same SKU accurately!)
                $this->inventoryService->reserveForOrder($order, $createdItems, $paymentExpiresAt, $user);

                if ($isPo) {
                    $this->poCreditService->holdCreditForOrder($user, $order, (string) $order->grand_total);
                }

                $lockedRfq->forceFill([
                    'status' => RfqStatus::ConvertedToOrder,
                    'converted_order_id' => $order->id,
                ])->save();

                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'from_status' => null,
                    'to_status' => $initialStatus->value,
                    'from_payment_status' => null,
                    'to_payment_status' => $initialPaymentStatus,
                    'changed_by' => $user->id,
                    'actor_type' => 'customer',
                    'reason' => "Chuyển đổi từ báo giá RFQ {$lockedRfq->rfq_code} (đơn giá duyệt từ máy chủ).",
                ]);

                $initiatedPaymentId = null;
                if (! $isPo) {
                    $initiated = $this->paymentService->initiatePayment($order, $paymentMethod);
                    $initiatedPaymentId = $initiated['payment']->id;
                }

                $this->auditLogger->log('rfq.converted_to_order', 'quotes', $user, Order::class, $order->id, null, [
                    'rfq_code' => $lockedRfq->rfq_code,
                    'order_code' => $order->order_code,
                    'grand_total' => (string) $order->grand_total,
                ]);

                return [
                    'response_code' => 201,
                    'resource_type' => 'order',
                    'resource_id' => $order->id,
                    'payload' => [
                        'order_id' => $order->id,
                        'order_code' => $order->order_code,
                        'payment_id' => $initiatedPaymentId,
                    ],
                ];
            }
        );

        /** @var Order $order */
        $order = Order::with(['items', 'payments', 'statusHistory', 'reservations'])
            ->findOrFail((int) $idem['payload']['order_id']);
        $payment = $order->payments->sortByDesc('id')->first();

        return [
            'order' => $order,
            'payment' => $payment,
            'payment_data' => ($payment && is_array($payment->raw_request_json)) ? $payment->raw_request_json : [],
            'replayed' => $idem['replayed'],
        ];
    }

    /**
     * @param  list<array{product_id: int, quantity: int, customer_reference: string}>  $linesSnapshot
     * @param  array<string, mixed>  $checkoutDetails
     * @return array<string, mixed>
     */
    private function buildCanonicalCheckoutPayload(
        int $cartId,
        string $couponCode,
        array $linesSnapshot,
        array $checkoutDetails,
        string $paymentMethod,
        ?string $poNumber,
    ): array {
        $vatRequested = (bool) ($checkoutDetails['vat_invoice_requested'] ?? false);

        return [
            'cart_id' => $cartId,
            'coupon_code' => strtoupper(trim($couponCode)),
            'lines' => $linesSnapshot,
            'payment_method' => $paymentMethod,
            'po_number' => trim((string) ($poNumber ?? '')),
            'shipping_method' => (string) ($checkoutDetails['shipping_method'] ?? 'standard_national'),
            'esd_packaging' => (bool) ($checkoutDetails['esd_packaging'] ?? false),
            'vat_invoice_requested' => $vatRequested,
            'address' => $this->extractShippingAddressSnapshot($checkoutDetails),
            'vat_profile' => $vatRequested ? $this->extractVatProfileSnapshot($checkoutDetails) : null,
        ];
    }

    /**
     * Freeze shipping address into an immutable order snapshot (labels + codes + dataset_version + address_model).
     * Performs defense-in-depth pair validation when 2-level codes are provided and enabled.
     *
     * @param  array<string, mixed>  $checkoutDetails
     * @return array<string, ?string>
     */
    private function extractShippingAddressSnapshot(array $checkoutDetails): array
    {
        $provinceCode = trim((string) ($checkoutDetails['shipping_province_code'] ?? $checkoutDetails['province_code'] ?? ''));
        $wardCode = trim((string) ($checkoutDetails['shipping_ward_code'] ?? $checkoutDetails['ward_code'] ?? ''));
        $hasCodes = $provinceCode !== '' || $wardCode !== '';

        $provinceLabel = trim((string) ($checkoutDetails['province'] ?? ''));
        $wardLabel = trim((string) ($checkoutDetails['ward'] ?? ''));
        $districtRaw = $checkoutDetails['district'] ?? null;
        $districtLabel = ($districtRaw !== null && trim((string) $districtRaw) !== '') ? trim((string) $districtRaw) : null;
        $datasetVersion = trim((string) ($checkoutDetails['address_dataset_version'] ?? $checkoutDetails['dataset_version'] ?? ''));
        $addressModel = (string) ($checkoutDetails['address_model'] ?? '');

        if ($hasCodes && $this->vnAddressService->isTwoLevelEnabled()) {
            $resolved = $this->vnAddressService->resolveValidPair($provinceCode, $wardCode);
            if ($resolved === null) {
                throw ValidationException::withMessages([
                    'shipping_ward_code' => 'Xã/Phường/Đặc khu không thuộc Tỉnh/Thành phố đã chọn hoặc không còn hiệu lực.',
                ]);
            }

            $provinceCode = $resolved['province_code'];
            $wardCode = $resolved['ward_code'];
            $provinceLabel = $resolved['province_name'];
            $wardLabel = $resolved['ward_name'];
            $districtLabel = null;
            $datasetVersion = $resolved['dataset_version'];
            $addressModel = Address::MODEL_VN_2LEVEL;
        } elseif ($addressModel === Address::MODEL_VN_2LEVEL && $provinceCode !== '' && $wardCode !== '') {
            $districtLabel = null;
        } else {
            $provinceCode = '';
            $wardCode = '';
            $datasetVersion = '';
            $addressModel = Address::MODEL_LEGACY;
        }

        return [
            'recipient_name' => trim((string) ($checkoutDetails['address_name'] ?? '')),
            'name' => trim((string) ($checkoutDetails['address_name'] ?? '')),
            'phone' => trim((string) ($checkoutDetails['address_phone'] ?? '')),
            'email' => strtolower(trim((string) ($checkoutDetails['address_email'] ?? ''))),
            'street_address' => trim((string) ($checkoutDetails['address_line1'] ?? '')),
            'ward' => $wardLabel,
            'ward_code' => $wardCode !== '' ? $wardCode : null,
            'district' => $districtLabel,
            'province' => $provinceLabel,
            'province_code' => $provinceCode !== '' ? $provinceCode : null,
            'dataset_version' => $datasetVersion !== '' ? $datasetVersion : null,
            'address_model' => $addressModel,
        ];
    }

    /**
     * @param  array<string, mixed>  $checkoutDetails
     * @return array<string, ?string>
     */
    private function extractVatProfileSnapshot(array $checkoutDetails): array
    {
        $vatProvinceCode = trim((string) ($checkoutDetails['vat_province_code'] ?? ''));
        $vatWardCode = trim((string) ($checkoutDetails['vat_ward_code'] ?? ''));
        $vatProvinceName = trim((string) ($checkoutDetails['vat_province_name'] ?? ''));
        $vatWardName = trim((string) ($checkoutDetails['vat_ward_name'] ?? ''));
        $vatDatasetVersion = trim((string) ($checkoutDetails['vat_dataset_version'] ?? ''));

        if (($vatProvinceCode !== '' || $vatWardCode !== '') && $this->vnAddressService->isTwoLevelEnabled()) {
            $resolved = $this->vnAddressService->resolveValidPair($vatProvinceCode, $vatWardCode);
            if ($resolved === null) {
                throw ValidationException::withMessages([
                    'vat_ward_code' => 'Cặp Tỉnh/Thành phố và Xã/Phường/Đặc khu của địa chỉ VAT không hợp lệ.',
                ]);
            }
            $vatProvinceCode = $resolved['province_code'];
            $vatWardCode = $resolved['ward_code'];
            $vatProvinceName = $resolved['province_name'];
            $vatWardName = $resolved['ward_name'];
            $vatDatasetVersion = $resolved['dataset_version'];
        }

        $isTwoLevel = $vatProvinceCode !== '' && $vatWardCode !== '';

        return [
            'company_name' => trim((string) ($checkoutDetails['vat_company_name'] ?? '')),
            'tax_code' => trim((string) ($checkoutDetails['vat_tax_code'] ?? '')),
            'registered_address' => trim((string) ($checkoutDetails['vat_address'] ?? '')),
            'invoice_email' => strtolower(trim((string) ($checkoutDetails['vat_email'] ?? ''))),
            'province_code' => $isTwoLevel ? $vatProvinceCode : null,
            'ward_code' => $isTwoLevel ? $vatWardCode : null,
            'province' => $isTwoLevel ? ($vatProvinceName !== '' ? $vatProvinceName : null) : null,
            'ward' => $isTwoLevel ? ($vatWardName !== '' ? $vatWardName : null) : null,
            'dataset_version' => $isTwoLevel ? ($vatDatasetVersion !== '' ? $vatDatasetVersion : null) : null,
            'address_model' => $isTwoLevel ? Address::MODEL_VN_2LEVEL : Address::MODEL_LEGACY,
        ];
    }

    private function generateOrderCode(): string
    {
        return 'EW'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }

    private function resolveDefaultVatRate(): string
    {
        return Product::roundDecimalHalfUp(
            (string) $this->runtimeSettings->value(
                'default_vat_rate',
                (string) config('commerce.default_vat_rate', '0.1000')
            ),
            4
        );
    }

    private function resolveEsdPackagingFee(): string
    {
        return Product::roundDecimalHalfUp(
            (string) $this->runtimeSettings->value(
                'esd_packaging_fee',
                (string) config('commerce.esd_packaging_fee', '10000.00')
            ),
            2
        );
    }

    private function resolveCodMaxAmount(): string
    {
        return Product::roundDecimalHalfUp(
            (string) $this->runtimeSettings->value(
                'cod_max_order_amount',
                (string) config('commerce.cod_max_amount', '5000000.00')
            ),
            2
        );
    }
}
