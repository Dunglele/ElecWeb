<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Models\UserNotificationPreference;
use App\Models\UserOauthIdentity;
use App\Services\Account\SecurityService;
use App\Services\Audit\AuditLogger;
use App\Services\Cart\CartService;
use Illuminate\Database\UniqueConstraintViolationException;
use MongoDB\Driver\Exception\BulkWriteException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Handles Firebase Google OAuth2 customer sign-in, explicit re-authenticated account linking,
 * and coordinated logout while keeping Laravel session strictly authoritative.
 *
 * Security invariants:
 * - Fail-closed when Firebase credentials/config are missing (`isEnabled() === false` -> HTTP 503).
 * - NEVER auto-merges an unlinked Google identity into an existing email account (`409 account_link_required`).
 * - NEVER grants Admin RBAC roles or auto-verifies HUIT/B2B on Google sign-in/registration.
 * - Preserves Laravel 2FA challenge, Guest Cart Merge, safe internal redirect, and session regeneration.
 * - NEVER logs raw ID tokens.
 */
class FirebaseAuthService
{
    public const PROVIDER = 'firebase_google';

    public function __construct(
        private readonly FirebaseIdTokenVerifierInterface $verifier,
        private readonly AuthService $authService,
        private readonly CartService $cartService,
        private readonly SecurityService $securityService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function isEnabled(): bool
    {
        if (! (bool) config('services.firebase.enabled', false)) {
            return false;
        }

        $projectId = trim((string) config('services.firebase.project_id', ''));
        $apiKey = trim((string) config('services.firebase.web.api_key', ''));
        $authDomain = trim((string) config('services.firebase.web.auth_domain', ''));
        $appId = trim((string) config('services.firebase.web.app_id', ''));

        if ($projectId === '' || $apiKey === '' || $authDomain === '' || $appId === '') {
            return false;
        }

        $checkRevoked = (bool) config('services.firebase.check_revoked', false);
        $credentialsPath = trim((string) config('services.firebase.credentials_path', ''));
        if ($checkRevoked && ($credentialsPath === '' || ! is_file($credentialsPath))) {
            return false;
        }

        return true;
    }

    public function disabledReason(): string
    {
        return 'Đăng nhập Google (Firebase) chưa được cấu hình thông tin kết nối trên môi trường hiện tại.';
    }

    /**
     * Public, non-secret configuration payload for browser Firebase Modular JS initialization.
     *
     * @return array<string, mixed>
     */
    public function publicConfig(): array
    {
        if (! $this->isEnabled()) {
            return [
                'enabled' => false,
                'provider' => self::PROVIDER,
                'reason' => $this->disabledReason(),
                'web_config' => null,
            ];
        }

        return [
            'enabled' => true,
            'provider' => self::PROVIDER,
            'reason' => null,
            'persistence' => 'in_memory',
            'sign_out_after_handshake' => true,
            'web_config' => [
                'apiKey' => (string) config('services.firebase.web.api_key'),
                'authDomain' => (string) config('services.firebase.web.auth_domain'),
                'projectId' => (string) config('services.firebase.project_id'),
                'appId' => (string) config('services.firebase.web.app_id'),
            ],
        ];
    }

    /**
     * Verify Firebase Google ID token and sign in or provision an individual customer account.
     *
     * @return array{status: string, redirect: string, created?: bool, user?: array{id: int, name: string, email: string}}
     */
    public function authenticateWithIdToken(
        string $idToken,
        bool $remember,
        ?string $redirect,
        Request $request,
    ): array {
        if (! $this->isEnabled()) {
            throw new FirebaseAuthException('firebase_google_disabled', $this->disabledReason(), 503);
        }

        $verified = $this->verifier->verify($idToken);
        $safeRedirect = $this->authService->sanitizeRedirect($redirect, '/');

        $guestSessionId = $request->session()->getId();
        $guestCartId = $request->session()->get('elecweb.guest_cart_id');
        $guestCartId = is_numeric($guestCartId) ? (int) $guestCartId : null;

        $created = false;
        /** @var User|null $existingConflictUser */
        $existingConflictUser = null;

        /** @var User|null $user */
        $user = DB::transaction(function () use ($verified, &$created, &$existingConflictUser): ?User {
            $identity = UserOauthIdentity::query()
                ->where('provider', self::PROVIDER)
                ->where('project_id', $verified->projectId)
                ->where('provider_uid', $verified->uid)
                ->lockForUpdate()
                ->first();

            if ($identity !== null) {
                /** @var User|null $linkedUser */
                $linkedUser = User::query()->whereKey($identity->user_id)->lockForUpdate()->first();
                if (! $linkedUser || ! $linkedUser->is_active) {
                    throw new FirebaseAuthException(
                        'account_disabled',
                        'Tài khoản ElecWeb HUIT liên kết với Google này đang bị khóa hoặc không tồn tại.',
                        403
                    );
                }

                $identity->forceFill([
                    'email' => $verified->email,
                    'email_verified' => $verified->emailVerified,
                    'display_name' => $verified->displayName !== null ? mb_substr($verified->displayName, 0, 180) : $identity->display_name,
                    'avatar_url' => $verified->avatarUrl ?? $identity->avatar_url,
                    'last_login_at' => now(),
                ])->save();

                return $linkedUser;
            }

            // Security invariant: NEVER auto-merge an unlinked Google login into an existing email account!
            $existingByEmail = User::query()
                ->where('email', $verified->email)
                ->lockForUpdate()
                ->first();

            if ($existingByEmail !== null) {
                $existingConflictUser = $existingByEmail;

                return null;
            }

            // Provision strictly as regular individual customer (zero admin roles, no HUIT/B2B auto-verification).
            try {
                $safeDisplayName = $verified->displayName !== null ? mb_substr($verified->displayName, 0, 180) : null;
                $newUser = User::create([
                    'name' => $safeDisplayName ?: mb_substr(Str::before($verified->email, '@'), 0, 180),
                    'email' => $verified->email,
                    'password' => Str::password(40),
                    'account_type' => 'individual',
                    'is_active' => true,
                ]);
                $newUser->forceFill(['email_verified_at' => now()])->save();

                UserNotificationPreference::create([
                    'user_id' => $newUser->id,
                    'preferred_locale' => (string) config('app.locale', 'vi'),
                    'preferred_currency' => (string) config('commerce.currency', 'VND'),
                    'preferred_vat_mode' => 'excl_vat',
                ]);

                UserOauthIdentity::create([
                    'user_id' => $newUser->id,
                    'provider' => self::PROVIDER,
                    'project_id' => $verified->projectId,
                    'provider_uid' => $verified->uid,
                    'provider_subject' => $verified->providerSubject,
                    'email' => $verified->email,
                    'email_verified' => true,
                    'display_name' => $safeDisplayName,
                    'avatar_url' => $verified->avatarUrl,
                    'linked_at' => now(),
                    'last_login_at' => now(),
                ]);

                $created = true;

                return $newUser;
            } catch (UniqueConstraintViolationException|BulkWriteException) {
                throw new FirebaseAuthException(
                    'account_link_required',
                    'Tài khoản hoặc liên kết Google đang được xử lý đồng thời. Vui lòng thử lại.',
                    409
                );
            }
        });

        if ($user === null && $existingConflictUser !== null) {
            $this->auditLogger->log(
                'auth.firebase_google_link_required',
                'auth',
                $existingConflictUser,
                User::class,
                $existingConflictUser->id,
                null,
                [
                    'provider' => self::PROVIDER,
                    'project_id' => $verified->projectId,
                ],
                $request
            );

            throw new FirebaseAuthException(
                'account_link_required',
                'Email này đã có tài khoản trên ElecWeb HUIT. Vui lòng đăng nhập bằng mật khẩu hiện có và liên kết Google trong Cài đặt Bảo mật.',
                409
            );
        }

        // Preserve Laravel 2FA challenge if enabled on the linked account (zero 2FA bypass).
        if ($user->two_factor_enabled) {
            $request->session()->put('auth.two_factor_user_id', $user->id);
            $request->session()->put('auth.two_factor_remember', $remember);
            $request->session()->put('auth.two_factor_guest_session', $guestSessionId);
            if ($guestCartId !== null) {
                $request->session()->put('auth.two_factor_guest_cart_id', $guestCartId);
            }
            $request->session()->put('auth.two_factor_redirect', $safeRedirect);
            $this->securityService->issueLoginChallenge($user);

            $this->auditLogger->log(
                'auth.firebase_google_2fa_challenged',
                'auth',
                $user,
                User::class,
                $user->id,
                null,
                ['provider' => self::PROVIDER, 'project_id' => $verified->projectId],
                $request
            );

            return [
                'status' => 'two_factor_required',
                'redirect' => '/two-factor-challenge',
            ];
        }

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

        $this->auditLogger->log(
            $created ? 'auth.firebase_google_register' : 'auth.firebase_google_login',
            'auth',
            $user,
            User::class,
            $user->id,
            null,
            [
                'provider' => self::PROVIDER,
                'project_id' => $verified->projectId,
                'revocation_checked' => $verified->revocationChecked,
            ],
            $request
        );

        return [
            'status' => 'authenticated',
            'redirect' => $safeRedirect,
            'created' => $created,
            'user' => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'email' => (string) $user->email,
            ],
        ];
    }

