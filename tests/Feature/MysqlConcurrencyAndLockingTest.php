<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CreditAccount;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockLedger;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Checkout\CheckoutService;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\Support\Jobs\AlwaysFailingTestJob;
use Tests\Support\Jobs\FlakyOnceTestJob;
use Tests\TestCase;

/**
 * Real MySQL 8.4 InnoDB concurrency, locking, exact-once dispatch, and webhook-vs-expiry race tests.
 * Runs exclusively against the isolated `mysql_testing` database (`elecweb_huit_testing`) — NEVER primary DB.
 */
class MysqlConcurrencyAndLockingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Real MySQL 8.4 concurrency tests run via phpunit.mysql.xml on elecweb_huit_testing.');
        }

        $dbName = (string) DB::connection()->getDatabaseName();
        $this->assertSame('elecweb_huit_testing', $dbName, 'Safety guard: MySQL concurrency tests must NEVER run on primary DB.');

        $this->artisan('migrate:fresh --seed --no-interaction')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function test_parallel_processes_competing_for_last_stock_never_oversell_on_mysql_84(): void
    {
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        InventoryBalance::where('product_id', $product->id)->update([
            'on_hand' => 1,
            'reserved' => 0,
        ]);

        // Prepare 4 independent users + carts each requesting qty = 1 for the last remaining unit
        $workerPayloads = [];
        for ($i = 1; $i <= 4; $i++) {
            $user = User::factory()->create(['email' => "race-user-{$i}@elecweb.test"]);
            $cart = Cart::create([
                'user_id' => $user->id,
                'session_id' => "race-sess-{$i}",
                'currency' => 'VND',
                'vat_mode' => 'excl_vat',
                'status' => 'active',
            ]);
            CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'customer_reference' => "U{$i}",
                'unit_price_cached' => $product->base_price,
            ]);
            $workerPayloads[] = [
                'user_id' => $user->id,
                'cart_id' => $cart->id,
                'idem' => "race-last-stock-{$i}-".bin2hex(random_bytes(4)),
            ];
        }

        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'mysql_testing', 'queue.default' => 'sync', 'mail.default' => 'array']);
