<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 200);
            $table->string('tax_code', 32)->nullable();
            $table->string('contact_name', 150)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('address', 350)->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('on_hand')->default(0);
            $table->unsignedInteger('reserved')->default(0);
            $table->string('bin_location', 64)->nullable()->index();
            $table->unsignedInteger('low_stock_threshold')->default(10);
            $table->unsignedInteger('reorder_qty')->default(0);
            $table->timestamp('last_counted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number', 64)->unique();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('received')->index(); // draft, received, cancelled
            $table->char('currency', 3)->default('VND');
            $table->decimal('total_cost', 14, 2)->default(0);
            $table->string('reference_no', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained('inventory_receipts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 14, 4)->default(0);
            $table->decimal('line_cost', 14, 2)->default(0);
            $table->string('lot_number', 64)->nullable();
            $table->string('bin_location', 64)->nullable();
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->index(['receipt_id', 'product_id']);
        });

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('session_id', 100)->nullable()->index();
            $table->char('currency', 3)->default('VND');
            $table->string('vat_mode', 16)->default('excl_vat');
            $table->string('coupon_code', 64)->nullable();
            $table->string('status', 24)->default('active')->index(); // active, merged, converted, abandoned
            $table->foreignId('merged_into_cart_id')->nullable()->constrained('carts')->nullOnDelete();
            $table->timestamp('merged_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('customer_reference', 120)->default('');
            $table->decimal('unit_price_cached', 14, 4)->nullable();
            $table->boolean('saved_for_later')->default(false);
            $table->timestamps();

            $table->unique(['cart_id', 'product_id', 'customer_reference'], 'uq_cart_product_ref');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_code', 64)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('guest_name', 150)->nullable();
            $table->string('guest_email', 190)->nullable()->index();
            $table->string('guest_phone', 32)->nullable()->index();
            $table->string('status', 32)->default('pending_payment')->index();
            $table->string('payment_status', 32)->default('unpaid')->index();
            $table->string('payment_method', 32)->index(); // vietqr, vnpay, momo, cod, po_credit
            $table->string('shipping_method', 32)->default('standard_national'); // huit_pickup, express_hcm, standard_national
            $table->boolean('esd_packaging')->default(false);
            $table->boolean('requires_vat_invoice')->default(false);
            $table->char('currency', 3)->default('VND');
            $table->string('vat_mode', 16)->default('excl_vat');
            $table->decimal('vat_rate', 5, 4)->default(0.1000);
            $table->decimal('subtotal_amount', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('shipping_fee', 14, 2)->default(0);
            $table->decimal('esd_packaging_fee', 14, 2)->default(0);
            $table->decimal('grand_total', 14, 2)->default(0);
            $table->decimal('refunded_amount', 14, 2)->default(0);
            $table->foreignId('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->string('coupon_code_snapshot', 64)->nullable();
            $table->string('po_number', 100)->nullable()->index();
            $table->string('po_document_path', 500)->nullable();
            $table->foreignId('po_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('po_approved_at')->nullable();
            $table->date('po_due_date')->nullable();
            $table->string('carrier_name', 100)->nullable();
            $table->string('tracking_number', 120)->nullable()->index();
            $table->string('vat_invoice_path', 500)->nullable();
            $table->boolean('vat_invoice_is_mock')->default(true);
            $table->json('pricing_snapshot_json')->nullable();
            $table->json('shipping_address_snapshot_json')->nullable();
            $table->json('vat_profile_snapshot_json')->nullable();
            $table->text('customer_notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->string('idempotency_key', 128)->nullable()->unique();
            $table->timestamp('payment_expires_at')->nullable()->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('stock_dispatched_at')->nullable()->index();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'payment_expires_at'], 'idx_orders_expiry_scan');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('sku_snapshot', 64);
            $table->string('mpn_snapshot', 120)->index();
            $table->string('product_name_snapshot', 255);
            $table->string('packaging_type_snapshot', 32)->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price_snapshot', 14, 4);
            $table->unsignedInteger('tier_min_qty_snapshot')->default(1);
            $table->decimal('vat_rate_snapshot', 5, 4)->default(0.1000);
            $table->decimal('vat_amount_snapshot', 14, 2)->default(0);
            $table->decimal('line_subtotal', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->string('customer_reference', 120)->default('');
            $table->string('bin_location_snapshot', 64)->nullable();
            $table->timestamps();

            $table->index(['order_id', 'product_id']);
        });

        Schema::create('order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('from_payment_status', 32)->nullable();
            $table->string('to_payment_status', 32)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_type', 24)->default('system'); // system, customer, admin, webhook, scheduler
            $table->string('reason', 500)->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at']);
        });

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('order_item_id')->unique()->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('status', 24)->default('active')->index(); // active, consumed, released
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->string('release_reason', 64)->nullable(); // expired, cancelled, admin_override
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['product_id', 'status']);
            $table->index(['status', 'expires_at'], 'idx_stock_res_expiry');
        });

        Schema::create('stock_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('movement_type', 32)->index(); // receipt, reserve, release, dispatch, adjustment, rma_restock
            $table->integer('delta_on_hand')->default(0);
            $table->integer('delta_reserved')->default(0);
            $table->unsignedInteger('balance_on_hand_after');
            $table->unsignedInteger('balance_reserved_after');
            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            // Unique guard for exact-once operations (e.g. "dispatch:{order_id}:{order_item_id}", "rma_restock:{rma_id}:{rma_item_id}")
            $table->string('idempotency_guard_key', 128)->nullable()->unique();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['product_id', 'created_at']);
            $table->index(['reference_type', 'reference_id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('gateway', 32)->index(); // vietqr, vnpay, momo, cod, po_credit
            $table->string('status', 32)->default('initiated')->index();
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('VND');
            $table->string('idempotency_key', 128)->nullable()->unique();
            $table->string('gateway_transaction_id', 128)->nullable();
            $table->text('qr_payload')->nullable();
            $table->string('transfer_reference', 120)->nullable()->index();
            $table->boolean('signature_verified')->default(false);
            $table->boolean('is_mock')->default(true);
            $table->string('exception_code', 64)->nullable()->index();
            $table->json('raw_request_json')->nullable();
            $table->json('raw_callback_json')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'gateway_transaction_id'], 'uq_payments_gateway_tx');
            $table->index(['order_id', 'status']);
        });

        Schema::create('coupon_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('discount_applied', 14, 2);
            $table->timestamp('used_at')->useCurrent();

            $table->unique(['coupon_id', 'order_id'], 'uq_coupon_usage_order');
            $table->index(['coupon_id', 'user_id']);
        });

        Schema::create('po_credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_account_id')->constrained('credit_accounts')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('transaction_type', 32)->index(); // po_hold, po_release, po_invoice, payment_settled, limit_adjustment
            $table->decimal('amount', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['credit_account_id', 'created_at']);
        });

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 64);
            $table->string('actor_type', 32); // user, guest_cart, webhook_merchant, system
            $table->string('actor_identifier', 120);
            $table->char('key_hash', 64);
            $table->char('request_hash', 64);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('in_progress')->index(); // in_progress, completed, failed
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->json('response_payload')->nullable();
            $table->string('resource_type', 64)->nullable();
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['scope', 'actor_type', 'actor_identifier', 'key_hash'], 'uq_idempotency_subject_key');
            $table->index(['scope', 'key_hash'], 'idx_idempotency_scope_key');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE inventory_balances ADD CONSTRAINT chk_inventory_reserved_le_on_hand CHECK (reserved <= on_hand)');
            DB::statement('ALTER TABLE inventory_receipt_items ADD CONSTRAINT chk_receipt_items_positive CHECK (quantity >= 1 AND unit_cost >= 0 AND line_cost >= 0)');
            DB::statement('ALTER TABLE cart_items ADD CONSTRAINT chk_cart_items_qty CHECK (quantity >= 1)');
            DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_totals_non_negative CHECK (subtotal_amount >= 0 AND discount_amount >= 0 AND vat_amount >= 0 AND shipping_fee >= 0 AND esd_packaging_fee >= 0 AND grand_total >= 0 AND refunded_amount >= 0 AND refunded_amount <= grand_total)');
            DB::statement('ALTER TABLE order_items ADD CONSTRAINT chk_order_items_positive CHECK (quantity >= 1 AND unit_price_snapshot >= 0 AND line_subtotal >= 0 AND line_total >= 0)');
            DB::statement('ALTER TABLE stock_reservations ADD CONSTRAINT chk_stock_res_qty CHECK (quantity >= 1)');
            DB::statement('ALTER TABLE stock_ledger ADD CONSTRAINT chk_stock_ledger_invariant CHECK (balance_reserved_after <= balance_on_hand_after)');
            DB::statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_amount CHECK (amount >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('po_credit_transactions');
        Schema::dropIfExists('coupon_usages');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('stock_ledger');
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('order_status_history');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
        Schema::dropIfExists('inventory_receipt_items');
        Schema::dropIfExists('inventory_receipts');
        Schema::dropIfExists('inventory_balances');
        Schema::dropIfExists('suppliers');
    }
};
