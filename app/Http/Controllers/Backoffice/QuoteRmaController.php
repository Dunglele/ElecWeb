<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Rfq;
use App\Models\Rma;
use App\Services\Backoffice\RfqRmaAdminService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuoteRmaController extends Controller
{
    public function __construct(
        private readonly RfqRmaAdminService $service,
    ) {}

    public function quotes(): View
    {
        $quotes = Rfq::query()
            ->with(['user:id,name,email', 'items.product'])
            ->latest('id')
            ->paginate(25);

        return view('admin.quotes.index', [
            'quotes' => $quotes,
        ]);
    }

    public function quote(Request $request, Rfq $rfq): RedirectResponse
    {
        $validated = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*' => ['required', 'numeric', 'min:0'],
            'quoted_total' => ['nullable', 'numeric', 'min:0'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (empty($validated['items']) && ! array_key_exists('quoted_total', $validated)) {
            return redirect('/admin/quotes')->withErrors(['rfq' => 'Cần nhập đơn giá từng dòng (items) hoặc tổng giá cho báo giá 1 dòng.']);
        }

        try {
            $this->service->quoteRfq(
                $rfq,
                is_array($validated['items'] ?? null) ? $validated['items'] : [],
                $validated['valid_until'] ?? null,
                $request->user(),
                isset($validated['quoted_total']) ? (string) $validated['quoted_total'] : null,
                $validated['admin_notes'] ?? null,
                $request
            );
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/quotes')->withErrors(['rfq' => $e->getMessage()]);
        }

        return redirect('/admin/quotes')->with('status', "Đã duyệt, xuất PDF và gửi email báo giá {$rfq->rfq_code}.");
    }

    public function downloadQuotePdf(Rfq $rfq): Response
    {
        $pdf = $this->service->renderRfqQuotationPdf($rfq);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$rfq->rfq_code.'-quotation.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function rmas(): View
    {
        $rmas = Rma::query()
            ->with(['order:id,order_code', 'user:id,name,email', 'items.product'])
            ->latest('id')
            ->paginate(25);

        $rmas->getCollection()->each(static function (Rma $rma): void {
            $rma->setAttribute('reason', $rma->reason_category);
        });

        return view('admin.rma.index', [
            'rmas' => $rmas,
        ]);
    }

    public function transitionRma(Request $request, Rma $rma): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in([
                'under_review',
                'approved_awaiting_return',
                'item_received',
                'inspected',
                'rejected',
            ])],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $updated = $this->service->transitionRma(
                $rma,
                $validated['status'],
                $request->user(),
                $validated['admin_notes'] ?? null,
                $request
            );
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/rma')->withErrors(['rma' => $e->getMessage()]);
        }

        return redirect('/admin/rma')->with('status', "Đã chuyển trạng thái RMA {$updated->rma_code} sang {$updated->status->value}.");
    }

    public function resolveRma(Request $request, Rma $rma): RedirectResponse
    {
        $validated = $request->validate([
            'resolution' => ['required', 'string', Rule::in(['replace', 'refund', 'reject'])],
            'restock' => ['nullable', 'boolean'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->service->resolveRma(
                $rma,
                $validated['resolution'],
                $request->boolean('restock'),
                $request->user(),
                $validated['admin_notes'] ?? null,
                $request
            );
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/rma')->withErrors(['rma' => $e->getMessage()]);
        }

        return redirect('/admin/rma')->with('status', "Đã xử lý kết quả RMA {$rma->rma_code}.");
    }

    public function downloadRmaEvidence(Rma $rma, int $index): StreamedResponse
    {
        $paths = is_array($rma->evidence_paths_json) ? array_values($rma->evidence_paths_json) : [];
        $path = isset($paths[$index]) ? (string) $paths[$index] : '';

        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->response($path, basename($path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