$user = App\Models\User::findOrFail((int) $argv[1]);
$cart = App\Models\Cart::findOrFail((int) $argv[2]);
$idem = $argv[3];
$barrier = (float) $argv[4];
$waitUs = (int) (($barrier - microtime(true)) * 1000000);
if ($waitUs > 0) { usleep($waitUs); }
try {
    $res = app(App\Services\Checkout\CheckoutService::class)->placeOrder(
        $cart,
        [
            'address_name' => 'Race Buyer',
            'address_phone' => '0901000001',
            'address_email' => $user->email,
            'address_line1' => '140 Le Trong Tan',
            'ward' => 'Tay Thanh',
            'district' => 'Tan Phu',
            'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup',
            'esd_packaging' => false,
            'vat_invoice_requested' => false,
        ],
        'vietqr',
        $idem,
        $user,
        'race-sess',
    );
    echo 'OK:' . $res['order']->order_code;
} catch (App\Services\Inventory\InsufficientStockException $e) {
    echo 'OUT_OF_STOCK';
} catch (Illuminate\Validation\ValidationException $e) {
    if (str_contains($e->getMessage(), 'vượt tồn khả dụng')) {
        echo 'OUT_OF_STOCK';
    } else {
        echo 'ERR:ValidationException:' . $e->getMessage();
    }
} catch (Throwable $e) {
    echo 'ERR:' . get_class($e) . ':' . $e->getMessage();
}
PHP;

        $barrier = sprintf('%.6f', microtime(true) + 1.5);
        $results = $this->runParallelPhpWorkers(array_map(
            fn (array $p): array => [$script, (string) $p['user_id'], (string) $p['cart_id'], $p['idem'], $barrier],
            $workerPayloads
        ));

        $successes = array_filter($results, fn (string $out) => str_starts_with($out, 'OK:'));
        $outOfStock = array_filter($results, fn (string $out) => $out === 'OUT_OF_STOCK');

        $this->assertCount(1, $successes, 'Expected exactly 1 winning checkout, got outputs: '.implode(' | ', $results));
        $this->assertCount(3, $outOfStock, 'Expected exactly 3 out-of-stock rejections, got outputs: '.implode(' | ', $results));

        $balance = InventoryBalance::where('product_id', $product->id)->firstOrFail();
        $this->assertSame(1, (int) $balance->on_hand);
        $this->assertSame(1, (int) $balance->reserved);
        $this->assertSame(0, $balance->available);
        $this->assertSame(1, Order::count());
        $this->assertSame(1, StockReservation::where('status', 'active')->count());
    }

    public function test_dispatch_once_and_cancel_release_idempotency_on_mysql_84(): void
    {
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F103C8T6')->firstOrFail();
        InventoryBalance::where('product_id', $product->id)->update(['on_hand' => 20, 'reserved' => 0]);

        $user = User::factory()->create();
        $cart = Cart::create(['user_id' => $user->id, 'session_id' => 'disp-1', 'currency' => 'VND', 'vat_mode' => 'excl_vat', 'status' => 'active']);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 5, 'customer_reference' => 'U1-U5', 'unit_price_cached' => $product->base_price]);

        $res = app(CheckoutService::class)->placeOrder($cart, [
            'address_name' => 'Buyer', 'address_phone' => '0901234567', 'address_email' => $user->email,
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => false, 'vat_invoice_requested' => false,
        ], 'cod', 'idem-dispatch-once-001', $user, 'disp-1');

        $order = $res['order'];
        $inv = app(InventoryService::class);

        // First dispatch decrements BOTH on_hand and reserved by 5
        $this->assertSame(1, $inv->dispatchForOrder($order));
        $bal = InventoryBalance::where('product_id', $product->id)->firstOrFail();
        $this->assertSame(15, (int) $bal->on_hand);
        $this->assertSame(0, (int) $bal->reserved);

        // Second dispatch is a no-op (exact-once guarantee)
        $this->assertSame(0, $inv->dispatchForOrder($order));
        // Release after dispatch is also a no-op
        $this->assertSame(0, $inv->releaseForOrder($order, 'cancelled'));

        $bal->refresh();
        $this->assertSame(15, (int) $bal->on_hand);
        $this->assertSame(0, (int) $bal->reserved);
        $this->assertSame(1, StockLedger::where('reference_id', $order->id)->where('movement_type', 'dispatch')->count());
    }

    public function test_parallel_webhook_vs_expiration_job_race_produces_consistent_state_on_mysql_84(): void
    {
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        InventoryBalance::where('product_id', $product->id)->update(['on_hand' => 10, 'reserved' => 0]);

        $user = User::factory()->create();
        $cart = Cart::create(['user_id' => $user->id, 'session_id' => 'race-exp-1', 'currency' => 'VND', 'vat_mode' => 'excl_vat', 'status' => 'active']);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 4, 'customer_reference' => 'U1', 'unit_price_cached' => $product->base_price]);

        $res = app(CheckoutService::class)->placeOrder($cart, [
            'address_name' => 'Race Webhook', 'address_phone' => '0901234567', 'address_email' => $user->email,
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => false, 'vat_invoice_requested' => false,
        ], 'vietqr', 'idem-race-webhook-exp-001', $user, 'race-exp-1');

        $order = $res['order'];
        $order->forceFill(['payment_expires_at' => now()->subSeconds(5)])->save();

        $webhookScript = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'mysql_testing', 'queue.default' => 'sync', 'mail.default' => 'array']);
$order = App\Models\Order::where('order_code', $argv[1])->firstOrFail();
$payload = [
    'order_code' => $order->order_code,
    'gateway_transaction_id' => 'VQR-RACE-TX-01',
    'amount' => (string) $order->grand_total,
    'currency' => 'VND',
    'status' => 'succeeded',
];
$sig = (new App\Services\Payments\VietQrGateway())->signPayload($payload);
$res = app(App\Services\Payments\PaymentService::class)->handleWebhook('vietqr', $payload, $sig);
echo 'WEBHOOK:' . $res['status'];
PHP;

        $expireScript = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'mysql_testing', 'queue.default' => 'sync', 'mail.default' => 'array']);
