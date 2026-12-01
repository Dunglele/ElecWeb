<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\RfqStatus;
use App\Enums\RmaStatus;
use App\Models\Attribute;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CmsContent;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\CreditAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCrossReference;
use App\Models\Rfq;
use App\Models\RfqItem;
use App\Models\Rma;
use App\Models\RmaItem;
use App\Models\Role;
use App\Models\StockLedger;
use App\Models\User;
use App\Models\UserVerification;
use App\Services\Backoffice\ProductSpreadsheetCodec;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class BackofficeModulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function makeAdmin(string $roleName): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::where('name', $roleName)->firstOrFail();
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_rbac_blocks_guests_non_admins_and_unauthorized_admin_writes(): void
    {
        $customer = User::factory()->create(['account_type' => 'huit_student']);
        $accountant = $this->makeAdmin('accountant');
        $catalogMgr = $this->makeAdmin('catalog_inventory_manager');
        $csStaff = $this->makeAdmin('order_cs_staff');
        $superAdmin = $this->makeAdmin('super_admin');
        $product = Product::firstOrFail();
        $category = Category::firstOrFail();
        $brand = Brand::firstOrFail();
        $cms = CmsContent::create([
            'type' => 'faq',
            'title' => 'Test FAQ',
            'slug' => 'rbac-test-faq',
            'status' => 'published',
        ]);
        $coupon = Coupon::create([
            'code' => 'RBACTEST1',
            'name' => 'RBAC Coupon',
            'discount_type' => 'percent',
            'discount_value' => '10.00',
            'is_active' => true,
        ]);

        // Guest redirected to /admin/login
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/products')->assertRedirect('/admin/login');

        // Normal customer gets 403 on all admin routes (reads & writes)
        $this->actingAs($customer)->get('/admin')->assertForbidden();
        $this->actingAs($customer)->post('/admin/products/bulk-price', [])->assertForbidden();
        $this->actingAs($customer)->put("/admin/staff/{$accountant->id}/roles", ['role_ids' => []])->assertForbidden();

        // Accountant: allowed reads/promotions create, DENIED product/taxonomy/CMS/role writes
        $this->actingAs($accountant)->get('/admin')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->actingAs($accountant)->get('/admin/audit-logs')->assertOk();
        $this->actingAs($accountant)->get('/admin/products/create')->assertForbidden();
        $this->actingAs($accountant)->post('/admin/products/bulk-price', [
            'product_ids' => [$product->id],
            'mode' => 'percent_increase',
            'value' => '5',
        ])->assertForbidden();
        $this->actingAs($accountant)->put("/admin/categories/{$category->id}", ['code' => 'HACK', 'name' => 'Hack'])->assertForbidden();
        $this->actingAs($accountant)->delete("/admin/brands/{$brand->id}")->assertForbidden();
        $this->actingAs($accountant)->post('/admin/roles', ['name' => 'hacker_role', 'display_name' => 'Hacker'])->assertForbidden();
        $this->actingAs($accountant)->put("/admin/staff/{$csStaff->id}/roles", ['role_ids' => []])->assertForbidden();
        $this->actingAs($accountant)->put('/admin/settings', ['store_name' => 'Hack'])->assertForbidden();

        // Catalog manager: CAN manage catalog/CMS update; DENIED quotes/audit/CMS delete/staff roles
        $this->actingAs($catalogMgr)->get('/admin/products/create')->assertOk();
        $this->actingAs($catalogMgr)->get('/admin/categories')->assertOk();
        $this->actingAs($catalogMgr)->get('/admin/quotes')->assertForbidden();
        $this->actingAs($catalogMgr)->get('/admin/audit-logs')->assertForbidden();
        $this->actingAs($catalogMgr)->delete("/admin/cms/{$cms->id}")->assertForbidden();
        $this->actingAs($catalogMgr)->put("/admin/staff/{$csStaff->id}/roles", ['role_ids' => []])->assertForbidden();

        // CS Staff: CAN view quotes/rma/customers; DENIED product/promo/CMS/role writes
        $this->actingAs($csStaff)->get('/admin/quotes')->assertOk();
        $this->actingAs($csStaff)->get('/admin/rma')->assertOk();
        $this->actingAs($csStaff)->get('/admin/customers')->assertOk();
        $this->actingAs($csStaff)->post('/admin/products/bulk-price', [
            'product_ids' => [$product->id],
            'mode' => 'set_fixed',
            'value' => '100',
        ])->assertForbidden();
        $this->actingAs($csStaff)->delete("/admin/promotions/{$coupon->id}")->assertForbidden();
        $this->actingAs($csStaff)->put("/admin/cms/{$cms->id}", [
            'type' => 'faq',
            'title' => 'Blocked',
            'slug' => 'rbac-test-faq',
            'status' => 'draft',
        ])->assertForbidden();

        // Super Admin accesses every module cleanly
        foreach ([
            '/admin',
            '/admin/products',
            '/admin/categories',
            '/admin/attributes',
            '/admin/brands',
            '/admin/quotes',
            '/admin/rma',
            '/admin/customers',
            '/admin/promotions',
            '/admin/cms',
            '/admin/roles',
            '/admin/settings',
            '/admin/audit-logs',
        ] as $path) {
            $this->actingAs($superAdmin)->get($path)->assertOk();
        }
    }

    public function test_product_crud_bulk_price_bcmath_cross_references_and_csv_xlsx_import_export(): void
    {
        $catalogMgr = $this->makeAdmin('catalog_inventory_manager');
        $brand = Brand::where('slug', 'stmicroelectronics')->firstOrFail();
        $category = Category::where('slug', 'microcontrollers')->firstOrFail();
        $otherProduct = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();

        // 1. Create product with tiers
        $resp = $this->actingAs($catalogMgr)->post('/admin/products', [
            'mpn' => 'STM32H743VIT6',
            'elecweb_sku' => 'EW-MCU-STM32H743VIT6',
            'name' => 'Vi điều khiển ARM Cortex-M7 480MHz STM32H743VIT6',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'lifecycle_status' => 'active',
            'packaging_type' => 'Tray',
            'moq' => 1,
            'order_multiple' => 1,
            'base_price' => '200000.0000',
            'rohs_compliant' => 1,
            'tiers' => [
                ['min_qty' => 1, 'unit_price' => '200000.0000'],
                ['min_qty' => 10, 'unit_price' => '180000.0000'],
            ],
        ]);

        $created = Product::where('elecweb_sku', 'EW-MCU-STM32H743VIT6')->firstOrFail();
        $resp->assertRedirect('/admin/products/'.$created->id.'/edit');
        $this->assertSame('tray', $created->packaging_type);
        $this->assertSame(2, $created->priceTiers()->count());

        // 2. Bulk price update with exact BCMath (+12.5% -> 200000 -> 225000, tier10 180000 -> 202500)
        $this->actingAs($catalogMgr)->post('/admin/products/bulk-price', [
            'product_ids' => [$created->id],
            'mode' => 'percent_increase',
            'value' => '12.5',
            'apply_to_tiers' => 1,
        ])->assertRedirect('/admin/products')->assertSessionHas('status');

        $this->assertSame('225000.0000', (string) $created->fresh()->base_price);
        $tier10 = $created->priceTiers()->where('min_qty', 10)->firstOrFail();
        $this->assertSame('202500.0000', (string) $tier10->unit_price);
        $this->assertTrue(AuditLog::where('action', 'product.bulk_price_updated')->exists());

        // 2b. Bulk price resulting in negative price rolls back cleanly
        $this->actingAs($catalogMgr)->post('/admin/products/bulk-price', [
            'product_ids' => [$created->id],
            'mode' => 'fixed_delta',
            'value' => '-500000',
            'apply_to_tiers' => 1,
        ])->assertRedirect('/admin/products')->assertSessionHasErrors('bulk_price');
        $this->assertSame('225000.0000', (string) $created->fresh()->base_price);

        // 3. Cross-references CRUD + self-reference rejection
        $this->actingAs($catalogMgr)->post("/admin/products/{$created->id}/cross-references", [
            'related_product_id' => $created->id,
            'relation_type' => 'direct_replacement',
        ])->assertRedirect("/admin/products/{$created->id}/edit')->assertSessionHasErrors('cross_reference");
        $this->assertSame(0, ProductCrossReference::where('product_id', $created->id)->count());

        $this->actingAs($catalogMgr)->post("/admin/products/{$created->id}/cross-references", [
            'related_product_id' => $otherProduct->id,
            'relation_type' => 'functional_equivalent',
            'compatibility_notes' => 'Cùng họ STM32 LQFP-100, khác xung nhịp tối đa.',
            'is_verified' => 1,
        ])->assertRedirect("/admin/products/{$created->id}/edit")->assertSessionHas('status');

        $crossRef = ProductCrossReference::where('product_id', $created->id)->firstOrFail();
        $this->assertSame($otherProduct->id, (int) $crossRef->related_product_id);
        $this->assertSame($otherProduct->mpn, $crossRef->target_mpn);

        $this->actingAs($catalogMgr)
            ->delete("/admin/products/{$created->id}/cross-references/{$crossRef->id}")
            ->assertRedirect("/admin/products/{$created->id}/edit");
        $this->assertFalse(ProductCrossReference::whereKey($crossRef->id)->exists());

        // 4. Bulk lifecycle status update
        $this->actingAs($catalogMgr)->post('/admin/products/bulk-status', [
            'product_ids' => [$created->id],
            'lifecycle_status' => 'nrnd',
        ])->assertRedirect('/admin/products');
        $this->assertSame('nrnd', $created->fresh()->lifecycle_status);

        // 5. CSV Import with price_tiers + row error reporting
        $csv = implode("\n", [
            'elecweb_sku,mpn,name,brand_slug,category_slug,base_price,price_tiers,packaging_type,moq,order_multiple',
            'EW-CSV-TEST-01,STM32G030F6P6,MCU ARM Cortex-M0+ STM32G030,stmicroelectronics,microcontrollers,24000,1:24000;10:21500;100:19000,cut_tape,5,5',
            'EW-CSV-BADTIER,BAD-TIER,Malformed Tier,stmicroelectronics,microcontrollers,10000,not-a-tier,cut_tape,1,1',
        ]);
        $file = UploadedFile::fake()->createWithContent('products.csv', $csv);
        $this->actingAs($catalogMgr)
            ->post('/admin/products/import', ['file' => $file])
            ->assertRedirect('/admin/products')
            ->assertSessionHas('status')
            ->assertSessionHasErrors('file');

        $csvProd = Product::where('elecweb_sku', 'EW-CSV-TEST-01')->firstOrFail();
        $this->assertSame(3, $csvProd->priceTiers()->count());
        $this->assertFalse(Product::where('elecweb_sku', 'EW-CSV-BADTIER')->exists());

        // 6. Genuine XLSX Export & XLSX Import (with price tiers + row error)
        $xlsxExport = $this->actingAs($catalogMgr)->get('/admin/products/export?format=xlsx');
        $xlsxExport->assertOk();
        $xlsxExport->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $xlsxBinary = (string) $xlsxExport->getContent();
        $this->assertStringStartsWith("PK\x03\x04", $xlsxBinary);

        $codec = app(ProductSpreadsheetCodec::class);
        $importXlsxBytes = $codec->buildXlsx(
            ['elecweb_sku', 'mpn', 'name', 'brand_slug', 'category_slug', 'base_price', 'price_tiers', 'packaging_type', 'moq', 'order_multiple'],
            [
                ['EW-XLSX-TEST-01', 'STM32F103C8T6-X', 'MCU STM32F103 XLSX Import', 'stmicroelectronics', 'microcontrollers', '45000', '1:45000;25:41000', 'cut_tape', 1, 1],
                ['EW-XLSX-BAD', 'BAD-X', 'Unknown Brand', 'unknown-brand-slug', 'microcontrollers', '10000', '', 'cut_tape', 1, 1],
            ]
        );
        $xlsxUpload = UploadedFile::fake()->createWithContent('catalog_import.xlsx', $importXlsxBytes);
        $this->actingAs($catalogMgr)
            ->post('/admin/products/import', ['file' => $xlsxUpload])
            ->assertRedirect('/admin/products')
            ->assertSessionHas('status')
            ->assertSessionHasErrors('file');

        $xlsxProd = Product::where('elecweb_sku', 'EW-XLSX-TEST-01')->firstOrFail();
        $this->assertSame(2, $xlsxProd->priceTiers()->count());
        $this->assertFalse(Product::where('elecweb_sku', 'EW-XLSX-BAD')->exists());

        // 7. Security guards: >500 rows CSV explicitly rejected (never silently truncated), XXE XLSX rejected!
        $oversizeLines = ['elecweb_sku,mpn,name,brand_slug,category_slug,base_price'];
        for ($i = 1; $i <= 505; $i++) {
            $oversizeLines[] = "EW-OVR-{$i},MPN-{$i},Part {$i},stmicroelectronics,microcontrollers,1000";
        }
        $oversizeCsv = UploadedFile::fake()->createWithContent('oversize.csv', implode("\n", $oversizeLines));
        $this->actingAs($catalogMgr)
            ->post('/admin/products/import', ['file' => $oversizeCsv])
            ->assertRedirect('/admin/products')
            ->assertSessionHasErrors('file');
        $this->assertFalse(Product::where('elecweb_sku', 'EW-OVR-1')->exists());

        $xxeTmp = tempnam(sys_get_temp_dir(), 'ew_xxe_');
        $zip = new ZipArchive;
        $zip->open($xxeTmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><worksheet><sheetData/></worksheet>');
        $zip->close();
        $xxeUpload = UploadedFile::fake()->createWithContent('evil.xlsx', (string) file_get_contents($xxeTmp));
        @unlink($xxeTmp);

        $this->actingAs($catalogMgr)
            ->post('/admin/products/import', ['file' => $xxeUpload])
            ->assertRedirect('/admin/products')
            ->assertSessionHasErrors('file');

        // 8. CSV Export
        $export = $this->actingAs($catalogMgr)->get('/admin/products/export');
        $export->assertOk();
        $this->assertStringContainsString('EW-XLSX-TEST-01', (string) $export->getContent());
        $this->assertStringContainsString('price_tiers', (string) $export->getContent());
    }

    public function test_taxonomy_update_reparent_cycle_schema_sync_safe_delete_and_promo_cms_crud(): void
    {
        $superAdmin = $this->makeAdmin('super_admin');

        // 1. Create parent -> child -> grandchild categories
        $this->actingAs($superAdmin)->post('/admin/categories', ['code' => 'CAT-RF', 'name' => 'RF & Ăng-ten'])->assertRedirect('/admin/categories');
        $rootCat = Category::where('code', 'CAT-RF')->firstOrFail();

        $this->actingAs($superAdmin)->post('/admin/categories', ['parent_id' => $rootCat->id, 'code' => 'CAT-RF-SUB', 'name' => 'Module LoRa'])->assertRedirect('/admin/categories');
        $childCat = Category::where('code', 'CAT-RF-SUB')->firstOrFail();

        $this->actingAs($superAdmin)->post('/admin/categories', ['parent_id' => $childCat->id, 'code' => 'CAT-RF-LEAF', 'name' => 'LoRa SX1278'])->assertRedirect('/admin/categories');
        $leafCat = Category::where('code', 'CAT-RF-LEAF')->firstOrFail();
        $this->assertSame(2, (int) $leafCat->level);

        // Reparent cycle guard: rootCat CANNOT set leafCat (descendant) or itself as parent!
        $this->actingAs($superAdmin)->put("/admin/categories/{$rootCat->id}", [
            'parent_id' => $leafCat->id,
            'code' => 'CAT-RF',
            'name' => 'RF & Ăng-ten',
        ])->assertRedirect('/admin/categories')->assertSessionHasErrors('category');
        $this->assertNull($rootCat->fresh()->parent_id);

        // Safe delete guard: rootCat has children -> CANNOT hard delete
        $this->actingAs($superAdmin)->delete("/admin/categories/{$rootCat->id}")
            ->assertRedirect('/admin/categories')->assertSessionHasErrors('category');
        $this->assertTrue(Category::whereKey($rootCat->id)->exists());

        // Safe delete guard on category with existing products (microcontrollers)
        $mcuCat = Category::where('slug', 'microcontrollers')->firstOrFail();
        $this->actingAs($superAdmin)->delete("/admin/categories/{$mcuCat->id}")
            ->assertRedirect('/admin/categories')->assertSessionHasErrors('category');

        // Attribute CRUD + Category Schema pivot sync + safe delete guard
        $this->actingAs($superAdmin)->post('/admin/attributes', [
            'code' => 'rf_gain_dbi',
            'name' => 'Độ lợi ăng-ten',
            'unit' => 'dBi',
            'data_type' => 'numeric',
            'filter_type' => 'range',
            'is_sortable' => 1,
        ])->assertRedirect('/admin/attributes');
        $attr = Attribute::where('code', 'rf_gain_dbi')->firstOrFail();

        $this->actingAs($superAdmin)->put("/admin/attributes/{$attr->id}", [
            'code' => 'rf_gain_dbi',
            'name' => 'Độ lợi ăng-ten (Updated)',
            'unit' => 'dBi',
            'data_type' => 'numeric',
            'filter_type' => 'range',
            'is_sortable' => 1,
        ])->assertRedirect('/admin/attributes');
        $this->assertSame('Độ lợi ăng-ten (Updated)', $attr->fresh()->name);

        // Bind attribute to leafCat schema -> cannot delete attribute while bound!
        $this->actingAs($superAdmin)->post("/admin/categories/{$leafCat->id}/attributes", [
            'schema' => [
                ['attribute_id' => $attr->id, 'is_filterable' => 1, 'show_in_table' => 1, 'is_required' => 1, 'display_order' => 1],
            ],
        ])->assertRedirect('/admin/categories');
        $this->assertSame(1, $leafCat->attributes()->count());

        $this->actingAs($superAdmin)->delete("/admin/attributes/{$attr->id}")
            ->assertRedirect('/admin/attributes')->assertSessionHasErrors('attribute');

        // Delete empty leafCat (detaches schema) -> then delete now-unused attribute succeeds!
        $this->actingAs($superAdmin)->delete("/admin/categories/{$leafCat->id}")->assertRedirect('/admin/categories');
        $this->assertFalse(Category::whereKey($leafCat->id)->exists());
        $this->actingAs($superAdmin)->delete("/admin/attributes/{$attr->id}")->assertRedirect('/admin/attributes');
        $this->assertFalse(Attribute::whereKey($attr->id)->exists());

        // Brand update/deactivate + safe delete guard
        $this->actingAs($superAdmin)->post('/admin/brands', [
            'code' => 'NXP',
            'name' => 'NXP Semiconductors',
            'country' => 'Netherlands',
        ])->assertRedirect('/admin/brands');
        $nxp = Brand::where('code', 'NXP')->firstOrFail();

        $this->actingAs($superAdmin)->put("/admin/brands/{$nxp->id}", [
            'code' => 'NXP',
            'name' => 'NXP Semiconductors N.V.',
            'country' => 'Netherlands',
            'is_active' => 0,
        ])->assertRedirect('/admin/brands');
        $this->assertFalse($nxp->fresh()->is_active);

        // Brand with products (ST) cannot be hard deleted; unused brand (NXP) deletes cleanly
        $st = Brand::where('slug', 'stmicroelectronics')->firstOrFail();
        $this->actingAs($superAdmin)->delete("/admin/brands/{$st->id}")
            ->assertRedirect('/admin/brands')->assertSessionHasErrors('brand');
        $this->actingAs($superAdmin)->delete("/admin/brands/{$nxp->id}")->assertRedirect('/admin/brands');
        $this->assertFalse(Brand::whereKey($nxp->id)->exists());

        // Promotions update + safe deactivate when used vs hard delete when unused
        $this->actingAs($superAdmin)->post('/admin/promotions', [
            'code' => 'LAB2026',
            'name' => 'Ưu đãi Đồ án Tốt nghiệp HUIT',
            'discount_type' => 'percent',
            'discount_value' => 15,
            'eligible_account_type' => 'huit_student',
        ])->assertRedirect('/admin/promotions');
        $coupon = Coupon::where('code', 'LAB2026')->firstOrFail();

        $this->actingAs($superAdmin)->put("/admin/promotions/{$coupon->id}", [
            'code' => 'LAB2026',
            'name' => 'Ưu đãi Đồ án HUIT 20%',
            'discount_type' => 'percent',
            'discount_value' => 20,
            'eligible_account_type' => 'huit_student',
            'is_active' => 1,
        ])->assertRedirect('/admin/promotions');
        $this->assertSame('20.00', (string) $coupon->fresh()->discount_value);

        // Simulate coupon usage -> DELETE must deactivate instead of hard deleting history!
        $buyer = User::factory()->create();
        $order = Order::create([
            'order_code' => 'DH20261201-CPN1',
            'user_id' => $buyer->id,
            'status' => OrderStatus::Paid,
            'payment_status' => 'paid',
            'payment_method' => 'vietqr',
            'shipping_method' => 'huit_pickup',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
            'vat_rate' => '0.1000',
            'subtotal_amount' => '100000.00',
            'discount_amount' => '20000.00',
            'vat_amount' => '8000.00',
            'shipping_fee' => '0.00',
            'esd_packaging_fee' => '0.00',
            'grand_total' => '88000.00',
            'refunded_amount' => '0.00',
        ]);
        CouponUsage::create([
            'coupon_id' => $coupon->id,
            'user_id' => $buyer->id,
            'order_id' => $order->id,
            'discount_amount' => '20000.00',
            'used_at' => now(),
        ]);
        $this->actingAs($superAdmin)->delete("/admin/promotions/{$coupon->id}")->assertRedirect('/admin/promotions');
        $this->assertTrue(Coupon::whereKey($coupon->id)->exists());
        $this->assertFalse($coupon->fresh()->is_active);

        // CMS create, update & delete
        $this->actingAs($superAdmin)->post('/admin/cms', [
            'type' => 'guide',
            'title' => 'Hướng dẫn chọn điện trở SMD',
            'slug' => 'chon-dien-tro-smd',
            'status' => 'draft',
        ])->assertRedirect('/admin/cms');
        $cms = CmsContent::where('slug', 'chon-dien-tro-smd')->firstOrFail();

        $this->actingAs($superAdmin)->put("/admin/cms/{$cms->id}", [
            'type' => 'guide',
            'title' => 'Hướng dẫn chọn điện trở SMD 0603 vs 0805',
            'slug' => 'chon-dien-tro-smd',
            'status' => 'published',
        ])->assertRedirect('/admin/cms');
        $this->assertSame('published', $cms->fresh()->status);

        $this->actingAs($superAdmin)->delete("/admin/cms/{$cms->id}")->assertRedirect('/admin/cms');
        $this->assertFalse(CmsContent::whereKey($cms->id)->exists());

        // Settings update
        $this->actingAs($superAdmin)->put('/admin/settings', [
            'store_name' => 'ElecWeb HUIT',
            'default_vat_rate' => '0.08',
            'esd_packaging_fee' => '20000',
            'cod_max_order_amount' => '3000000',
            'hotline_technical' => '028-3816-1673',
        ])->assertRedirect('/admin/settings');
        $this->assertSame('0.08', DB::table('system_settings')->where('key', 'default_vat_rate')->value('value'));
    }

    public function test_rbac_roles_crud_staff_assignment_and_last_super_admin_guard(): void
    {
        $superAdmin1 = $this->makeAdmin('super_admin');
        $staffUser = User::factory()->create(['is_active' => true]);
        $superAdminRole = Role::where('name', 'super_admin')->firstOrFail();
        $accountantRole = Role::where('name', 'accountant')->firstOrFail();
        $dashboardViewPerm = Permission::where('name', 'dashboard.view')->firstOrFail();

        // 1. Create custom role & sync permissions
        $this->actingAs($superAdmin1)->post('/admin/roles', [
            'name' => 'lab_auditor',
            'display_name' => 'Kiểm toán Lab HUIT',
            'description' => 'Chỉ xem dashboard và nhật ký.',
            'permission_ids' => [$dashboardViewPerm->id],
        ])->assertRedirect('/admin/roles');

        $customRole = Role::where('name', 'lab_auditor')->firstOrFail();
        $this->assertFalse($customRole->is_system);

        // Cannot modify super_admin permissions or delete system role
        $this->actingAs($superAdmin1)->put("/admin/roles/{$superAdminRole->id}/permissions", [
            'permission_ids' => [$dashboardViewPerm->id],
        ])->assertRedirect('/admin/roles')->assertSessionHasErrors('role');
        $this->actingAs($superAdmin1)->delete("/admin/roles/{$accountantRole->id}")
            ->assertRedirect('/admin/roles')->assertSessionHasErrors('role');

        // 2. Assign custom role to staff user -> cannot delete role while assigned!
        $this->actingAs($superAdmin1)->put("/admin/staff/{$staffUser->id}/roles", [
            'role_ids' => [$customRole->id],
        ])->assertRedirect('/admin/roles');
        $this->assertTrue($staffUser->fresh()->hasRole('lab_auditor'));

        $this->actingAs($superAdmin1)->delete("/admin/roles/{$customRole->id}")
            ->assertRedirect('/admin/roles')->assertSessionHasErrors('role');

        // 3. Last Super Admin Guard: ONLY 1 active super_admin exists (superAdmin1)
        // Attempting to remove super_admin role from superAdmin1 MUST be rejected!
        $this->actingAs($superAdmin1)->put("/admin/staff/{$superAdmin1->id}/roles", [
            'role_ids' => [$accountantRole->id],
        ])->assertRedirect('/admin/roles')->assertSessionHasErrors('staff');
        $this->assertTrue($superAdmin1->fresh()->hasRole('super_admin'));

        // Attempting to deactivate the last active super_admin MUST also be rejected!
        $this->actingAs($superAdmin1)->put("/admin/staff/{$superAdmin1->id}/roles", [
            'role_ids' => [$superAdminRole->id],
            'is_active' => 0,
        ])->assertRedirect('/admin/roles')->assertSessionHasErrors('staff');
        $this->assertTrue($superAdmin1->fresh()->is_active);

        // 4. Promote staffUser to 2nd active super_admin -> now superAdmin1 CAN step down to accountant,
        // and unused customRole can be deleted cleanly!
        $this->actingAs($superAdmin1)->put("/admin/staff/{$staffUser->id}/roles", [
            'role_ids' => [$superAdminRole->id],
        ])->assertRedirect('/admin/roles');
        $this->assertTrue($staffUser->fresh()->hasRole('super_admin'));

        $this->actingAs($superAdmin1)->delete("/admin/roles/{$customRole->id}")->assertRedirect('/admin/roles');
        $this->assertFalse(Role::whereKey($customRole->id)->exists());

        $this->actingAs($staffUser)->put("/admin/staff/{$superAdmin1->id}/roles", [
            'role_ids' => [$accountantRole->id],
        ])->assertRedirect('/admin/roles')->assertSessionHas('status');
        $this->assertFalse($superAdmin1->fresh()->hasRole('super_admin'));
        $this->assertTrue($superAdmin1->fresh()->hasRole('accountant'));
        $this->assertTrue(AuditLog::where('action', 'staff.roles_assigned')->exists());
    }

    public function test_rfq_quoting_rma_idempotent_restock_and_huit_b2b_verification_approval(): void
    {
        $csStaff = $this->makeAdmin('order_cs_staff');
        $customer = User::factory()->create(['account_type' => 'b2b']);
        $product = Product::with('inventoryBalance')->where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $initialOnHand = (int) $product->inventoryBalance->on_hand;

        // 1. Admin quotes an RFQ
        $rfq = Rfq::create([
            'rfq_code' => 'RFQ-ADM-001',
            'user_id' => $customer->id,
            'status' => RfqStatus::Submitted,
            'currency' => 'VND',
            'contact_email' => $customer->email,
        ]);
        RfqItem::create([
            'rfq_id' => $rfq->id,
            'product_id' => $product->id,
            'requested_mpn' => $product->mpn,
            'requested_qty' => 10,
        ]);

        $this->actingAs($csStaff)->post("/admin/quotes/{$rfq->id}/quote", [
            'quoted_total' => '1450000',
            'valid_until' => now()->addDays(10)->format('Y-m-d'),
        ])->assertRedirect('/admin/quotes');

        $rfq->refresh();
        $this->assertSame(RfqStatus::Quoted, $rfq->status);
        $this->assertSame('1450000.00', (string) $rfq->quoted_total);
        $this->assertSame('145000.0000', (string) $rfq->items()->first()->quoted_unit_price);

        // 2. Admin resolves RMA with restock=1 -> increments on_hand ONCE via Core InventoryService idempotent ledger
        $order = Order::create([
            'order_code' => 'DH20261201-ADMRMA',
            'user_id' => $customer->id,
            'status' => OrderStatus::Delivered,
            'payment_status' => 'paid',
            'payment_method' => 'vietqr',
            'shipping_method' => 'standard_national',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
            'vat_rate' => '0.1000',
            'subtotal_amount' => '330000.00',
            'discount_amount' => '0.00',
            'vat_amount' => '33000.00',
            'shipping_fee' => '0.00',
            'esd_packaging_fee' => '0.00',
            'grand_total' => '363000.00',
            'refunded_amount' => '0.00',
        ]);
        $oi = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'sku_snapshot' => $product->elecweb_sku,
            'mpn_snapshot' => $product->mpn,
            'product_name_snapshot' => $product->name,
            'quantity' => 3,
            'unit_price_snapshot' => '165000.0000',
            'tier_min_qty_snapshot' => 1,
            'vat_rate_snapshot' => '0.1000',
            'vat_amount_snapshot' => '49500.00',
            'line_subtotal' => '495000.00',
            'line_total' => '544500.00',
            'customer_reference' => '',
        ]);
        $rma = Rma::create([
            'rma_code' => 'RMA-ADM-001',
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'status' => RmaStatus::Submitted,
            'reason_category' => 'wrong_item',
            'description' => 'Giao nhầm chân đóng gói, chưa khui niêm phong.',
        ]);
        $rmaItem = RmaItem::create([
            'rma_id' => $rma->id,
            'order_item_id' => $oi->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'restockable' => true,
        ]);

        $this->actingAs($csStaff)->post("/admin/rma/{$rma->id}/resolve", [
            'resolution' => 'refund',
            'restock' => 1,
        ])->assertRedirect('/admin/rma');

        $rma->refresh();
        $this->assertSame(RmaStatus::ResolvedRefunded, $rma->status);
        $this->assertTrue($rma->restocked);
        $this->assertSame($initialOnHand + 3, (int) $product->inventoryBalance->fresh()->on_hand);
        $this->assertSame(1, StockLedger::where('idempotency_guard_key', "rma_restock:{$rma->id}:{$rmaItem->id}")->count());

        // Second resolve attempt on terminal RMA is rejected (no double restock!)
        $this->actingAs($csStaff)->post("/admin/rma/{$rma->id}/resolve", [
            'resolution' => 'refund',
            'restock' => 1,
        ])->assertRedirect('/admin/rma')->assertSessionHasErrors('rma');
        $this->assertSame($initialOnHand + 3, (int) $product->inventoryBalance->fresh()->on_hand);

        // 3. Approve B2B verification -> marks b2b_verified_at & creates pending CreditAccount with 0.00 limit
        $ver = UserVerification::create([
            'user_id' => $customer->id,
            'verification_type' => 'b2b_business',
            'status' => 'pending',
            'submitted_identifier' => '0316890888',
        ]);

        $this->actingAs($csStaff)
            ->post("/admin/verifications/{$ver->id}/approve")
            ->assertRedirect('/admin/customers');

        $this->assertSame('approved', $ver->fresh()->status);
        $this->assertNotNull($customer->fresh()->b2b_verified_at);
        $this->assertTrue(CreditAccount::where('user_id', $customer->id)->where('status', 'pending')->where('credit_limit', '0.00')->exists());
    }
}
