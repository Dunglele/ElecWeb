<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RfqStatus;
use App\Enums\RmaStatus;
use App\Mail\RfqQuotationMail;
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
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductAttributeValue;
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
use App\Services\Settings\RuntimeSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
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
        ])->assertRedirect("/admin/products/{$created->id}/edit")->assertSessionHasErrors('cross_reference');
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

    public function test_import_enforces_per_row_update_permission_and_si_unit_normalization(): void
    {
        $catalogMgr = $this->makeAdmin('catalog_inventory_manager');
        $brand = Brand::where('slug', 'stmicroelectronics')->firstOrFail();
        $mcuCategory = Category::where('slug', 'microcontrollers')->firstOrFail();
        $capCategory = Category::where('slug', 'capacitors')->firstOrFail();
        $clockAttr = Attribute::where('code', 'clock_frequency')->firstOrFail();
        $capAttr = Attribute::where('code', 'capacitance')->firstOrFail();

        // 1. Role with ONLY `products.create` (NO `products.update`) MUST NOT overwrite existing SKU via import!
        $createOnlyRole = Role::create([
            'name' => 'catalog_creator_only',
            'display_name' => 'Creator Only',
            'is_system' => false,
        ]);
        $createOnlyRole->permissions()->sync([
            Permission::where('name', 'products.create')->firstOrFail()->id,
        ]);
        $creatorUser = User::factory()->create(['is_active' => true]);
        $creatorUser->roles()->attach($createOnlyRole->id);

        $existing = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $originalPrice = (string) $existing->base_price;

        $csv = implode("\n", [
            'elecweb_sku,mpn,name,brand_slug,category_slug,base_price',
            'EW-MCU-STM32F407VGT6,STM32F407VGT6,Hacked Existing,stmicroelectronics,microcontrollers,1',
            'EW-CREATE-ONLY-NEW1,STM32L051K8U6,Allowed New SKU,stmicroelectronics,microcontrollers,35000',
        ]);
        $upload = UploadedFile::fake()->createWithContent('rbac_import.csv', $csv);

        $this->actingAs($creatorUser)
            ->post('/admin/products/import', ['file' => $upload])
            ->assertRedirect('/admin/products')
            ->assertSessionHasErrors('file');

        $this->assertSame($originalPrice, (string) $existing->fresh()->base_price, 'Existing SKU MUST NOT be overwritten without products.update permission.');
        $this->assertTrue(Product::where('elecweb_sku', 'EW-CREATE-ONLY-NEW1')->exists(), 'New SKU should still be created with products.create permission.');

        // 2. SI Unit Normalization: 72MHz -> 72000000 Hz, 100nF (0.0000001 F) < 10uF (0.00001 F)
        $this->actingAs($catalogMgr)->post('/admin/products', [
            'mpn' => 'STM32F103-72MHZ-TEST',
            'elecweb_sku' => 'EW-UNIT-72MHZ',
            'name' => 'MCU 72MHz Normalization Test',
            'brand_id' => $brand->id,
            'category_id' => $mcuCategory->id,
            'lifecycle_status' => 'active',
            'moq' => 1,
            'order_multiple' => 1,
            'base_price' => '42000',
            'attributes' => [
                $clockAttr->id => ['value_text' => '72MHz'],
            ],
        ])->assertRedirect();

        $mcu72 = Product::where('elecweb_sku', 'EW-UNIT-72MHZ')->firstOrFail();
        $clockVal = ProductAttributeValue::where('product_id', $mcu72->id)->where('attribute_id', $clockAttr->id)->firstOrFail();
        $this->assertSame(0, bccomp((string) $clockVal->value_numeric, '72000000', 6), '72MHz MUST normalize to 72000000 Hz.');

        $this->actingAs($catalogMgr)->post('/admin/products', [
            'mpn' => 'CAP-100NF-UNIT',
            'elecweb_sku' => 'EW-UNIT-100NF',
            'name' => 'Tụ gốm 100nF Test',
            'brand_id' => $brand->id,
            'category_id' => $capCategory->id,
            'lifecycle_status' => 'active',
            'moq' => 10,
            'order_multiple' => 10,
            'base_price' => '250',
            'attributes' => [
                $capAttr->id => ['value_text' => '100nF'],
            ],
        ])->assertRedirect();

        $this->actingAs($catalogMgr)->post('/admin/products', [
            'mpn' => 'CAP-10UF-UNIT',
            'elecweb_sku' => 'EW-UNIT-10UF',
            'name' => 'Tụ gốm 10uF Test',
            'brand_id' => $brand->id,
            'category_id' => $capCategory->id,
            'lifecycle_status' => 'active',
            'moq' => 10,
            'order_multiple' => 10,
            'base_price' => '500',
            'attributes' => [
                $capAttr->id => ['value_text' => '10uF'],
            ],
        ])->assertRedirect();

        $cap100n = Product::where('elecweb_sku', 'EW-UNIT-100NF')->firstOrFail();
        $cap10u = Product::where('elecweb_sku', 'EW-UNIT-10UF')->firstOrFail();
        $val100n = (string) ProductAttributeValue::where('product_id', $cap100n->id)->where('attribute_id', $capAttr->id)->value('value_numeric');
        $val10u = (string) ProductAttributeValue::where('product_id', $cap10u->id)->where('attribute_id', $capAttr->id)->value('value_numeric');

        $this->assertSame(0, bccomp($val100n, '0.0000001', 12));
        $this->assertSame(0, bccomp($val10u, '0.00001', 12));
        $this->assertLessThan(0, bccomp($val100n, $val10u, 12), '100nF normalized value MUST be strictly less than 10uF.');

        // Verify shared Catalog filter accepts SI unit query `?min[capacitance]=1uF` (matches 10uF, excludes 100nF!)
        $filteredResp = $this->get('/search?q=CAP-&min[capacitance]=1uF');
        $filteredResp->assertOk();
        $filteredResp->assertSee('CAP-10UF-UNIT');
        $filteredResp->assertDontSee('CAP-100NF-UNIT');

        // 3. Unknown unit ('72Widgets') and overflow ('999999999999999GHz') MUST be rejected cleanly!
        $this->actingAs($catalogMgr)->post('/admin/products', [
            'mpn' => 'BAD-UNIT-MPN',
            'elecweb_sku' => 'EW-BAD-UNIT',
            'name' => 'Bad Unit Product',
            'brand_id' => $brand->id,
            'category_id' => $mcuCategory->id,
            'lifecycle_status' => 'active',
            'moq' => 1,
            'order_multiple' => 1,
            'base_price' => '10000',
            'attributes' => [
                $clockAttr->id => ['value_text' => '72Widgets'],
            ],
        ])->assertSessionHasErrors('attributes');
        $this->assertFalse(Product::where('elecweb_sku', 'EW-BAD-UNIT')->exists());

        $this->actingAs($catalogMgr)->post('/admin/products', [
            'mpn' => 'OVERFLOW-UNIT-MPN',
            'elecweb_sku' => 'EW-OVERFLOW-UNIT',
            'name' => 'Overflow Unit Product',
            'brand_id' => $brand->id,
            'category_id' => $mcuCategory->id,
            'lifecycle_status' => 'active',
            'moq' => 1,
            'order_multiple' => 1,
            'base_price' => '10000',
            'attributes' => [
                $clockAttr->id => ['value_text' => '999999999999999GHz'],
            ],
        ])->assertSessionHasErrors('attributes');
        $this->assertFalse(Product::where('elecweb_sku', 'EW-OVERFLOW-UNIT')->exists());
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
            'status' => OrderStatus::Delivered,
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
            'discount_applied' => '20000.00',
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

    public function test_rfq_per_item_pdf_mail_rma_explicit_transitions_work_records_and_b2b_verification(): void
    {
        Mail::fake();
        $csStaff = $this->makeAdmin('order_cs_staff');
        $customer = User::factory()->create(['account_type' => 'b2b']);
        $products = Product::with('inventoryBalance')->where('is_active', true)->take(2)->get();
        $product = Product::with('inventoryBalance')->where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $secondProduct = $products->first(fn (Product $p): bool => $p->id !== $product->id) ?? $product;
        $initialOnHand = (int) $product->inventoryBalance->on_hand;

        // 1. Multi-line RFQ: foreign item ID rejected; per-item quoted_unit_price computes authoritative BCMath total + sends real PDF Mail!
        $otherRfq = Rfq::create([
            'rfq_code' => 'RFQ-FOREIGN-001',
            'user_id' => $customer->id,
            'status' => RfqStatus::Submitted,
            'currency' => 'VND',
            'contact_email' => $customer->email,
        ]);
        $foreignItem = RfqItem::create([
            'rfq_id' => $otherRfq->id,
            'product_id' => $product->id,
            'requested_mpn' => $product->mpn,
            'requested_qty' => 1,
        ]);

        $rfq = Rfq::create([
            'rfq_code' => 'RFQ-ADM-001',
            'user_id' => $customer->id,
            'status' => RfqStatus::Submitted,
            'currency' => 'VND',
            'contact_email' => $customer->email,
        ]);
        $rfqItem1 = RfqItem::create([
            'rfq_id' => $rfq->id,
            'product_id' => $product->id,
            'requested_mpn' => $product->mpn,
            'requested_qty' => 10,
        ]);
        $rfqItem2 = RfqItem::create([
            'rfq_id' => $rfq->id,
            'product_id' => $secondProduct->id,
            'requested_mpn' => $secondProduct->mpn,
            'requested_qty' => 5,
        ]);

        // Foreign item ID MUST be rejected!
        $this->actingAs($csStaff)->post("/admin/quotes/{$rfq->id}/quote", [
            'items' => [
                $rfqItem1->id => '145000',
                $foreignItem->id => '50000',
            ],
            'valid_until' => now()->addDays(10)->format('Y-m-d'),
        ])->assertRedirect('/admin/quotes')->assertSessionHasErrors('rfq');
        $this->assertSame(RfqStatus::Submitted, $rfq->fresh()->status);

        // Valid per-item prices: 10 * 145000 + 5 * 20000 = 1,550,000.00
        $this->actingAs($csStaff)->post("/admin/quotes/{$rfq->id}/quote", [
            'items' => [
                $rfqItem1->id => '145000',
                $rfqItem2->id => '20000',
            ],
            'valid_until' => now()->addDays(10)->format('Y-m-d'),
            'admin_notes' => 'Áp dụng giá ưu đãi Lab HUIT.',
        ])->assertRedirect('/admin/quotes')->assertSessionHas('status');

        $rfq->refresh();
        $this->assertSame(RfqStatus::Quoted, $rfq->status);
        $this->assertSame('1550000.00', (string) $rfq->quoted_total);
        $this->assertSame('145000.0000', (string) $rfqItem1->fresh()->quoted_unit_price);
        $this->assertSame('20000.0000', (string) $rfqItem2->fresh()->quoted_unit_price);

        Mail::assertSent(RfqQuotationMail::class, static function (RfqQuotationMail $mail) use ($customer, $rfq): bool {
            return $mail->hasTo($customer->email)
                && $mail->rfq->id === $rfq->id
                && str_starts_with($mail->pdfBinary, '%PDF-');
        });

        // Direct Admin PDF endpoint returns genuine PDF binary
        $pdfResp = $this->actingAs($csStaff)->get("/admin/quotes/{$rfq->id}/pdf");
        $pdfResp->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());

        // 2. RMA Explicit State Machine (NO auto-jumping from submitted!) + Financial Work Record + Idempotent Restock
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
            'subtotal_amount' => '495000.00',
            'discount_amount' => '0.00',
            'vat_amount' => '49500.00',
            'shipping_fee' => '0.00',
            'esd_packaging_fee' => '0.00',
            'grand_total' => '544500.00',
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

        // Direct resolve from Submitted MUST be rejected (cannot skip receive/inspect!)
        $this->actingAs($csStaff)->post("/admin/rma/{$rma->id}/resolve", [
            'resolution' => 'refund',
            'restock' => 1,
        ])->assertRedirect('/admin/rma')->assertSessionHasErrors('rma');
        $this->assertSame(RmaStatus::Submitted, $rma->fresh()->status);
        $this->assertSame($initialOnHand, (int) $product->inventoryBalance->fresh()->on_hand);

        // Explicit workflow steps: submitted -> under_review -> approved_awaiting_return -> item_received -> inspected
        foreach (['under_review', 'approved_awaiting_return', 'item_received', 'inspected'] as $step) {
            $this->actingAs($csStaff)->post("/admin/rma/{$rma->id}/transition", [
                'status' => $step,
                'admin_notes' => "Hoàn tất bước {$step}.",
            ])->assertRedirect('/admin/rma')->assertSessionHas('status');
            $this->assertSame($step, $rma->fresh()->status->value);
        }

        // Now resolve from Inspected -> creates labeled mock financial refund work record (`refund_pending`) + restocks ONCE!
        $this->actingAs($csStaff)->post("/admin/rma/{$rma->id}/resolve", [
            'resolution' => 'refund',
            'restock' => 1,
        ])->assertRedirect('/admin/rma')->assertSessionHas('status');

        $rma->refresh();
        $this->assertSame(RmaStatus::ResolvedRefunded, $rma->status);
        $this->assertTrue($rma->restocked);
        $this->assertSame('544500.00', (string) $rma->refund_amount);
        $this->assertSame($initialOnHand + 3, (int) $product->inventoryBalance->fresh()->on_hand);
        $this->assertSame(1, StockLedger::where('idempotency_guard_key', "rma_restock:{$rma->id}:{$rmaItem->id}")->count());

        $refundWork = Payment::where('idempotency_key', "rma_refund_work:{$rma->id}")->first();
        $this->assertNotNull($refundWork, 'RMA refund must create explicit labeled financial refund work record.');
        $this->assertSame(PaymentStatus::RefundPending, $refundWork->status);
        $this->assertTrue($refundWork->is_mock);
        $this->assertSame('544500.00', (string) $refundWork->amount);

        // Second resolve attempt on terminal RMA is rejected (no double restock!)
        $this->actingAs($csStaff)->post("/admin/rma/{$rma->id}/resolve", [
            'resolution' => 'refund',
            'restock' => 1,
        ])->assertRedirect('/admin/rma')->assertSessionHasErrors('rma');
        $this->assertSame($initialOnHand + 3, (int) $product->inventoryBalance->fresh()->on_hand);

        // 2b. Inspected RMA resolved as 'replace' records labeled replacement fulfillment work order snapshot
        $rmaReplace = Rma::create([
            'rma_code' => 'RMA-ADM-REP2',
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'status' => RmaStatus::Inspected,
            'reason_category' => 'technical_defect',
            'description' => 'Đổi mới IC sau kiểm định.',
        ]);
        RmaItem::create([
            'rma_id' => $rmaReplace->id,
            'order_item_id' => $oi->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'restockable' => false,
        ]);
        $this->actingAs($csStaff)->post("/admin/rma/{$rmaReplace->id}/resolve", [
            'resolution' => 'replace',
            'restock' => 0,
        ])->assertRedirect('/admin/rma')->assertSessionHas('status');
        $this->assertSame(RmaStatus::ResolvedReplaced, $rmaReplace->fresh()->status);
        $this->assertStringContainsString('WORK_RECORD:REPLACEMENT_FULFILLMENT_WORK_ORDER', (string) $rmaReplace->fresh()->admin_notes);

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

    public function test_po_credit_limit_management_guards_rbac_verified_accounts_credit_used_and_audit(): void
    {
        $superAdmin = $this->makeAdmin('super_admin');
        $accountant = $this->makeAdmin('accountant'); // has BOTH customers.update + orders.approve_po
        $csStaff = $this->makeAdmin('order_cs_staff'); // has customers.update ONLY (NO orders.approve_po!)
        $catalogMgr = $this->makeAdmin('catalog_inventory_manager');

        $unverifiedCustomer = User::factory()->create(['account_type' => 'individual']);
        $verifiedB2b = User::factory()->create([
            'account_type' => 'b2b',
            'b2b_verified_at' => now(),
        ]);
        $verifiedHuit = User::factory()->create([
            'account_type' => 'huit_student',
            'huit_verified_at' => now(),
        ]);

        // 1. RBAC: CS Staff (lacks orders.approve_po), Catalog Mgr, and regular user get 403!
        $this->actingAs($csStaff)->patch("/admin/customers/{$verifiedB2b->id}/credit", [
            'status' => 'active',
            'credit_limit' => '20000000',
            'payment_terms_days' => 30,
        ])->assertForbidden();

        $this->actingAs($catalogMgr)->patch("/admin/customers/{$verifiedB2b->id}/credit", [
            'status' => 'active',
            'credit_limit' => '20000000',
        ])->assertForbidden();

        $this->actingAs($unverifiedCustomer)->patch("/admin/customers/{$verifiedB2b->id}/credit", [
            'status' => 'active',
            'credit_limit' => '20000000',
        ])->assertForbidden();

        // 2. Non-verified customer CANNOT be granted PO credit even by Super Admin!
        $this->actingAs($superAdmin)->patch("/admin/customers/{$unverifiedCustomer->id}/credit", [
            'status' => 'active',
            'credit_limit' => '5000000',
            'payment_terms_days' => 30,
        ])->assertRedirect('/admin/customers')->assertSessionHasErrors('credit');
        $this->assertFalse(CreditAccount::where('user_id', $unverifiedCustomer->id)->exists());

        // 3. Accountant (has customers.update + orders.approve_po) approves verified B2B limit
        //    AND spoofed `credit_used` field is strictly ignored (stays 0.00)!
        $this->actingAs($accountant)->patch("/admin/customers/{$verifiedB2b->id}/credit", [
            'status' => 'active',
            'credit_limit' => '25000000.00',
            'credit_used' => '999999.00',
            'payment_terms_days' => 45,
            'notes' => 'Duyệt hạn mức PO quý 4 cho đối tác B2B.',
        ])->assertRedirect('/admin/customers')->assertSessionHas('status');

        $account = CreditAccount::where('user_id', $verifiedB2b->id)->firstOrFail();
        $this->assertSame('active', $account->status);
        $this->assertSame('25000000.00', (string) $account->credit_limit);
        $this->assertSame('0.00', (string) $account->credit_used, 'Manual credit_used mutation must be impossible.');
        $this->assertSame(45, (int) $account->payment_terms_days);
        $this->assertSame($accountant->id, (int) $account->approved_by);
        $this->assertNotNull($account->approved_at);

        // 4. Cannot reduce credit_limit below existing credit_used!
        $account->update(['credit_used' => '10000000.00']);
        $this->actingAs($superAdmin)->patch("/admin/customers/{$verifiedB2b->id}/credit", [
            'status' => 'active',
            'credit_limit' => '8000000.00',
            'payment_terms_days' => 45,
        ])->assertRedirect('/admin/customers')->assertSessionHasErrors('credit');
        $this->assertSame('25000000.00', (string) $account->fresh()->credit_limit);

        // 5. Verified HUIT Lab account can be approved by Super Admin, and invalid terms_days rejected
        $this->actingAs($superAdmin)->patch("/admin/customers/{$verifiedHuit->id}/credit", [
            'status' => 'active',
            'credit_limit' => '5000000.00',
            'payment_terms_days' => 365, // out of [7, 180]
        ])->assertSessionHasErrors('payment_terms_days');

        $this->actingAs($superAdmin)->patch("/admin/customers/{$verifiedHuit->id}/credit", [
            'status' => 'active',
            'credit_limit' => '5000000.00',
            'payment_terms_days' => 30,
            'notes' => 'Cấp hạn mức PO phòng thí nghiệm IoT HUIT.',
        ])->assertRedirect('/admin/customers')->assertSessionHas('status');

        $this->assertTrue(CreditAccount::where('user_id', $verifiedHuit->id)->where('status', 'active')->where('credit_limit', '5000000.00')->exists());
        $this->assertGreaterThanOrEqual(2, AuditLog::where('action', 'credit_account.updated')->count());
    }

    public function test_cms_storefront_consumers_visibility_draft_future_guard_url_validation_and_xss_sanitization(): void
    {
        $superAdmin = $this->makeAdmin('super_admin');

        // 1. Admin CMS rejects unsafe JS/data URLs and path traversal on image_path / link_url
        $this->actingAs($superAdmin)->post('/admin/cms', [
            'type' => 'hero_banner',
            'title' => 'Evil Link Banner',
            'slug' => 'evil-link-banner',
            'link_url' => 'javascript:alert(1)',
            'status' => 'published',
        ])->assertRedirect('/admin/cms')->assertSessionHasErrors('link_url');

        $this->actingAs($superAdmin)->post('/admin/cms', [
            'type' => 'hero_banner',
            'title' => 'Evil Image Banner',
            'slug' => 'evil-image-banner',
            'image_path' => '/storage/../../etc/passwd',
            'status' => 'published',
        ])->assertRedirect('/admin/cms')->assertSessionHasErrors('image_path');

        // 2. Create published banner (sort_order=2), published banner (sort_order=1), draft banner, and future-scheduled banner
        $this->actingAs($superAdmin)->post('/admin/cms', [
            'type' => 'hero_banner',
            'title' => 'Slide Second Priority',
            'slug' => 'slide-second',
            'summary' => 'Mô tả slide 2',
            'image_path' => '/storage/banners/slide2.webp',
            'link_url' => '/search?q=ESP32',
            'status' => 'published',
            'sort_order' => 2,
        ])->assertRedirect('/admin/cms')->assertSessionHas('status');

        $this->actingAs($superAdmin)->post('/admin/cms', [
            'type' => 'hero_banner',
            'title' => 'Slide First Priority',
            'slug' => 'slide-first',
            'summary' => 'Mô tả slide 1',
            'image_path' => 'https://cdn.elecweb.local/slide1.webp',
            'link_url' => '/c/semiconductors-mcu',
            'status' => 'published',
            'sort_order' => 1,
        ])->assertRedirect('/admin/cms')->assertSessionHas('status');

        $this->actingAs($superAdmin)->post('/admin/cms', [
            'type' => 'hero_banner',
            'title' => 'Draft Hidden Slide',
            'slug' => 'slide-draft',
            'status' => 'draft',
            'sort_order' => 0,
        ])->assertRedirect('/admin/cms');

        $this->actingAs($superAdmin)->post('/admin/cms', [
            'type' => 'hero_banner',
            'title' => 'Future Scheduled Slide',
            'slug' => 'slide-future',
            'status' => 'published',
            'published_at' => now()->addDays(3)->toDateTimeString(),
            'sort_order' => 0,
        ])->assertRedirect('/admin/cms');

        $firstBanner = CmsContent::where('slug', 'slide-first')->firstOrFail();
        $this->assertSame($superAdmin->id, (int) $firstBanner->author_id, 'Admin CMS MUST persist author_id matching CmsContent model.');

        // 3. HomeController passes ONLY published & non-future slides sorted by sort_order, plus utility notice
        $homeResp = $this->get('/');
        $homeResp->assertOk();
        $slides = $homeResp->viewData('cmsCarouselSlides');
        $this->assertIsArray($slides);
        $this->assertCount(2, $slides);
        $this->assertSame('slide-first', $slides[0]['slug']);
        $this->assertSame('slide-second', $slides[1]['slug']);
        $this->assertSame('/c/semiconductors-mcu', $slides[0]['link']);
        $this->assertSame('https://cdn.elecweb.local/slide1.webp', $slides[0]['image']);

        $notice = $homeResp->viewData('cmsUtilityNotice');
        $this->assertIsArray($notice);
        $this->assertSame('utility-notice-huit-pickup', $notice['slug']);

        // 4. Public technical guide route: published article sanitizes XSS/JS links; draft & future return 404!
        $this->actingAs($superAdmin)->post('/admin/cms', [
            'type' => 'guide',
            'title' => 'Hướng dẫn chống tĩnh điện ESD',
            'slug' => 'huong-dan-esd-xss-test',
            'summary' => 'Tóm tắt an toàn phòng lab',
            'body' => '<p>Quy trình <strong>chuẩn ESD</strong> <a href="/search">Tra cứu</a> <a href="javascript:alert(1)">BadLink</a></p><script>alert("xss")</script><img src=x onerror=alert(2)><iframe src="https://evil.example"></iframe>',
            'link_url' => '/tools',
            'status' => 'published',
        ])->assertRedirect('/admin/cms');

        $this->actingAs($superAdmin)->post('/admin/cms', [
            'type' => 'guide',
            'title' => 'Internal Draft Guide',
            'slug' => 'internal-draft-guide',
            'body' => 'Bí mật chưa xuất bản',
            'status' => 'draft',
        ])->assertRedirect('/admin/cms');

        $this->actingAs($superAdmin)->post('/admin/cms', [
            'type' => 'tech_article',
            'title' => 'Future Embargoed Guide',
            'slug' => 'future-embargoed-guide',
            'body' => 'Chưa tới ngày công bố',
            'status' => 'published',
            'published_at' => now()->addDays(2)->toDateTimeString(),
        ])->assertRedirect('/admin/cms');

        $guideResp = $this->get('/guides/huong-dan-esd-xss-test');
        $guideResp->assertOk();
        $guideHtml = (string) $guideResp->getContent();
        $safeBody = (string) ($guideResp->viewData('safeBodyHtml') ?? '');
        $this->assertStringContainsString('<strong>chuẩn ESD</strong>', $safeBody !== '' ? $safeBody : $guideHtml);
        $this->assertStringContainsString('href="/search"', $safeBody !== '' ? $safeBody : $guideHtml);
        if ($safeBody !== '') {
            $this->assertStringNotContainsString('<script', $safeBody);
            $this->assertStringNotContainsString('<iframe', $safeBody);
            $this->assertStringNotContainsString('onerror', $safeBody);
            $this->assertStringNotContainsString('javascript:', $safeBody);
        }
        $this->assertStringNotContainsString('alert("xss")', $guideHtml);
        $this->assertStringNotContainsString('<iframe', $guideHtml);
        $this->assertStringNotContainsString('onerror', $guideHtml);
        $this->assertStringNotContainsString('javascript:', $guideHtml);

        $this->get('/guides/internal-draft-guide')->assertNotFound();
        $this->get('/guides/future-embargoed-guide')->assertNotFound();
        $this->get('/guides')->assertOk()->assertSee('Hướng dẫn chống tĩnh điện ESD')->assertDontSee('Internal Draft Guide')->assertDontSee('Future Embargoed Guide');
    }

    public function test_runtime_settings_cache_invalidation_bounds_view_sharing_and_no_secret_disclosure(): void
    {
        $superAdmin = $this->makeAdmin('super_admin');
        $settings = app(RuntimeSettings::class);
        $settings->invalidate();

        // Warm cache with seeded values
        $this->assertSame('ElecWeb HUIT', $settings->storeName());
        $this->assertSame('0.1000', $settings->defaultVatRate());
        $this->assertSame('15000.00', $settings->esdPackagingFee());
        $this->assertSame('5000000.00', $settings->codMaxOrderAmount());

        // Non-whitelisted / private / secret keys MUST NEVER be exposed via RuntimeSettings!
        DB::table('system_settings')->updateOrInsert(
            ['key' => 'smtp_secret_password'],
            ['group' => 'secrets', 'value' => 'TOP-SECRET-123', 'value_type' => 'string', 'is_public' => false, 'created_at' => now(), 'updated_at' => now()]
        );
        $this->assertNull($settings->value('smtp_secret_password'));
        $this->assertSame('fallback', $settings->value('reservation_ttl_minutes', 'fallback'));
        $this->assertArrayNotHasKey('smtp_secret_password', $settings->publicSettings());
        $this->assertArrayNotHasKey('reservation_ttl_minutes', $settings->publicSettings());

        // Admin update immediately invalidates cache & updates resolver + Storefront view shared data
        $this->actingAs($superAdmin)->put('/admin/settings', [
            'store_name' => 'ElecWeb HUIT Lab Store',
            'default_vat_rate' => '0.08',
            'esd_packaging_fee' => '22000',
            'cod_max_order_amount' => '3500000',
            'hotline_technical' => '028-3816-9999',
        ])->assertRedirect('/admin/settings');

        $this->assertSame('ElecWeb HUIT Lab Store', $settings->value('store_name'));
        $this->assertSame('0.0800', $settings->value('default_vat_rate'));
        $this->assertSame('22000.00', $settings->value('esd_packaging_fee'));
        $this->assertSame('3500000.00', $settings->value('cod_max_order_amount'));
        $this->assertSame('028-3816-9999', $settings->value('hotline_technical'));

        $homeResp = $this->get('/');
        $homeResp->assertOk();
        $this->assertSame('ElecWeb HUIT Lab Store', $homeResp->viewData('storeName'));
        $this->assertSame('028-3816-9999', $homeResp->viewData('hotlineTechnical'));

        // Invalid bounds rejected by Admin controller
        $this->actingAs($superAdmin)->put('/admin/settings', [
            'store_name' => 'ElecWeb HUIT Lab Store',
            'default_vat_rate' => '0.95', // > max 0.5
            'esd_packaging_fee' => '-500', // < min 0
            'cod_max_order_amount' => '3500000',
            'hotline_technical' => '028-3816-9999',
        ])->assertSessionHasErrors(['default_vat_rate', 'esd_packaging_fee']);

        // Valid DB override wins over caller's fallback
        $this->assertSame('22000.00', $settings->value('esd_packaging_fee', '12345.00'));

        // Missing DB row -> caller's explicit fallback ('12345.00') wins; null fallback falls back to built-in default ('15000.00')
        DB::table('system_settings')->where('key', 'esd_packaging_fee')->delete();
        $settings->invalidate();
        $this->assertSame('12345.00', $settings->value('esd_packaging_fee', '12345.00'));
        $this->assertSame('15000.00', $settings->value('esd_packaging_fee'));

        // Invalid out-of-bounds DB row -> caller's explicit fallback ('12345.00') wins!
        DB::table('system_settings')->insert([
            'group' => 'pricing',
            'key' => 'esd_packaging_fee',
            'value' => '-999',
            'value_type' => 'decimal',
            'is_public' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $settings->invalidate();
        $this->assertSame('12345.00', $settings->value('esd_packaging_fee', '12345.00'));

        // Corrupted out-of-bounds default_vat_rate -> caller fallback wins; typed default helper falls back to '0.1000'
        DB::table('system_settings')->where('key', 'default_vat_rate')->update(['value' => '9.99']);
        $settings->invalidate();
        $this->assertSame('0.0700', $settings->value('default_vat_rate', '0.0700'));
        $this->assertSame('0.1000', $settings->defaultVatRate());

        // Schema unavailable (table missing) -> caller fallback ('12345.00') wins without throwing!
        Schema::drop('system_settings');
        $settings->invalidate();
        $this->assertSame('12345.00', $settings->value('esd_packaging_fee', '12345.00'));
    }
}