$count = app(App\Services\Payments\PaymentService::class)->expirePendingOrders();
echo 'EXPIRE:' . $count;
PHP;

        $outputs = $this->runParallelPhpWorkers([
            [$webhookScript, $order->order_code],
            [$expireScript],
        ]);

        $order->refresh();
        $balance = InventoryBalance::where('product_id', $product->id)->firstOrFail();
        $this->assertSame(10, (int) $balance->on_hand);

        if ($order->status === OrderStatus::Confirmed) {
            // Webhook won lock first -> order paid & confirmed, reservation intact, expiration skipped
            $this->assertSame('paid', $order->payment_status);
            $this->assertSame(4, (int) $balance->reserved);
            $this->assertContains('WEBHOOK:succeeded', $outputs);
            $this->assertContains('EXPIRE:0', $outputs);
        } elseif ($order->status === OrderStatus::Expired) {
            // Expiration won lock first -> reservation released, webhook recorded late_exception without resurrecting reservation
            $this->assertSame('late_exception', $order->payment_status);
            $this->assertSame(0, (int) $balance->reserved);
            $this->assertContains('WEBHOOK:late_exception', $outputs);
            $this->assertContains('EXPIRE:1', $outputs);
        } else {
            $this->fail('Unexpected post-race order status: '.$order->status->value.' | outputs: '.implode(' | ', $outputs));
        }
    }

    public function test_database_queue_worker_executes_expiration_job_and_records_failed_jobs_on_mysql_84(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'mysql_testing',
            'queue.failed.database' => 'mysql_testing',
        ]);

        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        InventoryBalance::where('product_id', $product->id)->update(['on_hand' => 10, 'reserved' => 0]);

        $user = User::factory()->create();
        $cart = Cart::create(['user_id' => $user->id, 'session_id' => 'q-test-1', 'currency' => 'VND', 'vat_mode' => 'excl_vat', 'status' => 'active']);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 2, 'customer_reference' => 'U9', 'unit_price_cached' => $product->base_price]);

        $res = app(CheckoutService::class)->placeOrder($cart, [
            'address_name' => 'Queue Test', 'address_phone' => '0901234567', 'address_email' => $user->email,
            'address_line1' => '140 Le Trong Tan', 'ward' => 'Tay Thanh', 'district' => 'Tan Phu', 'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup', 'esd_packaging' => false, 'vat_invoice_requested' => false,
        ], 'vietqr', 'idem-queue-test-001', $user, 'q-test-1');

        $order = $res['order'];
        $order->forceFill(['payment_expires_at' => now()->subMinute()])->save();

        // Execute REAL Laravel scheduler (`schedule:run`) so due `elecweb:expire-orders` actually dispatches into MySQL `jobs`
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertGreaterThanOrEqual(1, DB::table('jobs')->where('payload', 'like', '%ExpirePendingOrdersJob%')->count());

        // Drain queued jobs (order confirmation email + expire pending orders) via real queue:work --stop-when-empty
        $this->artisan('queue:work', [
            'connection' => 'database',
            '--stop-when-empty' => true,
            '--tries' => 2,
        ])->assertSuccessful();

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(OrderStatus::Expired, $order->fresh()->status);
        $this->assertSame(0, (int) InventoryBalance::where('product_id', $product->id)->value('reserved'));

        // Verify REAL database queue worker retry (fails attempt 1, succeeds attempt 2) AND real worker failed_jobs
        $markerKey = 'flaky_retry_marker_'.bin2hex(random_bytes(4));
        FlakyOnceTestJob::dispatch($markerKey);
        AlwaysFailingTestJob::dispatch('Permanent test failure for real worker failed_jobs');

        $this->artisan('queue:work', [
            'connection' => 'database',
            '--stop-when-empty' => true,
            '--tries' => 3,
        ])->assertSuccessful();

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(
            'succeeded_on_attempt_2',
            DB::table('system_settings')->where('key', $markerKey)->value('value'),
            'FlakyOnceTestJob must fail once and succeed on attempt 2 via real queue:work.'
        );
        $this->assertSame(
            1,
            DB::table('failed_jobs')->where('payload', 'like', '%AlwaysFailingTestJob%')->count(),
            'AlwaysFailingTestJob must be recorded in failed_jobs by real queue:work after exhausting tries.'
        );
    }

    public function test_parallel_checkouts_same_cart_different_keys_create_exactly_one_order_on_mysql_84(): void
    {
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        // Abundant stock (100 units) — ONLY cart FOR UPDATE lock prevents double ordering!
        InventoryBalance::where('product_id', $product->id)->update(['on_hand' => 100, 'reserved' => 0]);

        $user = User::factory()->create(['email' => 'same-cart-race@elecweb.test']);
        $cart = Cart::create([
            'user_id' => $user->id,
            'session_id' => 'same-cart-sess',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
            'status' => 'active',
        ]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'customer_reference' => 'U1-U3',
            'unit_price_cached' => $product->base_price,
        ]);

        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'mysql_testing', 'queue.default' => 'sync', 'mail.default' => 'array']);
