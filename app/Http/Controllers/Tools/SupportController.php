<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Controller;
use App\Services\Tools\SupportTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportController extends Controller
{
    public function __construct(
        private readonly SupportTicketService $ticketService,
    ) {}

    public function index(): View
    {
        return view('storefront.support');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'mpn' => ['nullable', 'string', 'max:120'],
            'topic' => ['required', 'string', Rule::in(SupportTicketService::ALLOWED_TOPICS)],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        $ticketCode = $this->ticketService->createTicket($validated, $request->user());

        return redirect('/support')->with(
            'status',
            "Đã tiếp nhận yêu cầu hỗ trợ kỹ thuật (Mã phiếu: {$ticketCode}). Đội ngũ kỹ thuật ElecWeb HUIT sẽ phản hồi qua email."
        );
    }
}
