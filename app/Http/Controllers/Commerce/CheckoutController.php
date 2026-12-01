<?php

namespace App\Http\Controllers\Commerce;

use App\Http\Controllers\Controller;
use App\Models\Rfq;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use App\Services\Checkout\IdempotencyConflictException;
use App\Services\Inventory\InsufficientStockException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkoutService,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($request->boolean('cancel_rfq')) {
            $request->session()->forget('checkout.rfq_draft');

            return redirect('/checkout?step=1');
        }

        $user = $request->user();
        $checkout = (array) $request->session()->get('elecweb.checkout', []);
        $rfqDraft = $request->session()->get('checkout.rfq_draft');

        $items = collect();
        $totals = [];
        $activeRfq = null;

        // Server-trusted RFQ checkout mode: reads ONLY rfq_id from session draft and recomputes
        // all prices from server DB (`rfq_items.quoted_unit_price`), NEVER trusting session/client prices.
        if (is_array($rfqDraft) && ! empty($rfqDraft['rfq_id'])) {
            if (! $user) {
                $request->session()->forget('checkout.rfq_draft');

                return redirect('/login?redirect=/checkout');
            }

            $rfq = Rfq::find((int) $rfqDraft['rfq_id']);
            if (! $rfq) {
                $request->session()->forget('checkout.rfq_draft');

                return redirect('/account/quotes')->withErrors(['rfq' => 'Báo giá RFQ không tồn tại hoặc đã bị xóa.']);
            }

            try {
                $rfqEval = $this->checkoutService->evaluateApprovedRfq($rfq, $user, $checkout);
                $activeRfq = $rfqEval['rfq'];
                $items = $rfqEval['items'];
                $totals = $rfqEval['totals'];
            } catch (ValidationException $e) {
                $request->session()->forget('checkout.rfq_draft');

                return redirect('/account/quotes')->withErrors($e->errors());
            }
        } else {
            $guestCartId = $request->session()->get('elecweb.guest_cart_id');
            $cart = $this->cartService->resolveCart($user, $request->session()->getId(), true, is_numeric($guestCartId) ? (int) $guestCartId : null);
            $eval = $this->cartService->evaluateCart($cart, $checkout, $user);

            if ($eval['items']->isEmpty()) {
                return redirect('/cart')->withErrors(['cart' => 'Giỏ hàng của bạn đang trống.']);
            }

            $items = $eval['items'];
            $totals = $eval['totals'];
        }

        $step = (int) $request->query('step', 1);
        if ($step < 1 || $step > 3) {
            $step = 1;
        }

        if ($step > 1 && empty($checkout['address_name'])) {
            return redirect('/checkout?step=1');
        }
        if ($step > 2 && empty($checkout['shipping_method'])) {
            return redirect('/checkout?step=2');
        }

        $addresses = $user ? $user->addresses()->orderByDesc('is_default')->get() : collect();
        $vatProfiles = $user ? $user->vatProfiles()->orderByDesc('is_default')->get() : collect();

        $idempotencyKey = (string) $request->session()->get('elecweb.checkout_idempotency_key', '');
        if ($idempotencyKey === '') {
            $idempotencyKey = 'chk-'.Str::lower(Str::random(24));
            $request->session()->put('elecweb.checkout_idempotency_key', $idempotencyKey);
        }

        return view('storefront.checkout', [
            'checkout' => $checkout,
            'addresses' => $addresses,
            'vatProfiles' => $vatProfiles,
            'totals' => $totals,
            'items' => $items,
            'step' => $step,
            'idempotencyKey' => $idempotencyKey,
            'paymentOptions' => $this->checkoutService->getPaymentOptions((string) $totals['total'], $user),
            'activeRfq' => $activeRfq,
        ]);
    }

    public function saveDetails(Request $request): RedirectResponse
    {
        $step = (int) $request->input('step', 1);
        $nextStep = (int) $request->input('next_step', min(3, $step + 1));
        $checkout = (array) $request->session()->get('elecweb.checkout', []);

        if ($step === 1) {
            $validated = $request->validate([
                'address_id' => ['nullable', 'integer'],
                'address_name' => ['required', 'string', 'max:150'],
                'address_phone' => ['required', 'string', 'max:32'],
                'address_email' => ['required', 'email', 'max:190'],
                'address_line1' => ['required', 'string', 'max:300'],
                'ward' => ['required', 'string', 'max:120'],
                'district' => ['required', 'string', 'max:120'],
                'province' => ['required', 'string', 'max:120'],
            ]);

            $checkout = array_merge($checkout, $validated);
        } elseif ($step === 2) {
            $validated = $request->validate([
                'shipping_method' => ['required', 'in:huit_pickup,express_hcm,standard_national'],
                'esd_packaging' => ['nullable', 'boolean'],
                'vat_invoice_requested' => ['nullable', 'boolean'],
                'vat_company_name' => ['nullable', 'required_if:vat_invoice_requested,1', 'string', 'max:200'],
                'vat_tax_code' => ['nullable', 'required_if:vat_invoice_requested,1', 'string', 'max:32'],
                'vat_address' => ['nullable', 'required_if:vat_invoice_requested,1', 'string', 'max:350'],
                'vat_email' => ['nullable', 'required_if:vat_invoice_requested,1', 'email', 'max:190'],
            ]);

            $checkout = array_merge($checkout, [
                'shipping_method' => $validated['shipping_method'],
                'esd_packaging' => (bool) ($validated['esd_packaging'] ?? false),
                'vat_invoice_requested' => (bool) ($validated['vat_invoice_requested'] ?? false),
                'vat_company_name' => $validated['vat_company_name'] ?? null,
                'vat_tax_code' => $validated['vat_tax_code'] ?? null,
                'vat_address' => $validated['vat_address'] ?? null,
                'vat_email' => $validated['vat_email'] ?? null,
            ]);
        }

        $request->session()->put('elecweb.checkout', $checkout);
        $request->session()->put('elecweb.checkout_idempotency_key', 'chk-'.Str::lower(Str::random(24)));

        return redirect('/checkout?step='.max(1, min(3, $nextStep)));
    }

    public function placeOrder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:8', 'max:128'],
            'payment_method' => ['required', 'string', 'max:32'],
            'po_number' => ['nullable', 'string', 'max:100'],
            'po_file' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
        ]);

        $checkout = (array) $request->session()->get('elecweb.checkout', []);
        if (empty($checkout['address_name']) || empty($checkout['shipping_method'])) {
            return redirect('/checkout?step=1')->withErrors(['checkout' => 'Vui lòng hoàn tất thông tin giao nhận và vận chuyển trước khi đặt hàng.']);
        }

        $user = $request->user();
        $rfqDraft = $request->session()->get('checkout.rfq_draft');

        try {
            if (is_array($rfqDraft) && ! empty($rfqDraft['rfq_id'])) {
                if (! $user) {
                    $request->session()->forget('checkout.rfq_draft');

                    return redirect('/login?redirect=/checkout');
                }

                $rfq = Rfq::findOrFail((int) $rfqDraft['rfq_id']);
                $result = $this->checkoutService->placeOrderFromApprovedRfq(
                    rfq: $rfq,
                    user: $user,
                    checkoutDetails: $checkout,
                    paymentMethod: (string) $validated['payment_method'],
                    idempotencyKey: (string) $validated['idempotency_key'],
                    poNumber: $validated['po_number'] ?? null,
                    poFile: $request->file('po_file'),
                );
            } else {
                $guestCartId = $request->session()->get('elecweb.guest_cart_id');
                $cart = $this->cartService->resolveCart($user, $request->session()->getId(), true, is_numeric($guestCartId) ? (int) $guestCartId : null);
                $result = $this->checkoutService->placeOrder(
                    cart: $cart,
                    checkoutDetails: $checkout,
                    paymentMethod: (string) $validated['payment_method'],
                    idempotencyKey: (string) $validated['idempotency_key'],
                    user: $user,
                    sessionId: $request->session()->getId(),
                    poNumber: $validated['po_number'] ?? null,
                    poFile: $request->file('po_file'),
                );
            }
        } catch (InsufficientStockException $e) {
            return redirect(is_array($rfqDraft) ? '/account/quotes' : '/cart')->withErrors(['stock' => $e->getMessage()]);
        } catch (IdempotencyConflictException $e) {
            return redirect('/checkout?step=3')->withErrors(['idempotency_key' => $e->getMessage()]);
        }

        $order = $result['order'];
        $accessible = (array) $request->session()->get('elecweb.accessible_orders', []);
        if (! in_array($order->order_code, $accessible, true)) {
            $accessible[] = $order->order_code;
        }
        $request->session()->put('elecweb.accessible_orders', $accessible);
        $request->session()->forget(['elecweb.checkout', 'elecweb.checkout_idempotency_key', 'checkout.rfq_draft']);

        return redirect('/order-confirmation/'.rawurlencode($order->order_code));
    }
}
