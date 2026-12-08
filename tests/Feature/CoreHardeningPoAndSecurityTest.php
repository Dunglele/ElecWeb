<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\RfqStatus;
use App\Enums\RmaStatus;
use App\Events\ProductStockBecameAvailable;
use App\Mail\TwoFactorCodeMail;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CreditAccount;
use App\Models\IdempotencyKey;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductDocument;
use App\Models\Rfq;
use App\Models\RfqItem;
use App\Models\Rma;
use App\Models\RmaItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Account\SecurityService;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use App\Services\Checkout\IdempotencyConflictException;
use App\Services\Checkout\IdempotencyService;
use App\Services\Checkout\PoCreditService;
use App\Services\Documents\PdfService;
use App\Services\Inventory\InventoryService;
use App\Services\Orders\OrderTransitionService;
use App\Services\Payments\MomoGateway;
use App\Services\Payments\VietQrGateway;
use App\Services\Payments\VnpayGateway;
use App\Services\Settings\RuntimeSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CoreHardeningPoAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_idempotency_rolls_back_atomically_on_failure_and_allows_safe_retry(): void
    {
        $service = app(IdempotencyService::class);
        $user = User::factory()->create();

        try {
            $service->execute(
                scope: 'test.atomic',
                actorType: 'user',
                actorIdentifier: "user:{$user->id}",
                userId: $user->id,
                rawKey: 'atomic-key-1',
                canonicalPayload: ['amount' => '100.00'],
                operation: function (): array {
                    throw new RuntimeException('Simulated mid-transaction crash');
                }
            );
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException) {
            // Expected crash
        }

        // Because key creation & operation run in ONE transaction, failed run leaves ZERO stale key row
        $this->assertSame(0, IdempotencyKey::count());

        // Retrying with the exact same key & payload now succeeds cleanly
        $ok = $service->execute(
            scope: 'test.atomic',
            actorType: 'user',
            actorIdentifier: "user:{$user->id}",
            userId: $user->id,
            rawKey: 'atomic-key-1',
            canonicalPayload: ['amount' => '100.00'],
            operation: fn (): array => ['response_code' => 201, 'payload' => ['ok' => true]]
        );
        $this->assertFalse($ok['replayed']);
        $this->assertSame('completed', $ok['record']->status);

        // Replaying with identical payload returns cached result
        $replayed = $service->execute(
            scope: 'test.atomic',
            actorType: 'user',
            actorIdentifier: "user:{$user->id}",
            userId: $user->id,
            rawKey: 'atomic-key-1',
            canonicalPayload: ['amount' => '100.00'],
            operation: fn (): array => $this->fail('Should not re-execute operation on valid replay')
        );
        $this->assertTrue($replayed['replayed']);
        $this->assertTrue((bool) $replayed['payload']['ok']);
    }

    public function test_checkout_canonical_hash_rejects_mutated_payload_and_replays_after_cart_converted(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $userA = User::factory()->create(['email' => 'idem-a@elecweb.test']);
        $userB = User::factory()->create(['email' => 'idem-b@elecweb.test']);
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();

        $cartService = app(CartService::class);
        $checkoutService = app(CheckoutService::class);

        $cartA = $cartService->current($userA, 'sess-a');
        $cartService->addItem($cartA, $product, 2, 'U1');

        $details = [
            'address_name' => 'User A', 'address_phone' => '0901234567', 'address_email' => 'idem-a@elecweb.test',
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => false, 'vat_invoice_requested' => false,
        ];

        $first = $checkoutService->placeOrder($cartA, $details, 'vietqr', 'same-checkout-key-01', $userA, 'sess-a');
        $this->assertFalse($first['replayed']);

        // Valid retry AFTER cart is already converted replays the exact original order without demanding a new cart
        $replay = $checkoutService->placeOrder($cartA->fresh(), $details, 'vietqr', 'same-checkout-key-01', $userA, 'sess-a');
        $this->assertTrue($replay['replayed']);
        $this->assertSame($first['order']->id, $replay['order']->id);

        // Mutating VAT or address with the SAME idempotency key MUST trigger IdempotencyConflictException (409)
        $mutated = array_merge($details, ['vat_invoice_requested' => true, 'vat_company_name' => 'Changed Co', 'vat_tax_code' => '0311111111', 'vat_address' => 'HCM', 'vat_email' => 'vat@a.test']);
        try {
            $checkoutService->placeOrder($cartA->fresh(), $mutated, 'vietqr', 'same-checkout-key-01', $userA, 'sess-a');
            $this->fail('Expected IdempotencyConflictException when VAT payload mutated with same key');
        } catch (IdempotencyConflictException) {
            $this->assertTrue(true);
        }

        // Different actor (User B) using identical raw key does NOT see User A's cached order
        $cartB = $cartService->current($userB, 'sess-b');
        $cartService->addItem($cartB, $product, 1, 'U2');
        $detailsB = array_merge($details, ['address_name' => 'User B', 'address_email' => 'idem-b@elecweb.test']);
        $orderB = $checkoutService->placeOrder($cartB, $detailsB, 'vietqr', 'same-checkout-key-01', $userB, 'sess-b');
        $this->assertFalse($orderB['replayed']);
        $this->assertNotSame($first['order']->id, $orderB['order']->id);
    }

    public function test_cart_aggregates_sku_across_designators_filters_saved_for_later_add_many_atomic_and_mixed_vat_category_coupon(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cartService = app(CartService::class);
        $user = User::factory()->create();

        $mcu = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail(); // 165,000
        $relay = Product::where('elecweb_sku', 'EW-RLY-G5LE-14-DC5')->firstOrFail(); // 26,000

        // Configure mixed VAT rates: MCU = 8% (0.0800), Relay = 10% (0.1000)
        $mcu->update(['vat_rate' => '0.0800', 'base_price' => '100000.0000']);
        $mcu->priceTiers()->update(['unit_price' => '100000.0000']);
        $relay->update(['vat_rate' => '0.1000', 'base_price' => '200000.0000']);
        $relay->priceTiers()->update(['unit_price' => '200000.0000']);

        InventoryBalance::where('product_id', $mcu->id)->update(['on_hand' => 10, 'reserved' => 0]);

        $cart = $cartService->current($user, 'cart-agg-1');

        // 1. Aggregated stock check across distinct Designators: 6 + 6 = 12 > stock 10 must fail on 2nd add
        $cartService->addItem($cart, $mcu, 6, 'U1-U6');
        try {
            $cartService->addItem($cart, $mcu, 6, 'U7-U12');
            $this->fail('Expected ValidationException when aggregated qty across Designators exceeds stock 10');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // 2. addMany() ALL-OR-NOTHING preserves existing cart quantity if any entry fails
        try {
            $cartService->addMany($cart, [
                ['product_id' => $relay->id, 'quantity' => 1, 'customer_reference' => 'K1'],
                ['product_id' => $mcu->id, 'quantity' => 999, 'customer_reference' => 'BAD'],
            ]);
            $this->fail('Expected addMany to roll back on insufficient stock');
        } catch (ValidationException) {
            $this->assertSame(1, $cart->items()->count(), 'addMany must roll back all additions on failure.');
            $this->assertSame(6, (int) $cart->items()->first()->quantity);
        }

        // 3. Drop stock below existing cart qty & corrupt MOQ -> evaluateCart must NOT throw 500; disables checkout safely
        $cartService->updateItem($cart, $cart->items()->first(), 1, 'U1');
        $cartService->addItem($cart, $relay, 1, 'K1');
        // Add a saved_for_later item that MUST be excluded from active subtotal & stock totals
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $mcu->id,
            'quantity' => 5,
            'customer_reference' => 'SAVED',
            'unit_price_cached' => '100000.0000',
            'saved_for_later' => true,
        ]);

        // Category-scoped coupon (20% ONLY on MCU category) with mixed 8% / 10% VAT rates:
        // MCU subtotal = 100,000 -> 20% discount = 20,000 -> net = 80,000 -> VAT 8% = 6,400.00
        // Relay subtotal = 200,000 -> 0 discount -> net = 200,000 -> VAT 10% = 20,000.00
        // Exact invoice VAT = 26,400.00 (NOT broken global ratio!)
        $mcuCategory = Category::findOrFail($mcu->category_id);
        Coupon::create([
            'code' => 'MCU20CAT',
            'name' => 'Giảm 20% riêng danh mục MCU',
            'discount_type' => 'percent',
            'discount_value' => '20.00',
            'min_order_amount' => '0.00',
            'eligible_account_type' => 'all',
            'applicable_category_id' => $mcuCategory->id,
            'is_active' => true,
        ]);

        $cartService->applyCoupon($cart, 'MCU20CAT', $user);
        $quote = $cartService->quote($cart->fresh(), [], $user);

        $this->assertTrue($quote['can_checkout']);
        $this->assertCount(2, $quote['lines'], 'saved_for_later items must be excluded from active checkout lines.');
        $this->assertSame('300000.00', $quote['totals']['subtotal']);
        $this->assertSame('20000.00', $quote['totals']['discount']);
        $this->assertSame('26400.00', $quote['totals']['vat']);
        $this->assertSame('306400.00', $quote['totals']['total']);

        // Now drop stock to 0 -> evaluateCart safely reports warning & can_checkout=false without 500
        InventoryBalance::where('product_id', $mcu->id)->update(['on_hand' => 0, 'reserved' => 0]);
        $unsafeQuote = $cartService->quote($cart->fresh(), [], $user);
        $this->assertFalse($unsafeQuote['can_checkout']);
        $this->assertNotEmpty($unsafeQuote['warnings']);
    }

    public function test_stub_payment_gateways_fail_closed_in_production_even_when_secret_is_configured(): void
    {
        config([
            'payments.mode' => 'production',
            'payments.gateways.vietqr.webhook_secret' => 'prod-secret-placeholder',
            'payments.gateways.vnpay.webhook_secret' => 'prod-secret-placeholder',
            'payments.gateways.momo.webhook_secret' => 'prod-secret-placeholder',
        ]);

        $order = new Order(['order_code' => 'EW-PROD-GUARD', 'grand_total' => '100000.00', 'currency' => 'VND']);
        $payment = new Payment(['id' => 1]);
        $payload = ['order_code' => 'EW-PROD-GUARD', 'gateway_transaction_id' => 'TX1', 'amount' => '100000.00', 'currency' => 'VND', 'status' => 'succeeded'];

        foreach ([new VietQrGateway, new VnpayGateway, new MomoGateway] as $gw) {
            $this->assertTrue($gw->isMock(), $gw->code().' stub must always report isMock=true');
            $sig = $gw->signPayload($payload);
            $this->assertFalse($gw->verifySignature($payload, $sig), $gw->code().' stub must fail-closed on webhook verify in production');

            try {
                $gw->initiate($order, $payment);
                $this->fail($gw->code().' stub must throw RuntimeException on initiate in production');
            } catch (RuntimeException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_po_credit_p6_09_lifecycle_approve_settle_reject_and_cancel_release_once(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        Mail::fake();

        $b2b = User::factory()->create([
            'email' => 'b2b@company.vn',
            'account_type' => 'b2b',
            'b2b_verified_at' => now(),
            'is_active' => true,
        ]);
        $ops = User::factory()->create(['is_active' => true]);
        $ops->roles()->attach(Role::where('name', 'order_cs_staff')->firstOrFail()->id);
        $accountant = User::factory()->create(['is_active' => true]);
        $accountant->roles()->attach(Role::where('name', 'accountant')->firstOrFail()->id);

        $mcu = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail(); // 165,000 + 10% = 181,500
        $poService = app(PoCreditService::class);
        $cartService = app(CartService::class);
        $checkoutService = app(CheckoutService::class);

        // Policy default: without active admin-approved credit_account, PO is NOT eligible
        $this->assertFalse($poService->checkEligibility($b2b, '181500.00')['eligible']);

        $credit = CreditAccount::create([
            'user_id' => $b2b->id,
            'status' => 'active',
            'credit_limit' => '1000000.00',
            'credit_used' => '0.00',
            'payment_terms_days' => 30,
            'approved_by' => $accountant->id,
            'approved_at' => now(),
        ]);

        // Place PO order 1 (will be approved & settled)
        $cart1 = $cartService->current($b2b, 'po-s1');
        $cartService->addItem($cart1, $mcu, 2, 'U1-U2'); // 330,000 + 33,000 VAT = 363,000.00
        $poPdf = UploadedFile::fake()->create('po-2026-001.pdf', 12, 'application/pdf');

        $res1 = $checkoutService->placeOrder($cart1, [
            'address_name' => 'ACME Lab', 'address_phone' => '0901234567', 'address_email' => 'b2b@company.vn',
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => false, 'vat_invoice_requested' => false,
        ], 'po', 'po-idem-1', $b2b, 'po-s1', 'PO-2026-001', $poPdf);

        $order1 = $res1['order'];
        $this->assertSame(OrderStatus::PendingPoApproval, $order1->status);
        $this->assertSame('po_pending', $order1->payment_status);
        $this->assertNotNull($order1->po_document_path);
        Storage::disk('local')->assertExists($order1->po_document_path);
        $this->assertSame('363000.00', (string) $credit->fresh()->credit_used);

        // Staff without orders.approve_po gets 403
        $this->actingAs($ops)->post("/admin/orders/{$order1->id}/po/approve")->assertForbidden();

        // Accountant approves PO -> confirmed, po_approved, NO double debit on credit_used
        $this->actingAs($accountant)->post("/admin/orders/{$order1->id}/po/approve", ['note' => 'OK hạn mức'])->assertRedirect();
        $order1->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order1->status);
        $this->assertSame('po_approved', $order1->payment_status);
        $this->assertNotNull($order1->po_due_date);
        $this->assertSame('363000.00', (string) $credit->fresh()->credit_used);

        // Postpaid settlement restores credit_used and marks order paid
        $this->actingAs($accountant)->post("/admin/orders/{$order1->id}/po/settle", ['amount' => '363000.00', 'note' => 'UNC #99'])->assertRedirect();
        $this->assertSame('paid', $order1->fresh()->payment_status);
        $this->assertSame('0.00', (string) $credit->fresh()->credit_used);

        // Place PO order 2 (will be rejected -> releases stock & credit exactly once)
        $cart2 = $cartService->current($b2b, 'po-s2');
        $cartService->addItem($cart2, $mcu, 1, 'U3'); // 181,500.00
        $res2 = $checkoutService->placeOrder($cart2, [
            'address_name' => 'ACME Lab', 'address_phone' => '0901234567', 'address_email' => 'b2b@company.vn',
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => false, 'vat_invoice_requested' => false,
        ], 'po', 'po-idem-2', $b2b, 'po-s2', 'PO-2026-002');

        $order2 = $res2['order'];
        $this->assertSame('181500.00', (string) $credit->fresh()->credit_used);
        $this->actingAs($accountant)->post("/admin/orders/{$order2->id}/po/reject", ['reason' => 'Thiếu chữ ký giám đốc'])->assertRedirect();

        $this->assertSame(OrderStatus::Cancelled, $order2->fresh()->status);
        $this->assertSame('0.00', (string) $credit->fresh()->credit_used);
        // Calling release again is idempotent (no double release)
        $this->assertFalse($poService->releaseCreditForOrder($order2, 'duplicate'));
    }

    public function test_rfq_server_trusted_conversion_and_inventory_restock_event_and_pdf_service(): void
    {
        $this->seed(DatabaseSeeder::class);
        Event::fake([ProductStockBecameAvailable::class]);

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();

        // RFQ with 2 separate lines of the SAME SKU using server-approved discounted unit price 120,000
        $rfq = Rfq::create([
            'rfq_code' => 'RFQ-20261201-01',
            'user_id' => $owner->id,
            'status' => RfqStatus::Quoted,
            'currency' => 'VND',
            'contact_email' => $owner->email,
            'valid_until' => now()->addDays(7),
        ]);
        RfqItem::create(['rfq_id' => $rfq->id, 'product_id' => $product->id, 'requested_mpn' => $product->mpn, 'requested_qty' => 3, 'quoted_unit_price' => '120000.0000']);
        RfqItem::create(['rfq_id' => $rfq->id, 'product_id' => $product->id, 'requested_mpn' => $product->mpn, 'requested_qty' => 2, 'quoted_unit_price' => '120000.0000']);

        $checkoutService = app(CheckoutService::class);
        $details = [
            'address_name' => 'RFQ Buyer', 'address_phone' => '0901234567', 'address_email' => $owner->email,
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => false, 'vat_invoice_requested' => false,
        ];

        // Non-owner rejected with 403
        try {
            $checkoutService->placeOrderFromApprovedRfq($rfq, $otherUser, $details, 'vietqr', 'rfq-idem-bad');
            $this->fail('Expected 403 for non-owner RFQ conversion');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Owner converts cleanly using ONLY server quoted_unit_price (5 * 120,000 = 600,000 + 10% VAT = 660,000)
        $converted = $checkoutService->placeOrderFromApprovedRfq($rfq, $owner, $details, 'vietqr', 'rfq-idem-ok');
        $order = $converted['order'];
        $this->assertSame('600000.00', (string) $order->subtotal_amount);
        $this->assertSame('660000.00', (string) $order->grand_total);
        $this->assertSame(5, (int) InventoryBalance::where('product_id', $product->id)->value('reserved'));
        $this->assertSame(RfqStatus::ConvertedToOrder, $rfq->fresh()->status);

        // Cancel via OrderTransitionService releases all 5 reserved units
        app(OrderTransitionService::class)->cancelOrder($order, $owner, 'Đổi kế hoạch');
        $this->assertSame(0, (int) InventoryBalance::where('product_id', $product->id)->value('reserved'));

        // Idempotent RMA restock + Watchlist ProductStockBecameAvailable event when crossing 0 -> >0
        InventoryBalance::where('product_id', $product->id)->update(['on_hand' => 0, 'reserved' => 0]);
        $orderItem = OrderItem::where('order_id', $order->id)->firstOrFail();
        $rma = Rma::create([
            'rma_code' => 'RMA-20261201-99',
            'order_id' => $order->id,
            'user_id' => $owner->id,
            'status' => RmaStatus::Inspected,
            'reason_category' => 'wrong_item',
            'description' => 'Unopened return',
        ]);
        $rmaItem = RmaItem::create([
            'rma_id' => $rma->id,
            'order_item_id' => $orderItem->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'restockable' => true,
        ]);

        $inv = app(InventoryService::class);
        $this->assertTrue($inv->restockFromRmaItem($rmaItem));
        $this->assertFalse($inv->restockFromRmaItem($rmaItem), 'Second restock must be idempotent no-op.');
        $this->assertSame(3, (int) InventoryBalance::where('product_id', $product->id)->value('on_hand'));
        Event::assertDispatched(ProductStockBecameAvailable::class, fn ($e) => $e->productId === $product->id && $e->availableAfter === 3);

        // PdfService renders real PDF with Vietnamese Unicode
        $pdfBytes = app(PdfService::class)->render('<html><body><h1>Báo giá ElecWeb HUIT — Tiếng Việt</h1></body></html>');
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
    }

    public function test_account_security_p6_10_requires_password_confirm_two_step_totp_and_remember_token_revocation(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'sec-user@elecweb.test',
            'password' => 'MySecretPass123',
            'remember_token' => 'old-remember-token-xyz',
            'is_active' => true,
        ]);

        // 1. Enable 2FA without current_password fails validation
        $this->actingAs($user)->post('/account/security/two-factor', ['channel' => 'authenticator'])
            ->assertSessionHasErrors('current_password');
        $this->assertFalse((bool) $user->fresh()->two_factor_enabled);

        // 2. Step 1 with correct current_password generates TOTP secret WITHOUT enabling 2FA yet
        $step1 = $this->actingAs($user)->post('/account/security/two-factor', [
            'current_password' => 'MySecretPass123',
            'channel' => 'authenticator',
        ]);
        $step1->assertRedirect('/account/security');
        $setup = session('two_factor_setup');
        $this->assertIsArray($setup);
        $this->assertNotEmpty($setup['secret']);
        $this->assertFalse((bool) $user->fresh()->two_factor_enabled, '2FA must stay disabled until confirmation code verified.');
        $this->assertIsArray(Cache::get("2fa:payload:setup:user:{$user->id}"));

        // Regression: wrong setup code increments rate limit WITHOUT deleting pending challenge; 5 failures lock out
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->actingAs($user)->post('/account/security/two-factor', [
                'current_password' => 'MySecretPass123',
                'channel' => 'authenticator',
                'code' => '000000',
            ])->assertSessionHasErrors('code');
            $this->assertIsArray(Cache::get("2fa:payload:setup:user:{$user->id}"), "Pending setup must survive invalid code attempt {$attempt}.");
        }

        // 6th attempt is locked out even if valid code supplied while inside lockout window
        $totpCode = app(SecurityService::class)->computeTotp((string) $setup['secret']);
        $this->actingAs($user)->post('/account/security/two-factor', [
            'current_password' => 'MySecretPass123',
            'channel' => 'authenticator',
            'code' => $totpCode,
        ])->assertSessionHasErrors('code');
        $this->assertFalse((bool) $user->fresh()->two_factor_enabled);

        // After lockout window expires (simulate TTL clear), valid TOTP code activates 2FA cleanly
        RateLimiter::clear("2fa:rate-limit:setup:user:{$user->id}");

        // 3. Step 2 with valid RFC 6238 TOTP code activates 2FA
        $this->actingAs($user)->post('/account/security/two-factor', [
            'current_password' => 'MySecretPass123',
            'channel' => 'authenticator',
            'code' => $totpCode,
        ])->assertRedirect('/account/security');

        $user->refresh();
        $this->assertTrue((bool) $user->two_factor_enabled);
        $this->assertSame('authenticator', $user->two_factor_channel);

        // 4. Logout & login triggers /two-factor-challenge; valid TOTP completes login
        $this->post('/logout');
        $this->post('/login', [
            'email' => 'sec-user@elecweb.test',
            'password' => 'MySecretPass123',
        ])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/two-factor-challenge', ['code' => $totpCode])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        // 5. Logout other sessions requires current_password, deletes other DB sessions & rotates remember_token
        DB::table('sessions')->insert([
            'id' => 'other-device-session-id',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.2',
            'user_agent' => 'Other Browser',
            'payload' => 'x',
            'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($user)->post('/account/security/logout-others', ['current_password' => 'WrongPass'])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)->post('/account/security/logout-others', ['current_password' => 'MySecretPass123'])
            ->assertRedirect('/account/security');

        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-session-id']);
        $this->assertNotSame('old-remember-token-xyz', (string) $user->fresh()->remember_token);

        // 6. Disable 2FA requires current_password
        $this->actingAs($user)->delete('/account/security/two-factor', ['current_password' => 'WrongPass'])
            ->assertSessionHasErrors('current_password');
        $this->actingAs($user)->delete('/account/security/two-factor', ['current_password' => 'MySecretPass123'])
            ->assertRedirect('/account/security');
        $this->assertFalse((bool) $user->fresh()->two_factor_enabled);

        // 7. Email 2FA channel sends cached OTP email via TwoFactorCodeMail
        $this->actingAs($user)->post('/account/security/two-factor', [
            'current_password' => 'MySecretPass123',
            'channel' => 'email',
        ])->assertRedirect('/account/security');
        Mail::assertSent(TwoFactorCodeMail::class, fn (TwoFactorCodeMail $m) => $m->hasTo('sec-user@elecweb.test'));
    }

    public function test_laravel_13_prevent_request_forgery_enforces_csrf_on_web_but_exempts_hmac_payment_webhook(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $user = User::factory()->create();
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $cart = app(CartService::class)->current($user, 'csrf-s1');
        app(CartService::class)->addItem($cart, $product, 1, 'U1');

        $order = app(CheckoutService::class)->placeOrder($cart, [
            'address_name' => 'CSRF Buyer', 'address_phone' => '0901234567', 'address_email' => $user->email,
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => false, 'vat_invoice_requested' => false,
        ], 'vietqr', 'csrf-order-1', $user, 'csrf-s1')['order'];

        $gateway = new VietQrGateway;
        $payload = [
            'order_code' => $order->order_code,
            'gateway_transaction_id' => 'VQR-CSRF-TX-1',
            'amount' => (string) $order->grand_total,
            'currency' => 'VND',
            'status' => 'succeeded',
        ];

        // Explicitly force PreventRequestForgery to execute as in non-testing HTTP runtime (since runningUnitTests() skips CSRF)
        $this->withMiddleware([PreventRequestForgery::class]);
        $originalEnv = app()->environment();
        app()->detectEnvironment(static fn (): string => 'local');

        try {
            // Normal web POST without CSRF token MUST fail with 419
            $this->actingAs($user)->post('/cart/items', ['sku' => $product->elecweb_sku, 'quantity' => 1])
                ->assertStatus(419);

            // External webhook POST without CSRF token + invalid signature -> 403 (NOT 419!)
            $this->postJson('/payment/callback/vietqr', $payload, ['X-ElecWeb-Signature' => 'invalid-hmac'])
                ->assertStatus(403);

            // External webhook POST without CSRF token + valid HMAC -> 200 OK (NOT 419!)
            $this->postJson('/payment/callback/vietqr', $payload, ['X-ElecWeb-Signature' => $gateway->signPayload($payload)])
                ->assertOk()
                ->assertJson(['status' => 'succeeded', 'order_status' => 'confirmed']);
        } finally {
            app()->detectEnvironment(static fn () => $originalEnv);
        }
    }

    public function test_supervisor_blockers_transition_guards_duplicate_payment_and_partial_settled_po_cancel(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $b2b = User::factory()->create(['account_type' => 'b2b', 'b2b_verified_at' => now(), 'is_active' => true]);
        $ops = User::factory()->create(['is_active' => true]);
        $ops->roles()->attach(Role::where('name', 'order_cs_staff')->firstOrFail()->id);
        $accountant = User::factory()->create(['is_active' => true]);
        $accountant->roles()->attach(Role::where('name', 'accountant')->firstOrFail()->id);

        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $product->update(['base_price' => '1000000.0000', 'vat_rate' => '0.0000']);
        $product->priceTiers()->update(['unit_price' => '1000000.0000']);

        $credit = CreditAccount::create([
            'user_id' => $b2b->id,
            'status' => 'active',
            'credit_limit' => '2000000.00',
            'credit_used' => '0.00',
            'payment_terms_days' => 30,
        ]);

        $cartService = app(CartService::class);
        $checkoutService = app(CheckoutService::class);
        $details = [
            'address_name' => 'B2B', 'address_phone' => '0901234567', 'address_email' => $b2b->email,
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => false, 'vat_invoice_requested' => false,
        ];

        // 1. Blocker 2 + Blocker 4: PO order 1,000,000 -> ops CANNOT bypass orders.approve_po via generic transition
        $cartPo = $cartService->current($b2b, 'blk-po');
        $cartService->addItem($cartPo, $product, 1, 'U1');
        $poOrder = $checkoutService->placeOrder($cartPo, $details, 'po', 'blk-po-1', $b2b, 'blk-po', 'PO-BLK-1')['order'];
        $this->assertSame('1000000.00', (string) $credit->fresh()->credit_used);

        $this->actingAs($ops)->post("/admin/orders/{$poOrder->id}/transition", ['status' => 'confirmed'])
            ->assertSessionHasErrors('status');
        $this->assertSame(OrderStatus::PendingPoApproval, $poOrder->fresh()->status);

        // Accountant approves PO, settles 200,000 -> credit_used becomes 800,000
        $this->actingAs($accountant)->post("/admin/orders/{$poOrder->id}/po/approve")->assertRedirect();
        $this->actingAs($accountant)->post("/admin/orders/{$poOrder->id}/po/settle", ['amount' => '200000.00'])->assertRedirect();
        $this->assertSame('800000.00', (string) $credit->fresh()->credit_used);

        // Cancel PO before dispatch: MUST release remaining 800,000 ONCE (credit_used -> 0.00) AND flag 200,000 as refund_pending
        $this->actingAs($ops)->post("/admin/orders/{$poOrder->id}/transition", ['status' => 'cancelled', 'note' => 'Khách hủy trước xuất'])
            ->assertRedirect();
        $this->assertSame(OrderStatus::Cancelled, $poOrder->fresh()->status);
        $this->assertSame('refund_pending', $poOrder->fresh()->payment_status);
        $this->assertSame('0.00', (string) $credit->fresh()->credit_used);
        // Second release call is strictly idempotent
        $this->assertFalse(app(PoCreditService::class)->releaseCreditForOrder($poOrder, 'repeat'));

        // Also verify FULL-settled PO (1,000,000 settled -> credit_used=0) cancelled before dispatch marks refund_pending
        $cartFullPo = $cartService->current($b2b, 'blk-po-full');
        $cartService->addItem($cartFullPo, $product, 1, 'U-FULL');
        $fullPoOrder = $checkoutService->placeOrder($cartFullPo, $details, 'po', 'blk-po-full-1', $b2b, 'blk-po-full', 'PO-FULL-1')['order'];
        $this->actingAs($accountant)->post("/admin/orders/{$fullPoOrder->id}/po/approve")->assertRedirect();
        $this->actingAs($accountant)->post("/admin/orders/{$fullPoOrder->id}/po/settle", ['amount' => '1000000.00'])->assertRedirect();
        $this->assertSame('0.00', (string) $credit->fresh()->credit_used);
        $this->assertSame('paid', $fullPoOrder->fresh()->payment_status);

        $this->actingAs($ops)->post("/admin/orders/{$fullPoOrder->id}/transition", ['status' => 'cancelled', 'note' => 'Hủy đơn PO đã tất toán trước xuất'])
            ->assertRedirect();
        $this->assertSame(OrderStatus::Cancelled, $fullPoOrder->fresh()->status);
        $this->assertSame('refund_pending', $fullPoOrder->fresh()->payment_status);
        $this->assertSame('0.00', (string) $credit->fresh()->credit_used);

        // 2. Blocker 2 + Blocker 3: Online pending_payment order CANNOT be manually confirmed via generic transition;
        //    and 2 DIFFERENT gateway_transaction_ids record duplicate overpayment into LateException queue!
        $cartPay = $cartService->current($b2b, 'blk-pay');
        $cartService->addItem($cartPay, $product, 1, 'U2');
        $payOrder = $checkoutService->placeOrder($cartPay, $details, 'vietqr', 'blk-pay-1', $b2b, 'blk-pay')['order'];

        $this->actingAs($ops)->post("/admin/orders/{$payOrder->id}/transition", ['status' => 'confirmed'])
            ->assertSessionHasErrors('status');
        $this->assertSame(OrderStatus::PendingPayment, $payOrder->fresh()->status);

        $gw = new VietQrGateway;
        $tx1 = ['order_code' => $payOrder->order_code, 'gateway_transaction_id' => 'BANK-TX-001', 'amount' => '1000000.00', 'currency' => 'VND', 'status' => 'succeeded'];
        $this->postJson('/payment/callback/vietqr', $tx1, ['X-ElecWeb-Signature' => $gw->signPayload($tx1)])
            ->assertOk()
            ->assertJson(['status' => 'succeeded', 'order_status' => 'confirmed']);

        // Second distinct bank transfer on ALREADY PAID order MUST NOT be silently dropped!
        $tx2 = ['order_code' => $payOrder->order_code, 'gateway_transaction_id' => 'BANK-TX-002', 'amount' => '1000000.00', 'currency' => 'VND', 'status' => 'succeeded'];
        $this->postJson('/payment/callback/vietqr', $tx2, ['X-ElecWeb-Signature' => $gw->signPayload($tx2)])
            ->assertOk()
            ->assertJson([
                'status' => 'duplicate_payment_exception',
                'order_status' => 'confirmed',
                'payment_status' => 'late_exception',
                'exception_code' => 'DUPLICATE_PAYMENT_ON_PAID_ORDER',
            ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $payOrder->id,
            'gateway_transaction_id' => 'BANK-TX-002',
            'status' => 'late_exception',
            'exception_code' => 'DUPLICATE_PAYMENT_ON_PAID_ORDER',
        ]);
        // Replaying tx2 is idempotent
        $this->postJson('/payment/callback/vietqr', $tx2, ['X-ElecWeb-Signature' => $gw->signPayload($tx2)])
            ->assertOk()
            ->assertJson(['status' => 'already_processed']);
    }

    public function test_admin_inventory_p7_05_vat_invoice_p7_06_and_seed_doc_type_hygiene(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');

        // Seed docs hygiene: zero search URLs falsely labeled as PDF datasheets
        $this->assertSame(0, ProductDocument::where('doc_type', 'datasheet')->where('external_url', 'like', '%/search?q=%')->count());
        $this->assertGreaterThanOrEqual(24, ProductDocument::where('doc_type', 'manufacturer_page')->count());

        $catMgr = User::factory()->create(['is_active' => true]);
        $catMgr->roles()->attach(Role::where('name', 'catalog_inventory_manager')->firstOrFail()->id);
        $ops = User::factory()->create(['is_active' => true]);
        $ops->roles()->attach(Role::where('name', 'order_cs_staff')->firstOrFail()->id);

        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $supplier = Supplier::firstOrFail();
        $beforeOnHand = (int) InventoryBalance::where('product_id', $product->id)->value('on_hand');

        // RBAC: ops cannot create inventory receipts
        $this->actingAs($ops)->post('/admin/inventory/receipts', [
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => '100000']],
        ])->assertForbidden();

        // Catalog/Inventory Manager receives 25 units + adjusts -5 units + views ledger
        $this->actingAs($catMgr)->post('/admin/inventory/receipts', [
            'supplier_id' => $supplier->id,
            'reference_no' => 'INV-SUP-2026-88',
            'items' => [['product_id' => $product->id, 'quantity' => 25, 'unit_cost' => '110000', 'bin_location' => 'A1-R09']],
        ])->assertRedirect('/admin/inventory');
        $this->assertSame($beforeOnHand + 25, (int) InventoryBalance::where('product_id', $product->id)->value('on_hand'));

        $this->actingAs($catMgr)->post('/admin/inventory/adjust', [
            'product_id' => $product->id,
            'delta_on_hand' => -5,
            'bin_location' => 'A1-R09',
            'low_stock_threshold' => 15,
            'reason' => 'Kiểm kê định kỳ quý 4',
        ])->assertRedirect('/admin/inventory');
        $this->assertSame($beforeOnHand + 20, (int) InventoryBalance::where('product_id', $product->id)->value('on_hand'));
        $this->actingAs($catMgr)->get('/admin/inventory/ledger')->assertOk();

        // P7-06: Admin Mock VAT PDF download + Private PDF upload
        $buyer = User::factory()->create();
        $cart = app(CartService::class)->current($buyer, 'vat-s1');
        app(CartService::class)->addItem($cart, $product, 1, 'U1');
        $order = app(CheckoutService::class)->placeOrder($cart, [
            'address_name' => 'Buyer', 'address_phone' => '0901234567', 'address_email' => $buyer->email,
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => false, 'vat_invoice_requested' => true,
            'vat_company_name' => 'ACME', 'vat_tax_code' => '0311223344', 'vat_address' => 'HCM', 'vat_email' => 'vat@acme.vn',
        ], 'cod', 'vat-idem-1', $buyer, 'vat-s1')['order'];

        $mockPdf = $this->actingAs($ops)->get("/admin/orders/{$order->id}/vat-invoice");
        $mockPdf->assertOk();
        $this->assertSame('application/pdf', $mockPdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $mockPdf->getContent());

        $uploadedPdf = UploadedFile::fake()->create('invoice-real.pdf', 10, 'application/pdf');
        $this->actingAs($ops)->post("/admin/orders/{$order->id}/vat-invoice", [
            'vat_invoice_pdf' => $uploadedPdf,
            'is_official_tax_invoice' => '1',
        ])->assertRedirect("/admin/orders/{$order->id}");

        $order->refresh();
        $this->assertNotNull($order->vat_invoice_path);
        $this->assertFalse($order->vat_invoice_is_mock);
        Storage::disk('local')->assertExists($order->vat_invoice_path);
    }

    public function test_checkout_controller_reads_session_rfq_draft_using_server_prices_and_preserves_cart(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $user = User::factory()->create(['email' => 'rfq-flow@elecweb.test']);
        $mcu = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail(); // regular base_price = 165,000
        $relay = Product::where('elecweb_sku', 'EW-RLY-G5LE-14-DC5')->firstOrFail();

        // User already has a regular item in cart that MUST be preserved during RFQ checkout
        $regularCart = app(CartService::class)->current($user, 'rfq-sess-1');
        app(CartService::class)->addItem($regularCart, $relay, 2, 'K1');

        // Approved RFQ with discounted server price 110,000 (qty 4 -> subtotal 440,000 + 10% VAT 44,000 = 484,000)
        $rfq = Rfq::create([
            'rfq_code' => 'RFQ-DRAFT-01',
            'user_id' => $user->id,
            'status' => RfqStatus::Quoted,
            'currency' => 'VND',
            'contact_email' => $user->email,
            'valid_until' => now()->addDays(5),
        ]);
        RfqItem::create([
            'rfq_id' => $rfq->id,
            'product_id' => $mcu->id,
            'requested_mpn' => $mcu->mpn,
            'requested_qty' => 4,
            'quoted_unit_price' => '110000.0000',
        ]);

        // Even if session draft contains a tampered/stale price, CheckoutController MUST ignore it and use server DB price
        $this->actingAs($user)
            ->withSession([
                'checkout.rfq_draft' => [
                    'rfq_id' => $rfq->id,
                    'approved_unit_prices' => [$mcu->id => '1.0000'],
                ],
            ])
            ->get('/checkout?step=1')
            ->assertOk()
            ->assertSee($mcu->mpn);

        $this->actingAs($user)->post('/checkout/details', [
            'step' => 1, 'next_step' => 2,
            'address_name' => 'RFQ User', 'address_phone' => '0901234567', 'address_email' => 'rfq-flow@elecweb.test',
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
        ])->assertRedirect('/checkout?step=2');

        $this->actingAs($user)->post('/checkout/details', [
            'step' => 2, 'next_step' => 3,
            'shipping_method' => 'huit_pickup', 'esd_packaging' => '0', 'vat_invoice_requested' => '0',
        ])->assertRedirect('/checkout?step=3');

        $this->actingAs($user)->post('/checkout/order', [
            'idempotency_key' => 'rfq-http-checkout-001',
            'payment_method' => 'vietqr',
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('440000.00', (string) $order->subtotal_amount, 'Must use server rfq_items.quoted_unit_price, never tampered session price.');
        $this->assertSame('484000.00', (string) $order->grand_total);
        $this->assertSame(RfqStatus::ConvertedToOrder, $rfq->fresh()->status);
        $this->assertSame($order->id, (int) $rfq->fresh()->converted_order_id);
        $this->assertNull(session('checkout.rfq_draft'), 'RFQ draft must be cleared after conversion.');
        $this->assertSame(1, $regularCart->fresh()->items()->count(), 'Regular user cart must remain intact after RFQ checkout.');
    }

    public function test_runtime_settings_wire_esd_cod_and_default_vat_into_cart_checkout_and_rfq(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $user = User::factory()->create(['email' => 'runtime-settings@elecweb.test']);
        $mcu = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $resistor = Product::where('elecweb_sku', 'EW-RES-CRCW060310K0FKEA')->firstOrFail();

        // Explicit product VAT rates (0.1000 on MCU, 0.0800 on resistor) MUST remain unchanged
        // even when system_settings default_vat_rate changes to 0.0500.
        $mcu->update(['vat_rate' => '0.1000', 'base_price' => '100000.0000']);
        $mcu->priceTiers()->update(['unit_price' => '100000.0000']);
        $resistor->update(['vat_rate' => '0.0800', 'base_price' => '1000.0000']);
        $resistor->priceTiers()->update(['unit_price' => '1000.0000']);

        DB::table('system_settings')->updateOrInsert(
            ['key' => 'esd_packaging_fee'],
            ['group' => 'pricing', 'value' => '25000.00', 'value_type' => 'decimal', 'is_public' => true, 'updated_at' => now()]
        );
        DB::table('system_settings')->updateOrInsert(
            ['key' => 'cod_max_order_amount'],
            ['group' => 'pricing', 'value' => '150000.00', 'value_type' => 'decimal', 'is_public' => true, 'updated_at' => now()]
        );
        DB::table('system_settings')->updateOrInsert(
            ['key' => 'default_vat_rate'],
            ['group' => 'pricing', 'value' => '0.0500', 'value_type' => 'decimal', 'is_public' => true, 'updated_at' => now()]
        );
        app(RuntimeSettings::class)->invalidate();

        $cartService = app(CartService::class);
        $checkoutService = app(CheckoutService::class);

        $cart = $cartService->current($user, 'sess-rt-1');
        $cartService->addItem($cart, $mcu, 1, 'U1'); // 100000 * 10% explicit = 10000 VAT
        $cartService->addItem($cart, $resistor, 10, 'R1-R10'); // 10000 * 8% explicit = 800 VAT

        $eval = $cartService->evaluateCart($cart, ['shipping_method' => 'huit_pickup', 'esd_packaging' => true], $user);
        $this->assertSame('25000.00', $eval['totals']['esd']);
        $this->assertSame('10800.00', $eval['totals']['vat']); // explicit product VAT preserved!
        $this->assertSame('145800.00', $eval['totals']['total']); // 110000 + 10800 + 25000

        // Order creation records runtime default_vat_rate header & runtime esd_packaging_fee
        $placed = $checkoutService->placeOrder($cart, [
            'address_name' => 'RT User', 'address_phone' => '0901234567', 'address_email' => $user->email,
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => true, 'vat_invoice_requested' => false,
        ], 'cod', 'rt-cod-allowed-1', $user, 'sess-rt-1');
        $this->assertSame('0.0500', (string) $placed['order']->vat_rate);
        $this->assertSame('25000.00', (string) $placed['order']->esd_packaging_fee);
        $this->assertSame('145800.00', (string) $placed['order']->grand_total);

        // COD allowed under 150000.00 runtime limit, blocked above 150000.00
        $this->assertTrue($checkoutService->getPaymentOptions('145800.00', $user)['cod']['enabled']);
        $this->assertFalse($checkoutService->getPaymentOptions('160000.00', $user)['cod']['enabled']);

        // RFQ flow also respects RuntimeSettings (esd_packaging_fee, cod_max_order_amount) while preserving explicit product VAT
        $rfq = Rfq::create([
            'rfq_code' => 'RFQ-RT-001',
            'user_id' => $user->id,
            'status' => RfqStatus::Quoted,
            'currency' => 'VND',
            'contact_email' => $user->email,
            'valid_until' => now()->addDays(5),
        ]);
        RfqItem::create([
            'rfq_id' => $rfq->id,
            'product_id' => $mcu->id,
            'requested_mpn' => $mcu->mpn,
            'requested_qty' => 2,
            'quoted_unit_price' => '100000.0000',
        ]);
        $rfqEval = $checkoutService->evaluateApprovedRfq($rfq, $user, ['shipping_method' => 'huit_pickup', 'esd_packaging' => true]);
        $this->assertSame('25000.00', $rfqEval['totals']['esd']);
        $this->assertSame('20000.00', $rfqEval['totals']['vat']); // 200000 * 10% explicit product VAT
        $this->assertSame('245000.00', $rfqEval['totals']['total']);

        // RFQ COD rejected when exceeding runtime cod_max_order_amount (150000.00)
        try {
            $checkoutService->placeOrderFromApprovedRfq($rfq, $user, [
                'address_name' => 'RT User', 'address_phone' => '0901234567', 'address_email' => $user->email,
                'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
                'shipping_method' => 'huit_pickup', 'esd_packaging' => true, 'vat_invoice_requested' => false,
            ], 'cod', 'rfq-rt-cod-block-1');
            $this->fail('Expected COD rejection when RFQ total exceeds runtime cod_max_order_amount.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Removing DB overrides falls back cleanly to config('commerce.*')
        DB::table('system_settings')->whereIn('key', ['esd_packaging_fee', 'cod_max_order_amount', 'default_vat_rate'])->delete();
        app(RuntimeSettings::class)->invalidate();
        config(['commerce.esd_packaging_fee' => '12000.00', 'commerce.cod_max_amount' => '300000.00', 'commerce.default_vat_rate' => '0.0700']);

        $cart2 = $cartService->current($user, 'sess-rt-2');
        $cartService->addItem($cart2, $mcu, 1, 'U2');
        $fallbackEval = $cartService->evaluateCart($cart2, ['shipping_method' => 'huit_pickup', 'esd_packaging' => true], $user);
        $this->assertSame('12000.00', $fallbackEval['totals']['esd']);
        $this->assertSame('10000.00', $fallbackEval['totals']['vat']);
        $this->assertTrue($checkoutService->getPaymentOptions('250000.00', $user)['cod']['enabled']);
        $this->assertSame('0.0700', (string) app(RuntimeSettings::class)->value('default_vat_rate', config('commerce.default_vat_rate')));
    }

    public function test_backward_idempotency_replay_accepts_legacy_unsorted_hash_and_blocks_wrong_subject_or_payload(): void
    {
        $userA = User::factory()->create(['email' => 'legacy-idem-a@elecweb.test']);
        $userB = User::factory()->create(['email' => 'legacy-idem-b@elecweb.test']);
        $service = app(IdempotencyService::class);

        $rawPayload = ['zebra' => 1, 'alpha' => ['b' => 2, 'a' => 1]];
        $legacyHash = hash('sha256', (string) json_encode($rawPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        // Seed a legacy completed record created before recursive key sorting
        IdempotencyKey::create([
            'scope' => 'order.create',
            'actor_type' => 'user',
            'actor_identifier' => "user:{$userA->id}",
            'key_hash' => hash('sha256', 'legacy-key-01'),
            'request_hash' => $legacyHash,
            'user_id' => $userA->id,
            'status' => 'completed',
            'response_code' => 201,
            'response_payload' => ['order_id' => 999],
            'expires_at' => now()->addDay(),
        ]);

        // Same subject + exact same payload replays cleanly
        $replayed = $service->execute(
            scope: 'order.create',
            actorType: 'user',
            actorIdentifier: "user:{$userA->id}",
            userId: $userA->id,
            rawKey: 'legacy-key-01',
            canonicalPayload: $rawPayload,
            operation: fn (): array => $this->fail('Legacy replay must not re-execute operation.')
        );
        $this->assertTrue($replayed['replayed']);
        $this->assertSame(999, $replayed['payload']['order_id']);

        // Mutated payload with same subject & key MUST throw 409 conflict
        try {
            $service->execute(
                scope: 'order.create',
                actorType: 'user',
                actorIdentifier: "user:{$userA->id}",
                userId: $userA->id,
                rawKey: 'legacy-key-01',
                canonicalPayload: ['zebra' => 2, 'alpha' => ['b' => 2, 'a' => 1]],
                operation: fn (): array => ['response_code' => 201, 'payload' => []]
            );
            $this->fail('Expected IdempotencyConflictException for mutated payload on legacy record.');
        } catch (IdempotencyConflictException) {
            $this->assertTrue(true);
        }

        // Different actor using the same raw key creates an isolated record (never replays User A's response)
        $other = $service->execute(
            scope: 'order.create',
            actorType: 'user',
            actorIdentifier: "user:{$userB->id}",
            userId: $userB->id,
            rawKey: 'legacy-key-01',
            canonicalPayload: $rawPayload,
            operation: fn (): array => ['response_code' => 201, 'payload' => ['order_id' => 1000]]
        );
        $this->assertFalse($other['replayed']);
        $this->assertSame(1000, $other['payload']['order_id']);
    }
}
