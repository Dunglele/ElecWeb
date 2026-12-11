<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        // =====================================================================
        // 1. Infrastructure: Counters, Cache, Sessions, Queue, Password Resets
        // =====================================================================
        Schema::create('_counters', function (Blueprint $collection): void {
            // `_id` is the sequence name (collection name); `seq` is the atomic integer counter.
        });

        Schema::create('cache', function (Blueprint $collection): void {
            $collection->expire('expires_at', 0);
        });

        Schema::create('cache_locks', function (Blueprint $collection): void {
            $collection->expire('expires_at', 0);
        });

        Schema::create('sessions', function (Blueprint $collection): void {
            $collection->index('user_id');
            $collection->index('last_activity');
            $collection->expire('expires_at', 0);
        });

        Schema::create('password_reset_tokens', function (Blueprint $collection): void {
            $collection->unique('email');
            $collection->index('created_at');
        });

        Schema::create('jobs', function (Blueprint $collection): void {
            $collection->index(['queue', 'reserved_at', 'available_at']);
        });

        Schema::create('job_batches', function (Blueprint $collection): void {
            $collection->index('created_at');
        });

        Schema::create('failed_jobs', function (Blueprint $collection): void {
            $collection->unique('uuid');
        });

        // =====================================================================
        // 2. Identity, RBAC, OAuth, Verifications, Addresses & Credit Accounts
        // =====================================================================
        Schema::create('users', function (Blueprint $collection): void {
            $collection->unique('email');
            $collection->index('account_type');
            $collection->index('is_active');
            $collection->index('role_ids');
        });

        Schema::create('roles', function (Blueprint $collection): void {
            $collection->unique('name');
            $collection->index('permission_ids');
            $collection->index('user_ids');
        });

        Schema::create('permissions', function (Blueprint $collection): void {
            $collection->unique('name');
            $collection->unique(['module', 'action'], 'uq_permissions_module_action');
            $collection->index('role_ids');
        });

        Schema::create('user_oauth_identities', function (Blueprint $collection): void {
            $collection->unique(['provider', 'project_id', 'provider_uid'], 'uoi_provider_project_uid_unique');
            $collection->unique(['user_id', 'provider', 'project_id'], 'uoi_user_provider_project_unique');
            $collection->index('email');
        });

        Schema::create('user_verifications', function (Blueprint $collection): void {
            $collection->index(['user_id', 'verification_type', 'status']);
            $collection->index('status');
        });

        Schema::create('addresses', function (Blueprint $collection): void {
            $collection->index(['user_id', 'is_default']);
            $collection->index('province_code');
            $collection->index('ward_code');
        });

        Schema::create('vat_profiles', function (Blueprint $collection): void {
            $collection->index(['user_id', 'is_default']);
            $collection->index('tax_code');
        });

        Schema::create('user_notification_preferences', function (Blueprint $collection): void {
            $collection->unique('user_id');
        });

        Schema::create('credit_accounts', function (Blueprint $collection): void {
            $collection->unique('user_id');
            $collection->index('status');
        });

        // =====================================================================
        // 3. Catalog, Parametric Attributes, Media & CMS
        // =====================================================================
        Schema::create('categories', function (Blueprint $collection): void {
            $collection->unique('code');
            $collection->unique('slug');
            $collection->index('is_active');
            $collection->index(['parent_id', 'sort_order']);
            $collection->index('attribute_ids');
        });

        Schema::create('brands', function (Blueprint $collection): void {
            $collection->unique('code');
            $collection->unique('name');
            $collection->unique('slug');
            $collection->index('is_featured');
            $collection->index('is_active');
        });

        Schema::create('products', function (Blueprint $collection): void {
            $collection->unique('elecweb_sku');
            $collection->unique('slug');
            $collection->unique(['brand_id', 'mpn', 'packaging_type'], 'uq_products_brand_mpn_pkg');
            $collection->index('mpn');
            $collection->index('mpn_normalized');
            $collection->index('lifecycle_status');
            $collection->index('packaging_type');
            $collection->index('rohs_compliant');
            $collection->index('is_new');
            $collection->index('is_featured');
            $collection->index('is_active');
            $collection->index(['brand_id', 'mpn'], 'idx_products_brand_mpn');
            $collection->index(['category_id', 'is_active', 'lifecycle_status'], 'idx_products_cat_status');
            $collection->index(['brand_id', 'is_active']);
            $collection->index('base_price');
            $collection->index('deleted_at');
        });

        Schema::create('product_price_tiers', function (Blueprint $collection): void {
            $collection->unique(['product_id', 'min_qty'], 'uq_price_tiers_product_qty');
        });

        Schema::create('product_documents', function (Blueprint $collection): void {
            $collection->index(['product_id', 'doc_type']);
        });

        Schema::create('product_cross_references', function (Blueprint $collection): void {
            $collection->index(['product_id', 'relation_type']);
            $collection->index('related_product_id');
            $collection->index('target_mpn');
        });

        Schema::create('attributes', function (Blueprint $collection): void {
            $collection->unique('code');
            $collection->index('sort_order');
            $collection->index('category_ids');
        });

        Schema::create('category_attributes', function (Blueprint $collection): void {
            $collection->unique(['category_id', 'attribute_id'], 'uq_category_attributes');
            $collection->index(['category_id', 'is_filterable', 'display_order']);
            $collection->index('attribute_id');
        });

        Schema::create('product_attribute_values', function (Blueprint $collection): void {
            $collection->unique(['product_id', 'attribute_id'], 'uq_prod_attr_val');
            $collection->index(['attribute_id', 'value_text']);
            $collection->index(['attribute_id', 'value_numeric']);
        });

        Schema::create('media_assets', function (Blueprint $collection): void {
            $collection->unique(
                'idempotency_key',
                'uq_media_assets_idempotency',
                options: ['partialFilterExpression' => ['idempotency_key' => ['$type' => 'string']]]
            );
            $collection->index(['provider', 'scope']);
            $collection->index('sha256');
            $collection->index('uploaded_by');
        });

        Schema::create('coupons', function (Blueprint $collection): void {
            $collection->unique('code');
            $collection->index('is_active');
        });

        Schema::create('cms_contents', function (Blueprint $collection): void {
            $collection->unique('slug');
            $collection->index(['type', 'status', 'sort_order']);
        });

        Schema::create('system_settings', function (Blueprint $collection): void {
            $collection->unique('key');
            $collection->index(['group', 'is_public']);
        });

        // =====================================================================
        // 4. Inventory, Carts, Orders, Payments & Idempotency
        // =====================================================================
        Schema::create('suppliers', function (Blueprint $collection): void {
            $collection->unique('code');
            $collection->index('is_active');
        });

        Schema::create('inventory_balances', function (Blueprint $collection): void {
            $collection->unique('product_id');
            $collection->index('bin_location');
        });

        Schema::create('inventory_receipts', function (Blueprint $collection): void {
            $collection->unique('receipt_number');
            $collection->index('supplier_id');
        });

        Schema::create('inventory_receipt_items', function (Blueprint $collection): void {
            $collection->index('inventory_receipt_id');
            $collection->index('product_id');
        });

        Schema::create('carts', function (Blueprint $collection): void {
            $collection->index(['user_id', 'status']);
            $collection->index(['session_id', 'status']);
        });

        Schema::create('cart_items', function (Blueprint $collection): void {
            $collection->unique(['cart_id', 'product_id', 'customer_reference'], 'uq_cart_product_ref');
            $collection->index(['cart_id', 'saved_for_later']);
        });

        Schema::create('orders', function (Blueprint $collection): void {
            $collection->unique('order_code');
            $collection->unique(
                'idempotency_key',
                'uq_orders_idempotency_key',
                options: ['partialFilterExpression' => ['idempotency_key' => ['$type' => 'string']]]
            );
            $collection->index(['user_id', 'status']);
            $collection->index(['status', 'payment_status']);
            $collection->index('created_at');
        });

        Schema::create('order_items', function (Blueprint $collection): void {
            $collection->index('order_id');
            $collection->index('product_id');
        });

        Schema::create('order_status_history', function (Blueprint $collection): void {
            $collection->index(['order_id', 'created_at']);
        });

        Schema::create('stock_reservations', function (Blueprint $collection): void {
            $collection->unique('order_item_id');
            $collection->index(['order_id', 'status']);
            $collection->index(['product_id', 'status', 'expires_at']);
        });

        Schema::create('stock_ledger', function (Blueprint $collection): void {
            $collection->unique(
                'idempotency_guard_key',
                'uq_stock_ledger_idempotency_guard',
                options: ['partialFilterExpression' => ['idempotency_guard_key' => ['$type' => 'string']]]
            );
            $collection->index(['product_id', 'created_at']);
            $collection->index('movement_type');
        });

        Schema::create('payments', function (Blueprint $collection): void {
            $collection->unique(
                'idempotency_key',
                'uq_payments_idempotency_key',
                options: ['partialFilterExpression' => ['idempotency_key' => ['$type' => 'string']]]
            );
            $collection->unique(
                ['gateway', 'gateway_transaction_id'],
                'uq_payments_gateway_tx',
                options: ['partialFilterExpression' => ['gateway_transaction_id' => ['$type' => 'string']]]
            );
            $collection->index(['order_id', 'status']);
        });

        Schema::create('coupon_usages', function (Blueprint $collection): void {
            $collection->unique(['coupon_id', 'order_id'], 'uq_coupon_usage_order');
            $collection->index(['coupon_id', 'user_id']);
        });

        Schema::create('po_credit_transactions', function (Blueprint $collection): void {
            $collection->index(['credit_account_id', 'created_at']);
            $collection->index('order_id');
        });

        Schema::create('idempotency_keys', function (Blueprint $collection): void {
            $collection->unique(['scope', 'actor_type', 'actor_identifier', 'key_hash'], 'uq_idempotency_subject_key');
            $collection->index('expires_at');
        });

        // =====================================================================
        // 5. BOMs, RFQs, RMAs, Watchlists, Support Tickets, Audit & VN Units
        // =====================================================================
        Schema::create('boms', function (Blueprint $collection): void {
            $collection->unique(
                'share_token',
                'uq_boms_share_token',
                options: ['partialFilterExpression' => ['share_token' => ['$type' => 'string']]]
            );
            $collection->index('user_id');
        });

        Schema::create('bom_items', function (Blueprint $collection): void {
            $collection->index(['bom_id', 'line_number']);
        });

        Schema::create('rfqs', function (Blueprint $collection): void {
            $collection->unique('rfq_code');
            $collection->index(['user_id', 'status']);
            $collection->index('valid_until');
        });

        Schema::create('rfq_items', function (Blueprint $collection): void {
            $collection->index(['rfq_id', 'product_id']);
        });

        Schema::create('rmas', function (Blueprint $collection): void {
            $collection->unique('rma_code');
            $collection->index(['user_id', 'status']);
            $collection->index(['order_id', 'status']);
        });

        Schema::create('rma_items', function (Blueprint $collection): void {
            $collection->index(['rma_id', 'order_item_id']);
        });

        Schema::create('watchlists', function (Blueprint $collection): void {
            $collection->unique(['user_id', 'product_id'], 'uq_watchlists_user_product');
            $collection->index(['product_id', 'notify_on_restock']);
        });

        Schema::create('support_tickets', function (Blueprint $collection): void {
            $collection->unique('ticket_code');
            $collection->index(['topic', 'status']);
            $collection->index('related_mpn');
        });

        Schema::create('audit_logs', function (Blueprint $collection): void {
            $collection->index('action');
            $collection->index('module');
            $collection->index('request_id');
            $collection->index('created_at');
            $collection->index(['auditable_type', 'auditable_id'], 'idx_audit_auditable');
            $collection->index(['actor_id', 'created_at']);
        });

        Schema::create('vn_address_datasets', function (Blueprint $collection): void {
            $collection->unique('version');
            $collection->index('is_active');
        });

        Schema::create('vn_admin_units', function (Blueprint $collection): void {
            $collection->unique(['code', 'level', 'dataset_version'], 'uq_vn_admin_units_code_level_ver');
            $collection->index(['level', 'parent_code', 'dataset_version']);
            $collection->index(['dataset_version', 'search_text']);
        });
    }

    public function down(): void
    {
        $collections = [
            'vn_admin_units',
            'vn_address_datasets',
            'audit_logs',
            'support_tickets',
            'watchlists',
            'rma_items',
            'rmas',
            'rfq_items',
            'rfqs',
            'bom_items',
            'boms',
            'idempotency_keys',
            'po_credit_transactions',
            'coupon_usages',
            'payments',
            'stock_ledger',
            'stock_reservations',
            'order_status_history',
            'order_items',
            'orders',
            'cart_items',
            'carts',
            'inventory_receipt_items',
            'inventory_receipts',
            'inventory_balances',
            'suppliers',
            'system_settings',
            'cms_contents',
            'coupons',
            'media_assets',
            'product_attribute_values',
            'category_attributes',
            'attributes',
            'product_cross_references',
            'product_documents',
            'product_price_tiers',
            'products',
            'brands',
            'categories',
            'credit_accounts',
            'user_notification_preferences',
            'vat_profiles',
            'addresses',
            'user_verifications',
            'user_oauth_identities',
            'permissions',
            'roles',
            'users',
            'failed_jobs',
            'job_batches',
            'jobs',
            'password_reset_tokens',
            'sessions',
            'cache_locks',
            'cache',
            '_counters',
        ];

        foreach ($collections as $collection) {
            Schema::dropIfExists($collection);
        }
    }
};
