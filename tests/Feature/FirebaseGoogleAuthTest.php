<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Cart;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\UserOauthIdentity;
use App\Services\Auth\FirebaseAuthException;
use App\Services\Auth\FirebaseAuthService;
use App\Services\Auth\FirebaseIdTokenVerifierInterface;
use App\Services\Auth\KreaitFirebaseIdTokenVerifier;
use App\Services\Auth\LaravelHttpGooglePublicKeysHandler;
use App\Services\Auth\VerifiedFirebaseUser;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FirebaseGoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_PROJECT_ID = 'elecweb-huit-test-proj';

    private const TEST_KID = 'test-rsa2048-kid-1';

    /** @var array{privateKeyPem: string, certPem: string}|null */
    private static ?array $ephemeralCert = null;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->disableFirebaseConfig();
    }

    public function test_firebase_routes_and_config_endpoint_honestly_report_disabled_and_never_leak_secrets(): void
    {
        $this->assertTrue(Route::has('auth.firebase.config'));
        $this->assertTrue(Route::has('auth.firebase.google'));
        $this->assertTrue(Route::has('account.security.oauth.google.link'));
        $this->assertTrue(Route::has('account.security.oauth.google.unlink'));

        // Disabled by default
        $disabledResp = $this->getJson('/auth/firebase/config');
        $disabledResp->assertOk()
            ->assertJson([
                'enabled' => false,
                'provider' => FirebaseAuthService::PROVIDER,
                'web_config' => null,
            ]);
        $this->assertNotEmpty($disabledResp->json('reason'));

        // POST /auth/firebase/google returns 503 when disabled
        $token = str_repeat('a', 30).'.'.str_repeat('b', 30).'.'.str_repeat('c', 30);
        $loginDisabled = $this->postJson('/auth/firebase/google', [
            'id_token' => $token,
        ]);
        $loginDisabled->assertStatus(503)
            ->assertJson([
                'status' => 'error',
                'code' => 'firebase_google_disabled',
            ]);
        $this->assertStringNotContainsString($token, $loginDisabled->getContent());

        // Enabled with public web config AND private credentials path configured -> NEVER leaks credentials_path
        $secretPath = '/etc/secrets/super-secret-firebase-sa.json';
        $this->enableFirebaseConfig([
            'credentials_path' => $secretPath,
            'check_revoked' => false,
        ]);

        $enabledResp = $this->getJson('/auth/firebase/config');
        $enabledResp->assertOk()
            ->assertExactJson([
                'enabled' => true,
                'provider' => FirebaseAuthService::PROVIDER,
                'reason' => null,
                'persistence' => 'in_memory',
                'sign_out_after_handshake' => true,
                'web_config' => [
                    'apiKey' => 'AIzaSyTestPublicWebKeyOnly',
                    'authDomain' => 'elecweb-huit-test-proj.firebaseapp.com',
                    'projectId' => self::TEST_PROJECT_ID,
                    'appId' => '1:1234567890:web:abcdef123456',
                ],
            ]);
        $this->assertStringNotContainsString($secretPath, $enabledResp->getContent());
        $this->assertStringNotContainsString('credentials', $enabledResp->getContent());

        // Fail-closed when check_revoked=true but credentials file does not exist
        $this->enableFirebaseConfig([
            'credentials_path' => '/nonexistent/firebase-sa.json',
            'check_revoked' => true,
        ]);
        $this->getJson('/auth/firebase/config')
            ->assertOk()
            ->assertJson(['enabled' => false, 'web_config' => null]);
    }

    public function test_real_kreait_verifier_validates_rs256_x509_claims_caches_certs_and_rejects_invalid_tokens(): void
    {
        $this->enableFirebaseConfig();
        $cert = $this->ephemeralX509Cert();

        Http::fake([
            LaravelHttpGooglePublicKeysHandler::SECURETOKEN_CERTS_URL => Http::response(
                [self::TEST_KID => $cert['certPem']],
                200,
                ['Cache-Control' => 'public, max-age=3600']
            ),
        ]);

        /** @var KreaitFirebaseIdTokenVerifier $verifier */
        $verifier = app(FirebaseIdTokenVerifierInterface::class);
        $this->assertInstanceOf(KreaitFirebaseIdTokenVerifier::class, $verifier);

        $validToken = $this->signJwt([
            'sub' => 'google-uid-valid-001',
            'email' => 'ValidUser@Gmail.com',
            'email_verified' => true,
            'name' => 'Nguyen Ky Su',
            'picture' => 'https://lh3.googleusercontent.com/a/avatar-1',
        ]);

        // 1. Valid token passes RS256 + X.509 verification
        $verified = $verifier->verify($validToken);
        $this->assertSame(self::TEST_PROJECT_ID, $verified->projectId);
        $this->assertSame('google-uid-valid-001', $verified->uid);
        $this->assertSame('validuser@gmail.com', $verified->email);
        $this->assertTrue($verified->emailVerified);
        $this->assertSame('Nguyen Ky Su', $verified->displayName);
        $this->assertSame('google.com', $verified->signInProvider);

        // 2. Second verification hits Laravel PSR-6 cache (only 1 HTTP request total)
        $verifier->verify($validToken);
        Http::assertSentCount(1);

        // 3. Tampered signature fails with 401 invalid_firebase_token
        $parts = explode('.', $validToken);
        $tamperedPayload = $this->base64UrlEncode((string) json_encode([
            'iss' => 'https://securetoken.google.com/'.self::TEST_PROJECT_ID,
            'aud' => self::TEST_PROJECT_ID,
            'sub' => 'attacker-uid',
            'email' => 'attacker@gmail.com',
            'email_verified' => true,
            'iat' => time() - 30,
            'auth_time' => time() - 30,
            'exp' => time() + 3600,
            'firebase' => ['sign_in_provider' => 'google.com'],
        ]));
        $tamperedToken = $parts[0].'.'.$tamperedPayload.'.'.$parts[2];
        $this->assertVerifierFails($verifier, $tamperedToken, 401, 'invalid_firebase_token');

        // 4. Expired token fails with 401 invalid_firebase_token
        $expiredToken = $this->signJwt([
            'iat' => time() - 7200,
            'auth_time' => time() - 7200,
            'exp' => time() - 600,
        ]);
        $this->assertVerifierFails($verifier, $expiredToken, 401, 'invalid_firebase_token');

        // 5. Wrong aud fails with 401 invalid_firebase_token
        $wrongAudToken = $this->signJwt(['aud' => 'wrong-firebase-project']);
        $this->assertVerifierFails($verifier, $wrongAudToken, 401, 'invalid_firebase_token');

        // 6. Wrong iss fails with 401 invalid_firebase_token
        $wrongIssToken = $this->signJwt(['iss' => 'https://securetoken.google.com/wrong-firebase-project']);
        $this->assertVerifierFails($verifier, $wrongIssToken, 401, 'invalid_firebase_token');

        // 7. Non-google sign_in_provider fails with 422 invalid_provider
        $passwordProviderToken = $this->signJwt([
            'firebase' => [
                'sign_in_provider' => 'password',
                'identities' => ['email' => ['user@gmail.com']],
            ],
        ]);
        $this->assertVerifierFails($verifier, $passwordProviderToken, 422, 'invalid_provider');

        // 8. email_verified=false fails with 422 unverified_email
        $unverifiedEmailToken = $this->signJwt([
            'email_verified' => false,
        ]);
        $this->assertVerifierFails($verifier, $unverifiedEmailToken, 422, 'unverified_email');

        // 9. Credentials path placed inside public/ webroot fails closed with 503
        $publicDummy = public_path('index.php');
        $this->enableFirebaseConfig(['credentials_path' => $publicDummy, 'check_revoked' => false]);
        $this->assertVerifierFails($verifier, $validToken, 503, 'firebase_google_disabled');
    }

    public function test_first_time_google_signin_creates_individual_customer_merges_cart_regenerates_session_and_blocks_open_redirect(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->enableFirebaseConfig();
        $this->fakeGooglePublicKeys();

        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();

        // Guest adds 3 units to cart before Google sign-in
        $this->post('/cart/items', [
            'sku' => $product->elecweb_sku,
            'quantity' => 3,
            'customer_reference' => 'U-GOOGLE-1',
        ])->assertRedirect('/cart');

        $oldSessionId = session()->getId();

        $idToken = $this->signJwt([
            'sub' => 'fb-google-uid-new-001',
            'email' => 'new.maker@gmail.com',
            'email_verified' => true,
            'name' => 'Tran Maker',
        ]);

        // Attempt open redirect to external host -> must sanitize to '/'
        $resp = $this->postJson('/auth/firebase/google', [
            'id_token' => $idToken,
            'remember' => false,
            'redirect' => 'https://evil.example/phishing',
        ]);

        $resp->assertOk()
            ->assertJson([
                'status' => 'authenticated',
                'redirect' => '/',
                'created' => true,
                'user' => [
                    'name' => 'Tran Maker',
                    'email' => 'new.maker@gmail.com',
                ],
            ]);

        // Session ID must be regenerated to prevent session fixation
        $this->assertNotSame($oldSessionId, session()->getId());

        $user = User::where('email', 'new.maker@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);

        // Strict customer-only invariants: individual, no Admin RBAC, no HUIT/B2B auto-verification
        $this->assertSame('individual', $user->account_type);
        $this->assertFalse($user->isAdmin());
        $this->assertSame(0, $user->roles()->count());
        $this->assertNull($user->huit_verified_at);
        $this->assertNull($user->b2b_verified_at);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseMissing('user_verifications', ['user_id' => $user->id]);

        // OAuth identity persisted
        $this->assertDatabaseHas('user_oauth_identities', [
            'user_id' => $user->id,
            'provider' => FirebaseAuthService::PROVIDER,
            'project_id' => self::TEST_PROJECT_ID,
            'provider_uid' => 'fb-google-uid-new-001',
            'email' => 'new.maker@gmail.com',
            'email_verified' => true,
        ]);

        // Guest cart merged into authenticated customer's active cart
        $userCart = Cart::where('user_id', $user->id)->where('status', 'active')->with('items')->firstOrFail();
        $this->assertSame(1, $userCart->items->count());
        $this->assertSame(3, (int) $userCart->items->first()->quantity);
        $this->assertSame('U-GOOGLE-1', $userCart->items->first()->customer_reference);

        // Audit log exists and NEVER contains the raw id_token
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.firebase_google_register',
            'actor_id' => $user->id,
        ]);
        $this->assertIdTokenNeverLogged($idToken);
    }

    public function test_returning_linked_user_signs_in_and_preserves_laravel_2fa_without_bypass(): void
    {
        $this->enableFirebaseConfig();
        $this->fakeGooglePublicKeys();

        // Case A: Returning linked user without 2FA
        $user = User::factory()->create([
            'email' => 'returning@gmail.com',
            'password' => 'StrongPass123',
            'account_type' => 'individual',
            'is_active' => true,
            'two_factor_enabled' => false,
        ]);
        UserOauthIdentity::create([
            'user_id' => $user->id,
            'provider' => FirebaseAuthService::PROVIDER,
            'project_id' => self::TEST_PROJECT_ID,
            'provider_uid' => 'fb-uid-returning-1',
            'email' => 'returning@gmail.com',
            'email_verified' => true,
            'linked_at' => now(),
        ]);

        $tokenA = $this->signJwt([
            'sub' => 'fb-uid-returning-1',
            'email' => 'returning@gmail.com',
            'email_verified' => true,
            'name' => 'Returning User',
        ]);

        $this->postJson('/auth/firebase/google', [
            'id_token' => $tokenA,
            'redirect' => '/account/orders',
        ])->assertOk()
            ->assertJson([
                'status' => 'authenticated',
                'redirect' => '/account/orders',
                'created' => false,
                'user' => ['id' => $user->id, 'email' => 'returning@gmail.com'],
            ]);
        $this->assertAuthenticatedAs($user);

        // Logout before Case B
        $this->post('/logout');
        $this->assertGuest();

        // Case B: Returning linked user WITH 2FA enabled -> MUST require 2FA challenge
        $twoFaUser = User::factory()->create([
            'email' => 'twofa.user@gmail.com',
            'password' => 'StrongPass123',
            'account_type' => 'individual',
            'is_active' => true,
            'two_factor_enabled' => true,
            'two_factor_channel' => 'email',
            'two_factor_confirmed_at' => now(),
        ]);
        UserOauthIdentity::create([
            'user_id' => $twoFaUser->id,
            'provider' => FirebaseAuthService::PROVIDER,
            'project_id' => self::TEST_PROJECT_ID,
            'provider_uid' => 'fb-uid-twofa-2',
            'email' => 'twofa.user@gmail.com',
            'email_verified' => true,
            'linked_at' => now(),
        ]);

        $tokenB = $this->signJwt([
            'sub' => 'fb-uid-twofa-2',
            'email' => 'twofa.user@gmail.com',
            'email_verified' => true,
        ]);

        $this->postJson('/auth/firebase/google', [
            'id_token' => $tokenB,
            'redirect' => '/account/security',
        ])->assertOk()
            ->assertExactJson([
                'status' => 'two_factor_required',
                'redirect' => '/two-factor-challenge',
            ]);

        // Must NOT be logged in yet (zero 2FA bypass)
        $this->assertGuest();
        $this->assertSame($twoFaUser->id, session('auth.two_factor_user_id'));
        $this->assertSame('/account/security', session('auth.two_factor_redirect'));
        $this->assertIdTokenNeverLogged($tokenB);
    }

    public function test_disabled_user_is_blocked_with_403(): void
    {
        $this->enableFirebaseConfig();
        $this->fakeGooglePublicKeys();

        // Disabled local user
        $disabledUser = User::factory()->create([
            'email' => 'locked@gmail.com',
            'is_active' => false,
        ]);
        UserOauthIdentity::create([
            'user_id' => $disabledUser->id,
            'provider' => FirebaseAuthService::PROVIDER,
            'project_id' => self::TEST_PROJECT_ID,
            'provider_uid' => 'fb-uid-disabled-1',
            'email' => 'locked@gmail.com',
            'email_verified' => true,
            'linked_at' => now(),
        ]);

        $disabledToken = $this->signJwt([
            'sub' => 'fb-uid-disabled-1',
            'email' => 'locked@gmail.com',
            'email_verified' => true,
        ]);

        $respDisabled = $this->postJson('/auth/firebase/google', [
            'id_token' => $disabledToken,
        ]);
        $respDisabled->assertStatus(403)
            ->assertJson([
                'status' => 'error',
                'code' => 'account_disabled',
            ]);
        $this->assertGuest();
        $this->assertStringNotContainsString($disabledToken, $respDisabled->getContent());
    }

    public function test_revoked_firebase_token_is_blocked_with_403_and_never_logged(): void
    {
        $this->enableFirebaseConfig();

        $this->app->bind(FirebaseIdTokenVerifierInterface::class, fn () => new class implements FirebaseIdTokenVerifierInterface
        {
            public function verify(string $idToken): VerifiedFirebaseUser
            {
                throw new FirebaseAuthException(
                    'token_revoked',
                    'Phiên đăng nhập Google đã bị thu hồi. Vui lòng đăng nhập lại.',
                    403
                );
            }
        });

        $revokedToken = 'revoked.'.str_repeat('x', 40).'.'.str_repeat('y', 40);
        $respRevoked = $this->postJson('/auth/firebase/google', [
            'id_token' => $revokedToken,
        ]);
        $respRevoked->assertStatus(403)
            ->assertJson([
                'status' => 'error',
                'code' => 'token_revoked',
            ]);
        $this->assertGuest();
        $this->assertStringNotContainsString($revokedToken, $respRevoked->getContent());
        $this->assertIdTokenNeverLogged($revokedToken);
    }

    public function test_existing_unlinked_email_forbids_silent_auto_merge_with_409(): void
    {
        $this->enableFirebaseConfig();
        $this->fakeGooglePublicKeys();

        $existingUser = User::factory()->create([
            'email' => 'existing.customer@gmail.com',
            'password' => 'ExistingPass123',
            'is_active' => true,
        ]);

        $idToken = $this->signJwt([
            'sub' => 'fb-uid-unlinked-999',
            'email' => 'existing.customer@gmail.com',
            'email_verified' => true,
        ]);

        $resp = $this->postJson('/auth/firebase/google', [
            'id_token' => $idToken,
        ]);

        $resp->assertStatus(409)
            ->assertJson([
                'status' => 'error',
                'code' => 'account_link_required',
            ]);

        $this->assertGuest();
        $this->assertDatabaseMissing('user_oauth_identities', [
            'user_id' => $existingUser->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.firebase_google_link_required',
            'actor_id' => $existingUser->id,
        ]);
        $this->assertStringNotContainsString($idToken, $resp->getContent());
        $this->assertIdTokenNeverLogged($idToken);
    }

    public function test_explicit_authenticated_link_and_unlink_enforce_current_password_email_match_and_uniqueness(): void
    {
        $this->enableFirebaseConfig();
        $this->fakeGooglePublicKeys();

        $user = User::factory()->create([
            'email' => 'owner@gmail.com',
            'password' => 'OwnerSecret123',
            'is_active' => true,
        ]);

        $otherUser = User::factory()->create([
            'email' => 'other@gmail.com',
            'password' => 'OtherSecret123',
            'is_active' => true,
        ]);

        $matchingToken = $this->signJwt([
            'sub' => 'fb-uid-link-100',
            'email' => 'owner@gmail.com',
            'email_verified' => true,
            'name' => 'Owner Google',
        ]);

        $mismatchedEmailToken = $this->signJwt([
            'sub' => 'fb-uid-mismatch-200',
            'email' => 'someone.else@gmail.com',
            'email_verified' => true,
        ]);

        // 1. Wrong current_password rejected (422)
        $wrongPwdResp = $this->actingAs($user)->postJson('/account/security/oauth/google/link', [
            'current_password' => 'WrongPassword999',
            'id_token' => $matchingToken,
        ]);
        $wrongPwdResp->assertStatus(422)
            ->assertJson(['status' => 'error', 'code' => 'invalid_current_password']);
        $this->assertStringNotContainsString($matchingToken, $wrongPwdResp->getContent());

        // 2. Mismatched email rejected (422 email_mismatch)
        $mismatchResp = $this->actingAs($user)->postJson('/account/security/oauth/google/link', [
            'current_password' => 'OwnerSecret123',
            'id_token' => $mismatchedEmailToken,
        ]);
        $mismatchResp->assertStatus(422)
            ->assertJson(['status' => 'error', 'code' => 'email_mismatch']);

        // 3. Valid current_password + matching email succeeds (200)
        $linkResp = $this->actingAs($user)->postJson('/account/security/oauth/google/link', [
            'current_password' => 'OwnerSecret123',
            'id_token' => $matchingToken,
        ]);
        $linkResp->assertOk()
            ->assertExactJson([
                'status' => 'linked',
                'provider' => FirebaseAuthService::PROVIDER,
                'email' => 'owner@gmail.com',
            ]);

        $this->assertDatabaseHas('user_oauth_identities', [
            'user_id' => $user->id,
            'provider' => FirebaseAuthService::PROVIDER,
            'project_id' => self::TEST_PROJECT_ID,
            'provider_uid' => 'fb-uid-link-100',
            'email' => 'owner@gmail.com',
        ]);

        // Security page reflects linked Google identity
        $this->actingAs($user)->get('/account/security')
            ->assertOk()
            ->assertSee('Đã liên kết')
            ->assertSee('owner@gmail.com');

        // 4. Duplicate link attempt by same user rejected (409)
        $this->actingAs($user)->postJson('/account/security/oauth/google/link', [
            'current_password' => 'OwnerSecret123',
            'id_token' => $matchingToken,
        ])->assertStatus(409)
            ->assertJson(['status' => 'error', 'code' => 'already_linked']);

        // 5. Same UID claimed by another user (even if email matched) rejected (409 identity_already_linked)
        $otherSameUidToken = $this->signJwt([
            'sub' => 'fb-uid-link-100',
            'email' => 'other@gmail.com',
            'email_verified' => true,
        ]);
        $this->actingAs($otherUser)->postJson('/account/security/oauth/google/link', [
            'current_password' => 'OtherSecret123',
            'id_token' => $otherSameUidToken,
        ])->assertStatus(409)
            ->assertJson(['status' => 'error', 'code' => 'identity_already_linked']);

        // 6. Unlink requires valid current_password
        $this->actingAs($user)->deleteJson('/account/security/oauth/google/link', [
            'current_password' => 'WrongPassword999',
        ])->assertStatus(422)
            ->assertJson(['status' => 'error', 'code' => 'invalid_current_password']);

        $this->actingAs($user)->deleteJson('/account/security/oauth/google/link', [
            'current_password' => 'OwnerSecret123',
        ])->assertOk()
            ->assertExactJson([
                'status' => 'unlinked',
                'provider' => FirebaseAuthService::PROVIDER,
            ]);

        $this->assertDatabaseMissing('user_oauth_identities', [
            'user_id' => $user->id,
            'provider' => FirebaseAuthService::PROVIDER,
        ]);

        $this->assertIdTokenNeverLogged($matchingToken);
        $this->assertIdTokenNeverLogged($mismatchedEmailToken);
    }

    public function test_customer_and_admin_logout_invalidate_session_and_emit_firebase_sign_out_signals(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Customer form logout
        $customer = User::factory()->create(['is_active' => true]);
        $customerResp = $this->actingAs($customer)->post('/logout');
        $customerResp->assertRedirect('/')
            ->assertSessionHas('firebase_sign_out', true)
            ->assertHeader('X-ElecWeb-Firebase-SignOut', '1');
        $this->assertGuest();

        // Customer JSON logout
        $customerJsonResp = $this->actingAs($customer)->postJson('/logout');
        $customerJsonResp->assertOk()
            ->assertExactJson([
                'ok' => true,
                'firebase_sign_out' => true,
                'redirect' => '/',
            ])
            ->assertHeader('X-ElecWeb-Firebase-SignOut', '1');
        $this->assertGuest();

        // Admin form logout
        $admin = User::factory()->create(['is_active' => true]);
        $admin->roles()->attach(Role::where('name', 'order_cs_staff')->firstOrFail()->id);

        $adminResp = $this->actingAs($admin)->post('/admin/logout');
        $adminResp->assertRedirect('/admin/login')
            ->assertSessionHas('firebase_sign_out', true)
            ->assertHeader('X-ElecWeb-Firebase-SignOut', '1');
        $this->assertGuest();

        // Admin JSON logout
        $adminJsonResp = $this->actingAs($admin)->postJson('/admin/logout');
        $adminJsonResp->assertOk()
            ->assertExactJson([
                'ok' => true,
                'firebase_sign_out' => true,
                'redirect' => '/admin/login',
            ])
            ->assertHeader('X-ElecWeb-Firebase-SignOut', '1');
        $this->assertGuest();
    }

    private function disableFirebaseConfig(): void
    {
        config()->set('services.firebase', [
            'enabled' => false,
            'project_id' => null,
            'web' => [
                'api_key' => null,
                'auth_domain' => null,
                'project_id' => null,
                'app_id' => null,
            ],
            'credentials_path' => null,
            'check_revoked' => false,
            'clock_leeway_seconds' => 60,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function enableFirebaseConfig(array $overrides = []): void
    {
        config()->set('services.firebase', array_replace_recursive([
            'enabled' => true,
            'project_id' => self::TEST_PROJECT_ID,
            'web' => [
                'api_key' => 'AIzaSyTestPublicWebKeyOnly',
                'auth_domain' => self::TEST_PROJECT_ID.'.firebaseapp.com',
                'project_id' => self::TEST_PROJECT_ID,
                'app_id' => '1:1234567890:web:abcdef123456',
            ],
            'credentials_path' => null,
            'check_revoked' => false,
            'clock_leeway_seconds' => 60,
        ], $overrides));
    }

    private function fakeGooglePublicKeys(): void
    {
        $cert = $this->ephemeralX509Cert();
        Http::fake([
            LaravelHttpGooglePublicKeysHandler::SECURETOKEN_CERTS_URL => Http::response(
                [self::TEST_KID => $cert['certPem']],
                200,
                ['Cache-Control' => 'public, max-age=3600']
            ),
        ]);
    }

    /**
     * @return array{privateKeyPem: string, certPem: string}
     */
    private function ephemeralX509Cert(): array
    {
        if (self::$ephemeralCert !== null) {
            return self::$ephemeralCert;
        }

        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($privateKey, 'OpenSSL must generate an ephemeral RSA-2048 keypair.');

        $csr = openssl_csr_new(['commonName' => 'securetoken.google.com'], $privateKey);
        $this->assertNotFalse($csr, 'OpenSSL must create CSR.');

        $x509 = openssl_csr_sign($csr, null, $privateKey, 1);
        $this->assertNotFalse($x509, 'OpenSSL must self-sign X.509 cert.');

        $privateKeyPem = '';
        $certPem = '';
        openssl_pkey_export($privateKey, $privateKeyPem);
        openssl_x509_export($x509, $certPem);

        self::$ephemeralCert = [
            'privateKeyPem' => $privateKeyPem,
            'certPem' => $certPem,
        ];

        return self::$ephemeralCert;
    }

    /**
     * @param  array<string, mixed>  $claimsOverrides
     */
    private function signJwt(array $claimsOverrides = [], string $kid = self::TEST_KID): string
    {
        $cert = $this->ephemeralX509Cert();
        $now = time();

        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
            'kid' => $kid,
        ];

        $claims = array_merge([
            'iss' => 'https://securetoken.google.com/'.self::TEST_PROJECT_ID,
            'aud' => self::TEST_PROJECT_ID,
            'sub' => 'google-uid-default-001',
            'user_id' => 'google-uid-default-001',
            'iat' => $now - 30,
            'auth_time' => $now - 30,
            'exp' => $now + 3600,
            'email' => 'default.user@gmail.com',
            'email_verified' => true,
            'name' => 'Default User',
            'firebase' => [
                'sign_in_provider' => 'google.com',
                'identities' => [
                    'google.com' => ['109876543210987654321'],
                    'email' => ['default.user@gmail.com'],
                ],
            ],
        ], $claimsOverrides);

        $encodedHeader = $this->base64UrlEncode((string) json_encode($header, JSON_UNESCAPED_SLASHES));
        $encodedPayload = $this->base64UrlEncode((string) json_encode($claims, JSON_UNESCAPED_SLASHES));
        $signingInput = $encodedHeader.'.'.$encodedPayload;

        $signature = '';
        $signed = openssl_sign($signingInput, $signature, $cert['privateKeyPem'], OPENSSL_ALGO_SHA256);
        $this->assertTrue($signed, 'OpenSSL must sign JWT with RS256.');

        return $signingInput.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function assertVerifierFails(
        KreaitFirebaseIdTokenVerifier $verifier,
        string $token,
        int $expectedHttpStatus,
        string $expectedCode,
    ): void {
        try {
            $verifier->verify($token);
            $this->fail("Expected FirebaseAuthException ({$expectedHttpStatus} {$expectedCode}) was not thrown.");
        } catch (FirebaseAuthException $e) {
            $this->assertSame($expectedHttpStatus, $e->httpStatus, "Unexpected HTTP status for {$expectedCode}: {$e->getMessage()}");
            $this->assertSame($expectedCode, $e->errorCode, "Unexpected errorCode: {$e->getMessage()}");
            $this->assertStringNotContainsString($token, $e->getMessage());
        }
    }

    private function assertIdTokenNeverLogged(string $idToken): void
    {
        $segments = explode('.', $idToken);
        $signature = $segments[2] ?? $idToken;

        $allLogs = AuditLog::query()->get();
        foreach ($allLogs as $log) {
            $serialized = json_encode($log->toArray());
            $this->assertStringNotContainsString($idToken, (string) $serialized);
            if (strlen($signature) >= 16) {
                $this->assertStringNotContainsString($signature, (string) $serialized);
            }
        }
    }
}
