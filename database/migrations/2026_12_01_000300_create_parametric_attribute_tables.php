<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attributes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 150);
            $table->string('unit', 32)->nullable();
            $table->string('base_unit', 32)->nullable();
            $table->string('data_type', 24)->default('string'); // numeric, string, boolean, range
            $table->string('filter_type', 24)->default('multi_select'); // multi_select, range, toggle
            $table->boolean('is_sortable')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('category_attributes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained('attributes')->cascadeOnDelete();
            $table->boolean('is_filterable')->default(true);
            $table->boolean('show_in_table')->default(false);
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();

            $table->unique(['category_id', 'attribute_id'], 'uq_category_attribute');
            $table->index(['category_id', 'is_filterable', 'display_order'], 'idx_cat_attr_filter');
        });

        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained('attributes')->cascadeOnDelete();
            $table->string('value_text', 200);
            // Normalized SI base value for exact numeric filtering and sorting (e.g., 1 pF = 1e-12 F up to 100 GHz = 1e11 Hz)
            $table->decimal('value_numeric', 30, 12)->nullable();
            $table->decimal('value_numeric_max', 30, 12)->nullable();
            $table->string('display_unit', 32)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'attribute_id'], 'uq_prod_attr_val');
            $table->index(['attribute_id', 'value_numeric'], 'idx_attr_numeric_filter');
            $table->index(['attribute_id', 'value_numeric', 'value_numeric_max'], 'idx_attr_range_filter');
            $table->index(['attribute_id', 'value_text'], 'idx_attr_text_filter');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_attribute_values');
        Schema::dropIfExists('category_attributes');
        Schema::dropIfExists('attributes');
    }
};
