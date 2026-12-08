<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\ExpirePendingOrdersJob;
use App\Jobs\SendOrderConfirmationEmailJob;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Payments\VietQrGateway;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CommerceCheckoutAndAdminFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_cart_quick_add_moq_coupon_bom_and_real_pdf_csv_export(): void
    {
        $this->seed(DatabaseSeeder::class);

        $resistor = Product::where('elecweb_sku', 'EW-RES-CRCW060310K0FKEA')->firstOrFail(); // MOQ 10, mult 10
        $mcu = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail(); // MOQ 1, 165,000 VND

        $unverifiedHuit = User::factory()->create([
            'account_type' => 'huit_student',
            'huit_verified_at' => null,
        ]);

        // MOQ rejection: qty 5 < MOQ 10
        $this->actingAs($unverifiedHuit)
            ->post('/cart/items', ['sku' => $resistor->elecweb_sku, 'quantity' => 5])
            ->assertSessionHasErrors('quantity');

        // Valid quick add
        $this->actingAs($unverifiedHuit)
            ->post('/cart/items', ['sku' => $mcu->mpn, 'quantity' => 2, 'customer_reference' => 'U1, U2'])
            ->assertRedirect('/cart');

        // Unverified HUIT student cannot apply HUITSV10
        $this->actingAs($unverifiedHuit)
            ->post('/cart/coupon', ['code' => 'HUITSV10'])
            ->assertSessionHasErrors('code');

        // Once verified, HUITSV10 applies cleanly
        $unverifiedHuit->forceFill(['huit_verified_at' => now()])->save();
        $this->actingAs($unverifiedHuit)
            ->post('/cart/coupon', ['code' => 'HUITSV10'])
            ->assertRedirect('/cart');

        $this->actingAs($unverifiedHuit)->get('/cart')->assertOk()->assertSee('STM32F407VGT6');

        // Save minimal BOM from cart
        $this->actingAs($unverifiedHuit)
            ->post('/cart/save-bom', ['name' => 'Do an STM32 HUIT'])
            ->assertRedirect('/cart');
        $this->assertDatabaseHas('boms', ['user_id' => $unverifiedHuit->id, 'name' => 'Do an STM32 HUIT']);

        // CSV export
        $csvResp = $this->actingAs($unverifiedHuit)->get('/cart/export?format=csv');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $this->assertStringContainsString('STM32F407VGT6', $csvResp->getContent());

        // Real PDF binary export using Dompdf (%PDF- header, NOT HTML with .pdf extension)
        $pdfResp = $this->actingAs($unverifiedHuit)->get('/cart/export?format=pdf');
        $pdfResp->assertOk();
        $this->assertSame('application/pdf', $pdfResp->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());
    }

    public function test_full_checkout_3_steps_webhook_verification_and_admin_fulfillment_dispatch_once(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        Queue::fake([SendOrderConfirmationEmailJob::class]);

        $customer = User::factory()->create(['email' => 'buyer@elecweb.test']);
        $mcu = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $initialOnHand = (int) InventoryBalance::where('product_id', $mcu->id)->value('on_hand');

        // Add 2 units to cart
        $this->actingAs($customer)
            ->post('/cart/items', ['sku' => $mcu->elecweb_sku, 'quantity' => 2, 'customer_reference' => 'U1-U2'])
            ->assertRedirect('/cart');

        // Step 1: shipping details
        $this->actingAs($customer)->post('/checkout/details', [
            'step' => 1,
            'next_step' => 2,
            'address_name' => 'Nguyen Ky Su',
            'address_phone' => '0909123456',
            'address_email' => 'buyer@elecweb.test',
            'address_line1' => '140 Le Trong Tan',
            'ward' => 'Tay Thanh',
            'district' => 'Tan Phu',
            'province' => 'TP.HCM',
        ])->assertRedirect('/checkout?step=2');

        // Step 2: shipping method + ESD + VAT invoice
        $this->actingAs($customer)->post('/checkout/details', [
            'step' => 2,
            'next_step' => 3,
            'shipping_method' => 'standard_national',
            'esd_packaging' => '1',
            'vat_invoice_requested' => '1',
            'vat_company_name' => 'Lab Dien Tu HUIT',
            'vat_tax_code' => '0311223344',
            'vat_address' => '140 Le Trong Tan, Tan Phu',
            'vat_email' => 'vat@elecweb.test',
        ])->assertRedirect('/checkout?step=3');

        // Step 3: place order via VietQR
        $idemKey = 'idem-order-vietqr-0001';
        $orderResp = $this->actingAs($customer)->post('/checkout/order', [
            'idempotency_key' => $idemKey,
            'payment_method' => 'vietqr',
        ]);

        $order = Order::firstOrFail();
        $orderResp->assertRedirect('/order-confirmation/'.rawurlencode($order->order_code));
        $this->assertSame(OrderStatus::PendingPayment, $order->status);
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('330000.00', (string) $order->subtotal_amount);
        $this->assertSame('33000.00', (string) $order->vat_amount);
        $this->assertSame('30000.00', (string) $order->shipping_fee);
        $this->assertSame('15000.00', (string) $order->esd_packaging_fee);
        $this->assertSame('408000.00', (string) $order->grand_total);
        Queue::assertPushed(SendOrderConfirmationEmailJob::class);

        // Inventory reserved immediately, on_hand unchanged
        $balance = InventoryBalance::where('product_id', $mcu->id)->firstOrFail();
        $this->assertSame($initialOnHand, (int) $balance->on_hand);
        $this->assertSame(2, (int) $balance->reserved);

        // Order confirmation & status endpoint authorization (owner OK, another user 403)
        $this->actingAs($customer)->get('/order-confirmation/'.$order->order_code)
            ->assertOk()
            ->assertSee('[MOCK / SANDBOX PAYMENT]');
        $this->actingAs($customer)->getJson('/orders/'.$order->order_code.'/status')
            ->assertOk()
            ->assertJson(['order_status' => 'pending_payment', 'payment_status' => 'pending_verification']);

        $intruder = User::factory()->create();
        $this->actingAs($intruder)->getJson('/orders/'.$order->order_code.'/status')->assertForbidden();

        // Webhook security checks: invalid signature -> 403, amount mismatch -> 422, valid -> 200 confirmed
        $gateway = new VietQrGateway;
        $payload = [
            'order_code' => $order->order_code,
            'gateway_transaction_id' => 'VQR-TX-9001',
            'amount' => '408000.00',
            'currency' => 'VND',
            'status' => 'succeeded',
        ];
        $this->postJson('/payment/callback/vietqr', $payload, ['X-ElecWeb-Signature' => 'bad-sig'])->assertForbidden();

        $badAmount = array_merge($payload, ['amount' => '407999.00']);
        $this->postJson('/payment/callback/vietqr', $badAmount, ['X-ElecWeb-Signature' => $gateway->signPayload($badAmount)])
            ->assertStatus(422);

        $sig = $gateway->signPayload($payload);
        $this->postJson('/payment/callback/vietqr', $payload, ['X-ElecWeb-Signature' => $sig])
            ->assertOk()
            ->assertJson(['status' => 'succeeded', 'order_status' => 'confirmed']);

        // Duplicate webhook replay is idempotent
        $this->postJson('/payment/callback/vietqr', $payload, ['X-ElecWeb-Signature' => $sig])
            ->assertOk()
            ->assertJson(['status' => 'already_processed']);

        // RBAC enforcement in Admin Backoffice
        $accountant = User::factory()->create(['is_active' => true]);
        $accountant->roles()->attach(Role::where('name', 'accountant')->firstOrFail()->id);
        $this->actingAs($accountant)->get('/admin/orders')->assertOk();
        $this->actingAs($accountant)->post('/admin/orders/'.$order->id.'/transition', ['status' => 'picking'])->assertForbidden();

        $opsStaff = User::factory()->create(['is_active' => true]);
        $opsStaff->roles()->attach(Role::where('name', 'order_cs_staff')->firstOrFail()->id);

        $this->actingAs($opsStaff)->get('/admin/orders/'.$order->id.'/picking-list')
            ->assertOk()
            ->assertSee('U1-U2')
            ->assertSee($mcu->elecweb_sku);

        $this->actingAs($opsStaff)->post('/admin/orders/'.$order->id.'/transition', ['status' => 'picking'])->assertRedirect();
        $this->actingAs($opsStaff)->post('/admin/orders/'.$order->id.'/transition', ['status' => 'packed'])->assertRedirect();

        // External carrier shipping requires tracking_number
        $this->actingAs($opsStaff)->post('/admin/orders/'.$order->id.'/transition', ['status' => 'shipped'])
            ->assertSessionHasErrors('tracking_number');

        // Dispatch decreases on_hand AND reserved together exactly once
        $this->actingAs($opsStaff)->post('/admin/orders/'.$order->id.'/transition', [
            'status' => 'shipped',
            'tracking_number' => 'GHN-20261201-01',
        ])->assertRedirect();

        $balance->refresh();
        $this->assertSame($initialOnHand - 2, (int) $balance->on_hand);
        $this->assertSame(0, (int) $balance->reserved);
        $this->assertNotNull($order->fresh()->stock_dispatched_at);

        // Inventory view renders cleanly
        $this->actingAs($opsStaff)->get('/admin/inventory?q=STM32F407')->assertOk()->assertSee('STM32F407VGT6');
    }

    public function test_cod_huit_pickup_flow_and_late_payment_after_expiration_and_scheduler_registration(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        Queue::fake([SendOrderConfirmationEmailJob::class]);

        $customer = User::factory()->create();
        $ops = User::factory()->create(['is_active' => true]);
        $ops->roles()->attach(Role::where('name', 'order_cs_staff')->firstOrFail()->id);

        $mcu = Product::where('elecweb_sku', 'EW-MCU-STM32F103C8T6')->firstOrFail();
        $initialOnHand = (int) InventoryBalance::where('product_id', $mcu->id)->value('on_hand');

        // 1. COD + HUIT Pickup path (no webhook needed, no external tracking needed at packed -> delivered)
        $this->actingAs($customer)->post('/cart/items', ['sku' => $mcu->elecweb_sku, 'quantity' => 1]);
        $this->actingAs($customer)->post('/checkout/details', [
            'step' => 1, 'next_step' => 2,
            'address_name' => 'SV HUIT', 'address_phone' => '0901112222', 'address_email' => 'sv@huit.edu.vn',
            'address_line1' => 'Quay HUIT', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
        ]);
        $this->actingAs($customer)->post('/checkout/details', [
            'step' => 2, 'next_step' => 3,
            'shipping_method' => 'huit_pickup', 'esd_packaging' => '0', 'vat_invoice_requested' => '0',
        ]);
        $this->actingAs($customer)->post('/checkout/order', [
            'idempotency_key' => 'idem-cod-pickup-001',
            'payment_method' => 'cod',
        ])->assertRedirect();

        $codOrder = Order::latest('id')->firstOrFail();
        $this->assertSame(OrderStatus::PendingConfirmation, $codOrder->status);
        $this->assertSame('unpaid', $codOrder->payment_status);

        $this->actingAs($ops)->post('/admin/orders/'.$codOrder->id.'/transition', ['status' => 'confirmed']);
        $this->actingAs($ops)->post('/admin/orders/'.$codOrder->id.'/transition', ['status' => 'picking']);
        $this->actingAs($ops)->post('/admin/orders/'.$codOrder->id.'/transition', ['status' => 'packed']);
        // HUIT pickup packed -> delivered without tracking_number succeeds and marks COD paid
        $this->actingAs($ops)->post('/admin/orders/'.$codOrder->id.'/transition', ['status' => 'delivered'])->assertRedirect();

        $codOrder->refresh();
        $this->assertSame(OrderStatus::Delivered, $codOrder->status);
        $this->assertSame('paid', $codOrder->payment_status);
        $this->assertSame($initialOnHand - 1, (int) InventoryBalance::where('product_id', $mcu->id)->value('on_hand'));

        // 2. Expired online order + late payment webhook -> late_exception (never resurrects order/reservation)
        $this->actingAs($customer)->post('/cart/items', ['sku' => $mcu->elecweb_sku, 'quantity' => 3]);
        $this->actingAs($customer)->post('/checkout/details', [
            'step' => 1, 'next_step' => 2,
            'address_name' => 'SV HUIT', 'address_phone' => '0901112222', 'address_email' => 'sv@huit.edu.vn',
            'address_line1' => 'Quay HUIT', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
        ]);
        $this->actingAs($customer)->post('/checkout/details', [
            'step' => 2, 'next_step' => 3,
            'shipping_method' => 'huit_pickup', 'esd_packaging' => '0', 'vat_invoice_requested' => '0',
        ]);
        $this->actingAs($customer)->post('/checkout/order', [
            'idempotency_key' => 'idem-expire-late-001',
            'payment_method' => 'vietqr',
        ])->assertRedirect();

        $expiringOrder = Order::latest('id')->firstOrFail();
        $expiringOrder->forceFill(['payment_expires_at' => now()->subMinute()])->save();

        // Expire via CLI command synchronously
        $this->artisan('elecweb:expire-orders --sync')->assertSuccessful();

        $expiringOrder->refresh();
        $this->assertSame(OrderStatus::Expired, $expiringOrder->status);
        $this->assertSame(0, (int) InventoryBalance::where('product_id', $mcu->id)->value('reserved'));
        $this->assertSame('released', StockReservation::where('order_id', $expiringOrder->id)->value('status'));

        // Late webhook arrives after expiration -> Payment transitions Expired -> LateException, order remains Expired
        $gateway = new VietQrGateway;
        $latePayload = [
            'order_code' => $expiringOrder->order_code,
            'gateway_transaction_id' => 'VQR-LATE-777',
            'amount' => (string) $expiringOrder->grand_total,
            'currency' => 'VND',
            'status' => 'succeeded',
        ];
        $this->postJson('/payment/callback/vietqr', $latePayload, [
            'X-ElecWeb-Signature' => $gateway->signPayload($latePayload),
        ])->assertOk()->assertJson([
            'status' => 'late_exception',
            'order_status' => 'expired',
            'payment_status' => 'late_exception',
            'exception_code' => 'LATE_PAYMENT_AFTER_TERMINAL_ORDER',
        ]);

        $this->assertSame(OrderStatus::Expired, $expiringOrder->fresh()->status);
        $this->assertSame('late_exception', $expiringOrder->fresh()->payment_status);
        $this->assertSame(0, (int) InventoryBalance::where('product_id', $mcu->id)->value('reserved'));
        $this->assertSame(PaymentStatus::LateException, Payment::where('order_id', $expiringOrder->id)->latest('id')->firstOrFail()->status);

        // 3. Scheduler registers elecweb:expire-orders
        $events = collect(app(Schedule::class)->events())
            ->map(fn ($e) => trim((string) ($e->command ?? '').' '.(string) ($e->description ?? '')))
            ->implode(' ');
        $this->assertStringContainsString('elecweb:expire-orders', $events);

        // 4. Job dispatches cleanly
        Queue::fake([ExpirePendingOrdersJob::class]);
        $this->artisan('elecweb:expire-orders')->assertSuccessful();
        Queue::assertPushed(ExpirePendingOrdersJob::class);
    }
}
