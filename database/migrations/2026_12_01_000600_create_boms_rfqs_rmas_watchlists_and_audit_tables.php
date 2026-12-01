<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('board_multiplier')->default(1);
            $table->string('share_token', 64)->nullable()->unique();
            $table->boolean('is_public_readonly')->default(false);
            $table->string('source_filename', 255)->nullable();
            $table->decimal('estimated_total', 14, 2)->default(0);
            $table->timestamp('last_matched_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('bom_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bom_id')->constrained('boms')->cascadeOnDelete();
            $table->unsignedInteger('line_number')->default(1);
            $table->string('raw_mpn', 120)->index();
            $table->string('raw_description', 300)->nullable();
            $table->string('designator', 120)->nullable();
            $table->unsignedInteger('quantity_per_board')->default(1);
            $table->foreignId('matched_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('match_status', 32)->default('unmatched')->index(); // matched, insufficient_stock, out_of_stock, unmatched, substituted
            $table->foreignId('suggested_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->decimal('unit_price_cached', 14, 4)->nullable();
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->index(['bom_id', 'line_number']);
        });

        Schema::create('rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('rfq_code', 64)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('submitted')->index(); // draft, submitted, under_review, quoted, accepted, converted_to_order, rejected, expired, cancelled
            $table->char('currency', 3)->default('VND');
            $table->string('company_or_lab_name', 200)->nullable();
            $table->string('contact_email', 190);
            $table->string('contact_phone', 32)->nullable();
            $table->text('customer_notes')->nullable();
            $table->text('admin_notes')->nullable();
            $table->decimal('quoted_total', 14, 2)->nullable();
            $table->timestamp('valid_until')->nullable()->index();
            $table->foreignId('quoted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('quoted_at')->nullable();
            $table->foreignId('converted_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('rfq_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('requested_mpn', 120);
            $table->unsignedInteger('requested_qty');
            $table->decimal('target_unit_price', 14, 4)->nullable();
            $table->decimal('quoted_unit_price', 14, 4)->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->index(['rfq_id', 'product_id']);
        });

        Schema::create('rmas', function (Blueprint $table) {
            $table->id();
            $table->string('rma_code', 64)->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('submitted')->index(); // submitted, under_review, approved_awaiting_return, item_received, inspected, resolved_replaced, resolved_refunded, rejected, cancelled
            $table->string('reason_category', 32); // wrong_item, shipping_damage, technical_defect, esd_issue, other
            $table->text('description');
            $table->string('resolution_type', 24)->nullable(); // replace, refund, reject
            $table->decimal('refund_amount', 14, 2)->nullable();
            $table->boolean('restocked')->default(false);
            $table->foreignId('replacement_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->json('evidence_paths_json')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['order_id', 'status']);
        });

        Schema::create('rma_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rma_id')->constrained('rmas')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('condition_status', 32)->nullable(); // unopened, opened, damaged, defective
            $table->boolean('restockable')->default(false);
            $table->timestamp('restocked_at')->nullable();
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->index(['rma_id', 'order_item_id']);
        });

        Schema::create('watchlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->boolean('notify_on_restock')->default(true);
            $table->decimal('target_price', 14, 4)->nullable();
            $table->timestamp('last_notified_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'product_id'], 'uq_watchlists_user_product');
            $table->index(['product_id', 'notify_on_restock']);
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_code', 64)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->string('email', 190);
            $table->string('phone', 32)->nullable();
            $table->string('topic', 64)->index();
            $table->string('related_mpn', 120)->nullable()->index();
            $table->string('subject', 200);
            $table->text('message');
            $table->string('status', 24)->default('open')->index(); // open, in_progress, resolved, closed
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_email', 190)->nullable();
            $table->string('action', 100)->index();
            $table->string('module', 64)->index();
            $table->string('auditable_type', 120)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values_json')->nullable();
            $table->json('new_values_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('request_id', 64)->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['auditable_type', 'auditable_id'], 'idx_audit_auditable');
            $table->index(['actor_id', 'created_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE boms ADD CONSTRAINT chk_boms_multiplier CHECK (board_multiplier >= 1 AND estimated_total >= 0)');
            DB::statement('ALTER TABLE bom_items ADD CONSTRAINT chk_bom_items_qty CHECK (quantity_per_board >= 1)');
            DB::statement('ALTER TABLE rfq_items ADD CONSTRAINT chk_rfq_items_qty CHECK (requested_qty >= 1)');
            DB::statement('ALTER TABLE rma_items ADD CONSTRAINT chk_rma_items_qty CHECK (quantity >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('watchlists');
        Schema::dropIfExists('rma_items');
        Schema::dropIfExists('rmas');
        Schema::dropIfExists('rfq_items');
        Schema::dropIfExists('rfqs');
        Schema::dropIfExists('bom_items');
        Schema::dropIfExists('boms');
    }
};
