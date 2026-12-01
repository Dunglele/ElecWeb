<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Models\UserNotificationPreference;
use App\Models\UserVerification;
use App\Services\Account\SecurityService;
use App\Services\Audit\AuditLogger;
use App\Services\Cart\CartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        private readonly LaravelMailAdapter $mailAdapter,
        private readonly CartService $cartService,
        private readonly SecurityService $securityService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Register Individual, HUIT Student/Staff, or B2B user.
     * HUIT/B2B verifications always start in `pending` state (never auto-verified in mock mode).
     *
     * @param  array<string, mixed>  $data
     */
    public function register(array $data, Request $request): User
    {
        $guestSessionId = $request->session()->getId();
        $guestCartId = $request->session()->get('elecweb.guest_cart_id');
        $guestCartId = is_numeric($guestCartId) ? (int) $guestCartId : null;

        $user = DB::transaction(function () use ($data): User {
            $accountType = (string) ($data['account_type'] ?? 'individual');

            $user = User::create([
                'name' => trim((string) $data['name']),
                'email' => strtolower(trim((string) $data['email'])),
                'phone' => trim((string) ($data['phone'] ?? '')),
                'password' => (string) $data['password'],
                'account_type' => $accountType,
                'student_or_staff_code' => $accountType === 'huit_student' ? ($data['student_or_staff_code'] ?? null) : null,
                'faculty_or_lab' => $accountType === 'huit_student' ? ($data['faculty_or_lab'] ?? null) : null,
                'company_name' => $accountType === 'b2b' ? ($data['company_name'] ?? null) : null,
                'tax_code' => $accountType === 'b2b' ? ($data['tax_code'] ?? null) : null,
                'is_active' => true,
            ]);

            UserNotificationPreference::create([
                'user_id' => $user->id,
                'preferred_locale' => (string) config('app.locale', 'vi'),
                'preferred_currency' => (string) config('commerce.currency', 'VND'),
                'preferred_vat_mode' => 'excl_vat',
            ]);

            if ($accountType === 'huit_student') {
                UserVerification::create([
                    'user_id' => $user->id,
                    'verification_type' => str_ends_with($user->email, '@huit.edu.vn') ? 'huit_email' : 'huit_card',
                    'status' => 'pending',
                    'submitted_identifier' => $user->student_or_staff_code ?: $user->email,
                ]);
            } elseif ($accountType === 'b2b') {
                UserVerification::create([
                    'user_id' => $user->id,
                    'verification_type' => 'b2b_business',
                    'status' => 'pending',
                    'submitted_identifier' => $user->tax_code ?: $user->company_name,
                ]);
            }

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        $this->cartService->mergeGuestCartIntoUser($guestSessionId, $user, $guestCartId);
        $request->session()->forget('elecweb.guest_cart_id');

        $this->sendVerificationLink($user);
        $this->auditLogger->log('auth.register', 'auth', $user, User::class, $user->id, null, [
            'account_type' => $user->account_type,
        ], $request);

        return $user;
    }

    public function sendVerificationLink(User $user): string
    {
        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ]
        );

        $this->mailAdapter->sendVerificationEmail($user, $url);

        return $url;
    }

    public function verifyEmail(User $user, string $hash, Request $request): bool
    {
        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return false;
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->auditLogger->log('auth.email_verified', 'auth', $user, User::class, $user->id, null, null, $request);
        }

        return true;
    }

    /**
     * Authenticate storefront user with 5-attempt lockout countdown & Guest Cart Merge.
     * Returns ['status' => 'authenticated'|'two_factor_required', 'user' => User].
     *
     * @return array{status: string, user: User}
     */
    public function login(string $email, string $password, bool $remember, Request $request): array
    {
        $throttleKey = $this->throttleKey($email, (string) $request->ip(), 'web');
        $this->ensureNotRateLimited($throttleKey);

        $guestSessionId = $request->session()->getId();
        $guestCartId = $request->session()->get('elecweb.guest_cart_id');
        $guestCartId = is_numeric($guestCartId) ? (int) $guestCartId : null;
        $normalizedEmail = strtolower(trim($email));
        $user = User::where('email', $normalizedEmail)->first();

        if (! $user || ! $user->is_active || ! Hash::check($password, (string) $user->password)) {
            RateLimiter::hit($throttleKey, (int) config('commerce.auth.lockout_seconds', 60));
            $this->ensureNotRateLimited($throttleKey, justFailed: true);

            throw ValidationException::withMessages([
                'email' => 'Thông tin đăng nhập không chính xác hoặc tài khoản đã bị khóa.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        if ($user->two_factor_enabled) {
            $request->session()->put('auth.two_factor_user_id', $user->id);
            $request->session()->put('auth.two_factor_remember', $remember);
            $request->session()->put('auth.two_factor_guest_session', $guestSessionId);
            if ($guestCartId !== null) {
                $request->session()->put('auth.two_factor_guest_cart_id', $guestCartId);
            }
            $this->securityService->issueLoginChallenge($user);

            return ['status' => 'two_factor_required', 'user' => $user];
        }

        return $this->finalizeAuthenticatedSession($user, $remember, $guestSessionId, $guestCartId, $request);
    }

    /**
     * Complete 2FA login challenge synchronized with SecurityService (TOTP RFC 6238 / cached email OTP + brute-force limit).
     *
     * @return array{status: string, user: User}
     */
    public function verifyTwoFactorChallenge(string $code, Request $request): array
    {
        $userId = $request->session()->get('auth.two_factor_user_id');
        if (! $userId) {
            throw ValidationException::withMessages([
                'code' => 'Phiên xác thực 2FA không hợp lệ hoặc đã hết hạn. Vui lòng đăng nhập lại.',
            ]);
        }

        $user = User::find($userId);
        if (! $user || ! $this->securityService->verifyLoginChallenge($user, $code)) {
            throw ValidationException::withMessages([
                'code' => 'Mã xác thực 2FA không chính xác hoặc đã hết hạn.',
            ]);
        }

        $remember = (bool) $request->session()->pull('auth.two_factor_remember', false);
        $guestSessionId = (string) $request->session()->pull('auth.two_factor_guest_session', '');
        $guestCartId = $request->session()->pull('auth.two_factor_guest_cart_id');
        $guestCartId = is_numeric($guestCartId) ? (int) $guestCartId : null;
        $request->session()->forget('auth.two_factor_user_id');

        return $this->finalizeAuthenticatedSession($user, $remember, $guestSessionId, $guestCartId, $request);
    }

    /**
     * Authenticate admin portal user: requires at least one RBAC role, logs IP/time and audit record.
     */
    public function loginAdmin(string $email, string $password, bool $remember, Request $request): User
    {
        $throttleKey = $this->throttleKey($email, (string) $request->ip(), 'admin');
        $this->ensureNotRateLimited($throttleKey);

        $normalizedEmail = strtolower(trim($email));
        $user = User::where('email', $normalizedEmail)->first();

        if (! $user || ! $user->is_active || ! Hash::check($password, (string) $user->password)) {
            RateLimiter::hit($throttleKey, (int) config('commerce.auth.lockout_seconds', 60));
            $this->auditLogger->log('admin.login_failed', 'auth', $user, User::class, $user?->id, null, [
                'email' => $normalizedEmail,
            ], $request);
            $this->ensureNotRateLimited($throttleKey, justFailed: true);

            throw ValidationException::withMessages([
                'email' => 'Thông tin đăng nhập quản trị không hợp lệ.',
            ]);
        }

        if (! $user->isAdmin()) {
            RateLimiter::hit($throttleKey, (int) config('commerce.auth.lockout_seconds', 60));
            $this->auditLogger->log('admin.login_denied_no_role', 'auth', $user, User::class, $user->id, null, null, $request);

            throw ValidationException::withMessages([
                'email' => 'Tài khoản này không được cấp vai trò quản trị hệ thống.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        Auth::login($user, $remember);
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->auditLogger->log('admin.login_succeeded', 'auth', $user, User::class, $user->id, null, [
            'roles' => $user->roles()->pluck('name')->all(),
        ], $request);

        return $user;
    }

    public function sendPasswordResetLink(string $email): void
    {
        $user = User::where('email', strtolower(trim($email)))->first();
        if (! $user) {
            return;
        }

        $token = Password::broker()->createToken($user);
        $resetUrl = url('/reset-password/'.urlencode($token).'?email='.urlencode($user->email));

        $this->mailAdapter->sendPasswordResetEmail($user, $resetUrl);
    }

    /**
     * @param  array{token: string, email: string, password: string, password_confirmation: string}  $credentials
     */
    public function resetPassword(array $credentials, Request $request): string
    {
        return Password::broker()->reset(
            $credentials,
            function (User $user, string $password) use ($request): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $this->auditLogger->log('auth.password_reset', 'auth', $user, User::class, $user->id, null, null, $request);
            }
        );
    }

    public function sanitizeRedirect(?string $redirect, string $fallback = '/'): string
    {
        $target = trim((string) $redirect);
        if ($target === '' || ! str_starts_with($target, '/') || str_starts_with($target, '//')) {
            return $fallback;
        }

        return $target;
    }

    /**
     * @return array{status: string, user: User}
     */
    private function finalizeAuthenticatedSession(User $user, bool $remember, string $guestSessionId, ?int $guestCartId, Request $request): array
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        if ($guestSessionId !== '' || $guestCartId !== null) {
            $this->cartService->mergeGuestCartIntoUser($guestSessionId, $user, $guestCartId);
            $request->session()->forget('elecweb.guest_cart_id');
        }

        $this->auditLogger->log('auth.login', 'auth', $user, User::class, $user->id, null, null, $request);

        return ['status' => 'authenticated', 'user' => $user];
    }

    private function throttleKey(string $email, string $ip, string $scope): string
    {
        return 'login:'.$scope.':'.Str::transliterate(Str::lower(trim($email))).'|'.$ip;
    }

    private function ensureNotRateLimited(string $throttleKey, bool $justFailed = false): void
    {
        $maxAttempts = (int) config('commerce.auth.max_login_attempts', 5);
        if (! RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            return;
        }

        $seconds = RateLimiter::availableIn($throttleKey);
        throw ValidationException::withMessages([
            'email' => "Bạn đã đăng nhập sai quá {$maxAttempts} lần. Vui lòng thử lại sau {$seconds} giây.",
        ]);
    }
}
