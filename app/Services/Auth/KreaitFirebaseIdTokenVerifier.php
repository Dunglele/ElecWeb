<?php

namespace App\Services\Auth;

use Beste\Clock\SystemClock;
use Illuminate\Support\Facades\Cache;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
use Kreait\Firebase\Exception\Auth\RevokedIdToken;
use Kreait\Firebase\Exception\Auth\UserDisabled;
use Kreait\Firebase\Factory;
use Kreait\Firebase\JWT\Action\FetchGooglePublicKeys\WithPsr6Cache;
use Kreait\Firebase\JWT\Action\VerifyIdToken\WithLcobucciJWT;
use Kreait\Firebase\JWT\Error\IdTokenVerificationFailed;
use Kreait\Firebase\JWT\GooglePublicKeys;
use Kreait\Firebase\JWT\IdTokenVerifier;
use Lcobucci\JWT\Token\DataSet;
use Throwable;

/**
 * Verifies Firebase Google ID tokens using the maintained community SDK (`kreait/firebase-php`
 * & `kreait/firebase-tokens` / `lcobucci/jwt` — NOT Google official SDK, zero handcrafted JWT crypto).
 *
 * Security invariants:
 * - Verifies RS256 signature + `kid` against Google's cached public X.509 certificates.
 * - Verifies `aud`, `iss`, `exp`, `iat`, `auth_time`, and `sub` (UID).
 * - Strictly requires `firebase.sign_in_provider === 'google.com'` and `email_verified === true`.
 * - Enforces revocation & disabled-user checks via Firebase Admin SDK when `check_revoked` is enabled;
 *   fails closed if `check_revoked` is requested without a valid service account outside webroot.
 * - NEVER logs or echoes raw ID tokens in exceptions or audit logs.
 */
class KreaitFirebaseIdTokenVerifier implements FirebaseIdTokenVerifierInterface
{
    public function verify(string $idToken): VerifiedFirebaseUser
    {
        $idToken = trim($idToken);
        if ($idToken === '' || substr_count($idToken, '.') !== 2) {
            throw new FirebaseAuthException('invalid_firebase_token', 'Firebase ID token không hợp lệ.', 401);
        }

        $projectId = trim((string) config('services.firebase.project_id', ''));
        if ($projectId === '') {
            throw new FirebaseAuthException(
                'firebase_google_disabled',
                'Đăng nhập Google (Firebase) chưa được cấu hình Project ID trên máy chủ.',
                503
            );
        }

        $leeway = max(0, min(300, (int) config('services.firebase.clock_leeway_seconds', 60)));
        $checkRevoked = (bool) config('services.firebase.check_revoked', false);
        $credentialsPath = trim((string) config('services.firebase.credentials_path', ''));

        if ($credentialsPath !== '') {
            $this->assertCredentialsPathSafe($credentialsPath);
            $claims = $this->verifyWithAdminSdk($credentialsPath, $idToken, $checkRevoked, $leeway);

            return $this->extractAndValidateGoogleClaims($claims, $projectId, $leeway, $checkRevoked);
        }

        if ($checkRevoked) {
            throw new FirebaseAuthException(
                'firebase_google_disabled',
                'Chính sách kiểm tra thu hồi token Firebase yêu cầu tệp credentials dịch vụ đặt ngoài thư mục webroot.',
                503
            );
        }

        $claims = $this->verifyWithPublicCerts($projectId, $idToken, $leeway);

        return $this->extractAndValidateGoogleClaims($claims, $projectId, $leeway, false);
    }

