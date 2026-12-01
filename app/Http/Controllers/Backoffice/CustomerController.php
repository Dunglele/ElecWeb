<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserVerification;
use App\Services\Backoffice\CustomerVerificationAdminService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerVerificationAdminService $verificationService,
    ) {}

    public function index(Request $request): View
    {
        $tab = is_scalar($request->query('tab')) ? trim((string) $request->query('tab')) : 'all';

        $verifications = UserVerification::query()
            ->where('status', 'pending')
            ->with('user:id,name,email')
            ->latest('id')
            ->get()
            ->each(static function (UserVerification $v): void {
                $v->setAttribute('student_or_staff_code', $v->submitted_identifier);
                if (filled($v->document_path)) {
                    $v->setAttribute('document_path', '/admin/verifications/'.$v->id.'/document');
                }
            });

        $customerQuery = User::query()
            ->whereDoesntHave('roles')
            ->with('creditAccount')
            ->withCount('orders')
            ->latest('id');

        if ($tab === 'huit_student') {
            $customerQuery->where('account_type', 'huit_student');
        } elseif ($tab === 'b2b') {
            $customerQuery->where('account_type', 'b2b');
        } elseif ($tab === 'pending') {
            $customerQuery->whereHas('verifications', fn ($q) => $q->where('status', 'pending'));
        }

        $customers = $customerQuery->paginate(25)->withQueryString();
        $customers->getCollection()->each(static function (User $u): void {
            $status = ($u->huit_verified_at !== null || $u->b2b_verified_at !== null) ? 'verified' : 'unverified';
            $u->setAttribute('verification_status', $status);
        });

        return view('admin.customers.index', [
            'customers' => $customers,
            'verifications' => $verifications,
        ]);
    }

    public function approveVerification(Request $request, UserVerification $verification): RedirectResponse
    {
        $this->verificationService->approve($verification, $request->user(), $request);

        return redirect('/admin/customers')->with('status', 'Đã duyệt hồ sơ xác minh HUIT/B2B thành công.');
    }

    public function rejectVerification(Request $request, UserVerification $verification): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->verificationService->reject($verification, $validated['reason'], $request->user(), $request);

        return redirect('/admin/customers')->with('status', 'Đã từ chối hồ sơ xác minh kèm lý do.');
    }

    public function updateCredit(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['pending', 'active', 'suspended'])],
            'credit_limit' => ['required', 'numeric', 'min:0', 'max:10000000000'],
            'payment_terms_days' => ['nullable', 'integer', 'min:7', 'max:180'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $account = $this->verificationService->updateCreditAccount($user, $validated, $request->user(), $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/customers')->withErrors(['credit' => $e->getMessage()]);
        }

        return redirect('/admin/customers')
            ->with('status', "Đã cập nhật hạn mức công nợ PO cho {$user->email}: ".number_format((float) $account->credit_limit, 0, ',', '.')." ₫ ({$account->status}).");
    }

    public function downloadVerificationDocument(UserVerification $verification): StreamedResponse
    {
        $path = (string) ($verification->document_path ?? '');
        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->response($path, basename($path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
