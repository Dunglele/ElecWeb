<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('code', 64)->unique();
            $table->string('name', 150);
            $table->string('slug', 180)->unique();
            $table->string('description', 500)->nullable();
            $table->string('icon_name', 80)->nullable();
            $table->string('image_path', 500)->nullable();
            $table->unsignedTinyInteger('level')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->string('meta_title', 200)->nullable();
            $table->string('meta_description', 350)->nullable();
            $table->timestamps();

            $table->index(['parent_id', 'sort_order']);
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 150)->unique();
            $table->string('slug', 180)->unique();
            $table->string('country', 80)->nullable();
            $table->string('website_url', 300)->nullable();
            $table->string('logo_path', 500)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('brand_id')->constrained('brands')->restrictOnDelete();
            $table->string('elecweb_sku', 64)->unique();
            $table->string('mpn', 120)->index();
            $table->string('mpn_normalized', 120)->index();
            $table->string('slug', 220)->unique();
            $table->string('name', 255);
            $table->string('short_description', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('lifecycle_status', 32)->default('active')->index(); // active, nrnd, obsolete, draft
            $table->string('packaging_type', 32)->default('cut_tape')->index(); // cut_tape, tape_reel, tube, tray, bulk, box
            $table->unsignedInteger('moq')->default(1);
            $table->unsignedInteger('order_multiple')->default(1);
            $table->boolean('rohs_compliant')->default(true)->index();
            $table->string('rohs_status', 32)->default('compliant');
            $table->boolean('esd_sensitive')->default(false);
            $table->decimal('vat_rate', 5, 4)->default(0.1000);
            $table->decimal('base_price', 14, 4)->default(0);
            $table->char('currency', 3)->default('VND');
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->decimal('weight_grams', 10, 2)->nullable();
            $table->string('image_path', 500)->nullable();
            $table->string('pinout_image_path', 500)->nullable();
            $table->boolean('is_new')->default(false)->index();
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->string('meta_title', 200)->nullable();
            $table->string('meta_description', 350)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['brand_id', 'mpn', 'packaging_type'], 'uq_products_brand_mpn_pkg');
            $table->index(['brand_id', 'mpn'], 'idx_products_brand_mpn');
            $table->index(['category_id', 'is_active', 'lifecycle_status'], 'idx_products_cat_status');
            $table->index(['brand_id', 'is_active']);
            $table->index(['base_price']);
        });

        Schema::create('product_price_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('min_qty');
            $table->decimal('unit_price', 14, 4);
            $table->char('currency', 3)->default('VND');
            $table->timestamps();

            $table->unique(['product_id', 'min_qty'], 'uq_price_tiers_product_qty');
        });

        Schema::create('product_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('doc_type', 32)->index(); // datasheet, cad_3d, footprint, schematic, app_note, certificate, image_gallery
            $table->string('title', 200);
            $table->string('file_path', 500)->nullable();
            $table->string('external_url', 500)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'doc_type']);
        });

        Schema::create('product_cross_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('related_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('relation_type', 32)->default('direct_replacement')->index(); // direct_replacement, functional_equivalent, accessory, mating_connector, upgrade
            $table->string('target_brand_name', 150)->nullable();
            $table->string('target_mpn', 120)->nullable()->index();
            $table->string('compatibility_notes', 500)->nullable();
            $table->boolean('is_verified')->default(true);
            $table->timestamps();

            $table->index(['product_id', 'relation_type']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE products ADD CONSTRAINT chk_products_moq_multiple CHECK (moq >= 1 AND order_multiple >= 1 AND base_price >= 0 AND vat_rate >= 0 AND vat_rate <= 1)');
            DB::statement('ALTER TABLE product_price_tiers ADD CONSTRAINT chk_price_tiers_positive CHECK (min_qty >= 1 AND unit_price >= 0)');
            // Note: MySQL 8.4 forbids CHECK constraints on columns participating in FK referential actions (CASCADE/SET NULL).
            // Self-reference protection for product_cross_references is enforced in ProductCrossReference::saving() and tested.
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_cross_references');
        Schema::dropIfExists('product_documents');
        Schema::dropIfExists('product_price_tiers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
