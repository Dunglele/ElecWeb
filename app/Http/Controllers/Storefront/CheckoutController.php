<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function __construct(private readonly CartService $carts, private readonly CheckoutService $checkout) {}

    public function index(Request $request)
    {
        $cart = $this->carts->current($request);
        $quote = $this->carts->quote($cart);
        if ($quote['items']->isEmpty() || $quote['warnings']) {
            return redirect()->route('storefront.cart')->withErrors(['cart' => $quote['warnings'] ?: ['Giỏ hàng đang trống.']]);
        }
        $review = $request->session()->get('checkout_review');
        $review = [
            'cart_id' => $cart->id,
            'token' => ($review['cart_id'] ?? null) === $cart->id && ($review['fingerprint'] ?? null) === $quote['fingerprint']
                ? $review['token'] : (string) Str::uuid(),
            'fingerprint' => $quote['fingerprint'],
        ];
        $request->session()->put('checkout_review', $review);

        return response()->view('storefront.checkout', $quote + ['checkoutToken' => $review['token']])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $details = $request->validate([
            'checkout_token' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9][0-9 ()\-]{7,19}$/'],
            'address' => ['required', 'string', 'max:350'],
            'ward' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'required' => 'Vui lòng nhập :attribute.',
            'email.email' => 'Email không hợp lệ.',
            'phone.regex' => 'Số điện thoại không hợp lệ.',
        ], ['name' => 'họ tên', 'email' => 'email', 'phone' => 'số điện thoại', 'address' => 'địa chỉ', 'ward' => 'phường/xã', 'province' => 'tỉnh/thành phố']);

        $review = $request->session()->get('checkout_review');
        if (! $review || ! hash_equals($review['token'], $details['checkout_token'])) {
            throw ValidationException::withMessages(['cart' => 'Phiên đặt hàng không hợp lệ. Vui lòng mở lại trang đặt hàng.']);
        }
        $cart = $this->carts->owned($request)->findOrFail($review['cart_id']);
        $order = $this->checkout->place($cart, $details, $review);
        $orders = $request->session()->get('checkout_orders', []);
        $orders[] = $order->id;
        $request->session()->put('checkout_orders', array_slice(array_values(array_unique($orders)), -50));

        return redirect()->route('storefront.order', $order->order_code);
    }

    public function show(Request $request, string $code)
    {
        $order = Order::where('order_code', $code)->where(function ($query) use ($request): void {
            $query->whereIn('id', $request->session()->get('checkout_orders', []));
            if ($request->user()) {
                $query->orWhere('user_id', $request->user()->id);
            }
        })->with('items')->firstOrFail();

        return response()->view('storefront.order-confirmation', compact('order'))
            ->header('Cache-Control', 'private, no-store');
    }
}
