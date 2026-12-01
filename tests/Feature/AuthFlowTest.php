<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Mail\VerifyEmailMail;
use App\Models\AuditLog;
use App\Models\Cart;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\UserVerification;
use App\Services\Auth\AuthService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_web_routes_register_auth_cart_admin_and_webhook_without_test_bypass(): void
    {
        $this->assertTrue(Route::has('login'));
        $this->assertTrue(Route::has('cart.show'));
        $this->assertTrue(Route::has('admin.login'));
        $this->assertTrue(Route::has('payment.callback'));

        $this->get('/login')->assertOk();
        $this->get('/cart')->assertOk();
        $this->get('/admin/login')->assertOk();
    }

    public function test_registration_supports_huit_and_b2b_with_pending_verification_and_signed_email(): void
    {
        Mail::fake();

        $resp = $this->post('/register', [
            'account_type' => 'huit_student',
            'name' => 'Nguyen Van SV',
            'phone' => '0901234567',
            'email' => 'sv01@huit.edu.vn',
            'student_or_staff_code' => '2001220123',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'terms' => '1',
        ]);

        $resp->assertRedirect('/verify-email');

        $user = User::where('email', 'sv01@huit.edu.vn')->firstOrFail();
        $this->assertSame('huit_student', $user->account_type);
        $this->assertNull($user->huit_verified_at, 'HUIT account must never be auto-verified in mock mode.');
        $this->assertDatabaseHas('user_verifications', [
            'user_id' => $user->id,
            'verification_type' => 'huit_email',
            'status' => 'pending',
        ]);

        Mail::assertSent(VerifyEmailMail::class, fn (VerifyEmailMail $m) => $m->hasTo('sv01@huit.edu.vn'));

        // Verify signed email URL
        $signedUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->get($signedUrl)->assertRedirect('/');
        $this->assertNotNull($user->fresh()->email_verified_at);

        // B2B registration creates pending b2b_business verification
        $this->post('/logout');
        $b2bResp = $this->post('/register', [
            'account_type' => 'b2b',
            'name' => 'Tran B2B',
            'phone' => '0909998888',
            'email' => 'buyer@acme-vn.com',
            'company_name' => 'Cong ty TNHH ACME',
            'tax_code' => '0312345678',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'terms' => '1',
        ]);
        $b2bResp->assertRedirect('/verify-email');
        $b2bUser = User::where('email', 'buyer@acme-vn.com')->firstOrFail();
        $this->assertSame('pending', UserVerification::where('user_id', $b2bUser->id)->value('status'));
    }

    public function test_login_rate_limits_after_5_failed_attempts_and_blocks_open_redirect(): void
    {
        $user = User::factory()->create([
            'email' => 'maker@elecweb.test',
            'password' => 'ValidPass123',
            'is_active' => true,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'maker@elecweb.test',
                'password' => 'WrongPass999',
            ])->assertSessionHasErrors('email');
        }

        // 6th attempt must be rate-limited even with correct password
        $locked = $this->post('/login', [
            'email' => 'maker@elecweb.test',
            'password' => 'ValidPass123',
        ]);
        $locked->assertSessionHasErrors('email');
        $this->assertGuest();

        // Sanitizer blocks external open redirects
        $authService = app(AuthService::class);
        $this->assertSame('/', $authService->sanitizeRedirect('https://evil.example/phish'));
        $this->assertSame('/', $authService->sanitizeRedirect('//evil.example/phish'));
        $this->assertSame('/cart', $authService->sanitizeRedirect('/cart'));
    }

    public function test_guest_cart_merges_automatically_on_login_and_password_reset_works(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $user = User::factory()->create([
            'email' => 'merge-user@elecweb.test',
            'password' => 'InitialPass123',
            'is_active' => true,
        ]);

        // Guest adds 2 units to cart
        $this->post('/cart/items', [
            'sku' => $product->elecweb_sku,
            'quantity' => 2,
            'customer_reference' => 'U1',
        ])->assertRedirect('/cart');

        // Login merges guest cart into user cart and redirects safely to /checkout?step=1
        $this->post('/login', [
            'email' => 'merge-user@elecweb.test',
            'password' => 'InitialPass123',
            'redirect' => '/checkout?step=1',
        ])->assertRedirect('/checkout?step=1');

        $this->assertAuthenticatedAs($user);
        $userCart = Cart::where('user_id', $user->id)->where('status', 'active')->with('items')->firstOrFail();
        $this->assertSame(1, $userCart->items->count());
        $this->assertSame(2, (int) $userCart->items->first()->quantity);
        $this->assertSame('U1', $userCart->items->first()->customer_reference);

        // Logout and verify password reset flow
        $this->post('/logout');
        $this->post('/forgot-password', ['email' => 'merge-user@elecweb.test'])->assertSessionHas('status');
        Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $m) => $m->hasTo('merge-user@elecweb.test'));

        $token = Password::broker()->createToken($user);
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'merge-user@elecweb.test',
            'password' => 'NewSecurePass456',
            'password_confirmation' => 'NewSecurePass456',
        ])->assertRedirect('/login');

        $this->assertTrue(Hash::check('NewSecurePass456', (string) $user->fresh()->password));
    }

    public function test_oauth_is_explicitly_disabled_and_admin_login_enforces_rbac_and_audit(): void
    {
        $this->seed(DatabaseSeeder::class);

        // OAuth disabled when credentials absent
        $this->get('/auth/google/redirect')->assertRedirect('/login')->assertSessionHasErrors('oauth');

        // Regular customer cannot login to /admin/login
        $customer = User::factory()->create([
            'email' => 'customer@elecweb.test',
            'password' => 'CustomerPass123',
            'is_active' => true,
        ]);

        $this->post('/admin/login', [
            'email' => 'customer@elecweb.test',
            'password' => 'CustomerPass123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.login_denied_no_role',
            'actor_id' => $customer->id,
        ]);

        // Admin user with RBAC role succeeds and logs IP & timestamp
        $admin = User::factory()->create([
            'email' => 'ops-admin@elecweb.test',
            'password' => 'AdminSecure123',
            'is_active' => true,
        ]);
        $admin->roles()->attach(Role::where('name', 'order_cs_staff')->firstOrFail()->id);

        $this->post('/admin/login', [
            'email' => 'ops-admin@elecweb.test',
            'password' => 'AdminSecure123',
        ])->assertRedirect('/admin/orders');

        $admin->refresh();
        $this->assertNotNull($admin->last_login_at);
        $this->assertNotNull($admin->last_login_ip);
        $this->assertTrue(AuditLog::where('action', 'admin.login_succeeded')->where('actor_id', $admin->id)->exists());
    }
}
