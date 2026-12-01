<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Audit\AuditLogger;
use App\Services\Checkout\PoCreditService;
use App\Services\Documents\PdfService;
use App\Services\Inventory\InsufficientStockException;
use App\Services\Orders\OrderTransitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminOrderController extends Controller
{
    public function __construct(
        private readonly OrderTransitionService $transitionService,
        private readonly PoCreditService $poCreditService,
        private readonly PdfService $pdfService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $paymentStatus = trim((string) $request->query('payment_status', ''));

        $orders = Order::query()
            ->with(['user'])
            ->when($q !== '', function ($query) use ($q): void {
                $query->where(function ($sub) use ($q): void {
                    $sub->where('order_code', 'like', "%{$q}%")
                        ->orWhere('guest_email', 'like', "%{$q}%")
                        ->orWhere('guest_name', 'like', "%{$q}%")
                        ->orWhere('guest_phone', 'like', "%{$q}%")
                        ->orWhereHas('items', fn ($iq) => $iq->where('mpn_snapshot', 'like', "%{$q}%")->orWhere('sku_snapshot', 'like', "%{$q}%"));
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($paymentStatus !== '', fn ($query) => $query->where('payment_status', $paymentStatus))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
        ]);
    }

    public function show(int $id): View
    {
        $order = Order::with(['items', 'statusHistory', 'payments', 'reservations', 'user'])
            ->findOrFail($id);

        $status = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
        $allowedTransitions = array_map(
            fn (OrderStatus $s): string => $s->value,
            array_values(array_filter(
                $status->allowedTransitions(),
                function (OrderStatus $next) use ($status, $order): bool {
                    if ($status === OrderStatus::Packed && $next === OrderStatus::Delivered && $order->requiresExternalTrackingNumber()) {
                        return false;
                    }
                    // Financial transitions must go through dedicated PO/Payment/RMA actions, not generic transition.
                    if ($status === OrderStatus::PendingPoApproval && $next === OrderStatus::Confirmed) {
                        return false;
                    }
                    if ($status === OrderStatus::PendingPayment && $next === OrderStatus::Confirmed) {
                        return false;
                    }
                    if ($next === OrderStatus::Refunded) {
                        return false;
                    }

                    return true;
                }
            ))
        );

        return view('admin.orders.show', [
            'order' => $order,
            'allowedTransitions' => $allowedTransitions,
        ]);
    }

    public function transition(Request $request, int $id): RedirectResponse
    {
        $order = Order::findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'string'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'carrier_name' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $target = OrderStatus::tryFrom((string) $validated['status']);
        if ($target === null) {
            return back()->withErrors(['status' => 'Trạng thái đơn hàng không hợp lệ.']);
        }

        try {
            $this->transitionService->transition(
                order: $order,
                targetStatus: $target,
                actor: $request->user(),
                trackingNumber: $validated['tracking_number'] ?? null,
                note: $validated['note'] ?? null,
                actorType: 'admin',
                carrierName: $validated['carrier_name'] ?? null,
            );
        } catch (InsufficientStockException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return redirect("/admin/orders/{$order->id}")->with('status', "Đã chuyển trạng thái đơn {$order->order_code} sang {$target->value}.");
    }

    public function pickingList(int $id): Response
    {
        $order = Order::with('items')->findOrFail($id);
        $rows = '';
        foreach ($order->items as $idx => $item) {
            $rows .= '<tr>'
                .'<td>'.($idx + 1).'</td>'
                .'<td><strong>'.e($item->bin_location_snapshot ?: '—').'</strong></td>'
                .'<td>'.e($item->sku_snapshot).'</td>'
                .'<td>'.e($item->mpn_snapshot).'</td>'
                .'<td>'.e($item->customer_reference ?: '—').'</td>'
                .'<td style="text-align:right"><strong>'.(int) $item->quantity.'</strong></td>'
                .'</tr>';
        }

        $html = '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><title>Picking List '.e($order->order_code).'</title>'
            .'<style>body{font-family:Inter,sans-serif;font-size:13px;padding:24px;color:#1A202C;}'
            .'h1{color:#003366;margin:0 0 8px;}table{width:100%;border-collapse:collapse;margin-top:16px;}'
            .'th,td{border:1px solid #D0D7DE;padding:8px;}th{background:#F4F6F9;text-align:left;}</style></head><body>'
            .'<h1>ElecWeb HUIT — Phiếu Nhặt Hàng (Picking List)</h1>'
            .'<div>Mã đơn: <strong>'.e($order->order_code).'</strong> | Vận chuyển: '.e($order->shipping_method).' | ESD: '.($order->esd_packaging ? 'CÓ' : 'Không').'</div>'
            .'<table><thead><tr><th>#</th><th>Vị trí kệ (Bin)</th><th>ElecWeb SKU</th><th>MPN</th><th>Designator</th><th>Số lượng</th></tr></thead>'
            .'<tbody>'.$rows.'</tbody></table></body></html>';

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function approvePo(Request $request, int $id): RedirectResponse
    {
        $order = Order::findOrFail($id);
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $this->poCreditService->approvePoOrder($order, $request->user(), $validated['note'] ?? null);

        return redirect("/admin/orders/{$order->id}")->with('status', "Đã duyệt đơn PO {$order->order_code}.");
    }

    public function rejectPo(Request $request, int $id): RedirectResponse
    {
        $order = Order::findOrFail($id);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $this->poCreditService->rejectPoOrder($order, $request->user(), (string) $validated['reason']);

        return redirect("/admin/orders/{$order->id}")->with('status', "Đã từ chối đơn PO {$order->order_code} và giải phóng kho + công nợ.");
    }

    public function settlePo(Request $request, int $id): RedirectResponse
    {
        $order = Order::findOrFail($id);
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->poCreditService->settlePoOrder($order, $request->user(), (string) $validated['amount'], $validated['note'] ?? null);

        return redirect("/admin/orders/{$order->id}")->with('status', "Đã ghi nhận tất toán công nợ PO cho đơn {$order->order_code}.");
    }

    public function downloadVatInvoice(int $id): Response|StreamedResponse
    {
        $order = Order::with('items')->findOrFail($id);

        if ($order->vat_invoice_path && Storage::disk('local')->exists($order->vat_invoice_path)) {
            return Storage::disk('local')->download(
                $order->vat_invoice_path,
                'vat-invoice-'.$order->order_code.'.pdf',
                ['Content-Type' => 'application/pdf']
            );
        }

        $vatProfile = is_array($order->vat_profile_snapshot_json) ? $order->vat_profile_snapshot_json : [];
        $rowsHtml = '';
        foreach ($order->items as $idx => $item) {
            $rowsHtml .= '<tr>'
                .'<td>'.($idx + 1).'</td>'
                .'<td>'.e($item->sku_snapshot).'</td>'
                .'<td>'.e($item->mpn_snapshot).'</td>'
                .'<td style="text-align:right">'.(int) $item->quantity.'</td>'
                .'<td style="text-align:right">'.e((string) $item->unit_price_snapshot).'</td>'
                .'<td style="text-align:right">'.e((string) $item->vat_amount_snapshot).'</td>'
                .'<td style="text-align:right">'.e((string) $item->line_total).'</td>'
                .'</tr>';
        }

        $html = '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><style>'
            .'body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#1A202C;}'
            .'h1{color:#003366;font-size:15px;margin:0 0 6px;}'
            .'.warn{background:#FEF3C7;border:1px solid #B45309;padding:6px 8px;margin:8px 0;font-size:9.5px;font-weight:bold;}'
            .'table{width:100%;border-collapse:collapse;margin-top:10px;}'
            .'th,td{border:1px solid #D0D7DE;padding:5px 6px;}th{background:#F4F6F9;text-align:left;}'
            .'</style></head><body>'
            .'<h1>ElecWeb HUIT — Chứng từ Hóa đơn VAT (Mô phỏng)</h1>'
            .'<div class="warn">[MOCK / NON-TAX INVOICE] Bản mô phỏng chứng từ VAT, chưa kết nối nhà cung cấp hóa đơn điện tử thuế; không có giá trị kê khai thuế.</div>'
            .'<div>Mã đơn: <strong>'.e($order->order_code).'</strong> | Ngày tạo: '.optional($order->created_at)->format('d/m/Y H:i').'</div>'
            .'<div>Đơn vị: '.e((string) ($vatProfile['company_name'] ?? $order->guest_name ?? '—')).' | MST: '.e((string) ($vatProfile['tax_code'] ?? '—')).'</div>'
            .'<table><thead><tr><th>#</th><th>SKU</th><th>MPN</th><th>SL</th><th>Đơn giá</th><th>VAT</th><th>Thành tiền</th></tr></thead>'
            .'<tbody>'.$rowsHtml.'</tbody></table>'
            .'<p style="text-align:right;margin-top:10px;"><strong>Tổng thanh toán: '.e((string) $order->grand_total).' '.e($order->currency).'</strong></p>'
            .'</body></html>';

        return $this->pdfService->download($html, 'mock-vat-invoice-'.$order->order_code.'.pdf');
    }

    public function uploadVatInvoice(Request $request, int $id): RedirectResponse
    {
        $order = Order::findOrFail($id);
        $request->validate([
            'vat_invoice_pdf' => ['required', 'file', 'mimes:pdf', 'max:5120'],
            'is_official_tax_invoice' => ['nullable', 'boolean'],
        ]);

        $path = $request->file('vat_invoice_pdf')->store("vat_invoices/{$order->id}", 'local');
        $isOfficial = (bool) $request->boolean('is_official_tax_invoice', false);

        $order->forceFill([
            'vat_invoice_path' => $path,
            'vat_invoice_is_mock' => ! $isOfficial,
        ])->save();

        $this->auditLogger->log('order.vat_invoice_uploaded', 'orders', $request->user(), Order::class, $order->id, null, [
            'vat_invoice_path' => $path,
            'vat_invoice_is_mock' => ! $isOfficial,
        ], $request);

        return redirect("/admin/orders/{$order->id}")->with('status', "Đã tải lên file hóa đơn VAT PDF (lưu riêng tư) cho đơn {$order->order_code}.");
    }
}
