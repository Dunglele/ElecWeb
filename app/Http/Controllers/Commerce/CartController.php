<?php

namespace App\Http\Controllers\Commerce;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Services\Cart\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
    ) {}

    public function show(Request $request): View
    {
        $cart = $this->resolveRequestCart($request, true);
        $eval = $this->cartService->evaluateCart($cart, [], $request->user());

        return view('storefront.cart', [
            'cart' => $cart,
            'items' => $eval['items'],
            'totals' => $eval['totals'],
            'warnings' => $eval['warnings'],
        ]);
    }

    public function addItem(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:products,id', 'required_without:sku'],
            'sku' => ['nullable', 'string', 'max:120', 'required_without:product_id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'customer_reference' => ['nullable', 'string', 'max:120'],
        ]);

        $cart = $this->resolveRequestCart($request, true);

        if (! empty($validated['product_id'])) {
            $product = Product::where('is_active', true)->findOrFail((int) $validated['product_id']);
            $this->cartService->addItem(
                $cart,
                $product,
                (int) $validated['quantity'],
                (string) ($validated['customer_reference'] ?? '')
            );
        } else {
            $this->cartService->addBySkuOrMpn(
                $cart,
                (string) $validated['sku'],
                (int) $validated['quantity'],
                (string) ($validated['customer_reference'] ?? '')
            );
        }

        return redirect('/cart')->with('status', 'Đã thêm linh kiện vào giỏ hàng.');
    }

    public function updateItem(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'customer_reference' => ['nullable', 'string', 'max:120'],
        ]);

        $cart = $this->cartService->resolveCart($request->user(), $request->session()->getId(), true);
        $item = CartItem::findOrFail($id);

        $this->cartService->updateItem(
            $cart,
            $item,
            (int) $validated['quantity'],
            array_key_exists('customer_reference', $validated) ? (string) ($validated['customer_reference'] ?? '') : null
        );

        return redirect('/cart')->with('status', 'Đã cập nhật dòng giỏ hàng.');
    }

    public function destroyItem(Request $request, int $id): RedirectResponse
    {
        $cart = $this->cartService->resolveCart($request->user(), $request->session()->getId(), false);
        if ($cart) {
            $item = CartItem::where('cart_id', $cart->id)->findOrFail($id);
            $item->delete();
        }

        return redirect('/cart')->with('status', 'Đã xóa linh kiện khỏi giỏ hàng.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $cart = $this->cartService->resolveCart($request->user(), $request->session()->getId(), false);
        if ($cart) {
            $cart->items()->delete();
            $cart->update(['coupon_code' => null]);
        }

        return redirect('/cart')->with('status', 'Đã xóa toàn bộ giỏ hàng.');
    }

    public function applyCoupon(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64'],
        ]);

        $cart = $this->cartService->resolveCart($request->user(), $request->session()->getId(), true);
        $coupon = $this->cartService->applyCoupon($cart, (string) $validated['code'], $request->user());

        return redirect('/cart')->with('status', "Đã áp dụng mã giảm giá {$coupon->code}.");
    }

    public function saveBom(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return redirect('/login?redirect=/cart')->with('status', 'Vui lòng đăng nhập để lưu giỏ hàng thành danh sách BOM.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
        ]);

        $cart = $this->cartService->resolveCart($user, $request->session()->getId(), false);
        if (! $cart) {
            return redirect('/cart')->withErrors(['cart' => 'Giỏ hàng đang trống.']);
        }

        $bom = $this->cartService->saveAsMinimalBom($cart, $user, (string) $validated['name']);

        return redirect('/cart')->with('status', "Đã lưu giỏ hàng thành BOM '{$bom->name}' ({$bom->items->count()} dòng linh kiện).");
    }

    public function export(Request $request): Response
    {
        $format = strtolower((string) $request->query('format', 'csv'));
        $cart = $this->cartService->resolveCart($request->user(), $request->session()->getId(), true);

        if ($format === 'pdf') {
            $pdfBytes = $this->cartService->exportPdf($cart, $request->user());

            return response($pdfBytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="elecweb-huit-quote-'.now()->format('Ymd-His').'.pdf"',
            ]);
        }

        $csv = $this->cartService->exportCsv($cart, $request->user());

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="elecweb-huit-quote-'.now()->format('Ymd-His').'.csv"',
        ]);
    }

    private function resolveRequestCart(Request $request, bool $createIfMissing): ?Cart
    {
        $guestCartId = $request->session()->get('elecweb.guest_cart_id');
        $cart = $this->cartService->resolveCart(
            $request->user(),
            $request->session()->getId(),
            $createIfMissing,
            is_numeric($guestCartId) ? (int) $guestCartId : null
        );

        if ($cart && $request->user() === null) {
            $request->session()->put('elecweb.guest_cart_id', $cart->id);
        }

        return $cart;
    }
}
