<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\UserOauthIdentity;
use App\Services\Account\SecurityService;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\FirebaseAuthService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class SecurityController extends Controller
{
    public function __construct(
        private readonly SecurityService $securityService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $googleIdentity = UserOauthIdentity::query()
            ->where('user_id', $user->id)
            ->where('provider', FirebaseAuthService::PROVIDER)
            ->first();

        return view('account.security', [
            'twoFactorEnabled' => (bool) $user->two_factor_enabled,
            'twoFactorChannel' => $user->two_factor_channel,
            'sessions' => $this->securityService->activeSessionsFor($user, $request),
            'googleOauthLinked' => $googleIdentity !== null,
            'googleOauthEmail' => $googleIdentity?->email,
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['current_password'], (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Mật khẩu hiện tại không chính xác.']);
        }

        $user->update(['password' => $validated['password']]);
        $this->auditLogger->log('security.password_changed', 'auth', $user, null, null, null, null, $request);

        return redirect('/account/security')->with('status', 'Đã đổi mật khẩu tài khoản thành công.');
    }

    public function enableTwoFactor(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'channel' => ['nullable', 'in:email,authenticator'],
            'code' => ['nullable', 'string', 'max:12'],
        ]);

        $user = $request->user();

        // Two-step activation: require verifying confirmation code BEFORE enabling 2FA.
        if (filled($validated['code'] ?? null)) {
            $this->securityService->confirmTwoFactorSetup(
                $user,
                (string) $validated['current_password'],
                (string) $validated['code'],
                $request,
            );

            return redirect('/account/security')->with('status', 'Đã xác nhận và bật xác thực 2 lớp (2FA) thành công.');
        }

        $channel = (string) ($validated['channel'] ?? 'email');
        $setup = $this->securityService->initiateTwoFactorSetup(
            $user,
            (string) $validated['current_password'],
            $channel,
        );

        return redirect('/account/security')
            ->with('status', $channel === 'authenticator'
                ? 'Đã tạo khóa bí mật Authenticator. Vui lòng nhập mã 6 số để hoàn tất kích hoạt 2FA.'
                : 'Đã gửi mã xác nhận 2FA tới email của bạn (hiệu lực 10 phút). Vui lòng nhập mã để kích hoạt.')
            ->with('two_factor_setup', $setup);
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        $this->securityService->disableTwoFactor(
            $request->user(),
            (string) $validated['current_password'],
            $request,
        );

        return redirect('/account/security')->with('status', 'Đã tắt xác thực 2 lớp (2FA).');
    }

    public function logoutOtherSessions(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        $this->securityService->logoutOtherSessions(
            $request->user(),
            (string) $validated['current_password'],
            $request,
        );

        return redirect('/account/security')->with('status', 'Đã đăng xuất khỏi tất cả các thiết bị khác và vô hiệu hóa token ghi nhớ cũ.');
    }
}