$barrier = (float) $argv[4];
$waitUs = (int) (($barrier - microtime(true)) * 1000000);
if ($waitUs > 0) { usleep($waitUs); }
$user = App\Models\User::findOrFail((int) $argv[1]);
$cart = App\Models\Cart::findOrFail((int) $argv[2]);
try {
    $res = app(App\Services\Checkout\CheckoutService::class)->placeOrder(
        $cart,
        [
            'address_name' => 'Same Cart Buyer',
            'address_phone' => '0901000099',
            'address_email' => $user->email,
            'address_line1' => '140 Le Trong Tan',
            'ward' => 'Tay Thanh',
            'district' => 'Tan Phu',
            'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup',
            'esd_packaging' => false,
            'vat_invoice_requested' => false,
        ],
        'vietqr',
        $argv[3],
        $user,
        'same-cart-sess',
    );
    echo 'OK:' . $res['order']->order_code;
} catch (Illuminate\Validation\ValidationException $e) {
    echo 'CART_LOCKED_OR_CONVERTED';
} catch (Throwable $e) {
    echo 'ERR:' . get_class($e) . ':' . $e->getMessage();
}
PHP;

        $barrier = (string) (microtime(true) + 0.6);
        $results = $this->runParallelPhpWorkers([
            [$script, (string) $user->id, (string) $cart->id, 'diff-key-A-'.bin2hex(random_bytes(4)), $barrier],
            [$script, (string) $user->id, (string) $cart->id, 'diff-key-B-'.bin2hex(random_bytes(4)), $barrier],
            [$script, (string) $user->id, (string) $cart->id, 'diff-key-C-'.bin2hex(random_bytes(4)), $barrier],
        ]);

        $successes = array_filter($results, fn (string $out) => str_starts_with($out, 'OK:'));
        $rejected = array_filter($results, fn (string $out) => $out === 'CART_LOCKED_OR_CONVERTED');

        $this->assertCount(1, $successes, 'Expected exactly 1 order for same cart with 3 different keys, got: '.implode(' | ', $results));
        $this->assertCount(2, $rejected, 'Expected 2 cart-converted rejections, got: '.implode(' | ', $results));
        $this->assertSame(1, Order::count());
        $this->assertSame(3, (int) InventoryBalance::where('product_id', $product->id)->value('reserved'));
    }

    public function test_parallel_po_orders_competing_for_credit_limit_never_exceed_limit_on_mysql_84(): void
    {
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail(); // 165,000 + 10% VAT = 181,500
        InventoryBalance::where('product_id', $product->id)->update(['on_hand' => 50, 'reserved' => 0]);

        $b2bUser = User::factory()->create([
            'email' => 'po-race@b2b.test',
            'account_type' => 'b2b',
            'b2b_verified_at' => now(),
        ]);

        // Credit limit covers ONLY 1 order (200,000 VND vs order grand total 181,500 VND)
        CreditAccount::create([
            'user_id' => $b2bUser->id,
            'status' => 'active',
            'credit_limit' => '200000.00',
            'credit_used' => '0.00',
            'payment_terms_days' => 30,
        ]);

        $workerPayloads = [];
        for ($i = 1; $i <= 3; $i++) {
            $cart = Cart::create([
                'user_id' => $b2bUser->id,
                'session_id' => "po-race-{$i}",
                'currency' => 'VND',
                'vat_mode' => 'excl_vat',
                'status' => 'active',
            ]);
            CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'customer_reference' => "PO{$i}",
                'unit_price_cached' => $product->base_price,
            ]);
            $workerPayloads[] = [
                'user_id' => $b2bUser->id,
                'cart_id' => $cart->id,
                'idem' => "po-credit-race-{$i}-".bin2hex(random_bytes(4)),
                'po' => "PO-2026-RACE-{$i}",
            ];
        }

        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'mysql_testing', 'queue.default' => 'sync', 'mail.default' => 'array']);
