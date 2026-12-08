<?php

namespace App\Services\Cart;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Product;
use App\Models\User;
use App\Services\Documents\PdfService;
use App\Services\Settings\RuntimeSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function __construct(
        private readonly PdfService $pdfService,
        private readonly RuntimeSettings $runtimeSettings,
    ) {}

    public function resolveCart(?User $user, string $sessionId, bool $createIfMissing = true, ?int $guestCartId = null): ?Cart
    {
        if ($user !== null) {
            $cart = Cart::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->latest('id')
                ->first();

            if (! $cart && $createIfMissing) {
                $cart = Cart::create([
                    'user_id' => $user->id,
                    'session_id' => $sessionId,
                    'currency' => (string) config('commerce.currency', 'VND'),
                    'vat_mode' => 'excl_vat',
                    'status' => 'active',
                ]);
            } elseif ($cart && $sessionId !== '' && $cart->session_id !== $sessionId) {
                // Keep session_id synchronized for header cart counters reading session_id.
                $cart->forceFill(['session_id' => $sessionId])->save();
            }

            return $cart;
        }

        $cart = null;
        if ($guestCartId !== null) {
            $cart = Cart::query()
                ->whereNull('user_id')
                ->where('status', 'active')
                ->find($guestCartId);
        }

        if (! $cart && $sessionId !== '') {
            $cart = Cart::query()
                ->whereNull('user_id')
                ->where('session_id', $sessionId)
                ->where('status', 'active')
                ->latest('id')
                ->first();
        }

        if (! $cart && $createIfMissing) {
            $cart = Cart::create([
                'user_id' => null,
                'session_id' => $sessionId,
                'currency' => (string) config('commerce.currency', 'VND'),
                'vat_mode' => 'excl_vat',
                'status' => 'active',
                'expires_at' => now()->addDays(14),
            ]);
        } elseif ($cart && $sessionId !== '' && $cart->session_id !== $sessionId) {
            $cart->forceFill(['session_id' => $sessionId])->save();
        }

        return $cart;
    }

    /**
     * Alias for cross-module contract (`CartService::current`).
     */
    public function current(?User $user, string $sessionId, bool $createIfMissing = true, ?int $guestCartId = null): ?Cart
    {
        return $this->resolveCart($user, $sessionId, $createIfMissing, $guestCartId);
    }

    /**
     * Automatically merge guest cart items into the authenticated user's active cart on login/register.
     */
    public function mergeGuestCartIntoUser(string $guestSessionId, User $user, ?int $guestCartId = null): void
    {
        if ($guestSessionId === '' && $guestCartId === null) {
            return;
        }

        DB::transaction(function () use ($guestSessionId, $user, $guestCartId): void {
            $guestCart = null;
            if ($guestCartId !== null) {
                $guestCart = Cart::query()
                    ->whereNull('user_id')
                    ->where('status', 'active')
                    ->with('items.product.priceTiers')
                    ->find($guestCartId);
            }

            if (! $guestCart && $guestSessionId !== '') {
                $guestCart = Cart::query()
                    ->whereNull('user_id')
                    ->where('session_id', $guestSessionId)
                    ->where('status', 'active')
                    ->with('items.product.priceTiers')
                    ->first();
            }

            if (! $guestCart || $guestCart->items->isEmpty()) {
                return;
            }

            $userCart = $this->resolveCart($user, $guestSessionId, true);

            foreach ($guestCart->items->where('saved_for_later', false) as $guestItem) {
                $ref = (string) $guestItem->customer_reference;
                $existing = CartItem::query()
                    ->where('cart_id', $userCart->id)
                    ->where('product_id', $guestItem->product_id)
                    ->where('customer_reference', $ref)
                    ->first();

                $product = $guestItem->product;
                $mergedQty = $existing
                    ? ((int) $existing->quantity + (int) $guestItem->quantity)
                    : (int) $guestItem->quantity;

                if ($product) {
                    $moq = max(1, (int) $product->moq);
                    $mult = max(1, (int) $product->order_multiple);
                    if ($mergedQty < $moq) {
                        $mergedQty = $moq;
                    }
                    if (($mergedQty % $mult) !== 0) {
                        $mergedQty = (int) (ceil($mergedQty / $mult) * $mult);
                    }
                    $unitPrice = $product->resolveTierPricing($mergedQty)['unit_price'];
                } else {
                    $unitPrice = $guestItem->unit_price_cached;
                }

                if ($existing) {
                    $existing->update([
                        'quantity' => $mergedQty,
                        'unit_price_cached' => $unitPrice,
                        'saved_for_later' => false,
                    ]);
                } else {
                    CartItem::create([
                        'cart_id' => $userCart->id,
                        'product_id' => $guestItem->product_id,
                        'quantity' => $mergedQty,
                        'customer_reference' => $ref,
                        'unit_price_cached' => $unitPrice,
                        'saved_for_later' => false,
                    ]);
                }
            }

            if ($userCart->coupon_code === null && $guestCart->coupon_code !== null) {
                $userCart->update(['coupon_code' => $guestCart->coupon_code]);
            }

            $guestCart->update([
                'status' => 'merged',
                'merged_into_cart_id' => $userCart->id,
                'merged_at' => now(),
            ]);
        });
    }

    /**
     * Atomically add multiple items (e.g., from BOM Tool or Account Reorder) — ALL-OR-NOTHING.
     * Preserves existing cart quantities intact if any item fails MOQ/multiple or availability checks.
     *
     * @param  list<array{product_id?: int, sku?: string, quantity: int, customer_reference?: string}>  $items
     * @return Collection<int, CartItem>
     */
    public function addMany(Cart $cart, array $items): Collection
    {
        if ($items === []) {
            return collect();
        }

        return DB::transaction(function () use ($cart, $items): Collection {
            $added = collect();
            foreach ($items as $entry) {
                $qty = (int) ($entry['quantity'] ?? 0);
                $ref = trim((string) ($entry['customer_reference'] ?? ''));

                if (! empty($entry['product_id'])) {
                    $product = Product::where('is_active', true)
                        ->with(['priceTiers', 'inventoryBalance'])
                        ->find((int) $entry['product_id']);
                    if (! $product) {
                        throw ValidationException::withMessages([
                            'items' => "Sản phẩm #{$entry['product_id']} không tồn tại hoặc đã ngừng kinh doanh.",
                        ]);
                    }
                    $added->push($this->addItem($cart, $product, $qty, $ref));
                } elseif (! empty($entry['sku'])) {
                    $added->push($this->addBySkuOrMpn($cart, (string) $entry['sku'], $qty, $ref));
                } else {
                    throw ValidationException::withMessages([
                        'items' => 'Mỗi dòng thêm vào giỏ phải có product_id hoặc sku.',
                    ]);
                }
            }

            return $added;
        });
    }

    public function addBySkuOrMpn(Cart $cart, string $code, int $quantity, string $customerReference = ''): CartItem
    {
        $trimmed = trim($code);
        $normalized = Product::normalizeMpn($trimmed);

        $product = Product::query()
            ->where('is_active', true)
            ->where(function ($q) use ($trimmed, $normalized): void {
                $q->where('elecweb_sku', $trimmed)
                    ->orWhere('mpn', $trimmed)
                    ->orWhere('mpn_normalized', $normalized);
            })
            ->with(['priceTiers', 'inventoryBalance'])
            ->first();

        if (! $product) {
            throw ValidationException::withMessages([
                'sku' => "Không tìm thấy linh kiện đang kinh doanh khớp mã '{$trimmed}'.",
            ]);
        }

        return $this->addItem($cart, $product, $quantity, $customerReference);
    }

    public function addItem(Cart $cart, Product $product, int $quantity, string $customerReference = ''): CartItem
    {
        $ref = trim($customerReference);
        $existing = CartItem::query()
            ->where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->where('customer_reference', $ref)
            ->first();

        $newLineQty = ($existing && ! $existing->saved_for_later)
            ? ((int) $existing->quantity + $quantity)
            : $quantity;

        // Validate aggregated SKU quantity across all active lines (distinct Designators) in this cart
        $otherActiveQty = (int) CartItem::query()
            ->where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->where('saved_for_later', false)
            ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing->id))
            ->sum('quantity');

        $aggregatedQty = $otherActiveQty + $newLineQty;
        $this->assertValidProductQuantity($product, $newLineQty);
        $this->assertAggregatedStockAvailable($product, $aggregatedQty);

        $unitPrice = $product->resolveTierPricing($aggregatedQty)['unit_price'];

        if ($existing) {
            $existing->update([
                'quantity' => $newLineQty,
                'unit_price_cached' => $unitPrice,
                'saved_for_later' => false,
            ]);

            return $existing->fresh(['product.brand', 'product.priceTiers', 'product.inventoryBalance']);
        }

        $item = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => $newLineQty,
            'customer_reference' => $ref,
            'unit_price_cached' => $unitPrice,
            'saved_for_later' => false,
        ]);

        return $item->load(['product.brand', 'product.priceTiers', 'product.inventoryBalance']);
    }

    public function updateItem(Cart $cart, CartItem $item, int $quantity, ?string $customerReference = null): CartItem
    {
        if ((int) $item->cart_id !== (int) $cart->id) {
            abort(403, 'Không có quyền sửa dòng giỏ hàng này.');
        }

        $product = $item->product()->with(['priceTiers', 'inventoryBalance'])->firstOrFail();
        $ref = $customerReference !== null ? trim($customerReference) : (string) $item->customer_reference;

        $collision = CartItem::query()
            ->where('cart_id', $cart->id)
            ->where('product_id', $item->product_id)
            ->where('customer_reference', $ref)
            ->whereKeyNot($item->id)
            ->first();

        $targetLineQty = ($collision && ! $collision->saved_for_later)
            ? ((int) $collision->quantity + $quantity)
            : $quantity;

        $excludeIds = array_values(array_filter([$item->id, $collision?->id]));
        $otherActiveQty = (int) CartItem::query()
            ->where('cart_id', $cart->id)
            ->where('product_id', $item->product_id)
            ->where('saved_for_later', false)
            ->whereNotIn('id', $excludeIds)
            ->sum('quantity');

        $aggregatedQty = $otherActiveQty + $targetLineQty;
        $this->assertValidProductQuantity($product, $targetLineQty);
        $this->assertAggregatedStockAvailable($product, $aggregatedQty);

        $unitPrice = $product->resolveTierPricing($aggregatedQty)['unit_price'];

        if ($collision) {
            $collision->update([
                'quantity' => $targetLineQty,
                'unit_price_cached' => $unitPrice,
                'saved_for_later' => false,
            ]);
            $item->delete();

            return $collision->fresh(['product.brand', 'product.priceTiers', 'product.inventoryBalance']);
        }

        $item->update([
            'quantity' => $targetLineQty,
            'customer_reference' => $ref,
            'unit_price_cached' => $unitPrice,
            'saved_for_later' => false,
        ]);

        return $item->fresh(['product.brand', 'product.priceTiers', 'product.inventoryBalance']);
    }

    public function applyCoupon(Cart $cart, string $code, ?User $user = null): Coupon
    {
        $normalizedCode = strtoupper(trim($code));
        $coupon = Coupon::where('code', $normalizedCode)->first();

        if (! $coupon) {
            throw ValidationException::withMessages([
                'code' => "Mã giảm giá '{$normalizedCode}' không tồn tại.",
            ]);
        }

        $evaluation = $this->evaluateCart($cart, [], $user);
        $this->validateCouponEligibility($coupon, $evaluation['lines'], $evaluation['totals']['subtotal'], $user);

        $cart->update(['coupon_code' => $coupon->code]);

        return $coupon;
    }

    /**
     * Evaluate active cart items (`saved_for_later = false`), aggregate same-SKU quantities across
     * Designators for stock & tier pricing, safely mark invalid lines without throwing 500, and
     * allocate category/order discounts precisely per eligible line before summing line VATs.
     *
     * @param  array<string, mixed>  $checkoutOptions
     * @return array{
     *   items: Collection<int, CartItem>,
     *   lines: list<array<string, mixed>>,
     *   totals: array{subtotal: string, discount: string, vat: string, shipping: string, esd: string, total: string},
     *   warnings: list<string>,
     *   can_checkout: bool,
     *   coupon: ?Coupon,
     *   coupon_discount: string,
     *   huit_discount: string
     * }
     */
    public function evaluateCart(Cart $cart, array $checkoutOptions = [], ?User $user = null): array
    {
        $items = $cart->items()
            ->where('saved_for_later', false)
            ->with(['product.brand', 'product.category', 'product.priceTiers', 'product.inventoryBalance'])
            ->orderBy('id')
            ->get();

        // Aggregate active quantities per product_id across all Designator lines
        $aggregatedQtyByProduct = [];
        foreach ($items as $item) {
            $pid = (int) $item->product_id;
            $aggregatedQtyByProduct[$pid] = ($aggregatedQtyByProduct[$pid] ?? 0) + max(0, (int) $item->quantity);
        }

        $warnings = [];
        $canCheckout = $items->isNotEmpty();
        $lines = [];
        $subtotal = '0.00';
        $warnedAggregatedStock = [];

        foreach ($items as $item) {
            $product = $item->product;
            if (! $product || ! $product->is_active) {
                $warnings[] = "Sản phẩm #{$item->product_id} không còn kinh doanh; vui lòng xóa khỏi giỏ hàng.";
                $canCheckout = false;

                continue;
            }

            $qty = max(1, (int) $item->quantity);
            $aggQty = max($qty, (int) ($aggregatedQtyByProduct[(int) $product->id] ?? $qty));
            $available = $product->inventoryBalance ? $product->inventoryBalance->available : 0;

            $lineValid = true;
            $invalidReasons = [];

            if (! $product->isValidOrderQuantity($qty)) {
                $msg = "{$product->mpn}: Số lượng {$qty} chưa thỏa MOQ ({$product->moq}) hoặc bội số ({$product->order_multiple}).";
                $warnings[] = $msg;
                $invalidReasons[] = $msg;
                $lineValid = false;
                $canCheckout = false;
            }

            if ($available < $aggQty) {
                $msg = "{$product->mpn}: Tổng số lượng trong giỏ ({$aggQty}) vượt tồn khả dụng ({$available}).";
                if (! isset($warnedAggregatedStock[(int) $product->id])) {
                    $warnings[] = $msg;
                    $warnedAggregatedStock[(int) $product->id] = true;
                }
                $invalidReasons[] = $msg;
                $lineValid = false;
                $canCheckout = false;
            }

            // Safely compute unit price using aggregated SKU quantity for tier resolution (never throws 500 on invalid MOQ/stock)
            $tier = $product->resolveTierPricing($aggQty);
            $unitExcl = $tier['unit_price'];
            $defaultVatRate = (string) $this->runtimeSettings->value(
                'default_vat_rate',
                (string) config('commerce.default_vat_rate', '0.1000')
            );
            $vatRate = Product::roundDecimalHalfUp((string) ($product->vat_rate ?? $defaultVatRate), 4);
            $unitIncl = Product::roundDecimalHalfUp(bcmul($unitExcl, bcadd('1', $vatRate, 6), 6), 4);
            $lineSubtotal = Product::roundDecimalHalfUp(bcmul($unitExcl, (string) $qty, 6), 2);
            $lineVatBeforeDiscount = Product::roundDecimalHalfUp(bcmul($lineSubtotal, $vatRate, 6), 2);
            $lineTotalBeforeDiscount = bcadd($lineSubtotal, $lineVatBeforeDiscount, 2);

            if ($item->unit_price_cached !== null && bccomp((string) $item->unit_price_cached, $unitExcl, 4) !== 0) {
                $warnings[] = "{$product->mpn}: Đơn giá bậc {$tier['tier_min_qty']}+ đã cập nhật thành {$unitExcl} VND.";
                $item->unit_price_cached = $unitExcl;
                $item->save();
            }

            $subtotal = bcadd($subtotal, $lineSubtotal, 2);

            $lines[] = [
                'cart_item' => $item,
                'product' => $product,
                'quantity' => $qty,
                'aggregated_quantity' => $aggQty,
                'available' => $available,
                'is_valid' => $lineValid,
                'invalid_reasons' => $invalidReasons,
                'pricing' => [
                    'tier_min_qty' => $tier['tier_min_qty'],
                    'unit_price_excl_vat' => $unitExcl,
                    'unit_price_incl_vat' => $unitIncl,
                    'vat_rate' => $vatRate,
                    'line_subtotal' => $lineSubtotal,
                    'line_discount' => '0.00',
                    'line_taxable' => $lineSubtotal,
                    'line_vat' => $lineVatBeforeDiscount,
                    'line_total' => $lineTotalBeforeDiscount,
                ],
            ];
        }

        // 1. Evaluate Coupon & allocate discount ONLY across eligible lines (respecting applicable_category_id)
        $coupon = null;
        $couponDiscount = '0.00';
        if (filled($cart->coupon_code) && bccomp($subtotal, '0.00', 2) > 0) {
            $candidate = Coupon::where('code', strtoupper((string) $cart->coupon_code))->first();
            if ($candidate) {
                try {
                    $this->validateCouponEligibility($candidate, $lines, $subtotal, $user);
                    $coupon = $candidate;
                    $eligibleIndices = $this->eligibleLineIndicesForCoupon($candidate, $lines);
                    $eligibleBase = '0.00';
                    foreach ($eligibleIndices as $idx) {
                        $eligibleBase = bcadd($eligibleBase, (string) $lines[$idx]['pricing']['line_subtotal'], 2);
                    }
                    $couponDiscount = $this->calculateCouponDiscountAmount($candidate, $eligibleBase);
                    $this->allocateDiscountToLines($lines, $eligibleIndices, $couponDiscount);
                } catch (ValidationException $e) {
                    $warnings[] = 'Mã giảm giá '.$candidate->code.' không còn áp dụng: '.collect($e->errors())->flatten()->first();
                }
            }
        }

        // 2. Evaluate HUIT discount (dev assumption: 0 until configured) across remaining net line subtotals
        $huitDiscount = '0.00';
        $huitRate = (string) config('commerce.huit_discount_rate', '0.0000');
        if ($user && $user->account_type === 'huit_student' && $user->huit_verified_at !== null && bccomp($huitRate, '0', 4) > 0) {
            $afterCoupon = bcsub($subtotal, $couponDiscount, 2);
            if (bccomp($afterCoupon, '0.00', 2) > 0) {
                $huitDiscount = Product::roundDecimalHalfUp(bcmul($afterCoupon, $huitRate, 6), 2);
                $this->allocateDiscountToLines($lines, array_keys($lines), $huitDiscount);
            }
        }

        // 3. Recompute each line's net taxable amount & exact line VAT with that product's own vat_rate
        // Guarantee: SUM(line.line_vat) === invoice vat AND SUM(line.line_discount) === invoice discount!
        $discount = '0.00';
        $vat = '0.00';
        foreach ($lines as $idx => $line) {
            $lineSub = (string) $line['pricing']['line_subtotal'];
            $lineDisc = (string) $line['pricing']['line_discount'];
            if (bccomp($lineDisc, $lineSub, 2) > 0) {
                $lineDisc = $lineSub;
            }
            $lineTaxable = bcsub($lineSub, $lineDisc, 2);
            $lineRate = (string) $line['pricing']['vat_rate'];
            $lineVat = Product::roundDecimalHalfUp(bcmul($lineTaxable, $lineRate, 6), 2);
            $lineTotal = bcadd($lineTaxable, $lineVat, 2);

            $lines[$idx]['pricing']['line_discount'] = $lineDisc;
            $lines[$idx]['pricing']['line_taxable'] = $lineTaxable;
            $lines[$idx]['pricing']['line_vat'] = $lineVat;
            $lines[$idx]['pricing']['line_total'] = $lineTotal;

            $discount = bcadd($discount, $lineDisc, 2);
            $vat = bcadd($vat, $lineVat, 2);
        }

        $shippingMethod = $checkoutOptions['shipping_method'] ?? null;
        $shipping = '0.00';
        if (is_string($shippingMethod) && $shippingMethod !== '') {
            $fees = (array) config('commerce.shipping_fees', []);
            $shipping = Product::roundDecimalHalfUp((string) ($fees[$shippingMethod] ?? '0.00'), 2);
        }

        $esd = ! empty($checkoutOptions['esd_packaging'])
            ? Product::roundDecimalHalfUp((string) $this->runtimeSettings->value(
                'esd_packaging_fee',
                (string) config('commerce.esd_packaging_fee', '10000.00')
            ), 2)
            : '0.00';

        $netSubtotal = bcsub($subtotal, $discount, 2);
        $total = bcadd(bcadd(bcadd($netSubtotal, $vat, 2), $shipping, 2), $esd, 2);

        return [
            'items' => $items,
            'lines' => $lines,
            'totals' => [
                'subtotal' => $subtotal,
                'discount' => $discount,
                'vat' => $vat,
                'shipping' => $shipping,
                'esd' => $esd,
                'total' => $total,
            ],
            'warnings' => $warnings,
            'can_checkout' => $canCheckout,
            'coupon' => $coupon,
            'coupon_discount' => $couponDiscount,
            'huit_discount' => $huitDiscount,
        ];
    }

    /**
     * Alias for cross-module contract (`CartService::quote`).
     *
     * @param  array<string, mixed>  $checkoutOptions
     * @return array<string, mixed>
     */
    public function quote(Cart $cart, array $checkoutOptions = [], ?User $user = null): array
    {
        return $this->evaluateCart($cart, $checkoutOptions, $user);
    }

    public function saveAsMinimalBom(Cart $cart, User $user, string $name): Bom
    {
        $eval = $this->evaluateCart($cart, [], $user);
        if (count($eval['lines']) === 0) {
            throw ValidationException::withMessages([
                'name' => 'Giỏ hàng đang trống, không thể lưu thành BOM.',
            ]);
        }

        return DB::transaction(function () use ($user, $name, $eval): Bom {
            $bom = Bom::create([
                'user_id' => $user->id,
                'name' => trim($name),
                'description' => 'BOM lưu trực tiếp từ giỏ hàng kỹ thuật ElecWeb HUIT.',
                'board_multiplier' => 1,
                'estimated_total' => $eval['totals']['subtotal'],
                'last_matched_at' => now(),
            ]);

            foreach ($eval['lines'] as $idx => $line) {
                /** @var Product $product */
                $product = $line['product'];
                /** @var CartItem $cartItem */
                $cartItem = $line['cart_item'];

                BomItem::create([
                    'bom_id' => $bom->id,
                    'line_number' => $idx + 1,
                    'raw_mpn' => $product->mpn,
                    'raw_description' => $product->name,
                    'designator' => $cartItem->customer_reference ?: null,
                    'quantity_per_board' => (int) $line['quantity'],
                    'matched_product_id' => $product->id,
                    'match_status' => ((int) $line['available'] >= (int) $line['aggregated_quantity']) ? 'matched' : 'insufficient_stock',
                    'unit_price_cached' => $line['pricing']['unit_price_excl_vat'],
                ]);
            }

            return $bom->load('items');
        });
    }

    public function exportCsv(Cart $cart, ?User $user = null): string
    {
        $eval = $this->evaluateCart($cart, [], $user);
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['Line', 'ElecWeb SKU', 'MPN', 'Brand', 'Description', 'Designator', 'Qty', 'Unit Price (VND Excl VAT)', 'Line Subtotal', 'Line Discount', 'VAT Rate', 'VAT', 'Line Total']);

        foreach ($eval['lines'] as $idx => $line) {
            /** @var Product $product */
            $product = $line['product'];
            /** @var CartItem $item */
            $item = $line['cart_item'];
            $p = $line['pricing'];

            fputcsv($handle, [
                $idx + 1,
                $product->elecweb_sku,
                $product->mpn,
                $product->brand?->name ?? '',
                $product->name,
                $item->customer_reference,
                $line['quantity'],
                $p['unit_price_excl_vat'],
                $p['line_subtotal'],
                $p['line_discount'],
                $p['vat_rate'],
                $p['line_vat'],
                $p['line_total'],
            ]);
        }

        fputcsv($handle, []);
        fputcsv($handle, ['Subtotal', $eval['totals']['subtotal']]);
        fputcsv($handle, ['Discount', $eval['totals']['discount']]);
        fputcsv($handle, ['VAT', $eval['totals']['vat']]);
        fputcsv($handle, ['Estimated Total (VND)', $eval['totals']['total']]);

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Render a genuine PDF binary via PdfService (Dompdf, Unicode VI, no remote assets).
     */
    public function exportPdf(Cart $cart, ?User $user = null): string
    {
        $eval = $this->evaluateCart($cart, [], $user);
        $rowsHtml = '';
        foreach ($eval['lines'] as $idx => $line) {
            /** @var Product $product */
            $product = $line['product'];
            /** @var CartItem $item */
            $item = $line['cart_item'];
            $p = $line['pricing'];

            $rowsHtml .= '<tr>'
                .'<td>'.($idx + 1).'</td>'
                .'<td>'.e($product->elecweb_sku).'</td>'
                .'<td>'.e($product->mpn).'</td>'
                .'<td>'.e($item->customer_reference ?: '-').'</td>'
                .'<td style="text-align:right">'.(int) $line['quantity'].'</td>'
                .'<td style="text-align:right">'.e($p['unit_price_excl_vat']).'</td>'
                .'<td style="text-align:right">'.e($p['line_subtotal']).'</td>'
                .'<td style="text-align:right">'.e($p['line_vat']).'</td>'
                .'<td style="text-align:right">'.e($p['line_total']).'</td>'
                .'</tr>';
        }

        $html = '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><style>'
            .'body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#1A202C;}'
            .'h1{color:#003366;font-size:15px;margin:0 0 4px;}'
            .'.note{background:#FEF3C7;border:1px solid #B45309;padding:6px 8px;margin:8px 0;font-size:9.5px;}'
            .'table{width:100%;border-collapse:collapse;margin-top:10px;}'
            .'th,td{border:1px solid #D0D7DE;padding:5px 6px;}'
            .'th{background:#F4F6F9;color:#003366;text-align:left;}'
            .'.totals{margin-top:12px;width:45%;margin-left:auto;}'
            .'</style></head><body>'
            .'<h1>ElecWeb HUIT — Báo giá Giỏ hàng Kỹ thuật</h1>'
            .'<div>Ngày xuất: '.now()->format('d/m/Y H:i').' | Tiền tệ: VND</div>'
            .'<div class="note">[QUOTATION / NON-TAX INVOICE] Tài liệu báo giá tham khảo từ giỏ hàng, không phải hóa đơn thuế hợp lệ.</div>'
            .'<table><thead><tr><th>#</th><th>ElecWeb SKU</th><th>MPN</th><th>Designator</th><th>SL</th><th>Đơn giá</th><th>Tạm tính</th><th>VAT</th><th>Thành tiền</th></tr></thead>'
            .'<tbody>'.($rowsHtml ?: '<tr><td colspan="9">Giỏ hàng trống</td></tr>').'</tbody></table>'
            .'<table class="totals">'
            .'<tr><td>Tạm tính</td><td style="text-align:right">'.e($eval['totals']['subtotal']).' VND</td></tr>'
            .'<tr><td>Chiết khấu</td><td style="text-align:right">-'.e($eval['totals']['discount']).' VND</td></tr>'
            .'<tr><td>Thuế VAT</td><td style="text-align:right">'.e($eval['totals']['vat']).' VND</td></tr>'
            .'<tr><th>Tổng dự kiến</th><th style="text-align:right">'.e($eval['totals']['total']).' VND</th></tr>'
            .'</table></body></html>';

        return $this->pdfService->render($html);
    }

    private function assertValidProductQuantity(Product $product, int $quantity): void
    {
        if (! $product->isValidOrderQuantity($quantity)) {
            throw ValidationException::withMessages([
                'quantity' => "{$product->mpn}: Số lượng phải >= MOQ ({$product->moq}) và chia hết cho bội số ({$product->order_multiple}).",
            ]);
        }
    }

    private function assertAggregatedStockAvailable(Product $product, int $aggregatedQty): void
    {
        $available = $product->inventoryBalance ? $product->inventoryBalance->available : 0;
        if ($available < $aggregatedQty) {
            throw ValidationException::withMessages([
                'quantity' => "{$product->mpn}: Tổng số lượng đặt ({$aggregatedQty}) vượt tồn kho khả dụng ({$available}).",
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<int>
     */
    private function eligibleLineIndicesForCoupon(Coupon $coupon, array $lines): array
    {
        if ($coupon->applicable_category_id === null) {
            return array_keys($lines);
        }

        $indices = [];
        foreach ($lines as $idx => $line) {
            /** @var Product $p */
            $p = $line['product'];
            if ((int) $p->category_id === (int) $coupon->applicable_category_id
                || (int) ($p->category?->parent_id ?? 0) === (int) $coupon->applicable_category_id) {
                $indices[] = $idx;
            }
        }

        return $indices;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    public function validateCouponEligibility(Coupon $coupon, array $lines, string $subtotal, ?User $user): void
    {
        if (! $coupon->is_active) {
            throw ValidationException::withMessages(['code' => 'Mã giảm giá hiện không hoạt động.']);
        }

        $now = now();
        if ($coupon->starts_at && $now->lt($coupon->starts_at)) {
            throw ValidationException::withMessages(['code' => 'Mã giảm giá chưa đến thời gian áp dụng.']);
        }
        if ($coupon->ends_at && $now->gt($coupon->ends_at)) {
            throw ValidationException::withMessages(['code' => 'Mã giảm giá đã hết hạn.']);
        }
        if ($coupon->usage_limit !== null && (int) $coupon->used_count >= (int) $coupon->usage_limit) {
            throw ValidationException::withMessages(['code' => 'Mã giảm giá đã hết lượt sử dụng.']);
        }
        if ($coupon->per_user_limit !== null) {
            if (! $user) {
                throw ValidationException::withMessages(['code' => 'Vui lòng đăng nhập để sử dụng mã giảm giá này.']);
            }
            $usedByUser = CouponUsage::where('coupon_id', $coupon->id)->where('user_id', $user->id)->count();
            if ($usedByUser >= (int) $coupon->per_user_limit) {
                throw ValidationException::withMessages(['code' => 'Bạn đã dùng hết số lượt cho phép của mã giảm giá này.']);
            }
        }
        if ($coupon->eligible_account_type !== 'all') {
            if (! $user || $user->account_type !== $coupon->eligible_account_type) {
                throw ValidationException::withMessages(['code' => 'Mã giảm giá chỉ áp dụng cho nhóm tài khoản '.$coupon->eligible_account_type.'.']);
            }
            if ($coupon->eligible_account_type === 'huit_student' && $user->huit_verified_at === null) {
                throw ValidationException::withMessages(['code' => 'Mã ưu đãi HUIT yêu cầu tài khoản Sinh viên/GV HUIT đã được xác minh.']);
            }
        }
        if (bccomp($subtotal, (string) $coupon->min_order_amount, 2) < 0) {
            throw ValidationException::withMessages([
                'code' => "Đơn hàng chưa đạt mức tối thiểu {$coupon->min_order_amount} VND để dùng mã này.",
            ]);
        }
        if ($coupon->applicable_category_id !== null && $this->eligibleLineIndicesForCoupon($coupon, $lines) === []) {
            throw ValidationException::withMessages(['code' => 'Giỏ hàng không có linh kiện thuộc danh mục áp dụng của mã giảm giá.']);
        }
    }

    private function calculateCouponDiscountAmount(Coupon $coupon, string $eligibleBase): string
    {
        if (bccomp($eligibleBase, '0.00', 2) <= 0) {
            return '0.00';
        }

        if ($coupon->discount_type === 'percent') {
            $raw = bcmul($eligibleBase, bcdiv((string) $coupon->discount_value, '100', 6), 6);
            $discount = Product::roundDecimalHalfUp($raw, 2);
        } else {
            $discount = Product::roundDecimalHalfUp((string) $coupon->discount_value, 2);
        }

        if ($coupon->max_discount_amount !== null && bccomp($discount, (string) $coupon->max_discount_amount, 2) > 0) {
            $discount = Product::roundDecimalHalfUp((string) $coupon->max_discount_amount, 2);
        }

        if (bccomp($discount, $eligibleBase, 2) > 0) {
            $discount = $eligibleBase;
        }

        return $discount;
    }

    /**
     * Proportionally distribute a discount across eligible lines using exact DECIMAL arithmetic,
     * absorbing any 0.01 rounding remainder on the last eligible line so line sums reconcile cleanly.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  list<int>  $eligibleIndices
     */
    private function allocateDiscountToLines(array &$lines, array $eligibleIndices, string $totalDiscount): void
    {
        if ($eligibleIndices === [] || bccomp($totalDiscount, '0.00', 2) <= 0) {
            return;
        }

        $remainingPool = '0.00';
        foreach ($eligibleIndices as $idx) {
            $avail = bcsub((string) $lines[$idx]['pricing']['line_subtotal'], (string) $lines[$idx]['pricing']['line_discount'], 2);
            if (bccomp($avail, '0.00', 2) > 0) {
                $remainingPool = bcadd($remainingPool, $avail, 2);
            }
        }

        if (bccomp($remainingPool, '0.00', 2) <= 0) {
            return;
        }

        $cappedDiscount = bccomp($totalDiscount, $remainingPool, 2) > 0 ? $remainingPool : $totalDiscount;
        $allocatedSoFar = '0.00';
        $lastPos = count($eligibleIndices) - 1;

        foreach ($eligibleIndices as $pos => $idx) {
            $avail = bcsub((string) $lines[$idx]['pricing']['line_subtotal'], (string) $lines[$idx]['pricing']['line_discount'], 2);
            if (bccomp($avail, '0.00', 2) <= 0) {
                continue;
            }

            if ($pos === $lastPos) {
                $share = bcsub($cappedDiscount, $allocatedSoFar, 2);
            } else {
                $ratio = bcdiv($avail, $remainingPool, 10);
                $share = Product::roundDecimalHalfUp(bcmul($cappedDiscount, $ratio, 6), 2);
            }

            if (bccomp($share, $avail, 2) > 0) {
                $share = $avail;
            }
            if (bccomp($share, '0.00', 2) < 0) {
                $share = '0.00';
            }

            $lines[$idx]['pricing']['line_discount'] = bcadd((string) $lines[$idx]['pricing']['line_discount'], $share, 2);
            $allocatedSoFar = bcadd($allocatedSoFar, $share, 2);
        }
    }
}
