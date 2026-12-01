<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->after('email');
            $table->string('account_type', 32)->default('individual')->after('phone')->index();
            $table->string('student_or_staff_code', 64)->nullable()->after('account_type');
            $table->string('faculty_or_lab', 150)->nullable()->after('student_or_staff_code');
            $table->string('company_name', 200)->nullable()->after('faculty_or_lab');
            $table->string('tax_code', 32)->nullable()->after('company_name');
            $table->string('specialization', 120)->nullable()->after('tax_code');
            $table->date('date_of_birth')->nullable()->after('specialization');
            $table->boolean('is_active')->default(true)->after('date_of_birth')->index();
            $table->timestamp('huit_verified_at')->nullable()->after('is_active');
            $table->timestamp('b2b_verified_at')->nullable()->after('huit_verified_at');
            $table->boolean('two_factor_enabled')->default(false)->after('b2b_verified_at');
            $table->string('two_factor_channel', 32)->nullable()->after('two_factor_enabled');
            $table->text('two_factor_secret')->nullable()->after('two_factor_channel');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');
            $table->timestamp('last_login_at')->nullable()->after('two_factor_confirmed_at');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('display_name', 120);
            $table->string('description', 500)->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('module', 64)->index();
            $table->string('action', 64);
            $table->string('display_name', 150);
            $table->string('description', 500)->nullable();
            $table->timestamps();

            $table->unique(['module', 'action']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('user_has_roles', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('user_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('verification_type', 32); // huit_email, huit_card, b2b_business
            $table->string('status', 32)->default('pending')->index(); // pending, approved, rejected
            $table->string('submitted_identifier', 120)->nullable();
            $table->string('document_path', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'verification_type', 'status'], 'idx_user_verifications_lookup');
        });

        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('label', 80)->nullable();
            $table->string('recipient_name', 150);
            $table->string('phone', 32);
            $table->string('email', 190)->nullable();
            $table->string('province', 120);
            $table->string('district', 120);
            $table->string('ward', 120)->nullable();
            $table->string('street_address', 300);
            $table->boolean('is_huit_pickup')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'is_default']);
        });

        Schema::create('vat_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('company_name', 200);
            $table->string('tax_code', 32)->index();
            $table->string('registered_address', 350);
            $table->string('invoice_email', 190);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'is_default']);
        });

        Schema::create('user_notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('email_order_updates')->default(true);
            $table->boolean('email_stock_alerts')->default(true);
            $table->boolean('email_rfq_updates')->default(true);
            $table->boolean('email_rma_updates')->default(true);
            $table->boolean('email_promotions')->default(false);
            $table->string('preferred_locale', 10)->default('vi');
            $table->char('preferred_currency', 3)->default('VND');
            $table->string('preferred_vat_mode', 16)->default('excl_vat');
            $table->timestamps();
        });

        Schema::create('credit_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('pending')->index(); // pending, active, suspended
            $table->decimal('credit_limit', 14, 2)->default(0);
            $table->decimal('credit_used', 14, 2)->default(0);
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE credit_accounts ADD CONSTRAINT chk_credit_accounts_non_negative CHECK (credit_limit >= 0 AND credit_used >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_accounts');
        Schema::dropIfExists('user_notification_preferences');
        Schema::dropIfExists('vat_profiles');
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('user_verifications');
        Schema::dropIfExists('user_has_roles');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['account_type']);
            $table->dropIndex(['is_active']);
            $table->dropColumn([
                'phone',
                'account_type',
                'student_or_staff_code',
                'faculty_or_lab',
                'company_name',
                'tax_code',
                'specialization',
                'date_of_birth',
                'is_active',
                'huit_verified_at',
                'b2b_verified_at',
                'two_factor_enabled',
                'two_factor_channel',
                'two_factor_secret',
                'two_factor_confirmed_at',
                'last_login_at',
                'last_login_ip',
            ]);
        });
    }
};