    /**
     * Explicitly link a verified Firebase Google identity to an already-authenticated user
     * after verifying their current Laravel password (blocks account takeover via email-only merge).
     */
    public function linkToAuthenticatedUser(
        User $user,
        string $currentPassword,
        string $idToken,
        Request $request,
    ): UserOauthIdentity {
        if (! $this->isEnabled()) {
            throw new FirebaseAuthException('firebase_google_disabled', $this->disabledReason(), 503);
        }

        if (! $user->is_active) {
            throw new FirebaseAuthException('account_disabled', 'Tài khoản hiện đang bị khóa.', 403);
        }

        if (! Hash::check($currentPassword, (string) $user->password)) {
            throw new FirebaseAuthException(
                'invalid_current_password',
                'Mật khẩu hiện tại không chính xác. Bắt buộc xác nhận mật khẩu để liên kết Google.',
                422
            );
        }

        $verified = $this->verifier->verify($idToken);

        if (strtolower(trim($verified->email)) !== strtolower(trim((string) $user->email))) {
            throw new FirebaseAuthException(
                'email_mismatch',
                'Email của tài khoản Google không khớp với email tài khoản ElecWeb HUIT đang đăng nhập.',
                422
            );
        }

        try {
            return DB::transaction(function () use ($user, $verified, $request): UserOauthIdentity {
                $existingUid = UserOauthIdentity::query()
                    ->where('provider', self::PROVIDER)
                    ->where('project_id', $verified->projectId)
                    ->where('provider_uid', $verified->uid)
                    ->lockForUpdate()
                    ->first();

                if ($existingUid !== null) {
                    if ((int) $existingUid->user_id === (int) $user->id) {
                        throw new FirebaseAuthException('already_linked', 'Tài khoản này đã được liên kết với Google.', 409);
                    }

                    throw new FirebaseAuthException(
                        'identity_already_linked',
                        'Tài khoản Google này đã được liên kết với một tài khoản khác.',
                        409
                    );
                }

                $existingForUser = UserOauthIdentity::query()
                    ->where('user_id', $user->id)
                    ->where('provider', self::PROVIDER)
                    ->where('project_id', $verified->projectId)
                    ->lockForUpdate()
                    ->first();

                if ($existingForUser !== null) {
                    throw new FirebaseAuthException('already_linked', 'Tài khoản của bạn đã liên kết với một định danh Google khác.', 409);
                }

                $identity = UserOauthIdentity::create([
                    'user_id' => $user->id,
                    'provider' => self::PROVIDER,
                    'project_id' => $verified->projectId,
                    'provider_uid' => $verified->uid,
                    'provider_subject' => $verified->providerSubject,
                    'email' => $verified->email,
                    'email_verified' => true,
                    'display_name' => $verified->displayName !== null ? mb_substr($verified->displayName, 0, 180) : null,
                    'avatar_url' => $verified->avatarUrl,
                    'linked_at' => now(),
                    'last_login_at' => now(),
                ]);

                $this->auditLogger->log(
                    'security.firebase_google_linked',
                    'security',
                    $user,
                    UserOauthIdentity::class,
                    $identity->id,
                    null,
                    ['provider' => self::PROVIDER, 'project_id' => $verified->projectId],
                    $request
                );

                return $identity;
            });
        } catch (UniqueConstraintViolationException|BulkWriteException) {
            throw new FirebaseAuthException(
                'identity_already_linked',
                'Liên kết Google này đã tồn tại hoặc đang được xử lý đồng thời.',
                409
            );
        }
    }

    /**
     * Explicitly unlink Firebase Google identity from an authenticated user after password confirmation.
     */
    public function unlinkFromAuthenticatedUser(User $user, string $currentPassword, Request $request): void
    {
        if (! Hash::check($currentPassword, (string) $user->password)) {
            throw new FirebaseAuthException(
                'invalid_current_password',
                'Mật khẩu hiện tại không chính xác.',
                422
            );
        }

        $deleted = UserOauthIdentity::query()
            ->where('user_id', $user->id)
            ->where('provider', self::PROVIDER)
            ->delete();

        if ($deleted > 0) {
            $this->auditLogger->log(
                'security.firebase_google_unlinked',
                'security',
                $user,
                User::class,
                $user->id,
                null,
                ['provider' => self::PROVIDER],
                $request
            );
        }
    }
}
