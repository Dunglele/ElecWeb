<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\RfqStatus;
use App\Events\ProductStockBecameAvailable;
use App\Jobs\SendWatchlistRestockAlertJob;
use App\Mail\WatchlistRestockAlertMail;
use App\Models\Address;
use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CreditAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Rfq;
use App\Models\RfqItem;
use App\Models\Rma;
use App\Models\Role;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\UserNotificationPreference;
use App\Models\UserVerification;
use App\Models\VatProfile;
use App\Models\Watchlist;
use App\Services\Account\RfqService;
use App\Services\Checkout\PoCreditService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class AccountPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_unauthenticated_users_are_redirected_to_login(): void
    {
        foreach ([
            '/account',
            '/account/profile',
            '/account/orders',
            '/account/boms',
            '/account/quotes',
            '/account/addresses',
            '/account/watchlist',
            '/account/rma',
            '/account/security',
        ] as $path) {
            $this->get($path)->assertRedirect('/login');
        }
    }

    public function test_all_nine_account_menus_render_200_for_authenticated_user(): void
    {
        $user = User::factory()->create(['account_type' => 'huit_student']);

        foreach ([
            '/account' => 'account.overview',
            '/account/profile' => 'account.profile',
            '/account/orders' => 'account.orders.index',
            '/account/boms' => 'account.boms',
            '/account/quotes' => 'account.quotes',
            '/account/addresses' => 'account.addresses',
            '/account/watchlist' => 'account.watchlist',
            '/account/rma' => 'account.rma',
            '/account/security' => 'account.security',
        ] as $path => $view) {
            $this->actingAs($user)
                ->get($path)
                ->assertOk()
                ->assertViewIs($view)
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_profile_update_huit_verification_never_auto_approves_and_private_document_download_is_authorized(): void
    {
        Storage::fake('local');
        $user = User::factory()->create([
            'email' => 'sv2026@huit.edu.vn',
            'account_type' => 'huit_student',
        ]);
        $attacker = User::factory()->create();
        $csAdmin = User::factory()->create(['is_active' => true]);
        $csAdmin->roles()->attach(Role::where('name', 'order_cs_staff')->firstOrFail()->id);

        $this->actingAs($user)
            ->patch('/account/profile', [
                'name' => 'Nguyen Hoang Nam',
                'phone' => '0909123456',
                'engineering_specialty' => 'embedded',
            ])
            ->assertRedirect('/account/profile');

        $user->refresh();
        $this->assertSame('Nguyen Hoang Nam', $user->name);
        $this->assertSame('embedded', $user->specialization);

        $cardFile = UploadedFile::fake()->create('student-card.jpg', 120, 'image/jpeg');
        $this->actingAs($user)
            ->post('/account/verifications', [
                'verification_type' => 'huit_student',
                'student_or_staff_code' => '2001221234',
                'organization_name' => 'Khoa CNTT - Lab Nhúng HUIT',
                'document_file' => $cardFile,
            ])
            ->assertRedirect('/account/profile');

        $ver = UserVerification::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('pending', $ver->status);
        $this->assertNull($user->fresh()->huit_verified_at, 'Mock adapter must NEVER auto-verify HUIT accounts.');
        Storage::disk('local')->assertExists((string) $ver->document_path);

        // Authorized private download: owner OK, admin with customers.view OK, attacker 403
        $this->actingAs($user)->get("/account/verifications/{$ver->id}/document")->assertOk();
        $this->actingAs($attacker)->get("/account/verifications/{$ver->id}/document")->assertForbidden();
        $this->actingAs($csAdmin)->get("/admin/verifications/{$ver->id}/document")->assertOk();
        $this->actingAs($attacker)->get("/admin/verifications/{$ver->id}/document")->assertForbidden();
    }

    public function test_orders_cancel_reuses_core_transition_blocks_paid_releases_po_credit_and_reorder_guards_aggregate_stock(): void
    {
        $owner = User::factory()->create([
            'account_type' => 'b2b',
            'b2b_verified_at' => now(),
        ]);
        $attacker = User::factory()->create();
        $product = Product::with('inventoryBalance')->where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();

        $initialOnHand = (int) $product->inventoryBalance->on_hand;
        $product->inventoryBalance->update(['reserved' => 5]);

        // 1. Unpaid PO Credit order -> cancel via Core OrderTransitionService releases reserved stock AND PO credit_used atomically
        $credit = CreditAccount::create([
            'user_id' => $owner->id,
            'status' => 'active',
            'credit_limit' => '10000000.00',
            'credit_used' => '0.00',
            'payment_terms_days' => 30,
        ]);

        $order = Order::create([
            'order_code' => 'DH20261201-ACC1',
            'user_id' => $owner->id,
            'status' => OrderStatus::PendingPoApproval,
            'payment_status' => 'unpaid',
            'payment_method' => 'po_credit',
            'shipping_method' => 'huit_pickup',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
            'vat_rate' => '0.1000',
            'subtotal_amount' => '825000.00',
            'discount_amount' => '0.00',
            'vat_amount' => '82500.00',
            'shipping_fee' => '0.00',
            'esd_packaging_fee' => '0.00',
            'grand_total' => '907500.00',
            'refunded_amount' => '0.00',
            'requires_vat_invoice' => true,
            'vat_invoice_is_mock' => true,
        ]);

        app(PoCreditService::class)->holdCreditForOrder($owner, $order, '907500.00');
        $this->assertSame('907500.00', (string) $credit->fresh()->credit_used);

        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'sku_snapshot' => $product->elecweb_sku,
            'mpn_snapshot' => $product->mpn,
            'product_name_snapshot' => $product->name,
            'quantity' => 5,
            'unit_price_snapshot' => '165000.0000',
            'tier_min_qty_snapshot' => 1,
            'vat_rate_snapshot' => '0.1000',
            'vat_amount_snapshot' => '82500.00',
            'line_subtotal' => '825000.00',
            'line_total' => '907500.00',
            'customer_reference' => 'U1-U5',
        ]);

        StockReservation::create([
            'order_id' => $order->id,
            'order_item_id' => $orderItem->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'status' => 'active',
            'expires_at' => now()->addMinutes(15),
        ]);

        // Search by MPN & IDOR checks
        $this->actingAs($owner)->get('/account/orders?q=STM32F407VGT6')->assertOk()->assertSee('DH20261201-ACC1');
        $this->actingAs($attacker)->get('/account/orders/DH20261201-ACC1')->assertNotFound();
        $this->actingAs($attacker)->post('/account/orders/DH20261201-ACC1/cancel')->assertNotFound();
        $this->actingAs($attacker)->get('/account/orders/DH20261201-ACC1/invoice')->assertNotFound();

        // Owner downloads genuine Dompdf invoice PDF
        $pdfResp = $this->actingAs($owner)->get('/account/orders/DH20261201-ACC1/invoice');
        $pdfResp->assertOk();
        $this->assertSame('application/pdf', $pdfResp->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());

        // Cancel delegates to Core OrderTransitionService + releases PO credit_used atomically
        $this->actingAs($owner)->post('/account/orders/DH20261201-ACC1/cancel')->assertRedirect('/account/orders/DH20261201-ACC1');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame($initialOnHand, (int) $product->inventoryBalance->fresh()->on_hand);
        $this->assertSame(0, (int) $product->inventoryBalance->fresh()->reserved);
        $this->assertSame('0.00', (string) $credit->fresh()->credit_used);

        // 2. Paid order MUST NOT allow silent self-cancel without refund workflow
        $paidOrder = Order::create([
            'order_code' => 'DH20261201-PAID',
            'user_id' => $owner->id,
            'status' => OrderStatus::Confirmed,
            'payment_status' => 'paid',
            'payment_method' => 'vietqr',
            'shipping_method' => 'standard_national',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
            'vat_rate' => '0.1000',
            'subtotal_amount' => '165000.00',
            'discount_amount' => '0.00',
            'vat_amount' => '16500.00',
            'shipping_fee' => '0.00',
            'esd_packaging_fee' => '0.00',
            'grand_total' => '181500.00',
            'refunded_amount' => '0.00',
        ]);
        $this->actingAs($owner)
            ->post('/account/orders/DH20261201-PAID/cancel')
            ->assertSessionHasErrors('order');
        $this->assertSame(OrderStatus::Confirmed, $paidOrder->fresh()->status);

        // 3. Reorder respects existing cart aggregate qty and NEVER overwrites/lowers existing cart line
        $product->inventoryBalance->update(['on_hand' => 8, 'reserved' => 0]);
        $cart = Cart::create(['user_id' => $owner->id, 'status' => 'active', 'currency' => 'VND', 'vat_mode' => 'excl_vat']);
        $existingCartItem = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'customer_reference' => 'EXISTING',
            'unit_price_cached' => '165000.0000',
        ]);

        // Reorder wants +5 (total 10 > stock 8) -> skips without touching existing qty=5
        $this->actingAs($owner)->post('/account/orders/DH20261201-ACC1/reorder')->assertRedirect('/cart');
        $this->assertSame(5, (int) $existingCartItem->fresh()->quantity);

        // Increase stock to 12 -> reorder succeeds via Core CartService, adding line cleanly
        $product->inventoryBalance->update(['on_hand' => 12, 'reserved' => 0]);
        $this->actingAs($owner)->post('/account/orders/DH20261201-ACC1/reorder')->assertRedirect('/cart');
        $this->assertSame(10, (int) CartItem::where('cart_id', $cart->id)->sum('quantity'));
    }

    public function test_addresses_vat_profiles_boms_watchlist_queued_job_and_idor_guards(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $optedOutUser = User::factory()->create();
        $attacker = User::factory()->create();
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();

        UserNotificationPreference::create([
            'user_id' => $optedOutUser->id,
            'email_stock_alerts' => false,
        ]);

        // Addresses + default toggle + IDOR
        $this->actingAs($owner)->post('/account/addresses', [
            'recipient_name' => 'Tran A',
            'phone' => '0901112222',
            'province' => 'TP.HCM',
            'district' => 'Tân Phú',
            'ward' => 'Tây Thạnh',
            'street_address' => '140 Lê Trọng Tấn',
            'is_default' => 1,
        ])->assertRedirect('/account/addresses');

        $this->actingAs($owner)->post('/account/addresses', [
            'recipient_name' => 'Tran B',
            'phone' => '0903334444',
            'province' => 'TP.HCM',
            'district' => 'Quận 1',
            'ward' => 'Bến Nghé',
            'street_address' => '01 Lê Duẩn',
        ])->assertRedirect('/account/addresses');

        $addrs = Address::where('user_id', $owner->id)->orderBy('id')->get();
        $this->actingAs($attacker)->patch("/account/addresses/{$addrs[1]->id}/default")->assertForbidden();
        $this->actingAs($attacker)->delete("/account/addresses/{$addrs[0]->id}")->assertForbidden();
        $this->actingAs($owner)->patch("/account/addresses/{$addrs[1]->id}/default")->assertRedirect('/account/addresses');
        $this->assertTrue($addrs[1]->fresh()->is_default);

        // VAT profile + IDOR
        $this->actingAs($owner)->post('/account/vat-profiles', [
            'company_name' => 'Công ty Điện tử HUIT Tech',
            'tax_code' => '0316890999',
            'registered_address' => '140 Lê Trọng Tấn, Tân Phú, TP.HCM',
            'invoice_email' => 'ketoan@huit-tech.local',
            'is_default' => 1,
        ])->assertRedirect('/account/addresses');
        $vp = VatProfile::where('user_id', $owner->id)->firstOrFail();
        $this->actingAs($attacker)->delete("/account/vat-profiles/{$vp->id}")->assertForbidden();

        // BOM duplicate + IDOR
        $bom = Bom::create(['user_id' => $owner->id, 'name' => 'Test BOM', 'board_multiplier' => 2]);
        BomItem::create(['bom_id' => $bom->id, 'line_number' => 1, 'raw_mpn' => 'STM32F407VGT6', 'quantity_per_board' => 1]);
        $this->actingAs($attacker)->post("/account/boms/{$bom->id}/duplicate")->assertForbidden();
        $this->actingAs($owner)->post("/account/boms/{$bom->id}/duplicate")->assertRedirect('/account/boms');
        $this->assertSame(2, Bom::where('user_id', $owner->id)->count());

        // Watchlist queued restock job triggered via Core ProductStockBecameAvailable event:
        // respects opt-out and does NOT mark last_notified_at before queued delivery executes!
        $this->actingAs($owner)->post('/account/watchlist', [
            'product_id' => $product->id,
            'notify_on_restock' => 1,
        ])->assertRedirect('/account/watchlist');
        Watchlist::create(['user_id' => $optedOutUser->id, 'product_id' => $product->id, 'notify_on_restock' => true]);

        $watch = Watchlist::where('user_id', $owner->id)->firstOrFail();
        event(new ProductStockBecameAvailable($product->id, 180, 'receipt'));
        Queue::assertPushed(SendWatchlistRestockAlertJob::class, 1);
        $this->assertNull($watch->fresh()->last_notified_at, 'Must NOT mark notified before queued delivery succeeds.');

        // Execute queued job -> sends real Mailable, deduplicates 2nd execution, and respects atomic lock
        Mail::fake();
        $heldLock = Cache::lock("watchlist_restock_send:{$watch->id}", 30);
        $this->assertTrue($heldLock->get());
        // Concurrent worker blocked by atomic lock -> 0 emails sent, last_notified_at stays null
        (new SendWatchlistRestockAlertJob($watch->id, $product->id))->handle();
        Mail::assertNothingSent();
        $this->assertNull($watch->fresh()->last_notified_at);
        $heldLock->release();

        // Now lock is free -> sends exactly 1 real WatchlistRestockAlertMail and marks last_notified_at
        (new SendWatchlistRestockAlertJob($watch->id, $product->id))->handle();
        Mail::assertSent(WatchlistRestockAlertMail::class, 1);
        $this->assertNotNull($watch->fresh()->last_notified_at);

        // Second execution within 24h window -> deduplicated (still 1 mail total)
        (new SendWatchlistRestockAlertJob($watch->id, $product->id))->handle();
        Mail::assertSent(WatchlistRestockAlertMail::class, 1);

        // Retry safety: if Mail transport throws, last_notified_at MUST stay null and subsequent retry succeeds
        Watchlist::whereKey($watch->id)->update(['last_notified_at' => null]);
        $previousMailer = Mail::getFacadeRoot();
        Mail::swap(new class
        {
            public function to(mixed $users): never
            {
                throw new \RuntimeException('Simulated SMTP outage');
            }
        });
        $mailFailed = false;
        try {
            (new SendWatchlistRestockAlertJob($watch->id, $product->id))->handle();
        } catch (\RuntimeException) {
            $mailFailed = true;
        } finally {
            Mail::swap($previousMailer);
        }
        $this->assertTrue($mailFailed);
        $this->assertNull($watch->fresh()->last_notified_at, 'Failed mail transport must NOT mark last_notified_at.');

        (new SendWatchlistRestockAlertJob($watch->id, $product->id))->handle();
        Mail::assertSent(WatchlistRestockAlertMail::class, 2);
        $this->assertNotNull($watch->fresh()->last_notified_at);

        $this->actingAs($attacker)->delete("/account/watchlist/{$watch->id}")->assertForbidden();
    }

    public function test_rfq_validates_approved_price_moq_aggregate_sku_checkout_draft_and_idempotent_conversion(): void
    {
        $user = User::factory()->create();
        $attacker = User::factory()->create();
        $product = Product::with('inventoryBalance')->where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $product->inventoryBalance->update(['on_hand' => 10, 'reserved' => 0]);

        // 1. RFQ with 2 lines of qty 6 for SAME SKU (6 + 6 = 12 > stock 10) MUST be rejected!
        $dupRfq = Rfq::create([
            'rfq_code' => 'RFQ-AGG-001',
            'user_id' => $user->id,
            'status' => RfqStatus::Quoted,
            'currency' => 'VND',
            'contact_email' => $user->email,
            'quoted_total' => '1680000.00',
            'valid_until' => now()->addDays(5),
        ]);
        RfqItem::create(['rfq_id' => $dupRfq->id, 'product_id' => $product->id, 'requested_mpn' => $product->mpn, 'requested_qty' => 6, 'quoted_unit_price' => '140000.0000']);
        RfqItem::create(['rfq_id' => $dupRfq->id, 'product_id' => $product->id, 'requested_mpn' => $product->mpn, 'requested_qty' => 6, 'quoted_unit_price' => '140000.0000']);

        $this->actingAs($user)
            ->post("/account/quotes/{$dupRfq->id}/convert")
            ->assertRedirect('/account/quotes')
            ->assertSessionHasErrors('rfq');
        $this->assertSame(0, (int) $product->inventoryBalance->fresh()->reserved);

        // 2. RFQ missing explicit quoted_unit_price MUST be rejected (NO fallback to base_price!)
        $unpricedRfq = Rfq::create([
            'rfq_code' => 'RFQ-NOPRICE-001',
            'user_id' => $user->id,
            'status' => RfqStatus::Quoted,
            'currency' => 'VND',
            'contact_email' => $user->email,
            'valid_until' => now()->addDays(5),
        ]);
        RfqItem::create(['rfq_id' => $unpricedRfq->id, 'product_id' => $product->id, 'requested_mpn' => $product->mpn, 'requested_qty' => 2, 'quoted_unit_price' => null]);

        $this->actingAs($user)
            ->post("/account/quotes/{$unpricedRfq->id}/convert")
            ->assertRedirect('/account/quotes')
            ->assertSessionHasErrors('rfq');

        // 3. Valid RFQ button click stages a DEDICATED rfq_draft cart & redirects to /checkout
        // WITHOUT deleting or mutating the customer's existing active shopping cart!
        $existingActiveCart = Cart::create([
            'user_id' => $user->id,
            'session_id' => 'active-cart-preserve',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
            'status' => 'active',
        ]);
        $existingActiveItem = CartItem::create([
            'cart_id' => $existingActiveCart->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'customer_reference' => 'KEEP-MY-CART',
            'unit_price_cached' => '165000.0000',
            'saved_for_later' => false,
        ]);

        $validRfq = Rfq::create([
            'rfq_code' => 'RFQ-VALID-001',
            'user_id' => $user->id,
            'status' => RfqStatus::Quoted,
            'currency' => 'VND',
            'contact_email' => $user->email,
            'quoted_total' => '560000.00',
            'valid_until' => now()->addDays(7),
        ]);
        RfqItem::create(['rfq_id' => $validRfq->id, 'product_id' => $product->id, 'requested_mpn' => $product->mpn, 'requested_qty' => 4, 'quoted_unit_price' => '140000.0000']);

        $this->actingAs($attacker)->post("/account/quotes/{$validRfq->id}/convert")->assertForbidden();

        $this->actingAs($user)
            ->post("/account/quotes/{$validRfq->id}/convert")
            ->assertRedirect('/checkout')
            ->assertSessionHas('checkout.rfq_draft.rfq_id', $validRfq->id);

        $this->assertSame(RfqStatus::Accepted, $validRfq->fresh()->status);
        // Existing active cart MUST remain completely intact!
        $this->assertSame(2, (int) $existingActiveItem->fresh()->quantity);
        $this->assertSame(1, CartItem::where('cart_id', $existingActiveCart->id)->count());
        $draftCart = Cart::where('user_id', $user->id)->where('status', 'rfq_draft')->first();
        $this->assertNotNull($draftCart);
        $this->assertSame(4, (int) CartItem::where('cart_id', $draftCart->id)->sum('quantity'));

        // 4. Full conversion with checkout details + payment uses Core InventoryService & PaymentService, and retry is idempotent
        $rfqService = app(RfqService::class);
        $checkoutDetails = [
            'address_name' => 'Lab HUIT',
            'address_phone' => '0901234567',
            'address_email' => $user->email,
            'address_line1' => '140 Lê Trọng Tấn',
            'district' => 'Tân Phú',
            'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup',
        ];
        $order1 = $rfqService->convertQuotedRfqWithCheckout($validRfq, $user, $checkoutDetails, 'vietqr');
        $order2 = $rfqService->convertQuotedRfqWithCheckout($validRfq->fresh(), $user, $checkoutDetails, 'vietqr');

        $this->assertSame($order1->id, $order2->id, 'Retry conversion must return already-created order idempotently.');
        $this->assertSame(4, (int) $product->inventoryBalance->fresh()->reserved);
        $this->assertCount(1, $order1->payments);

        // 4b. Service-layer IDOR guard: attacker calling convertQuotedRfqWithCheckout on ALREADY-CONVERTED RFQ must be rejected!
        $attackerRejected = false;
        try {
            $rfqService->convertQuotedRfqWithCheckout($validRfq->fresh(), $attacker, $checkoutDetails, 'vietqr');
        } catch (InvalidArgumentException) {
            $attackerRejected = true;
        }
        $this->assertTrue($attackerRejected, 'Non-owner must NEVER receive the owner order on converted RFQ retry.');

        // 5. Expired RFQ transitions to Expired and fails
        $expiredRfq = Rfq::create([
            'rfq_code' => 'RFQ-EXPIRED-001',
            'user_id' => $user->id,
            'status' => RfqStatus::Quoted,
            'currency' => 'VND',
            'contact_email' => $user->email,
            'quoted_total' => '140000.00',
            'valid_until' => now()->subDay(),
        ]);
        RfqItem::create(['rfq_id' => $expiredRfq->id, 'product_id' => $product->id, 'requested_mpn' => $product->mpn, 'requested_qty' => 1, 'quoted_unit_price' => '140000.0000']);

        $this->expectException(InvalidArgumentException::class);
        try {
            $rfqService->prepareCheckoutDraft($expiredRfq, $user, 'sess-exp');
        } finally {
            $this->assertSame(RfqStatus::Expired, $expiredRfq->fresh()->status);
        }
    }

    public function test_rma_locks_in_tx_enforces_window_cumulative_limit_and_authorized_evidence_download(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $csAdmin = User::factory()->create(['is_active' => true]);
        $csAdmin->roles()->attach(Role::where('name', 'order_cs_staff')->firstOrFail()->id);
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();

        $deliveredOrder = Order::create([
            'order_code' => 'DH20261201-RMA1',
            'user_id' => $owner->id,
            'status' => OrderStatus::Delivered,
            'delivered_at' => now()->subDays(3),
            'payment_status' => 'paid',
            'payment_method' => 'vietqr',
            'shipping_method' => 'standard_national',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
            'vat_rate' => '0.1000',
            'subtotal_amount' => '330000.00',
            'discount_amount' => '0.00',
            'vat_amount' => '33000.00',
            'shipping_fee' => '0.00',
            'esd_packaging_fee' => '0.00',
            'grand_total' => '363000.00',
            'refunded_amount' => '0.00',
        ]);
        $item = OrderItem::create([
            'order_id' => $deliveredOrder->id,
            'product_id' => $product->id,
            'sku_snapshot' => $product->elecweb_sku,
            'mpn_snapshot' => $product->mpn,
            'product_name_snapshot' => $product->name,
            'quantity' => 2,
            'unit_price_snapshot' => '165000.0000',
            'tier_min_qty_snapshot' => 1,
            'vat_rate_snapshot' => '0.1000',
            'vat_amount_snapshot' => '33000.00',
            'line_subtotal' => '330000.00',
            'line_total' => '363000.00',
            'customer_reference' => 'U1-U2',
        ]);

        // Attacker blocked AND zero orphan evidence files written to private storage!
        $orphanEvidence = UploadedFile::fake()->create('orphan-attack.jpg', 200, 'image/jpeg');
        $this->actingAs($attacker)->post('/account/rma', [
            'order_code' => 'DH20261201-RMA1',
            'reason' => 'technical_defect',
            'description' => 'Cố tình tạo RMA trái phép lên đơn người khác.',
            'evidence_files' => [$orphanEvidence],
        ])->assertSessionHasErrors('order_code');
        $this->assertSame([], Storage::disk('local')->allFiles(), 'Invalid RMA request must NEVER write orphan files to disk.');

        // Owner creates RMA for qty=2 with private evidence file
        $evidence = UploadedFile::fake()->create('defect.jpg', 100, 'image/jpeg');
        $this->actingAs($owner)->post('/account/rma', [
            'order_code' => 'DH20261201-RMA1',
            'reason' => 'technical_defect',
            'description' => 'Hai IC STM32 lỗi không nhận nạp SWD khi kiểm tra phòng lab.',
            'items' => [$item->id => 2],
            'evidence_files' => [$evidence],
        ])->assertRedirect('/account/rma');

        $rma = Rma::where('order_id', $deliveredOrder->id)->firstOrFail();

        // Authorized evidence download: owner OK, admin with rma.view OK, attacker 403
        $this->actingAs($owner)->get("/account/rma/{$rma->id}/evidence/0")->assertOk();
        $this->actingAs($attacker)->get("/account/rma/{$rma->id}/evidence/0")->assertForbidden();
        $this->actingAs($csAdmin)->get("/admin/rma/{$rma->id}/evidence/0")->assertOk();
        $this->actingAs($attacker)->get("/admin/rma/{$rma->id}/evidence/0")->assertForbidden();

        // Cumulative RMA limit blocks exceeding qty=2
        $this->actingAs($owner)->post('/account/rma', [
            'order_code' => 'DH20261201-RMA1',
            'reason' => 'technical_defect',
            'description' => 'Yêu cầu đổi trả lần 2 vượt quá số lượng đã mua.',
            'items' => [$item->id => 1],
        ])->assertSessionHasErrors('order_code');

        // Expired RMA warranty window (> 30 days after delivered_at) is rejected
        $oldOrder = Order::create([
            'order_code' => 'DH20261001-OLD',
            'user_id' => $owner->id,
            'status' => OrderStatus::Delivered,
            'delivered_at' => now()->subDays(45),
            'payment_status' => 'paid',
            'payment_method' => 'vietqr',
            'shipping_method' => 'standard_national',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
            'vat_rate' => '0.1000',
            'subtotal_amount' => '165000.00',
            'discount_amount' => '0.00',
            'vat_amount' => '16500.00',
            'shipping_fee' => '0.00',
            'esd_packaging_fee' => '0.00',
            'grand_total' => '181500.00',
            'refunded_amount' => '0.00',
        ]);
        OrderItem::create([
            'order_id' => $oldOrder->id,
            'product_id' => $product->id,
            'sku_snapshot' => $product->elecweb_sku,
            'mpn_snapshot' => $product->mpn,
            'product_name_snapshot' => $product->name,
            'quantity' => 1,
            'unit_price_snapshot' => '165000.0000',
            'tier_min_qty_snapshot' => 1,
            'vat_rate_snapshot' => '0.1000',
            'vat_amount_snapshot' => '16500.00',
            'line_subtotal' => '165000.00',
            'line_total' => '181500.00',
            'customer_reference' => '',
        ]);

        $expiredEvidence = UploadedFile::fake()->create('expired-orphan.jpg', 150, 'image/jpeg');
        $filesBeforeExpired = Storage::disk('local')->allFiles();
        $this->actingAs($owner)->post('/account/rma', [
            'order_code' => 'DH20261001-OLD',
            'reason' => 'technical_defect',
            'description' => 'Đơn đã quá hạn 30 ngày kể từ lúc giao hàng.',
            'evidence_files' => [$expiredEvidence],
        ])->assertSessionHasErrors('order_code');
        $this->assertSame($filesBeforeExpired, Storage::disk('local')->allFiles(), 'Expired RMA request must NOT leave orphan evidence files.');
    }

    public function test_rfq_from_cart_uses_server_owned_active_cart_excludes_saved_and_preserves_cart(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $products = Product::where('is_active', true)->take(3)->get();
        $this->assertCount(3, $products);

        // Other user's cart (must NEVER be accessible via arbitrary cart_id!)
        $otherCart = Cart::create(['user_id' => $otherUser->id, 'status' => 'active', 'currency' => 'VND', 'vat_mode' => 'excl_vat']);
        CartItem::create([
            'cart_id' => $otherCart->id,
            'product_id' => $products[2]->id,
            'quantity' => 99,
            'customer_reference' => 'OTHER-SECRET',
            'saved_for_later' => false,
        ]);

        // Owner's active cart: 2 active items + 1 saved_for_later item
        $ownerCart = Cart::create(['user_id' => $owner->id, 'status' => 'active', 'currency' => 'VND', 'vat_mode' => 'excl_vat']);
        CartItem::create([
            'cart_id' => $ownerCart->id,
            'product_id' => $products[0]->id,
            'quantity' => 5,
            'customer_reference' => 'U1-MAIN',
            'saved_for_later' => false,
        ]);
        CartItem::create([
            'cart_id' => $ownerCart->id,
            'product_id' => $products[1]->id,
            'quantity' => 10,
            'customer_reference' => 'R1-R10',
            'saved_for_later' => false,
        ]);
        CartItem::create([
            'cart_id' => $ownerCart->id,
            'product_id' => $products[2]->id,
            'quantity' => 3,
            'customer_reference' => 'SAVED-LATER',
            'saved_for_later' => true,
        ]);

        // Guest cannot access POST /account/quotes/from-cart
        $this->post('/account/quotes/from-cart')->assertRedirect('/login');

        // Owner posts with spoofed cart_id -> server ignores cart_id, creates multi-line Submitted RFQ from owner's active items, keeps cart intact!
        $this->actingAs($owner)->post('/account/quotes/from-cart', [
            'cart_id' => $otherCart->id,
            'notes' => 'Báo giá đơn phòng thí nghiệm HUIT',
        ])->assertRedirect('/account/quotes')->assertSessionHas('status');

        $rfq = Rfq::where('user_id', $owner->id)->with('items')->latest('id')->firstOrFail();
        $this->assertSame(RfqStatus::Submitted, $rfq->status);
        $this->assertCount(2, $rfq->items);
        $this->assertSame(5, (int) $rfq->items[0]->requested_qty);
        $this->assertStringContainsString('U1-MAIN', (string) $rfq->items[0]->notes);
        $this->assertSame(10, (int) $rfq->items[1]->requested_qty);
        $this->assertStringContainsString('R1-R10', (string) $rfq->items[1]->notes);

        // Active cart MUST remain completely untouched (all 3 rows intact!)
        $this->assertSame(3, CartItem::where('cart_id', $ownerCart->id)->count());
    }
}
