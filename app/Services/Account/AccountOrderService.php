<?php

namespace App\Services\Account;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Cart\CartService;
use App\Services\Documents\PdfService;
use App\Services\Orders\OrderTransitionService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AccountOrderService
{
    public function __construct(
        private readonly OrderTransitionService $orderTransitionService,
        private readonly CartService $cartService,
        private readonly PdfService $pdfService,
    ) {}

    /**
     * Reorder available active items from a user's past order via Core CartService.
     * Core CartService enforces MOQ/multiple and aggregate SKU stock across existing cart lines
     * without ever overwriting or lowering existing cart quantities.
     *
     * @return array{added: int, skipped: int}
     */
    public function reorder(Order $order, User $user, string $sessionId = ''): array
    {
        if ((int) $order->user_id !== (int) $user->id) {
            throw new InvalidArgumentException('Bạn không có quyền mua lại đơn hàng này.');
        }

        $order->loadMissing(['items.product.brand', 'items.product.inventoryBalance', 'items.product.priceTiers']);
        $cart = $this->cartService->resolveCart($user, $sessionId ?: Str::random(40), true);

        $added = 0;
        $skipped = 0;

        foreach ($order->items as $orderItem) {
            $product = $orderItem->product;
            if ($product === null || ! $product->is_active || $product->lifecycle_status === 'draft' || ! ($product->brand?->is_active ?? false)) {
                $skipped++;

                continue;
            }

            $qty = $this->alignQuantityToMoqAndMultiple($product, max(1, (int) $orderItem->quantity));

            try {
                $this->cartService->addItem($cart, $product, $qty, (string) ($orderItem->customer_reference ?? ''));
                $added++;
            } catch (ValidationException) {
                $skipped++;
            }
        }

        return ['added' => $added, 'skipped' => $skipped];
    }

    /**
     * Cancel an order before stock dispatch strictly via Core OrderTransitionService::cancelOrder
     * (which atomically releases undispatched stock reservations AND PO credit holds).
     * Refuses silent self-cancel on already-paid orders (requires refund workflow).
     */
    public function cancelBeforeDispatch(Order $order, User $user): Order
    {
        if ((int) $order->user_id !== (int) $user->id) {
            throw new InvalidArgumentException('Bạn không có quyền hủy đơn hàng này.');
        }

        if ($order->stock_dispatched_at !== null || ! $order->status->allowsReservationRelease()) {
            throw new InvalidArgumentException('Đơn hàng đã xuất kho hoặc ở trạng thái không thể hủy.');
        }

        if ((string) $order->payment_status === 'paid') {
            throw new InvalidArgumentException('Đơn hàng đã thanh toán không thể tự hủy trực tiếp; vui lòng liên hệ CSKH để xử lý hủy kèm hoàn tiền.');
        }

        try {
            return $this->orderTransitionService->cancelOrder(
                order: $order,
                actor: $user,
                reason: 'Khách hàng hủy đơn hàng trước khi xuất kho',
                actorType: 'customer',
            );
        } catch (ValidationException $e) {
            throw new InvalidArgumentException((string) collect($e->errors())->flatten()->first());
        }
    }

    /**
     * Render a genuine Unicode Vietnamese order summary / simulated VAT invoice PDF via Core PdfService.
     */
    public function renderInvoicePdf(Order $order): string
    {
        $order->loadMissing('items');
        $headerNotice = $order->vat_invoice_is_mock
            ? '[MOCK SIMULATION — KHÔNG PHẢI HÓA ĐƠN THUẾ ĐIỆN TỬ HỢP LỆ]'
            : '[BẢN SAO HÓA ĐƠN VAT — ELECWEB HUIT]';

        $rowsHtml = '';
        foreach ($order->items as $idx => $item) {
            $rowsHtml .= '<tr>'
                .'<td>'.($idx + 1).'</td>'
                .'<td>'.e((string) $item->sku_snapshot).'</td>'
                .'<td>'.e((string) $item->mpn_snapshot).'</td>'
                .'<td>'.e((string) ($item->customer_reference ?: '—')).'</td>'
                .'<td style="text-align:right">'.(int) $item->quantity.'</td>'
                .'<td style="text-align:right">'.e(number_format((float) $item->unit_price_snapshot, 0, ',', '.')).' ₫</td>'
                .'<td style="text-align:right">'.e(number_format((float) $item->line_total, 0, ',', '.')).' ₫</td>'
                .'</tr>';
        }

        $html = '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><style>'
            .'body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#1A202C;}'
            .'h1{color:#003366;font-size:15px;margin:0 0 4px;}'
            .'.note{background:#FEF3C7;border:1px solid #B45309;padding:6px 8px;margin:8px 0;font-size:9.5px;}'
            .'table{width:100%;border-collapse:collapse;margin-top:8px;}'
            .'th,td{border:1px solid #D0D7DE;padding:5px 6px;}'
            .'th{background:#F4F6F9;color:#003366;text-align:left;}'
            .'.totals{margin-top:12px;width:45%;margin-left:auto;}'
            .'</style></head><body>'
            .'<h1>ElecWeb HUIT — Phiếu Xác nhận &amp; Hóa đơn Đơn hàng '.e((string) $order->order_code).'</h1>'
            .'<div>Trạng thái: '.e($order->status->value).' | Thanh toán: '.e((string) $order->payment_method).' ('.e((string) $order->payment_status).')</div>'
            .'<div class="note">'.e($headerNotice).'</div>'
            .'<table><thead><tr><th>#</th><th>SKU</th><th>MPN</th><th>Designator</th><th style="text-align:right">SL</th><th style="text-align:right">Đơn giá</th><th style="text-align:right">Thành tiền</th></tr></thead>'
            .'<tbody>'.($rowsHtml ?: '<tr><td colspan="7">Không có dòng linh kiện.</td></tr>').'</tbody></table>'
            .'<table class="totals">'
            .'<tr><td>Tạm tính</td><td style="text-align:right">'.e(number_format((float) $order->subtotal_amount, 0, ',', '.')).' ₫</td></tr>'
            .'<tr><td>VAT</td><td style="text-align:right">'.e(number_format((float) $order->vat_amount, 0, ',', '.')).' ₫</td></tr>'
            .'<tr><td>Phí vận chuyển</td><td style="text-align:right">'.e(number_format((float) $order->shipping_fee, 0, ',', '.')).' ₫</td></tr>'
            .'<tr><th>Tổng cộng</th><th style="text-align:right">'.e(number_format((float) $order->grand_total, 0, ',', '.')).' ₫</th></tr>'
            .'</table></body></html>';

        return $this->pdfService->render($html, 'A4', 'portrait');
    }

    private function alignQuantityToMoqAndMultiple(Product $product, int $desiredQty): int
    {
        $moq = max(1, (int) ($product->moq ?? 1));
        $multiple = max(1, (int) ($product->order_multiple ?? 1));
        $qty = max($moq, $desiredQty);
        $remainder = $qty % $multiple;
        if ($remainder !== 0) {
            $qty += ($multiple - $remainder);
        }

        return $qty;
    }
}
