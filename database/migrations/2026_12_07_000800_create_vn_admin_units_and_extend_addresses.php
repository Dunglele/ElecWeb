<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vn_address_datasets', function (Blueprint $table) {
            $table->id();
            $table->string('version', 64)->unique();
            $table->string('latest_decree', 120)->nullable();
            $table->string('source_url', 500);
            $table->date('effective_date');
            $table->timestamp('retrieved_at');
            $table->string('checksum', 64);
            $table->unsignedInteger('province_count')->default(0);
            $table->unsignedInteger('ward_count')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('vn_admin_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16);
            $table->string('level', 16); // 'province' | 'ward'
            $table->string('parent_code', 16)->nullable()->index();
            $table->string('name', 180);
            $table->string('unit_type', 40)->nullable(); // 'Thành phố' | 'Tỉnh' | 'Phường' | 'Xã' | 'Đặc khu'
            $table->string('postal_code', 64)->nullable();
            $table->string('search_text', 255);
            $table->string('dataset_version', 64);
            $table->string('status', 16)->default('active'); // 'active' | 'inactive'
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->unique(['code', 'level', 'dataset_version'], 'uq_vn_admin_units_code_level_ver');
            $table->index(['level', 'status'], 'idx_vn_admin_units_level_status');
            $table->index(['parent_code', 'level', 'status'], 'idx_vn_admin_units_parent_level_status');
            $table->index(['search_text'], 'idx_vn_admin_units_search_text');
        });

        Schema::table('addresses', function (Blueprint $table) {
            $table->string('district', 120)->nullable()->change();
        });

        Schema::table('addresses', function (Blueprint $table) {
            $table->string('province_code', 16)->nullable()->after('province');
            $table->string('ward_code', 16)->nullable()->after('ward');
            $table->string('address_dataset_version', 64)->nullable()->after('ward_code');
            $table->string('address_model', 24)->default('legacy_3level')->after('address_dataset_version');
        });

        Schema::table('vat_profiles', function (Blueprint $table) {
            $table->string('province_code', 16)->nullable()->after('registered_address');
            $table->string('ward_code', 16)->nullable()->after('province_code');
            $table->string('province_name', 150)->nullable()->after('ward_code');
            $table->string('ward_name', 150)->nullable()->after('province_name');
            $table->string('address_dataset_version', 64)->nullable()->after('ward_name');
        });
    }

    public function down(): void
    {
        Schema::table('vat_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'province_code',
                'ward_code',
                'province_name',
                'ward_name',
                'address_dataset_version',
            ]);
        });

        Schema::table('addresses', function (Blueprint $table) {
            $table->dropColumn([
                'province_code',
                'ward_code',
                'address_dataset_version',
                'address_model',
            ]);
        });

        DB::table('addresses')->whereNull('district')->update(['district' => '']);

        Schema::table('addresses', function (Blueprint $table) {
            $table->string('district', 120)->nullable(false)->change();
        });

        Schema::dropIfExists('vn_admin_units');
        Schema::dropIfExists('vn_address_datasets');
    }
};
