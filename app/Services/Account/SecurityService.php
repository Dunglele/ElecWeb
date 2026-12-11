<?php

namespace App\Services\Account;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\LaravelMailAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Hardened Account Security & Two-Factor Authentication Service (P6-10).
 *
 * Security invariants:
 * - Current password verification required before enabling/disabling 2FA or revoking other sessions.
 * - Enabling 2FA requires verifying a valid TOTP (RFC 6238) or cached email OTP BEFORE setting `two_factor_enabled = true`.
 * - Email OTP challenges expire in Cache (10 minutes) and are single-use.
 * - Brute-force rate-limiting (5 failed attempts -> 60s lockout) enforced on all 2FA code verifications.
 * - Session revocation deletes other DB sessions AND rotates `remember_token` (invalidating persistent cookies).
 */
class SecurityService
{
    private const OTP_TTL_SECONDS = 600;

    private const MAX_2FA_ATTEMPTS = 5;

    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function __construct(
        private readonly LaravelMailAdapter $mailAdapter,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return list<array{id: string, ip_address: string, user_agent: string, last_active: string, is_current: bool}>
     */
    public function activeSessionsFor(User $user, Request $request): array
    {
        $currentId = $request->hasSession() ? $request->session()->getId() : '';

        try {
            $rows = DB::table('sessions')
                ->where('user_id', (int) $user->id)
                ->orderByDesc('last_activity')
                ->get();
        } catch (\Throwable) {
            $rows = collect();
        }

        if ($rows->isEmpty()) {
            return [[
                'id' => $currentId,
                'ip_address' => (string) ($request->ip() ?? '127.0.0.1'),
                'user_agent' => (string) ($request->userAgent() ?: 'Trình duyệt hiện tại'),
                'last_active' => now()->format('d/m/Y H:i'),
                'is_current' => true,
            ]];
        }

        return $rows->map(static function ($row) use ($currentId): array {
            $data = (array) $row;
            $sessionId = (string) ($data['id'] ?? $data['_id'] ?? '');
            $lastActivityRaw = $data['last_activity'] ?? null;

            if ($lastActivityRaw instanceof \MongoDB\BSON\UTCDateTime) {
                $lastActive = Carbon::instance($lastActivityRaw->toDateTime())->setTimezone(config('app.timezone', 'Asia/Ho_Chi_Minh'))->format('d/m/Y H:i');
            } elseif ($lastActivityRaw instanceof \DateTimeInterface) {
                $lastActive = Carbon::instance($lastActivityRaw)->setTimezone(config('app.timezone', 'Asia/Ho_Chi_Minh'))->format('d/m/Y H:i');
            } else {
                $lastActive = Carbon::createFromTimestamp((int) $lastActivityRaw)->format('d/m/Y H:i');
            }

            return [
                'id' => $sessionId,
                'ip_address' => (string) ($data['ip_address'] ?? '—'),
                'user_agent' => (string) ($data['user_agent'] ?? 'Trình duyệt'),
                'last_active' => $lastActive,
                'is_current' => $sessionId === $currentId,
            ];
        })->values()->all();
    }

    /**
     * Step 1 of 2FA activation: verify current password, create pending setup in Cache (NOT enabled yet!),
     * and either send email OTP or return Base32 TOTP secret + otpauth URI for Authenticator app.
     *
     * @return array{channel: string, secret?: string, provisioning_uri?: string, expires_in_seconds: int}
     */
    public function initiateTwoFactorSetup(User $user, string $currentPassword, string $channel = 'email'): array
    {
        $this->assertCurrentPassword($user, $currentPassword);

        $normalizedChannel = in_array($channel, ['email', 'authenticator'], true) ? $channel : 'email';
        $cacheKey = $this->setupCacheKey($user->id);

        if ($normalizedChannel === 'authenticator') {
            $secret = $this->generateBase32Secret(20);
            Cache::put($cacheKey, [
                'channel' => 'authenticator',
                'secret' => Crypt::encryptString($secret),
            ], self::OTP_TTL_SECONDS);

            $issuer = rawurlencode('ElecWeb HUIT');
            $account = rawurlencode($user->email);

            return [
                'channel' => 'authenticator',
                'secret' => $secret,
                'provisioning_uri' => "otpauth://totp/{$issuer}:{$account}?secret={$secret}&issuer={$issuer}&digits=6&period=30",
                'expires_in_seconds' => self::OTP_TTL_SECONDS,
            ];
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($cacheKey, [
            'channel' => 'email',
            'otp_hash' => Hash::make($otp),
        ], self::OTP_TTL_SECONDS);

        $this->mailAdapter->sendTwoFactorCodeEmail($user, $otp, (int) (self::OTP_TTL_SECONDS / 60));

        return [
            'channel' => 'email',
            'expires_in_seconds' => self::OTP_TTL_SECONDS,
        ];
    }

    /**
     * Step 2 of 2FA activation: verify current password AND confirmation code before enabling 2FA.
     */
    public function confirmTwoFactorSetup(User $user, string $currentPassword, string $code, ?Request $request = null): User
    {
        $this->assertCurrentPassword($user, $currentPassword);
        $this->ensureNot2faRateLimited($user->id, 'setup');

        $cacheKey = $this->setupCacheKey($user->id);
        $pending = Cache::get($cacheKey);
        if (! is_array($pending) || empty($pending['channel'])) {
            throw ValidationException::withMessages([
                'code' => 'Phiên thiết lập 2FA chưa được khởi tạo hoặc đã hết hạn. Vui lòng yêu cầu mã mới.',
            ]);
        }

        $cleanCode = preg_replace('/\s+/', '', trim($code)) ?? '';
        $valid = false;
        $encryptedSecret = null;

        if ($pending['channel'] === 'authenticator' && ! empty($pending['secret'])) {
            $secret = Crypt::decryptString((string) $pending['secret']);
            $valid = $this->verifyTotp($secret, $cleanCode);
            $encryptedSecret = (string) $pending['secret'];
        } elseif ($pending['channel'] === 'email' && ! empty($pending['otp_hash'])) {
            $valid = Hash::check($cleanCode, (string) $pending['otp_hash']);
            $encryptedSecret = null;
        }

        if (! $valid) {
            RateLimiter::hit($this->rateLimitKey($user->id, 'setup'), 60);
            throw ValidationException::withMessages([
                'code' => 'Mã xác nhận 2FA không chính xác hoặc đã hết hạn.',
            ]);
        }

        RateLimiter::clear($this->rateLimitKey($user->id, 'setup'));
        Cache::forget($cacheKey);

        $user->forceFill([
            'two_factor_enabled' => true,
            'two_factor_channel' => $pending['channel'],
            'two_factor_secret' => $encryptedSecret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->auditLogger->log('security.2fa_enabled', 'auth', $user, User::class, $user->id, null, [
            'channel' => $pending['channel'],
        ], $request);

        return $user->fresh();
    }

    public function disableTwoFactor(User $user, string $currentPassword, ?Request $request = null): User
    {
        $this->assertCurrentPassword($user, $currentPassword);

        $user->forceFill([
            'two_factor_enabled' => false,
            'two_factor_channel' => null,
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        Cache::forget($this->setupCacheKey($user->id));
        Cache::forget($this->loginChallengeCacheKey($user->id));

        $this->auditLogger->log('security.2fa_disabled', 'auth', $user, User::class, $user->id, null, null, $request);

        return $user->fresh();
    }

    /**
     * Issue a login 2FA challenge after primary password check succeeds.
     * For email channel, generates a fresh single-use 6-digit OTP cached for 10 minutes and emails it.
     */
    public function issueLoginChallenge(User $user): void
    {
        if ($user->two_factor_channel === 'authenticator') {
            return;
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->loginChallengeCacheKey($user->id), [
            'otp_hash' => Hash::make($otp),
            'issued_at' => now()->timestamp,
        ], self::OTP_TTL_SECONDS);

        $this->mailAdapter->sendTwoFactorCodeEmail($user, $otp, (int) (self::OTP_TTL_SECONDS / 60));
    }

    /**
     * Verify login 2FA code (TOTP or cached single-use email OTP) with brute-force lockout protection.
     */
    public function verifyLoginChallenge(User $user, string $code): bool
    {
        $this->ensureNot2faRateLimited($user->id, 'login');
        $cleanCode = preg_replace('/\s+/', '', trim($code)) ?? '';
        $valid = false;

        if ($user->two_factor_channel === 'authenticator' && filled($user->two_factor_secret)) {
            $secret = Crypt::decryptString((string) $user->two_factor_secret);
            $valid = $this->verifyTotp($secret, $cleanCode);
        } else {
            $cached = Cache::get($this->loginChallengeCacheKey($user->id));
            if (is_array($cached) && ! empty($cached['otp_hash'])) {
                $valid = Hash::check($cleanCode, (string) $cached['otp_hash']);
            }
        }

        if (! $valid) {
            RateLimiter::hit($this->rateLimitKey($user->id, 'login'), 60);

            return false;
        }

        RateLimiter::clear($this->rateLimitKey($user->id, 'login'));
        Cache::forget($this->loginChallengeCacheKey($user->id));

        return true;
    }

    /**
     * Revoke all other active sessions AND rotate remember_token (requiring current password).
     */
    public function logoutOtherSessions(User $user, string $currentPassword, Request $request): int
    {
        $this->assertCurrentPassword($user, $currentPassword);

        $currentId = $request->hasSession() ? $request->session()->getId() : '';
        $deleted = 0;

        try {
            $deleted = DB::table('sessions')
                ->where('user_id', (int) $user->id)
                ->when($currentId !== '', fn ($q) => $q->where('id', '!=', $currentId))
                ->delete();
        } catch (\Throwable) {
            $deleted = 0;
        }

        // Rotate remember_token to immediately invalidate persistent remember-me cookies on other devices
        $user->setRememberToken(Str::random(60));
        $user->save();

        if (Auth::check() && (int) Auth::id() === (int) $user->id) {
            Auth::logoutOtherDevices($currentPassword);
        }

        $this->auditLogger->log('security.logout_other_sessions', 'auth', $user, User::class, $user->id, null, [
            'revoked_sessions' => $deleted,
        ], $request);

        return $deleted;
    }

    public function generateBase32Secret(int $length = 20): string
    {
        $secret = '';
        $max = strlen(self::BASE32_ALPHABET) - 1;
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[random_int(0, $max)];
        }

        return $secret;
    }

    /**
     * Compute RFC 6238 6-digit TOTP code for a Base32 secret at a given Unix timestamp.
     */
    public function computeTotp(string $base32Secret, ?int $timestamp = null, int $period = 30): string
    {
        $timeSlice = (int) floor(($timestamp ?? time()) / $period);
        $secretBytes = $this->base32Decode($base32Secret);
        $timeBinary = pack('N*', 0).pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $timeBinary, $secretBytes, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF)
        );

        return str_pad((string) ($truncated % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Verify RFC 6238 TOTP code allowing ±1 time step (±30s clock skew).
     */
    public function verifyTotp(string $base32Secret, string $code, ?int $timestamp = null): bool
    {
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $now = $timestamp ?? time();
        foreach ([-30, 0, 30] as $drift) {
            if (hash_equals($this->computeTotp($base32Secret, $now + $drift), $code)) {
                return true;
            }
        }

        return false;
    }

    private function base32Decode(string $secret): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $binaryString = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($pos === false) {
                continue;
            }
            $binaryString .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($binaryString, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $bytes .= chr((int) bindec($chunk));
            }
        }

        return $bytes;
    }

    private function assertCurrentPassword(User $user, string $currentPassword): void
    {
        if ($currentPassword === '' || ! Hash::check($currentPassword, (string) $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Mật khẩu hiện tại không chính xác.',
            ]);
        }
    }

    private function ensureNot2faRateLimited(int $userId, string $context): void
    {
        $key = $this->rateLimitKey($userId, $context);
        if (RateLimiter::tooManyAttempts($key, self::MAX_2FA_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'code' => "Bạn đã nhập sai mã 2FA quá nhiều lần. Vui lòng thử lại sau {$seconds} giây.",
            ]);
        }
    }

    private function rateLimitKey(int $userId, string $context): string
    {
        return "2fa:rate-limit:{$context}:user:{$userId}";
    }

    private function setupCacheKey(int $userId): string
    {
        return "2fa:payload:setup:user:{$userId}";
    }

    private function loginChallengeCacheKey(int $userId): string
    {
        return "2fa:payload:login:user:{$userId}";
    }
}
