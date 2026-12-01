<?php

namespace App\Http\Controllers\Commerce;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderConfirmationController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function show(Request $request, string $code): View
    {
        $order = $this->findAuthorizedOrder($request, $code);
        $payment = $order->payments->sortByDesc('id')->first();
        $paymentData = ($payment && is_array($payment->raw_request_json)) ? $payment->raw_request_json : [];
        $isMock = (bool) ($payment?->is_mock ?? false);

        return view('storefront.order-confirmation', [
            'order' => $order,
            'payment' => $payment,
            'paymentData' => $paymentData,
            'isMock' => $isMock,
        ]);
    }

    public function status(Request $request, string $code): JsonResponse
    {
        $order = $this->findAuthorizedOrder($request, $code);
        $latestPayment = $order->payments->sortByDesc('id')->first();

        return response()->json([
            'order_code' => $order->order_code,
            'order_status' => is_object($order->status) ? $order->status->value : (string) $order->status,
            'payment_status' => $latestPayment && is_object($latestPayment->status)
                ? $latestPayment->status->value
                : (string) $order->payment_status,
            'paid_at' => $order->paid_at?->toIso8601String(),
        ]);
    }

    public function retryPayment(Request $request, string $code): RedirectResponse
    {
        $order = $this->findAuthorizedOrder($request, $code);
        $validated = $request->validate([
            'payment_method' => ['required', 'in:vietqr,vnpay,momo'],
        ]);

        $status = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
        if ($status !== OrderStatus::PendingPayment) {
            return redirect('/order-confirmation/'.rawurlencode($order->order_code))
                ->withErrors(['payment_method' => 'Chỉ đơn hàng đang chờ thanh toán (pending_payment) mới có thể thử thanh toán lại.']);
        }

        if ($order->payment_expires_at !== null && $order->payment_expires_at->isPast()) {
            return redirect('/order-confirmation/'.rawurlencode($order->order_code))
                ->withErrors(['payment_method' => 'Đơn hàng đã quá thời hạn thanh toán; vui lòng tạo đơn hàng mới.']);
        }

        $order->forceFill([
            'payment_method' => $validated['payment_method'],
            'payment_status' => 'pending',
        ])->save();

        $this->paymentService->initiatePayment($order, (string) $validated['payment_method']);

        return redirect('/order-confirmation/'.rawurlencode($order->order_code))
            ->with('status', 'Đã khởi tạo lại phiên thanh toán mới.');
    }

    private function findAuthorizedOrder(Request $request, string $code): Order
    {
        $order = Order::with(['items', 'payments', 'statusHistory'])
            ->where('order_code', $code)
            ->firstOrFail();

        $user = $request->user();
        $accessible = (array) $request->session()->get('elecweb.accessible_orders', []);

        $isOwner = $user !== null && $order->user_id !== null && (int) $user->id === (int) $order->user_id;
        // Session-based order access is strictly limited to guest orders (order.user_id IS NULL) to prevent cross-user leakage on shared devices.
        $isSessionOwner = $order->user_id === null && in_array($order->order_code, $accessible, true);
        $isAdmin = $user !== null && $user->isAdmin() && $user->hasPermission('orders.view');

        if (! $isOwner && ! $isSessionOwner && ! $isAdmin) {
            abort(403, 'Bạn không có quyền xem đơn hàng này.');
        }

        return $order;
    }
}
