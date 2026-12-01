<?php

namespace App\Http\Controllers\Account;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Rma;
use App\Services\Account\RmaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RmaController extends Controller
{
    public function __construct(
        private readonly RmaService $rmaService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $rmas = Rma::query()
            ->where('user_id', $user->id)
            ->with(['order:id,order_code', 'items'])
            ->latest('id')
            ->get()
            ->each(static function (Rma $rma): void {
                $rma->setAttribute('reason', $rma->reason_category);
            });

        $eligibleOrders = Order::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [OrderStatus::Delivered->value, OrderStatus::Completed->value])
            ->with('items')
            ->latest('id')
            ->get();

        return view('account.rma', [
            'rmas' => $rmas,
            'eligibleOrders' => $eligibleOrders,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'order_code' => ['required', 'string', 'max:64'],
            'reason' => ['required', 'string', Rule::in([
                'wrong_part',
                'wrong_item',
                'damaged_shipping',
                'shipping_damage',
                'technical_defect',
                'esd_damage',
                'esd_issue',
                'other',
            ])],
            'description' => ['required', 'string', 'min:10', 'max:3000'],
            'items' => ['nullable', 'array'],
            'items.*' => ['integer', 'min:0', 'max:100000'],
            'evidence_files' => ['nullable', 'array', 'max:5'],
            'evidence_files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,mp4'],
        ]);

        try {
            $rma = $this->rmaService->createRma(
                $request->user(),
                $validated['order_code'],
                $validated['reason'],
                $validated['description'],
                $validated['items'] ?? [],
                $request->file('evidence_files', [])
            );
        } catch (InvalidArgumentException $e) {
            return redirect('/account/rma')
                ->withErrors(['order_code' => $e->getMessage()])
                ->withInput();
        }

        return redirect('/account/rma')->with('status', "Đã tạo yêu cầu đổi trả / bảo hành {$rma->rma_code}.");
    }

    public function downloadEvidence(Request $request, Rma $rma, int $index): StreamedResponse
    {
        if ((int) $rma->user_id !== (int) $request->user()->id) {
            abort(403);
        }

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
