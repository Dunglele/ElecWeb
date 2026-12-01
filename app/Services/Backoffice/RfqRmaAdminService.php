<?php

namespace App\Services\Backoffice;

use App\Enums\PaymentStatus;
use App\Enums\RfqStatus;
use App\Enums\RmaStatus;
use App\Mail\RfqQuotationMail;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Rfq;
use App\Models\RfqItem;
use App\Models\Rma;
use App\Models\User;
use App\Services\Documents\PdfService;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

class RfqRmaAdminService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly InventoryService $inventoryService,
        private readonly PdfService $pdfService,
    ) {}

    /**
     * Quote an RFQ with explicit per-item unit prices (strictly validating item ownership),
     * server-computed BCMath total inside `lockForUpdate()`, genuine PDF generation via Core PdfService,
     * and Laravel Mail delivery (`RfqQuotationMail` with PDF attachment — honors `MAIL_MAILER=log` mock or SMTP).
     *
     * @param  array<int|string, string|int|float>  $itemUnitPrices  map of rfq_item_id => unit_price
     */
    public function quoteRfq(
        Rfq $rfq,
        array $itemUnitPrices,
        ?string $validUntil,
        User $actor,
        ?string $fallbackSingleTotal = null,
        ?string $adminNotes = null,
        ?Request $request = null
    ): Rfq {
        $expiry = $validUntil ? Carbon::parse($validUntil)->endOfDay() : now()->addDays(7)->endOfDay();
        if ($expiry->lt(now()->startOfDay())) {
            throw new InvalidArgumentException('Ngày hết hạn hiệu lực báo giá phải từ hôm nay trở về sau.');
        }

        $quotedRfq = DB::transaction(function () use ($rfq, $itemUnitPrices, $expiry, $actor, $fallbackSingleTotal, $adminNotes, $request): Rfq {
            /** @var Rfq $lockedRfq */
            $lockedRfq = Rfq::query()
                ->whereKey($rfq->id)
                ->lockForUpdate()
                ->with(['items.product.brand'])
                ->firstOrFail();

            $oldStatus = $lockedRfq->status->value;
            if (! in_array($lockedRfq->status, [RfqStatus::Submitted, RfqStatus::UnderReview, RfqStatus::Quoted], true)) {
                throw new InvalidArgumentException("Không thể gửi báo giá khi RFQ đang ở trạng thái {$oldStatus}.");
            }

            if ($lockedRfq->items->isEmpty()) {
                throw new InvalidArgumentException('Báo giá không có dòng linh kiện nào để duyệt giá.');
            }

            $ownedItemsById = $lockedRfq->items->keyBy('id');
            $updatedItemPrices = [];

            if ($itemUnitPrices !== []) {
                // Reject any submitted item ID that does not belong to this RFQ
                foreach (array_keys($itemUnitPrices) as $submittedId) {
                    if (! $ownedItemsById->has((int) $submittedId)) {
                        throw new InvalidArgumentException("Dòng linh kiện #{$submittedId} không thuộc báo giá {$lockedRfq->rfq_code}.");
                    }
                }

                // Require explicit non-negative unit price for EVERY line of this RFQ
                foreach ($lockedRfq->items as $item) {
                    $rawPrice = $itemUnitPrices[$item->id] ?? $itemUnitPrices[(string) $item->id] ?? null;
                    if ($rawPrice === null || $rawPrice === '' || ! is_numeric($rawPrice) || bccomp((string) $rawPrice, '0', 4) < 0) {
                        throw new InvalidArgumentException("Vui lòng nhập đơn giá hợp lệ (>= 0) cho dòng {$item->requested_mpn}.");
                    }
                    $updatedItemPrices[(int) $item->id] = Product::roundDecimalHalfUp((string) $rawPrice, 4);
                }
            } elseif ($lockedRfq->items->count() === 1 && $fallbackSingleTotal !== null && is_numeric($fallbackSingleTotal) && bccomp($fallbackSingleTotal, '0', 2) >= 0) {
                /** @var RfqItem $onlyItem */
                $onlyItem = $lockedRfq->items->first();
                $qty = max(1, (int) $onlyItem->requested_qty);
                $totalClean = Product::roundDecimalHalfUp($fallbackSingleTotal, 2);
                $updatedItemPrices[(int) $onlyItem->id] = Product::roundDecimalHalfUp(bcdiv($totalClean, (string) $qty, 6), 4);
            } else {
                throw new InvalidArgumentException('Báo giá có nhiều dòng linh kiện cần nhập đơn giá (quoted_unit_price) riêng cho từng dòng.');
            }

            // Compute authoritative server-side total via BCMath from per-item unit prices
            $serverTotal = '0.00';
            foreach ($lockedRfq->items as $item) {
                $unitPrice = $updatedItemPrices[(int) $item->id];
                $item->update(['quoted_unit_price' => $unitPrice]);
                $lineSubtotal = Product::roundDecimalHalfUp(
                    bcmul($unitPrice, (string) max(1, (int) $item->requested_qty), 6),
                    2
                );
                $serverTotal = bcadd($serverTotal, $lineSubtotal, 2);
            }

            if ($lockedRfq->status === RfqStatus::Submitted) {
                $lockedRfq->update(['status' => RfqStatus::UnderReview]);
            }

            $lockedRfq->update([
                'status' => RfqStatus::Quoted,
                'quoted_total' => $serverTotal,
                'valid_until' => $expiry,
                'quoted_by' => $actor->id,
                'quoted_at' => now(),
                'admin_notes' => $adminNotes !== null && trim($adminNotes) !== '' ? trim($adminNotes) : $lockedRfq->admin_notes,
            ]);

            $this->auditLogger->record(
                $actor,
                'quotes',
                'rfq.quoted',
                Rfq::class,
                (int) $lockedRfq->id,
                ['status' => $oldStatus],
                [
                    'status' => RfqStatus::Quoted->value,
                    'quoted_total' => $serverTotal,
                    'valid_until' => $expiry->toDateTimeString(),
                    'item_unit_prices' => $updatedItemPrices,
                    'mail_driver' => (string) config('mail.default', 'log'),
                ],
                $request
            );

            return $lockedRfq->fresh(['items.product.brand']);
        });

        // Generate real Dompdf quotation PDF & dispatch via configured Laravel Mailer (SMTP or log mock)
        $pdfBinary = $this->renderRfqQuotationPdf($quotedRfq);
        if (filled($quotedRfq->contact_email)) {
            Mail::to((string) $quotedRfq->contact_email)->send(new RfqQuotationMail($quotedRfq, $pdfBinary));
        }

        return $quotedRfq;
    }

    public function renderRfqQuotationPdf(Rfq $rfq): string
    {
        $rfq->loadMissing(['items.product.brand', 'user']);

        $rowsHtml = '';
        foreach ($rfq->items as $idx => $item) {
            $qty = max(1, (int) $item->requested_qty);
            $unit = (string) ($item->quoted_unit_price ?? '0.0000');
            $lineSub = Product::roundDecimalHalfUp(bcmul($unit, (string) $qty, 6), 2);

            $rowsHtml .= '<tr>'
                .'<td>'.($idx + 1).'</td>'
                .'<td>'.e((string) $item->requested_mpn).'</td>'
                .'<td>'.e((string) ($item->product?->elecweb_sku ?? '—')).'</td>'
                .'<td>'.e((string) ($item->product?->brand?->name ?? '—')).'</td>'
                .'<td style="text-align:right">'.$qty.'</td>'
                .'<td style="text-align:right">'.e(number_format((float) $unit, 0, ',', '.')).' ₫</td>'
                .'<td style="text-align:right">'.e(number_format((float) $lineSub, 0, ',', '.')).' ₫</td>'
                .'</tr>';
        }

        $html = '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><style>'
            .'@page{margin:28px 24px;}'
            .'body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#1A202C;}'
            .'h1{color:#003366;font-size:16px;margin:0 0 6px;}'
            .'.meta{margin-bottom:10px;line-height:1.5;}'
            .'table{width:100%;border-collapse:collapse;margin-top:8px;}'
            .'thead{display:table-header-group;}'
            .'tr{page-break-inside:avoid;}'
            .'th,td{border:1px solid #D0D7DE;padding:5px 6px;}'
            .'th{background:#F4F6F9;color:#003366;text-align:left;}'
            .'.total{margin-top:12px;text-align:right;font-size:12px;font-weight:bold;color:#004A85;}'
            .'.notice{margin-top:10px;padding:6px 8px;background:#FEF3C7;border:1px solid #B45309;font-size:9.5px;}'
            .'</style></head><body>'
            .'<h1>ElecWeb HUIT — BÁO GIÁ CHÍNH THỨC (RFQ)</h1>'
            .'<div class="meta">'
            .'<div><strong>Mã báo giá:</strong> '.e((string) $rfq->rfq_code).' | <strong>Trạng thái:</strong> '.e($rfq->status->value).'</div>'
            .'<div><strong>Đơn vị / Khách hàng:</strong> '.e((string) ($rfq->company_or_lab_name ?: ($rfq->user?->name ?? 'Khách hàng'))).' ('.e((string) $rfq->contact_email).')</div>'
            .'<div><strong>Hiệu lực đến:</strong> '.e($rfq->valid_until?->format('d/m/Y') ?? '—').' | <strong>Ngày lập:</strong> '.now()->format('d/m/Y H:i').'</div>'
            .'</div>'
            .'<table><thead><tr>'
            .'<th>#</th><th>MPN yêu cầu</th><th>ElecWeb SKU</th><th>Hãng</th>'
            .'<th style="text-align:right">SL</th><th style="text-align:right">Đơn giá duyệt</th><th style="text-align:right">Thành tiền</th>'
            .'</tr></thead><tbody>'.($rowsHtml ?: '<tr><td colspan="7">Không có dòng linh kiện.</td></tr>').'</tbody></table>'
            .'<div class="total">Tổng cộng (Chưa VAT): '.e(number_format((float) ($rfq->quoted_total ?? 0), 0, ',', '.')).' ₫</div>'
            .'<div class="notice">Báo giá chỉ có hiệu lực đến ngày nêu trên và áp dụng khi xác nhận chuyển đơn hàng qua cổng Checkout ElecWeb HUIT (chưa bao gồm VAT và phí vận chuyển).</div>'
            .'</body></html>';

        return $this->pdfService->render($html, 'A4', 'portrait');
    }

    /**
     * Explicit single-step RMA workflow transition verified strictly INSIDE `lockForUpdate()`.
     * Supports: `under_review`, `approved_awaiting_return`, `item_received`, `inspected`, `rejected`.
     * Final resolution (`resolved_refunded` / `resolved_replaced`) MUST go through `resolveRma()` after `inspected`.
     */
    public function transitionRma(
        Rma $rma,
        string $targetStatus,
        User $actor,
        ?string $adminNotes = null,
        ?Request $request = null
    ): Rma {
        $next = RmaStatus::tryFrom($targetStatus);
        if ($next === null || in_array($next, [RmaStatus::ResolvedRefunded, RmaStatus::ResolvedReplaced], true)) {
            throw new InvalidArgumentException('Trạng thái chuyển tiếp RMA không hợp lệ. Để hoàn tiền/đổi mới sau khi kiểm định, hãy dùng thao tác xử lý kết quả RMA.');
        }

        return DB::transaction(function () use ($rma, $next, $actor, $adminNotes, $request): Rma {
            /** @var Rma $lockedRma */
            $lockedRma = Rma::query()->whereKey($rma->id)->lockForUpdate()->firstOrFail();
            $current = $lockedRma->status;

            if (! $current->canTransitionTo($next)) {
                throw new InvalidArgumentException("Không thể chuyển RMA từ trạng thái '{$current->value}' sang '{$next->value}'.");
            }

            $oldStatus = $current->value;
            $lockedRma->status = $next;
            $lockedRma->reviewed_by = $actor->id;
            $lockedRma->reviewed_at = now();
            if ($next === RmaStatus::Rejected) {
                $lockedRma->resolution_type = 'reject';
                $lockedRma->resolved_at = now();
            }
            if ($adminNotes !== null && trim($adminNotes) !== '') {
                $entry = '['.now()->format('Y-m-d H:i')." {$next->value}] ".trim($adminNotes);
                $lockedRma->admin_notes = trim(($lockedRma->admin_notes ? $lockedRma->admin_notes."\n" : '').$entry);
            }
            $lockedRma->save();

            $this->auditLogger->record(
                $actor,
                'rma',
                'rma.status_transitioned',
                Rma::class,
                (int) $lockedRma->id,
                ['status' => $oldStatus],
                ['status' => $next->value, 'admin_notes' => $adminNotes],
                $request
            );

            return $lockedRma;
        });
    }

    /**
     * Resolve an RMA (`replace` / `refund` / `reject`) strictly verifying status INSIDE `lockForUpdate()`:
     * - `replace` and `refund` REQUIRE current status === `inspected` (NEVER skips receive/inspect chain!).
     * - `refund` computes authoritative BCMath refund_amount and creates an explicit labeled
     *   `PaymentStatus::RefundPending` (`is_mock = true`) manual accounting work record (never fakes live bank disbursement).
     * - `replace` records an explicit labeled replacement fulfillment work order snapshot in `admin_notes` & `AuditLog`.
     * - `restock` delegates strictly to Core `InventoryService::restockFromRmaItem()` (idempotent ledger).
     */
    public function resolveRma(
        Rma $rma,
        string $resolution,
        bool $restock,
        User $actor,
        ?string $adminNotes = null,
        ?Request $request = null
    ): Rma {
        if (! in_array($resolution, ['replace', 'refund', 'reject'], true)) {
            throw new InvalidArgumentException('Phương án xử lý RMA không hợp lệ.');
        }

        return DB::transaction(function () use ($rma, $resolution, $restock, $actor, $adminNotes, $request): Rma {
            /** @var Rma $lockedRma */
            $lockedRma = Rma::query()
                ->whereKey($rma->id)
                ->lockForUpdate()
                ->with(['items.orderItem', 'items.product.inventoryBalance', 'order'])
                ->firstOrFail();

            $current = $lockedRma->status;
            $oldStatus = $current->value;

            if (in_array($current, [
                RmaStatus::ResolvedReplaced,
                RmaStatus::ResolvedRefunded,
                RmaStatus::Rejected,
                RmaStatus::Cancelled,
            ], true)) {
                throw new InvalidArgumentException('Yêu cầu RMA này đã ở trạng thái kết thúc.');
            }

            $targetStatus = match ($resolution) {
                'replace' => RmaStatus::ResolvedReplaced,
                'refund' => RmaStatus::ResolvedRefunded,
                'reject' => RmaStatus::Rejected,
            };

            // Strict state-machine verification INSIDE transaction lock:
            // refund / replace ONLY allowed after physical receipt & inspection (`inspected`).
            if (! $current->canTransitionTo($targetStatus)) {
                throw new InvalidArgumentException(
                    "RMA đang ở trạng thái '{$current->value}', không thể kết thúc bằng '{$resolution}'. Vui lòng thực hiện đúng quy trình tiếp nhận (item_received) và kiểm định (inspected) trước khi hoàn tiền/đổi mới."
                );
            }

            $restockedAny = false;
            if ($restock && $resolution !== 'reject') {
                foreach ($lockedRma->items as $rmaItem) {
                    if (! $rmaItem->restockable) {
                        $rmaItem->update(['restockable' => true]);
                    }
                    if ($this->inventoryService->restockFromRmaItem($rmaItem, $actor)) {
                        $restockedAny = true;
                    }
                }
            }

            $workRecord = null;
            $computedRefundAmount = null;

            if ($resolution === 'refund') {
                $computedRefundAmount = $this->computeRefundAmount($lockedRma);
                $lockedRma->refund_amount = $computedRefundAmount;

                // Create explicit labeled financial refund work record (`refund_pending`, `is_mock = true`)
                // for accounting disbursement — never claims external gateway payout already completed.
                $refundPayment = Payment::firstOrCreate(
                    ['idempotency_key' => "rma_refund_work:{$lockedRma->id}"],
                    [
                        'order_id' => $lockedRma->order_id,
                        'gateway' => 'manual_refund_work_order',
                        'status' => PaymentStatus::RefundPending,
                        'amount' => $computedRefundAmount,
                        'currency' => (string) ($lockedRma->order?->currency ?? 'VND'),
                        'transfer_reference' => "RMA-REFUND-{$lockedRma->rma_code}",
                        'signature_verified' => false,
                        'is_mock' => true,
                        'raw_request_json' => [
                            'work_order_type' => 'rma_refund_pending_disbursement',
                            'settlement_mode' => 'mock_manual_accounting',
                            'rma_id' => (int) $lockedRma->id,
                            'rma_code' => (string) $lockedRma->rma_code,
                            'approved_by' => (int) $actor->id,
                            'note' => 'Phiếu đề nghị hoàn tiền chờ kế toán chi trả (mock/manual — chưa gọi API hoàn tiền ngân hàng thực).',
                        ],
                    ]
                );

                $workRecord = [
                    'type' => 'financial_refund_work_order',
                    'settlement_mode' => 'mock_manual_accounting',
                    'payment_work_record_id' => (int) $refundPayment->id,
                    'payment_status' => $refundPayment->status->value,
                    'refund_amount' => $computedRefundAmount,
                ];
            } elseif ($resolution === 'replace') {
                $replacementLines = [];
                foreach ($lockedRma->items as $rmaItem) {
                    $avail = (int) ($rmaItem->product?->inventoryBalance?->available ?? 0);
                    $replacementLines[] = [
                        'product_id' => (int) $rmaItem->product_id,
                        'mpn' => (string) ($rmaItem->product?->mpn ?? $rmaItem->orderItem?->mpn_snapshot ?? ''),
                        'quantity' => (int) $rmaItem->quantity,
                        'stock_available_at_resolution' => $avail,
                        'stock_ready' => $avail >= (int) $rmaItem->quantity,
                    ];
                }

                $workRecord = [
                    'type' => 'replacement_fulfillment_work_order',
                    'fulfillment_mode' => 'mock_manual_dispatch_pending',
                    'original_order_code' => (string) ($lockedRma->order?->order_code ?? ''),
                    'items' => $replacementLines,
                    'note' => 'Phiếu yêu cầu xuất đổi mới chờ kho lập đơn/vận đơn thay thế (mock/manual work snapshot).',
                ];
            }

            $noteSegments = [];
            if ($adminNotes !== null && trim($adminNotes) !== '') {
                $noteSegments[] = '['.now()->format('Y-m-d H:i')." {$targetStatus->value}] ".trim($adminNotes);
            }
            if ($workRecord !== null) {
                $noteSegments[] = '[WORK_RECORD:'.strtoupper($workRecord['type']).'] '.json_encode($workRecord, JSON_UNESCAPED_UNICODE);
            }
            if ($noteSegments !== []) {
                $lockedRma->admin_notes = trim(($lockedRma->admin_notes ? $lockedRma->admin_notes."\n" : '').implode("\n", $noteSegments));
            }

            $lockedRma->status = $targetStatus;
            $lockedRma->resolution_type = $resolution;
            $lockedRma->restocked = $lockedRma->restocked || $restockedAny;
            $lockedRma->reviewed_by = $actor->id;
            $lockedRma->reviewed_at = now();
            $lockedRma->resolved_at = now();
            $lockedRma->save();

            $this->auditLogger->record(
                $actor,
                'rma',
                'rma.resolved',
                Rma::class,
                (int) $lockedRma->id,
                ['status' => $oldStatus],
                [
                    'status' => $lockedRma->status->value,
                    'resolution_type' => $resolution,
                    'restocked' => $lockedRma->restocked,
                    'refund_amount' => $computedRefundAmount,
                    'work_record' => $workRecord,
                ],
                $request
            );

            return $lockedRma;
        });
    }

    private function computeRefundAmount(Rma $rma): string
    {
        $total = '0.00';
        foreach ($rma->items as $rmaItem) {
            $oi = $rmaItem->orderItem;
            if ($oi === null) {
                continue;
            }
            $unit = (string) ($oi->unit_price_snapshot ?? '0.0000');
            $vatRate = (string) ($oi->vat_rate_snapshot ?? '0.1000');
            $qty = max(1, (int) $rmaItem->quantity);

            $lineSub = bcmul($unit, (string) $qty, 6);
            $lineVat = bcmul($lineSub, $vatRate, 6);
            $lineGross = Product::roundDecimalHalfUp(bcadd($lineSub, $lineVat, 6), 2);
            $total = bcadd($total, $lineGross, 2);
        }

        $order = $rma->order;
        if ($order instanceof Order) {
            $remainingCap = bcsub((string) $order->grand_total, (string) ($order->refunded_amount ?? '0.00'), 2);
            if (bccomp($remainingCap, '0.00', 2) < 0) {
                $remainingCap = '0.00';
            }
            if (bccomp($total, $remainingCap, 2) > 0) {
                $total = $remainingCap;
            }
        }

        return Product::roundDecimalHalfUp($total, 2);
    }
}