    /**
     * Verify ID token via `kreait/firebase-php` Admin Auth client (supports revocation & disabled user checks).
     *
     * @return array<string, mixed>
     */
    private function verifyWithAdminSdk(string $credentialsPath, string $idToken, bool $checkRevoked, int $leeway): array
    {
        try {
            $psr6Cache = new LaravelPsr6CachePool(Cache::store());
            $auth = (new Factory)
                ->withServiceAccount($credentialsPath)
                ->withVerifierCache($psr6Cache)
                ->createAuth();

            $verified = $auth->verifyIdToken($idToken, $checkRevoked, $leeway);
            $claims = $this->claimsToArray($verified->claims());

            if ($checkRevoked) {
                $uid = trim((string) ($claims['sub'] ?? ''));
                if ($uid !== '') {
                    $userRecord = $auth->getUser($uid);
                    if ($userRecord->disabled) {
                        throw new FirebaseAuthException(
                            'account_disabled',
                            'Tài khoản Google/Firebase này đã bị vô hiệu hóa.',
                            403
                        );
                    }
                }
            }

            return $claims;
        } catch (RevokedIdToken) {
            throw new FirebaseAuthException(
                'token_revoked',
                'Phiên đăng nhập Google đã bị thu hồi. Vui lòng đăng nhập lại.',
                403
            );
        } catch (UserDisabled) {
            throw new FirebaseAuthException(
                'account_disabled',
                'Tài khoản Google/Firebase này đã bị vô hiệu hóa.',
                403
            );
        } catch (FailedToVerifyToken) {
            throw new FirebaseAuthException(
                'invalid_firebase_token',
                'Xác thực Firebase ID token thất bại hoặc token đã hết hạn.',
                401
            );
        } catch (FirebaseAuthException $e) {
            throw $e;
        } catch (Throwable) {
            throw new FirebaseAuthException(
                'invalid_firebase_token',
                'Không thể xác thực Firebase ID token vào lúc này.',
                401
            );
        }
    }

