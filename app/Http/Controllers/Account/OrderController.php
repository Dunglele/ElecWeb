<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Account\AccountOrderService;
use App\Services\Catalog\CatalogQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;

class OrderController extends Controller
{
    public function __construct(
        private readonly AccountOrderService $orderService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $status = is_scalar($request->query('status')) ? trim((string) $request->query('status')) : '';
        $q = is_scalar($request->query('q')) ? trim((string) $request->query('q')) : '';

        $allowedStatuses = [
            'pending_payment',
            'pending_confirmation',
            'pending_po_approval',
            'confirmed',
            'picking',
            'packed',
            'shipped',
            'delivered',
            'completed',
            'cancelled',
            'expired',
            'refunded',
        ];

        $query = Order::query()
            ->where('user_id', $user->id)
            ->latest('id');

        if ($status !== '' && in_array($status, $allowedStatuses, true)) {
            $query->where('status', $status);
        }

        if ($q !== '') {
            $like = '%'.CatalogQueryService::escapeLike($q).'%';
            $query->where(function ($w) use ($like): void {
                $w->where('order_code', 'like', $like)
                    ->orWhereHas('items', function ($items) use ($like): void {
                        $items->where('mpn_snapshot', 'like', $like)
                            ->orWhere('sku_snapshot', 'like', $like);
                    });
            });
        }

        $orders = $query->paginate(25)->withQueryString();

        return view('account.orders.index', [
            'orders' => $orders,
        ]);
    }

    public function show(Request $request, string $code): View
    {
        $order = $this->findOwnedOrder($request, $code);
        $order->load(['items', 'payments', 'statusHistory']);

        return view('account.orders.show', [
            'order' => $order,
        ]);
    }

    public function reorder(Request $request, string $code): RedirectResponse
    {
        $order = $this->findOwnedOrder($request, $code);
        $result = $this->orderService->reorder(
            $order,
            $request->user(),
            $request->hasSession() ? $request->session()->getId() : ''
        );

        return redirect('/cart')->with(
            'status',
            "Đã đưa {$result['added']} linh kiện từ đơn {$order->order_code} vào giỏ hàng (bỏ qua {$result['skipped']} dòng hết hàng/ngừng bán)."
        );
    }

    public function invoice(Request $request, string $code): Response
    {
        $order = $this->findOwnedOrder($request, $code);
        $pdf = $this->orderService->renderInvoicePdf($order);
        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $order->order_code) ?: 'order';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$safeCode.'-invoice.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function cancel(Request $request, string $code): RedirectResponse
    {
        $order = $this->findOwnedOrder($request, $code);

        try {
            $this->orderService->cancelBeforeDispatch($order, $request->user());
        } catch (InvalidArgumentException $e) {
            return redirect('/account/orders/'.rawurlencode((string) $order->order_code))
                ->withErrors(['order' => $e->getMessage()]);
        }

        return redirect('/account/orders/'.rawurlencode((string) $order->order_code))
            ->with('status', "Đã hủy đơn hàng {$order->order_code} và giải phóng giữ chỗ tồn kho.");
    }

    private function findOwnedOrder(Request $request, string $code): Order
    {
        return Order::query()
            ->where('order_code', $code)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
    }
}
