<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RmaStatus;
use App\Enums\StockMovementType;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\CreditAccount;
use App\Models\IdempotencyKey;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductCrossReference;
use App\Models\Rma;
use App\Models\RmaItem;
use App\Models\Role;
use App\Models\StockLedger;
use App\Models\StockReservation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class SchemaAndSeederVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_phase_1_schema_tables_exist(): void
    {
        $expectedTables = [
            'users', 'roles', 'permissions', 'role_has_permissions', 'user_has_roles',
            'user_verifications', 'addresses', 'vat_profiles', 'user_notification_preferences', 'credit_accounts',
            'categories', 'brands', 'products', 'product_price_tiers', 'product_documents', 'product_cross_references',
            'attributes', 'category_attributes', 'product_attribute_values',
            'coupons', 'cms_contents', 'system_settings',
            'suppliers', 'inventory_balances', 'inventory_receipts', 'inventory_receipt_items',
            'carts', 'cart_items', 'orders', 'order_items', 'order_status_history',
            'stock_reservations', 'stock_ledger', 'payments', 'coupon_usages', 'po_credit_transactions', 'idempotency_keys',
            'boms', 'bom_items', 'rfqs', 'rfq_items', 'rmas', 'rma_items', 'watchlists', 'support_tickets', 'audit_logs',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table '{$table}' to exist.");
        }
    }

    public function test_seeders_are_idempotent_and_populate_technical_catalog_and_rbac(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(8, Category::whereNull('parent_id')->count());
        $this->assertGreaterThanOrEqual(6, Brand::count());
        $this->assertGreaterThanOrEqual(24, Product::count());

        foreach (Category::whereNull('parent_id')->with('children')->get() as $root) {
            $childIds = $root->children->pluck('id');
            $this->assertGreaterThan(0, Product::whereIn('category_id', $childIds)->count(), "Root category {$root->slug} should have products.");
        }

        $products = Product::with(['attributeValues', 'priceTiers', 'inventoryBalance'])->get();
        foreach ($products as $product) {
            $numericCount = $product->attributeValues->filter(fn (ProductAttributeValue $v) => $v->value_numeric !== null)->count();
            $this->assertGreaterThanOrEqual(3, $numericCount, "Product {$product->elecweb_sku} must have >= 3 numeric attributes.");
            $this->assertNotEmpty($product->priceTiers, "Product {$product->elecweb_sku} must have price tiers.");
            $this->assertNotNull($product->inventoryBalance, "Product {$product->elecweb_sku} must have inventory balance.");
            $this->assertTrue($product->inventoryBalance->satisfiesInvariant());
        }

        $this->assertSame(4, Role::whereIn('name', [
            'super_admin',
            'catalog_inventory_manager',
            'order_cs_staff',
            'accountant',
        ])->count());
        $this->assertSame(0, User::count(), 'Seeder must not hardcode a default admin account when env credentials are unset.');
    }

    public function test_normalized_numeric_parametric_filtering_and_sorting_work_accurately(): void
    {
        $this->seed(DatabaseSeeder::class);

        $voltageAttr = Attribute::where('code', 'supply_voltage')->firstOrFail();
        $currentAttr = Attribute::where('code', 'current_rating')->firstOrFail();
        $tempAttr = Attribute::where('code', 'operating_temp_max')->firstOrFail();
        $capAttr = Attribute::where('code', 'capacitance')->firstOrFail();

        $filtered = Product::query()
            ->whereHas('attributeValues', fn ($q) => $q->where('attribute_id', $voltageAttr->id)->where('value_numeric', '>=', 5))
            ->whereHas('attributeValues', fn ($q) => $q->where('attribute_id', $currentAttr->id)->where('value_numeric', '>=', 2))
            ->whereHas('attributeValues', fn ($q) => $q->where('attribute_id', $tempAttr->id)->where('value_numeric', '>=', 70))
            ->get();

        $this->assertGreaterThanOrEqual(5, $filtered->count());

        $sortedCaps = ProductAttributeValue::query()
            ->where('attribute_id', $capAttr->id)
            ->orderBy('value_numeric')
            ->pluck('value_text')
            ->all();

        $this->assertSame(['100 nF', '10 µF'], $sortedCaps);
    }

    public function test_unique_constraints_snapshots_reservations_and_idempotent_ledger_guards_work(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::factory()->create(['account_type' => 'b2b']);
        $product = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $coupon = Coupon::where('code', 'ELECWEB50K')->firstOrFail();

        $credit = CreditAccount::create([
            'user_id' => $user->id,
            'status' => 'active',
            'credit_limit' => '10000000.00',
            'credit_used' => '2500000.00',
            'payment_terms_days' => 30,
        ]);
        $this->assertSame('7500000.00', $credit->availableCredit());

        $order = Order::create([
            'order_code' => 'EW20261201-0001',
            'user_id' => $user->id,
            'status' => OrderStatus::PendingPayment,
            'payment_status' => 'pending',
            'payment_method' => 'vietqr',
            'shipping_method' => 'huit_pickup',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
            'vat_rate' => '0.1000',
            'subtotal_amount' => '330000.00',
            'discount_amount' => '0.00',
            'vat_amount' => '33000.00',
            'shipping_fee' => '0.00',
            'esd_packaging_fee' => '15000.00',
            'grand_total' => '378000.00',
            'refunded_amount' => '0.00',
            'coupon_id' => $coupon->id,
            'coupon_code_snapshot' => $coupon->code,
            'idempotency_key' => 'order-create-test-key-001',
        ]);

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

        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'vietqr',
            'status' => PaymentStatus::PendingVerification,
            'amount' => '378000.00',
            'currency' => 'VND',
            'gateway_transaction_id' => 'VQR-TX-001',
        ]);

        CouponUsage::create([
            'coupon_id' => $coupon->id,
            'order_id' => $order->id,
            'user_id' => $user->id,
            'discount_applied' => '0.00',
        ]);

        // Cumulative RMA quantity tracking excludes rejected/cancelled RMAs
        $rma1 = Rma::create([
            'rma_code' => 'RMA-20261201-001',
            'order_id' => $order->id,
            'user_id' => $user->id,
            'status' => RmaStatus::Inspected,
            'reason_category' => 'technical_defect',
            'description' => '2 IC lỗi chân nguồn',
        ]);
        $rmaItem1 = RmaItem::create([
            'rma_id' => $rma1->id,
            'order_item_id' => $orderItem->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'restockable' => true,
        ]);

        $rejectedRma = Rma::create([
            'rma_code' => 'RMA-20261201-002',
            'order_id' => $order->id,
            'user_id' => $user->id,
            'status' => RmaStatus::Rejected,
            'reason_category' => 'other',
            'description' => 'Không đủ điều kiện đổi trả',
        ]);
        RmaItem::create([
            'rma_id' => $rejectedRma->id,
            'order_item_id' => $orderItem->id,
            'product_id' => $product->id,
            'quantity' => 3,
        ]);

        $this->assertSame(2, RmaItem::cumulativeRequestedQuantity($orderItem->id));
        $this->assertSame(3, RmaItem::remainingReturnableQuantity($orderItem));

        // Exact-once idempotency guard for dispatch & RMA restock
        $guardKey = "rma_restock:{$rma1->id}:{$rmaItem1->id}";
        StockLedger::create([
            'product_id' => $product->id,
            'movement_type' => StockMovementType::RmaRestock,
            'delta_on_hand' => 2,
            'delta_reserved' => 0,
            'balance_on_hand_after' => 182,
            'balance_reserved_after' => 0,
            'reference_type' => 'rma',
            'reference_id' => $rma1->id,
            'idempotency_guard_key' => $guardKey,
        ]);

        $this->expectException(QueryException::class);
        StockLedger::create([
            'product_id' => $product->id,
            'movement_type' => StockMovementType::RmaRestock,
            'delta_on_hand' => 2,
            'delta_reserved' => 0,
            'balance_on_hand_after' => 184,
            'balance_reserved_after' => 0,
            'reference_type' => 'rma',
            'reference_id' => $rma1->id,
            'idempotency_guard_key' => $guardKey,
        ]);
    }

    public function test_idempotency_key_isolates_subjects_and_blocks_same_subject_duplicate(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $sameKeyHash = hash('sha256', 'shared-client-key-123');

        $entryA = IdempotencyKey::create([
            'scope' => 'order.create',
            'actor_type' => 'user',
            'actor_identifier' => "user:{$userA->id}",
            'user_id' => $userA->id,
            'key_hash' => $sameKeyHash,
            'request_hash' => hash('sha256', '{"cart":1}'),
            'status' => 'completed',
            'response_code' => 201,
        ]);

        // Different actor with identical key_hash is isolated and cannot read User A's cached record
        $entryB = IdempotencyKey::create([
            'scope' => 'order.create',
            'actor_type' => 'user',
            'actor_identifier' => "user:{$userB->id}",
            'user_id' => $userB->id,
            'key_hash' => $sameKeyHash,
            'request_hash' => hash('sha256', '{"cart":2}'),
            'status' => 'completed',
            'response_code' => 201,
        ]);

        $this->assertNotSame($entryA->id, $entryB->id);
        $this->assertFalse($entryA->belongsToActor('user', "user:{$userB->id}", $userB->id));

        // Same subject + same scope + same key_hash is rejected at DB level
        $this->expectException(QueryException::class);
        IdempotencyKey::create([
            'scope' => 'order.create',
            'actor_type' => 'user',
            'actor_identifier' => "user:{$userA->id}",
            'user_id' => $userA->id,
            'key_hash' => $sameKeyHash,
            'request_hash' => hash('sha256', '{"cart":1}'),
            'status' => 'in_progress',
        ]);
    }

    public function test_same_brand_mpn_supports_multiple_packaging_skus_and_rejects_duplicate_packaging(): void
    {
        $this->seed(DatabaseSeeder::class);

        $category = Category::whereNotNull('parent_id')->firstOrFail();
        $brand = Brand::firstOrFail();

        // Same manufacturer + same MPN in Cut Tape vs Tape & Reel MUST be allowed
        $cutTape = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'elecweb_sku' => 'EW-TEST-PKG-CT',
            'mpn' => 'MULTI-PKG-10K',
            'packaging_type' => 'cut_tape',
            'slug' => 'multi-pkg-10k-ct',
            'name' => 'Resistor 10K Cut Tape',
            'base_price' => '250.0000',
        ]);

        $tapeReel = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'elecweb_sku' => 'EW-TEST-PKG-TR',
            'mpn' => 'MULTI-PKG-10K',
            'packaging_type' => 'tape_reel',
            'slug' => 'multi-pkg-10k-tr',
            'name' => 'Resistor 10K Full Reel',
            'base_price' => '95.0000',
        ]);

        $this->assertNotSame($cutTape->id, $tapeReel->id);

        // Duplicate (brand_id, mpn, packaging_type) must be rejected
        $this->expectException(QueryException::class);
        Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'elecweb_sku' => 'EW-TEST-PKG-CT-DUP',
            'mpn' => 'MULTI-PKG-10K',
            'packaging_type' => 'cut_tape',
            'slug' => 'multi-pkg-10k-ct-dup',
            'name' => 'Duplicate Cut Tape',
            'base_price' => '250.0000',
        ]);
    }

    public function test_product_cross_reference_rejects_self_reference_in_model_guard(): void
    {
        $this->seed(DatabaseSeeder::class);
        $product = Product::firstOrFail();

        $this->expectException(InvalidArgumentException::class);
        ProductCrossReference::create([
            'product_id' => $product->id,
            'related_product_id' => $product->id,
            'relation_type' => 'direct_replacement',
        ]);
    }

    public function test_rbac_role_permission_matrix_and_initial_stock_ledger_reconcile(): void
    {
        $this->seed(DatabaseSeeder::class);

        $customer = User::factory()->create(['account_type' => 'huit_student']);
        $this->assertFalse($customer->isAdmin());
        $this->assertFalse($customer->hasPermission('products.view'));

        $accountant = User::factory()->create();
        $accountant->roles()->attach(Role::where('name', 'accountant')->firstOrFail()->id);
        $this->assertTrue($accountant->isAdmin());
        $this->assertTrue($accountant->hasPermission('orders.approve_po'));
        $this->assertTrue($accountant->hasPermission('audit_logs.view'));
        $this->assertFalse($accountant->hasPermission('products.delete'));
        $this->assertFalse($accountant->hasPermission('roles.delete'));

        $catalogMgr = User::factory()->create();
        $catalogMgr->roles()->attach(Role::where('name', 'catalog_inventory_manager')->firstOrFail()->id);
        $this->assertTrue($catalogMgr->hasPermission('products.update'));
        $this->assertTrue($catalogMgr->hasPermission('inventory.create'));
        $this->assertFalse($catalogMgr->hasPermission('orders.approve_po'));

        $totalOnHand = (int) InventoryBalance::sum('on_hand');
        $totalLedgerReceipts = (int) StockLedger::where('movement_type', StockMovementType::Receipt->value)->sum('delta_on_hand');
        $this->assertGreaterThan(0, $totalOnHand);
        $this->assertSame($totalOnHand, $totalLedgerReceipts);
    }

    public function test_mysql_check_constraints_enforce_inventory_and_refund_invariants_when_running_on_mysql(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL 8.4 CHECK constraint enforcement test runs on mysql_testing.');
        }

        $this->seed(DatabaseSeeder::class);
        $product = Product::firstOrFail();

        $this->expectException(QueryException::class);
        DB::table('inventory_balances')
            ->where('product_id', $product->id)
            ->update(['on_hand' => 10, 'reserved' => 11]);
    }

    public function test_migrations_rollback_and_remigrate_cleanly(): void
    {
        $this->artisan('migrate:reset')->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('inventory_balances'));
        $this->assertTrue(Schema::hasTable('stock_reservations'));
    }
}