$user = App\Models\User::findOrFail((int) $argv[1]);
$cart = App\Models\Cart::findOrFail((int) $argv[2]);
try {
    $res = app(App\Services\Checkout\CheckoutService::class)->placeOrder(
        $cart,
        [
            'address_name' => 'B2B Buyer',
            'address_phone' => '0901000009',
            'address_email' => $user->email,
            'address_line1' => '140 Le Trong Tan',
            'ward' => 'Tay Thanh',
            'district' => 'Tan Phu',
            'province' => 'TP.HCM',
            'shipping_method' => 'huit_pickup',
            'esd_packaging' => false,
            'vat_invoice_requested' => false,
        ],
        'po',
        $argv[3],
        $user,
        'po-race',
        $argv[4],
    );
    echo 'OK:' . $res['order']->order_code;
} catch (Illuminate\Validation\ValidationException $e) {
    echo 'CREDIT_LIMIT_EXCEEDED';
} catch (Throwable $e) {
    echo 'ERR:' . get_class($e) . ':' . $e->getMessage();
}
PHP;

        $results = $this->runParallelPhpWorkers(array_map(
            fn (array $p): array => [$script, (string) $p['user_id'], (string) $p['cart_id'], $p['idem'], $p['po']],
            $workerPayloads
        ));

        $successes = array_filter($results, fn (string $out) => str_starts_with($out, 'OK:'));
        $rejected = array_filter($results, fn (string $out) => $out === 'CREDIT_LIMIT_EXCEEDED');

        $this->assertCount(1, $successes, 'Expected exactly 1 winning PO order, got: '.implode(' | ', $results));
        $this->assertCount(2, $rejected, 'Expected 2 PO credit rejections, got: '.implode(' | ', $results));

        $account = CreditAccount::where('user_id', $b2bUser->id)->firstOrFail();
        $this->assertSame('181500.00', (string) $account->credit_used);
        $this->assertSame(1, (int) InventoryBalance::where('product_id', $product->id)->value('reserved'));
    }

    /**
     * @param  list<list<string>>  $workerInvocations
     * @return list<string>
     */
    private function runParallelPhpWorkers(array $workerInvocations): array
    {
        $procs = [];
        $pipesList = [];

        foreach ($workerInvocations as $args) {
            $script = array_shift($args);
            $cmd = array_merge([PHP_BINARY, '-r', $script, '--'], $args);
            $spec = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = proc_open($cmd, $spec, $pipes, base_path());
            $this->assertIsResource($proc);
            fclose($pipes[0]);
            $procs[] = $proc;
            $pipesList[] = $pipes;
        }

        $outputs = [];
        foreach ($procs as $idx => $proc) {
            $stdout = trim((string) stream_get_contents($pipesList[$idx][1]));
            $stderr = trim((string) stream_get_contents($pipesList[$idx][2]));
            fclose($pipesList[$idx][1]);
            fclose($pipesList[$idx][2]);
            proc_close($proc);
            $outputs[] = $stdout !== '' ? $stdout : ('STDERR:'.$stderr);
        }

        return $outputs;
    }
}
