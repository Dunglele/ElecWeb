<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function owned(Request $request): Builder
    {
        return Cart::query()->when(
            $request->user(),
            fn ($query) => $query->where('user_id', $request->user()->id),
            fn ($query) => $query->whereNull('user_id')->where('session_id', $request->session()->getId()),
        );
    }

    // Call with $create=true only inside a transaction. Guest creation is serialized
    // by route session blocking; user locking also covers different login sessions.
    public function current(Request $request, bool $create = false): ?Cart
    {
        if ($create && $request->user()) {
            User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
        }

        $query = $this->owned($request)->where('status', 'active')->latest('id');
        $cart = ($create ? $query->lockForUpdate() : $query)->first();

        return $cart ?? ($create ? Cart::create([
            'user_id' => $request->user()?->id,
            'session_id' => $request->user() ? null : $request->session()->getId(),
            'currency' => 'VND',
            'status' => 'active',
        ]) : null);
    }

    public function problem(?Product $product, int $quantity, int $available): ?string
    {
        if (! $product || ! $product->is_active || $product->lifecycle_status === 'draft'
            || ! $product->brand?->is_active || ! $product->category?->is_active || $product->currency !== 'VND') {
            return 'Linh kiện không còn được bán. Vui lòng xóa khỏi giỏ hàng.';
        }
        if ($quantity > config('checkout.max_quantity') || ! $product->isValidOrderQuantity($quantity)) {
            return "{$product->mpn}: số lượng tối thiểu {$product->moq}, theo bội số {$product->order_multiple}.";
        }
        if ($quantity > $available) {
            return "{$product->mpn}: chỉ còn {$available} sản phẩm khả dụng.";
        }

        return null;
    }

    public function assertQuantity(Product $product, int $quantity, int $available): void
    {
        if ($problem = $this->problem($product, $quantity, $available)) {
            throw ValidationException::withMessages(['quantity' => $problem]);
        }
    }

    public function quote(?Cart $cart, bool $lock = false): array
    {
        $items = $cart ? $cart->items()->where('saved_for_later', false)->orderBy('product_id')->orderBy('id')->get() : collect();
        $ids = $items->pluck('product_id')->unique()->sort()->values();
        $productQuery = Product::whereIn('id', $ids)->orderBy('id')->with(['brand', 'category', 'priceTiers']);
        $balanceQuery = InventoryBalance::whereIn('product_id', $ids)->orderBy('product_id');
        $products = ($lock ? $productQuery->lockForUpdate() : $productQuery)->get()->keyBy('id');
        $balances = ($lock ? $balanceQuery->lockForUpdate() : $balanceQuery)->get()->keyBy('product_id');
        $quantities = $items->groupBy('product_id')->map(fn ($rows) => $rows->sum('quantity'));
        $warnings = [];
        $lines = [];
        $subtotal = '0.00';
        $vat = '0.00';

        foreach ($items as $item) {
            $product = $products->get($item->product_id);
            $balance = $balances->get($item->product_id);
            $problem = $this->problem($product, $item->quantity, $balance?->available ?? 0);
            if (! $problem && $quantities[$item->product_id] > ($balance?->available ?? 0)) {
                $problem = "{$product->mpn}: tổng số lượng các dòng vượt tồn kho khả dụng.";
            }
            if ($problem) {
                $warnings[] = $problem;
            }
            $pricing = $product?->calculateLinePricing($item->quantity);
            if ($pricing) {
                if (bccomp($pricing['unit_price_excl_vat'], '0', 4) < 0 || bccomp($pricing['line_vat'], '0', 2) < 0) {
                    $warnings[] = 'Giá sản phẩm không hợp lệ. Vui lòng liên hệ cửa hàng.';
                }
                $subtotal = bcadd($subtotal, $pricing['line_subtotal'], 2);
                $vat = bcadd($vat, $pricing['line_vat'], 2);
            }
            $lines[] = ['item' => $item, 'product' => $product, 'pricing' => $pricing, 'available' => $balance?->available ?? 0];
        }

        $shipping = $items->isEmpty() || bccomp($subtotal, config('checkout.free_shipping_subtotal'), 2) >= 0
            ? '0.00' : config('checkout.shipping_fee');
        $totals = ['subtotal' => $subtotal, 'vat' => $vat, 'shipping' => $shipping, 'total' => bcadd(bcadd($subtotal, $vat, 2), $shipping, 2)];
        if (bccomp($totals['total'], '999999999999.99', 2) > 0) {
            $warnings[] = 'Giá trị đơn hàng vượt giới hạn. Vui lòng giảm số lượng hoặc liên hệ cửa hàng.';
        }
        // Never trust a price or total posted by the browser. Detect changes since review.
        $fingerprint = hash('sha256', json_encode([
            array_map(fn ($line) => [$line['item']->id, $line['item']->quantity, $line['item']->customer_reference, $line['pricing']], $lines),
            $totals,
        ], JSON_THROW_ON_ERROR));

        return compact('items', 'lines', 'totals', 'warnings', 'fingerprint', 'balances');
    }
}
