<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function notice(Request $request): View|RedirectResponse
    {
        if ($request->user()?->email_verified_at !== null) {
            return redirect('/');
        }

        return view('auth.verify-email');
    }

    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = User::findOrFail($id);

        if ($request->user() && (int) $request->user()->id !== (int) $user->id) {
            abort(403, 'Liên kết xác thực không thuộc tài khoản đang đăng nhập.');
        }

        if (! $this->authService->verifyEmail($user, $hash, $request)) {
            abort(403, 'Mã xác thực email không hợp lệ.');
        }

        return redirect($request->user() ? '/' : '/login')
            ->with('status', 'Xác thực địa chỉ email thành công.');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return redirect('/login');
        }

        if ($user->email_verified_at !== null) {
            return redirect('/');
        }

        $this->authService->sendVerificationLink($user);

        return back()->with('status', 'verification-link-sent');
    }
}
