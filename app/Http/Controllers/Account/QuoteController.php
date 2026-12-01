<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Rfq;
use App\Services\Account\RfqService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class QuoteController extends Controller
{
    public function __construct(
        private readonly RfqService $rfqService,
    ) {}

    public function index(Request $request): View
    {
        $quotes = Rfq::query()
            ->where('user_id', $request->user()->id)
            ->with('items.product')
            ->latest('id')
            ->get();

        return view('account.quotes', [
            'quotes' => $quotes,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mpn' => ['required', 'string', 'min:2', 'max:120'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $rfq = $this->rfqService->createFromRequest(
            $request->user(),
            $validated['mpn'],
            (int) $validated['quantity'],
            $validated['notes'] ?? null
        );

        return redirect('/account/quotes')->with('status', "Đã gửi yêu cầu báo giá {$rfq->rfq_code}.");
    }

    public function storeFromCart(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $rfq = $this->rfqService->createFromActiveCart(
                $request->user(),
                $request->hasSession() ? $request->session()->getId() : '',
                $validated['notes'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return redirect('/cart')->withErrors(['rfq' => $e->getMessage()]);
        }

        return redirect('/account/quotes')
            ->with('status', "Đã tạo yêu cầu báo giá {$rfq->rfq_code} gồm {$rfq->items->count()} dòng linh kiện từ giỏ hàng (giỏ hàng hiện tại vẫn được giữ nguyên).");
    }

    public function convert(Request $request, Rfq $rfq): RedirectResponse
    {
        if ((int) $rfq->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        try {
            $result = $this->rfqService->prepareCheckoutDraft(
                $rfq,
                $request->user(),
                $request->hasSession() ? $request->session()->getId() : ''
            );
        } catch (InvalidArgumentException $e) {
            return redirect('/account/quotes')->withErrors(['rfq' => $e->getMessage()]);
        }

        if ($result['existing_order'] !== null) {
            return redirect('/account/orders/'.rawurlencode((string) $result['existing_order']->order_code))
                ->with('status', "Báo giá {$rfq->rfq_code} đã được chuyển thành đơn hàng {$result['existing_order']->order_code}.");
        }

        $request->session()->put('checkout.rfq_draft', $result['draft']);

        return redirect('/checkout')
            ->with('status', "Đã nạp báo giá đã duyệt {$rfq->rfq_code} vào Checkout; vui lòng hoàn tất địa chỉ giao nhận, VAT và phương thức thanh toán.");
    }
}
