<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\UserVerification;
use App\Services\Account\VerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function __construct(
        private readonly VerificationService $verificationService,
    ) {}

    public function edit(Request $request): View
    {
        $user = $request->user();
        $user->setAttribute('engineering_specialty', $user->specialization);

        $latestVerification = $user->verifications()->latest('id')->first();

        return view('account.profile', [
            'user' => $user,
            'latestVerification' => $latestVerification,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['nullable', 'string', 'max:32'],
            'engineering_specialty' => ['nullable', 'string', Rule::in(['embedded', 'iot', 'automation', 'power', 'other'])],
            'specialization' => ['nullable', 'string', 'max:120'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
        ]);

        $user = $request->user();
        $specialty = $validated['engineering_specialty'] ?? $validated['specialization'] ?? $user->specialization;

        $user->update([
            'name' => trim($validated['name']),
            'phone' => isset($validated['phone']) ? trim((string) $validated['phone']) : null,
            'specialization' => $specialty,
            'date_of_birth' => $validated['date_of_birth'] ?? $user->date_of_birth,
        ]);

        return redirect('/account/profile')->with('status', 'Đã cập nhật thông tin hồ sơ cá nhân thành công.');
    }

    public function submitVerification(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'verification_type' => ['required', 'string', Rule::in(['huit_student', 'huit_card', 'huit_email', 'b2b', 'b2b_business'])],
            'student_or_staff_code' => ['required', 'string', 'min:3', 'max:120'],
            'organization_name' => ['nullable', 'string', 'max:200'],
            'document_file' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'],
        ]);

        $this->verificationService->submit(
            $request->user(),
            $validated['verification_type'],
            trim($validated['student_or_staff_code']),
            isset($validated['organization_name']) ? trim((string) $validated['organization_name']) : null,
            $request->file('document_file')
        );

        return redirect('/account/profile')->with(
            'status',
            'Đã gửi hồ sơ xác minh (trạng thái: Chờ quản trị viên duyệt). Hệ thống không tự xác nhận ở chế độ [MOCK].'
        );
    }

    public function downloadVerificationDocument(Request $request, UserVerification $verification): StreamedResponse
    {
        if ((int) $verification->user_id !== (int) $request->user()->id) {
            abort(403);
        }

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