    /**
     * Verify ID token using `kreait/firebase-tokens` (RS256 + cached Google public X.509 certificates).
     *
     * @return array<string, mixed>
     */
    private function verifyWithPublicCerts(string $projectId, string $idToken, int $leeway): array
    {
        try {
            $clock = SystemClock::create();
            $psr6Cache = new LaravelPsr6CachePool(Cache::store());
            $innerKeyHandler = new LaravelHttpGooglePublicKeysHandler($clock);
            $cachedKeyHandler = new WithPsr6Cache($innerKeyHandler, $psr6Cache, $clock);
            $keys = new GooglePublicKeys($cachedKeyHandler, $clock);
            $verifier = new IdTokenVerifier(new WithLcobucciJWT($projectId, $keys, $clock));

            $token = $verifier->verifyIdTokenWithLeeway($idToken, $leeway);

            return $token->payload();
        } catch (IdTokenVerificationFailed) {
            throw new FirebaseAuthException(
                'invalid_firebase_token',
                'Xác thực Firebase ID token thất bại, sai dự án hoặc token đã hết hạn.',
                401
            );
        } catch (Throwable) {
            throw new FirebaseAuthException(
                'invalid_firebase_token',
                'Không thể xác thực Firebase ID token vào lúc này.',
                401
            );
        }
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function extractAndValidateGoogleClaims(
        array $claims,
        string $expectedProjectId,
        int $leeway,
        bool $revocationChecked
    ): VerifiedFirebaseUser {
        $aud = $claims['aud'] ?? null;
        $audMatches = is_array($aud)
            ? in_array($expectedProjectId, $aud, true)
            : ((string) $aud === $expectedProjectId);

        if (! $audMatches) {
            throw new FirebaseAuthException('invalid_firebase_token', 'Token không khớp dự án Firebase được cấu hình.', 401);
        }

        $expectedIss = 'https://securetoken.google.com/'.$expectedProjectId;
        if ((string) ($claims['iss'] ?? '') !== $expectedIss) {
            throw new FirebaseAuthException('invalid_firebase_token', 'Issuer của Firebase ID token không hợp lệ.', 401);
        }

        $uid = trim((string) ($claims['sub'] ?? ''));
        if ($uid === '' || strlen($uid) > 128) {
            throw new FirebaseAuthException('invalid_firebase_token', 'Định danh UID trong Firebase ID token không hợp lệ.', 401);
        }

        $now = time();

        $exp = $this->normalizeTimestamp($claims['exp'] ?? null);
        if ($exp === null || $exp <= ($now - $leeway)) {
            throw new FirebaseAuthException('invalid_firebase_token', 'Firebase ID token đã hết hạn hoặc thiếu thời điểm hết hạn (exp).', 401);
        }

        $iat = $this->normalizeTimestamp($claims['iat'] ?? null);
        if ($iat === null || $iat > ($now + $leeway)) {
            throw new FirebaseAuthException('invalid_firebase_token', 'Thời điểm cấp phát (iat) của Firebase ID token không hợp lệ.', 401);
        }

        $authTime = $this->normalizeTimestamp($claims['auth_time'] ?? null);
        if ($authTime === null || $authTime > ($now + $leeway)) {
            throw new FirebaseAuthException('invalid_firebase_token', 'Thời điểm xác thực (auth_time) không hợp lệ.', 401);
        }

        $firebaseClaim = is_array($claims['firebase'] ?? null) ? $claims['firebase'] : [];
        $signInProvider = (string) ($firebaseClaim['sign_in_provider'] ?? '');
        if ($signInProvider !== 'google.com') {
            throw new FirebaseAuthException(
                'invalid_provider',
                'Chỉ chấp nhận đăng nhập bằng nhà cung cấp Google (google.com).',
                422
            );
        }

        $email = strtolower(trim((string) ($claims['email'] ?? '')));
        $emailVerified = ($claims['email_verified'] ?? false) === true;

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new FirebaseAuthException('invalid_firebase_token', 'Firebase ID token không chứa địa chỉ email hợp lệ.', 422);
        }

        if (! $emailVerified) {
            throw new FirebaseAuthException(
                'unverified_email',
                'Tài khoản Google cần có email đã được xác thực mới có thể đăng nhập.',
                422
            );
        }

        $googleIdentities = $firebaseClaim['identities']['google.com'] ?? null;
        $providerSubject = (is_array($googleIdentities) && isset($googleIdentities[0]) && is_scalar($googleIdentities[0]))
            ? trim((string) $googleIdentities[0])
            : null;

        $displayName = isset($claims['name']) && is_scalar($claims['name'])
            ? trim((string) $claims['name'])
            : null;

        $avatarUrl = null;
        if (isset($claims['picture']) && is_string($claims['picture']) && str_starts_with($claims['picture'], 'https://')) {
            $avatarUrl = mb_substr($claims['picture'], 0, 500);
        }

        return new VerifiedFirebaseUser(
            projectId: $expectedProjectId,
            uid: $uid,
            providerSubject: $providerSubject !== '' ? $providerSubject : null,
            email: $email,
            emailVerified: true,
            displayName: $displayName !== '' ? $displayName : null,
            avatarUrl: $avatarUrl,
            signInProvider: $signInProvider,
            authTime: $authTime,
            revocationChecked: $revocationChecked,
        );
    }

    /**
     * Prevent accidental exposure of Firebase Admin service account JSON inside public/ webroot.
     */
    private function assertCredentialsPathSafe(string $credentialsPath): void
    {
        $realFile = realpath($credentialsPath);
        if ($realFile === false || ! is_file($realFile) || ! is_readable($realFile)) {
            throw new FirebaseAuthException(
                'firebase_google_disabled',
                'Không tìm thấy hoặc không thể đọc tệp credentials Firebase trên máy chủ.',
                503
            );
        }

        $realPublic = realpath(public_path());
        if ($realPublic !== false && str_starts_with($realFile, rtrim($realPublic, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            throw new FirebaseAuthException(
                'firebase_google_disabled',
                'Cấu hình bảo mật không hợp lệ: tệp credentials Firebase không được phép đặt trong thư mục public/.',
                503
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function claimsToArray(DataSet $claims): array
    {
        $all = $claims->all();
        foreach (['exp', 'iat', 'auth_time', 'nbf'] as $timeClaim) {
            if (isset($all[$timeClaim]) && $all[$timeClaim] instanceof \DateTimeInterface) {
                $all[$timeClaim] = $all[$timeClaim]->getTimestamp();
            }
        }

        return $all;
    }

    private function normalizeTimestamp(mixed $value): ?int
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->getTimestamp();
        }
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return (int) $value;
        }

        return null;
    }
}
