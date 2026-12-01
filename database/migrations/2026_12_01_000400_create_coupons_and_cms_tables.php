<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 150);
            $table->string('description', 500)->nullable();
            $table->string('discount_type', 24); // percent, fixed
            $table->decimal('discount_value', 14, 2);
            $table->decimal('max_discount_amount', 14, 2)->nullable();
            $table->decimal('min_order_amount', 14, 2)->default(0);
            $table->string('eligible_account_type', 32)->default('all'); // all, individual, huit_student, b2b
            $table->foreignId('applicable_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_user_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at'], 'idx_coupons_active_window');
        });

        Schema::create('cms_contents', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32)->index(); // hero_banner, utility_notice, tech_article, faq, policy
            $table->string('slug', 180)->unique();
            $table->string('title', 255);
            $table->string('summary', 500)->nullable();
            $table->longText('body')->nullable();
            $table->string('image_path', 500)->nullable();
            $table->string('link_url', 500)->nullable();
            $table->string('status', 24)->default('draft')->index(); // draft, published, archived
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['type', 'status', 'sort_order'], 'idx_cms_type_status');
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 64)->default('general')->index();
            $table->string('key', 120)->unique();
            $table->text('value')->nullable();
            $table->string('value_type', 24)->default('string'); // string, integer, decimal, boolean, json
            $table->boolean('is_public')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE coupons ADD CONSTRAINT chk_coupons_values CHECK (discount_value >= 0 AND min_order_amount >= 0 AND (max_discount_amount IS NULL OR max_discount_amount >= 0))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('cms_contents');
        Schema::dropIfExists('coupons');
    }
};
