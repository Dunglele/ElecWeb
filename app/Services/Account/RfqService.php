<?php

namespace App\Services\Account;

use App\Enums\RfqStatus;
use App\Models\Cart;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\Product;
use App\Models\Rfq;
use App\Models\RfqItem;
use App\Models\User;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class RfqService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkoutService,
    ) {}

    public function createFromRequest(User $user, string $mpnOrSku, int $quantity, ?string $notes = null): Rfq
    {
        $cleanCode = trim($mpnOrSku);
        $normMpn = Product::normalizeMpn($cleanCode);

        $product = Product::query()
            ->where('is_active', true)
            ->where('lifecycle_status', '!=', 'draft')
            ->whereHas('brand', static fn ($b) => $b->where('brands.is_active', true))
            ->where(function ($q) use ($cleanCode, $normMpn): void {
                $q->where('elecweb_sku', $cleanCode)
                    ->orWhere('mpn', $cleanCode);
                if ($normMpn !== '') {
                    $q->orWhere('mpn_normalized', $normMpn);
                }
            })
            ->first();

        return DB::transaction(function () use ($user, $cleanCode, $quantity, $notes, $product): Rfq {
            $rfq = Rfq::create([
                'rfq_code' => 'RFQ-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'user_id' => $user->id,
                'status' => RfqStatus::Submitted,
                'currency' => 'VND',
                'company_or_lab_name' => $user->company_name ?: $user->faculty_or_lab,
                'contact_email' => (string) $user->email,
                'contact_phone' => $user->phone,
                'customer_notes' => $notes,
            ]);

            RfqItem::create([
                'rfq_id' => $rfq->id,
                'product_id' => $product?->id,
                'requested_mpn' => $product ? (string) $product->mpn : mb_substr($cleanCode, 0, 120),
                'requested_qty' => max(1, $quantity),
                'notes' => $notes ? mb_substr($notes, 0, 300) : null,
            ]);

            return $rfq->load('items.product');
        });
    }

    /**
     * P6-05: Create a multi-line submitted RFQ from the authenticated user's OWN server-resolved active cart
     * (all non-saved lines with exact quantity & customer_reference).
     * NEVER accepts arbitrary client cart_id and NEVER deletes or mutates the user's active cart!
     */
    public function createFromActiveCart(User $user, string $sessionId, ?string $notes = null): Rfq
    {
        $cart = $this->cartService->resolveCart($user, $sessionId, createIfMissing: false);
        if ($cart === null || (int) $cart->user_id !== (int) $user->id) {
            throw new InvalidArgumentException('Giỏ hàng hiện tại đang trống, chưa có linh kiện để tạo yêu cầu báo giá (RFQ).');
        }

        $activeItems = $cart->items()
            ->where('saved_for_later', false)
            ->with('product')
            ->orderBy('id')
            ->get()
            ->filter(static fn ($ci): bool => $ci->product !== null && (int) $ci->quantity >= 1)
            ->values();

        if ($activeItems->isEmpty()) {
            throw new InvalidArgumentException('Giỏ hàng hiện tại không có dòng linh kiện khả dụng (ngoài mục lưu để mua sau) để tạo báo giá.');
        }

        return DB::transaction(function () use ($user, $activeItems, $notes): Rfq {
            $rfq = Rfq::create([
                'rfq_code' => 'RFQ-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'user_id' => $user->id,
                'status' => RfqStatus::Submitted,
                'currency' => 'VND',
                'company_or_lab_name' => $user->company_name ?: $user->faculty_or_lab,
                'contact_email' => (string) $user->email,
                'contact_phone' => $user->phone,
                'customer_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : 'Tạo báo giá từ giỏ hàng hiện tại.',
            ]);

            foreach ($activeItems as $ci) {
                $ref = trim((string) ($ci->customer_reference ?? ''));
                RfqItem::create([
                    'rfq_id' => $rfq->id,
                    'product_id' => (int) $ci->product_id,
                    'requested_mpn' => (string) $ci->product->mpn,
                    'requested_qty' => max(1, (int) $ci->quantity),
                    'notes' => $ref !== '' ? mb_substr("Ref: {$ref}", 0, 300) : null,
                ]);
            }

            return $rfq->load('items.product');
        });
    }

    /**
     * Accept a valid, unexpired quoted RFQ and stage a dedicated RFQ draft cart (`status = 'rfq_draft'`)
     * via Core CartService::addMany — preserving the user's existing regular active cart untouched —
     * so full shipping, VAT, and Payment are completed through Core CheckoutService.
     *
     * @return array{rfq: Rfq, cart: ?Cart, existing_order: ?Order, draft: array<string, mixed>}
     */
    public function prepareCheckoutDraft(Rfq $rfq, User $owner, string $sessionId): array
    {
        // Persist Expired status OUTSIDE the throwing transaction so expiry is not rolled back!
        if (
            in_array($rfq->status, [RfqStatus::Quoted, RfqStatus::Accepted], true)
            && $rfq->valid_until !== null
            && $rfq->valid_until->isPast()
        ) {
            $rfq->update(['status' => RfqStatus::Expired]);

            throw new InvalidArgumentException('Báo giá này đã hết hạn hiệu lực.');
        }

        return DB::transaction(function () use ($rfq, $owner): array {
            /** @var Rfq $lockedRfq */
            $lockedRfq = Rfq::query()
                ->whereKey($rfq->id)
                ->lockForUpdate()
                ->with(['items.product.brand', 'items.product.priceTiers', 'items.product.inventoryBalance', 'convertedOrder'])
                ->firstOrFail();

            if ((int) $lockedRfq->user_id !== (int) $owner->id) {
                throw new InvalidArgumentException('Bạn không có quyền chuyển đổi báo giá này.');
            }

            if ($lockedRfq->status === RfqStatus::ConvertedToOrder && $lockedRfq->convertedOrder !== null) {
                return [
                    'rfq' => $lockedRfq,
                    'cart' => null,
                    'existing_order' => $lockedRfq->convertedOrder,
                    'draft' => [],
                ];
            }

            $validated = $this->validateAndLockRfqLines($lockedRfq);

            if ($lockedRfq->status === RfqStatus::Quoted) {
                $lockedRfq->update(['status' => RfqStatus::Accepted]);
            }

            // Dedicated RFQ draft cart — NEVER wipes or mutates the customer's existing active shopping cart.
            $draftCart = Cart::updateOrCreate(
                [
                    'user_id' => $owner->id,
                    'status' => 'rfq_draft',
                    'session_id' => 'rfq:'.$lockedRfq->id,
                ],
                [
                    'currency' => (string) ($lockedRfq->currency ?: 'VND'),
                    'vat_mode' => 'excl_vat',
                    'expires_at' => $lockedRfq->valid_until ?? now()->addDays(7),
                ]
            );
            $draftCart->items()->delete();

            $entries = [];
            $approvedUnitPrices = [];
            foreach ($validated['lines'] as $idx => $line) {
                /** @var Product $product */
                $product = $line['product'];
                $entries[] = [
                    'product_id' => (int) $product->id,
                    'quantity' => $line['qty'],
                    'customer_reference' => "RFQ:{$lockedRfq->rfq_code}#".($idx + 1),
                ];
                $approvedUnitPrices[(int) $product->id] = $line['unit_excl'];
            }

            try {
                $cartItems = $this->cartService->addMany($draftCart, $entries);
            } catch (ValidationException $e) {
                throw new InvalidArgumentException((string) collect($e->errors())->flatten()->first());
            }

            foreach ($cartItems as $ci) {
                if (isset($approvedUnitPrices[(int) $ci->product_id])) {
                    $ci->update(['unit_price_cached' => $approvedUnitPrices[(int) $ci->product_id]]);
                }
            }

            return [
                'rfq' => $lockedRfq,
                'cart' => $draftCart,
                'existing_order' => null,
                'draft' => [
                    'rfq_id' => (int) $lockedRfq->id,
                    'rfq_code' => (string) $lockedRfq->rfq_code,
                    'draft_cart_id' => (int) $draftCart->id,
                    'valid_until' => $lockedRfq->valid_until?->toIso8601String(),
                    'approved_unit_prices' => $approvedUnitPrices,
                ],
            ];
        });
    }

    /**
     * Full transactional RFQ -> Order conversion delegated directly to Core CheckoutService::placeOrderFromApprovedRfq
     * (server-trusted pricing, subject-bound idempotency, ALL-OR-NONE InventoryService reservation, PaymentService initiation).
     *
     * @param  array<string, mixed>  $checkoutDetails
     */
    public function convertQuotedRfqWithCheckout(
        Rfq $rfq,
        User $owner,
        array $checkoutDetails,
        string $paymentMethod = 'vietqr',
        ?string $idempotencyKey = null,
        ?string $poNumber = null,
        ?UploadedFile $poFile = null,
    ): Order {
        $rfq->refresh();

        // Owner check MUST execute BEFORE idempotent converted-order return to prevent service-layer IDOR leak!
        if ((int) $rfq->user_id !== (int) $owner->id) {
            throw new InvalidArgumentException('Bạn không có quyền chuyển đổi báo giá này.');
        }

        if ($rfq->status === RfqStatus::ConvertedToOrder && $rfq->converted_order_id !== null) {
            return Order::with(['items', 'payments', 'reservations'])->findOrFail($rfq->converted_order_id);
        }

        if (
            in_array($rfq->status, [RfqStatus::Quoted, RfqStatus::Accepted], true)
            && $rfq->valid_until !== null
            && $rfq->valid_until->isPast()
        ) {
            $rfq->update(['status' => RfqStatus::Expired]);

            throw new InvalidArgumentException('Báo giá này đã hết hạn hiệu lực.');
        }

        try {
            $result = $this->checkoutService->placeOrderFromApprovedRfq(
                rfq: $rfq,
                user: $owner,
                checkoutDetails: $checkoutDetails,
                paymentMethod: $paymentMethod,
                idempotencyKey: $idempotencyKey ?: 'rfq-convert-'.$rfq->id.'-user-'.$owner->id,
                poNumber: $poNumber,
                poFile: $poFile,
            );
        } catch (ValidationException $e) {
            throw new InvalidArgumentException((string) collect($e->errors())->flatten()->first());
        }

        return $result['order'];
    }

    /**
     * Validate RFQ status, expiry, active products, MOQ/multiple, explicit approved quoted_unit_price,
     * and lock sorted InventoryBalances checking AGGREGATE SKU demand across all lines.
     *
     * @return array{lines: list<array<string, mixed>>, subtotal: string, vat_total: string}
     */
    private function validateAndLockRfqLines(Rfq $lockedRfq): array
    {
        if (! in_array($lockedRfq->status, [RfqStatus::Quoted, RfqStatus::Accepted], true)) {
            throw new InvalidArgumentException('Chỉ báo giá đang ở trạng thái đã duyệt (quoted/accepted) mới có thể chuyển thành đơn hàng.');
        }

        if ($lockedRfq->valid_until !== null && $lockedRfq->valid_until->isPast()) {
            throw new InvalidArgumentException('Báo giá này đã hết hạn hiệu lực.');
        }

        if ($lockedRfq->items->isEmpty()) {
            throw new InvalidArgumentException('Báo giá không có dòng linh kiện nào.');
        }

        $subtotal = '0.00';
        $vatTotal = '0.00';
        $preparedLines = [];
        $requiredByProduct = [];

        foreach ($lockedRfq->items as $item) {
            $product = $item->product;
            if ($product === null || ! $product->is_active || $product->lifecycle_status === 'draft' || ! ($product->brand?->is_active ?? false)) {
                throw new InvalidArgumentException("Dòng {$item->requested_mpn} không còn sản phẩm hoạt động hợp lệ trong kho ElecWeb HUIT.");
            }

            if ($item->quoted_unit_price === null || bccomp((string) $item->quoted_unit_price, '0', 4) < 0) {
                throw new InvalidArgumentException("Dòng {$item->requested_mpn} chưa có đơn giá duyệt chính thức (quoted_unit_price) từ bộ phận kinh doanh.");
            }

            $qty = max(1, (int) $item->requested_qty);
            if (! $product->isValidOrderQuantity($qty)) {
                throw new InvalidArgumentException("{$product->mpn}: Số lượng {$qty} không thỏa MOQ ({$product->moq}) hoặc bội số ({$product->order_multiple}).");
            }

            $unitExcl = Product::roundDecimalHalfUp((string) $item->quoted_unit_price, 4);
            $vatRate = Product::roundDecimalHalfUp((string) ($product->vat_rate ?? '0.1000'), 4);
            $rawSub = bcmul($unitExcl, (string) $qty, 6);
            $lineSub = Product::roundDecimalHalfUp($rawSub, 2);
            $lineVat = Product::roundDecimalHalfUp(bcmul($rawSub, $vatRate, 6), 2);
            $lineTotal = bcadd($lineSub, $lineVat, 2);

            $subtotal = bcadd($subtotal, $lineSub, 2);
            $vatTotal = bcadd($vatTotal, $lineVat, 2);

            $pid = (int) $product->id;
            $requiredByProduct[$pid] = ($requiredByProduct[$pid] ?? 0) + $qty;

            $preparedLines[] = [
                'product' => $product,
                'qty' => $qty,
                'unit_excl' => $unitExcl,
                'vat_rate' => $vatRate,
                'line_sub' => $lineSub,
                'line_vat' => $lineVat,
                'line_total' => $lineTotal,
            ];
        }

        ksort($requiredByProduct, SORT_NUMERIC);
        $productIds = array_keys($requiredByProduct);

        $balances = InventoryBalance::query()
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_id');

        foreach ($requiredByProduct as $pid => $aggregateQty) {
            $balance = $balances->get($pid);
            $available = $balance ? max(0, (int) $balance->on_hand - (int) $balance->reserved) : 0;

            if (! $balance || $available < $aggregateQty) {
                throw new InvalidArgumentException("Tồn kho tổng hợp không đủ cho sản phẩm #{$pid} (tổng cần {$aggregateQty}, khả dụng {$available}).");
            }
        }

        return [
            'lines' => $preparedLines,
            'subtotal' => $subtotal,
            'vat_total' => $vatTotal,
        ];
    }
}
