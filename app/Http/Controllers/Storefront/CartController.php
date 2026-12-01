<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function __construct(private readonly CartService $carts) {}

    public function index(Request $request)
    {
        return response()->view('storefront.cart', $this->carts->quote($this->carts->current($request)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.config('checkout.max_quantity')],
            'customer_reference' => ['nullable', 'string', 'max:120'],
        ]);
        DB::transaction(function () use ($request, $data): void {
            $cart = $this->carts->current($request, true);
            $product = Product::with(['brand', 'category', 'priceTiers', 'inventoryBalance'])->findOrFail($data['product_id']);
            $reference = trim($data['customer_reference'] ?? '');
            $item = $cart->items()->where('product_id', $product->id)->where('customer_reference', $reference)->first();
            $quantity = ($item?->quantity ?? 0) + (int) $data['quantity'];
            $others = (int) $cart->items()->where('product_id', $product->id)->where('saved_for_later', false)
                ->when($item, fn ($query) => $query->where('id', '!=', $item->id))->sum('quantity');
            $this->carts->assertQuantity($product, $quantity, max(0, ($product->inventoryBalance?->available ?? 0) - $others));
            $cart->items()->updateOrCreate(['product_id' => $product->id, 'customer_reference' => $reference], [
                'quantity' => $quantity,
                'unit_price_cached' => $product->resolveTierPricing($quantity)['unit_price'],
                'saved_for_later' => false,
            ]);
        }, 3);

        return redirect()->route('storefront.cart')->with('success', 'Đã thêm linh kiện vào giỏ hàng.');
    }

    public function update(Request $request, int $item)
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.config('checkout.max_quantity')],
            'customer_reference' => ['nullable', 'string', 'max:120'],
        ]);
        DB::transaction(function () use ($request, $item, $data): void {
            $cart = $this->carts->owned($request)->where('status', 'active')->whereHas('items', fn ($q) => $q->whereKey($item))->lockForUpdate()->firstOrFail();
            $line = $cart->items()->findOrFail($item);
            $product = Product::with(['brand', 'category', 'priceTiers', 'inventoryBalance'])->findOrFail($line->product_id);
            $reference = trim($data['customer_reference'] ?? $line->customer_reference);
            if ($cart->items()->where('product_id', $product->id)->where('customer_reference', $reference)->where('id', '!=', $line->id)->exists()) {
                throw ValidationException::withMessages(['customer_reference' => 'Ký hiệu mạch này đã có trong giỏ hàng.']);
            }
            $others = (int) $cart->items()->where('product_id', $product->id)->where('saved_for_later', false)->where('id', '!=', $line->id)->sum('quantity');
            $this->carts->assertQuantity($product, (int) $data['quantity'], max(0, ($product->inventoryBalance?->available ?? 0) - $others));
            $line->update(['quantity' => $data['quantity'], 'customer_reference' => $reference,
                'unit_price_cached' => $product->resolveTierPricing((int) $data['quantity'])['unit_price']]);
        }, 3);

        return redirect()->route('storefront.cart')->with('success', 'Đã cập nhật giỏ hàng.');
    }

    public function destroy(Request $request, int $item)
    {
        DB::transaction(function () use ($request, $item): void {
            $cart = $this->carts->owned($request)->where('status', 'active')->whereHas('items', fn ($q) => $q->whereKey($item))->lockForUpdate()->firstOrFail();
            $cart->items()->findOrFail($item)->delete();
        }, 3);

        return redirect()->route('storefront.cart')->with('success', 'Đã xóa linh kiện khỏi giỏ hàng.');
    }
}
