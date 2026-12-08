<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CmsContent;
use App\Models\InventoryBalance;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductCrossReference;
use App\Models\ProductPriceTier;
use App\Models\Role;
use App\Models\User;
use App\Services\Media\CloudinarySignedUploadService;
use App\Services\Media\CloudinaryUrlHelper;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase9MediaCmsRelatedTest extends TestCase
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

    private function makeValidPngFile(string $name, int $width = 64, int $height = 64, int $seedByte = 10): UploadedFile
    {
        $img = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($img, ($seedByte * 17) % 255, ($seedByte * 31) % 255, ($seedByte * 53) % 255);
        imagefill($img, 0, 0, $color);
        ob_start();
        imagepng($img);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($img);

        return UploadedFile::fake()->createWithContent($name, $pngBytes);
    }

    private function configureFakeCloudinary(): void
    {
        Config::set('media.public_driver', 'cloudinary');
        Config::set('media.cloudinary.cloud_name', 'elecweb-demo');
        Config::set('media.cloudinary.api_key', 'demo-api-key');
        Config::set('media.cloudinary.api_secret', 'demo-super-secret');
        Config::set('media.cloudinary.folder', 'elecweb-huit');
    }

    public function test_cloudinary_signed_upload_validates_signature_idempotency_conflict_scope_and_rbac(): void
    {
        $catalogMgr = $this->makeAdmin('catalog_inventory_manager');
        $superAdmin = $this->makeAdmin('super_admin');
        $accountant = $this->makeAdmin('accountant');
        $csStaff = $this->makeAdmin('order_cs_staff');

        // 1. Missing credentials returns 503 cloudinary_unavailable (never fakes success!)
        Config::set('media.cloudinary.cloud_name', '');
        Config::set('media.cloudinary.api_key', '');
        Config::set('media.cloudinary.api_secret', '');

        $png1 = $this->makeValidPngFile('mcu-board.png', 120, 80, 1);
        $this->actingAs($catalogMgr)
            ->postJson('/admin/media/upload', ['file' => $png1, 'scope' => 'product_image'])
            ->assertStatus(503)
            ->assertJsonPath('code', 'cloudinary_unavailable');
        $this->assertSame(0, MediaAsset::count());

        // 2. Configure Cloudinary & fake signed API endpoint
        $this->configureFakeCloudinary();
        $uploadCounter = 0;

        Http::fake([
            'https://api.cloudinary.com/v1_1/elecweb-demo/image/upload' => function (HttpClientRequest $req) use (&$uploadCounter) {
                $uploadCounter++;

                return Http::response([
                    'asset_id' => 'asset_'.$uploadCounter,
                    'public_id' => 'elecweb-huit/products/mock-img-'.$uploadCounter,
                    'version' => '173355000'.$uploadCounter,
                    'secure_url' => "https://res.cloudinary.com/elecweb-demo/image/upload/v173355000{$uploadCounter}/elecweb-huit/products/mock-img-{$uploadCounter}.png",
                    'width' => 120,
                    'height' => 80,
                    'bytes' => 1450,
                    'format' => 'png',
                    'resource_type' => 'image',
                ], 200);
            },
        ]);

        // 3. RBAC & private scope rejection
        $this->actingAs($accountant)
            ->postJson('/admin/media/upload', ['file' => $png1, 'scope' => 'product_image'])
            ->assertForbidden();
        $this->actingAs($csStaff)
            ->postJson('/admin/media/upload', ['file' => $png1, 'scope' => 'cms_banner_desktop'])
            ->assertForbidden();

        // Private scopes (HUIT/PO/RMA) MUST be rejected with 422!
        foreach (['huit_verification', 'po_document', 'rma_evidence'] as $privateScope) {
            $this->actingAs($superAdmin)
                ->postJson('/admin/media/upload', ['file' => $png1, 'scope' => $privateScope])
                ->assertStatus(422);
        }

        // Spoofed PHP/HTML disguised as .jpg (magic bytes) & too-small dimensions rejected with 422!
        $spoofed = UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo "pwned"; ?>');
        $this->actingAs($catalogMgr)
            ->postJson('/admin/media/upload', ['file' => $spoofed, 'scope' => 'product_image'])
            ->assertStatus(422);

        $tinyPng = $this->makeValidPngFile('tiny.png', 16, 16, 2);
        $this->actingAs($catalogMgr)
            ->postJson('/admin/media/upload', ['file' => $tinyPng, 'scope' => 'product_image'])
            ->assertStatus(422);

        // 4. Valid signed upload + exact SHA-1 signature verification
        $service = app(CloudinarySignedUploadService::class);
        $expectedSig = $service->signParameters([
            'timestamp' => '1733550000',
            'folder' => 'elecweb-huit/products',
            'public_id' => 'test-1',
            'overwrite' => 'false',
            'unique_filename' => 'false',
        ], 'demo-super-secret');
        $this->assertSame(
            sha1('folder=elecweb-huit/products&overwrite=false&public_id=test-1&timestamp=1733550000&unique_filename=false'.'demo-super-secret'),
            $expectedSig
        );

        $firstResp = $this->actingAs($catalogMgr)
            ->withHeader('X-Idempotency-Key', 'upload-key-alpha')
            ->postJson('/admin/media/upload', ['file' => $png1, 'scope' => 'product_image']);

        $firstResp->assertStatus(201)
            ->assertJsonPath('replayed', false)
            ->assertJsonPath('asset.provider', 'cloudinary')
            ->assertJsonPath('asset.scope', 'product_image')
            ->assertJsonPath('asset.asset_id', 'asset_1');

        $assetId1 = (int) $firstResp->json('asset.id');
        $secureUrl1 = (string) $firstResp->json('asset.secure_url');
        $this->assertStringStartsWith('https://res.cloudinary.com/elecweb-demo/image/upload/', $secureUrl1);
        $this->assertStringContainsString('f_auto,q_auto', (string) $firstResp->json('asset.optimized_url'));
        $this->assertStringContainsString('400w', (string) $firstResp->json('asset.srcset'));
        $this->assertTrue(AuditLog::where('action', 'media.uploaded')->exists());

        // 5. Idempotent replay (same actor + same scope + same key + SAME bytes) -> 200 replayed, no 2nd HTTP call!
        $replayResp = $this->actingAs($catalogMgr)
            ->withHeader('X-Idempotency-Key', 'upload-key-alpha')
            ->postJson('/admin/media/upload', ['file' => $png1, 'scope' => 'product_image']);
        $replayResp->assertStatus(200)
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('asset.id', $assetId1);
        $this->assertSame(1, $uploadCounter);

        // 6. Idempotency CONFLICT (same actor + same scope + same key + DIFFERENT file bytes) -> 409 Conflict!
        $pngDifferent = $this->makeValidPngFile('different.png', 120, 80, 99);
        $this->actingAs($catalogMgr)
            ->withHeader('X-Idempotency-Key', 'upload-key-alpha')
            ->postJson('/admin/media/upload', ['file' => $pngDifferent, 'scope' => 'product_image'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'idempotency_conflict');
        $this->assertSame(1, $uploadCounter);

        // 7. Same raw client key under DIFFERENT scope OR DIFFERENT actor does NOT leak/replay the first asset!
        $diffScopeResp = $this->actingAs($catalogMgr)
            ->withHeader('X-Idempotency-Key', 'upload-key-alpha')
            ->postJson('/admin/media/upload', ['file' => $png1, 'scope' => 'cms_banner_desktop']);
        $diffScopeResp->assertStatus(201)->assertJsonPath('replayed', false);
        $this->assertNotSame($assetId1, (int) $diffScopeResp->json('asset.id'));

        $diffActorResp = $this->actingAs($superAdmin)
            ->withHeader('X-Idempotency-Key', 'upload-key-alpha')
            ->postJson('/admin/media/upload', ['file' => $png1, 'scope' => 'product_image']);
        $diffActorResp->assertStatus(201)->assertJsonPath('replayed', false);
        $this->assertNotSame($assetId1, (int) $diffActorResp->json('asset.id'));
        $this->assertSame(3, $uploadCounter);
    }

    public function test_cloudinary_connection_timeout_returns_503_and_retains_existing_product_and_cms_images(): void
    {
        $catalogMgr = $this->makeAdmin('catalog_inventory_manager');
        $this->configureFakeCloudinary();

        Http::fake(function () {
            throw new ConnectionException('Simulated Cloudinary network timeout');
        });

        $png = $this->makeValidPngFile('timeout.png', 100, 100, 5);

        // 1. Direct upload endpoint catches ConnectionException cleanly into HTTP 503
        $this->actingAs($catalogMgr)
            ->postJson('/admin/media/upload', ['file' => $png, 'scope' => 'product_image'])
            ->assertStatus(503)
            ->assertJsonPath('code', 'cloudinary_upload_failed');

        // 2. Updating an existing Product with a failing Cloudinary image upload RETAINS old image_path!
        $product = Product::firstOrFail();
        $product->update(['image_path' => '/storage/products/original-keep-me.webp']);

        $this->actingAs($catalogMgr)->put("/admin/products/{$product->id}", [
            'mpn' => $product->mpn,
            'elecweb_sku' => $product->elecweb_sku,
            'name' => $product->name,
            'brand_id' => $product->brand_id,
            'category_id' => $product->category_id,
            'lifecycle_status' => $product->lifecycle_status,
            'moq' => $product->moq,
            'order_multiple' => $product->order_multiple,
            'base_price' => (string) $product->base_price,
            'image' => $png,
        ])->assertSessionHasErrors('image');

        $this->assertSame('/storage/products/original-keep-me.webp', $product->fresh()->image_path);

        // 3. Updating an existing CMS hero_banner with failing Cloudinary upload RETAINS old desktop image!
        $banner = CmsContent::create([
            'type' => 'hero_banner',
            'slug' => 'retain-banner-test',
            'title' => 'Banner Keep Old Image',
            'image_path' => 'https://res.cloudinary.com/elecweb-demo/image/upload/v1/old-banner.webp',
            'status' => 'published',
            'published_at' => now()->subHour(),
            'sort_order' => 1,
        ]);

        $this->actingAs($catalogMgr)->put("/admin/cms/{$banner->id}", [
            'type' => 'hero_banner',
            'title' => 'Banner Keep Old Image Updated',
            'slug' => 'retain-banner-test',
            'status' => 'published',
            'desktop_image_file' => $png,
        ])->assertRedirect('/admin/cms')->assertSessionHasErrors('desktop_image_file');

        $this->assertSame(
            'https://res.cloudinary.com/elecweb-demo/image/upload/v1/old-banner.webp',
            $banner->fresh()->image_path
        );
    }

    public function test_cms_hero_banner_desktop_mobile_focal_cta_reorder_and_home_carousel_contract(): void
    {
        $catalogMgr = $this->makeAdmin('catalog_inventory_manager');
        $csStaff = $this->makeAdmin('order_cs_staff');
        $this->configureFakeCloudinary();

        $seq = 0;
        Http::fake([
            'https://api.cloudinary.com/v1_1/elecweb-demo/image/upload' => function () use (&$seq) {
                $seq++;

                return Http::response([
                    'asset_id' => "banner_asset_{$seq}",
                    'public_id' => "elecweb-huit/cms/banner_{$seq}",
                    'version' => "173355100{$seq}",
                    'secure_url' => "https://res.cloudinary.com/elecweb-demo/image/upload/v173355100{$seq}/elecweb-huit/cms/banner_{$seq}.webp",
                    'width' => $seq === 1 ? 1440 : 720,
                    'height' => $seq === 1 ? 480 : 360,
                    'bytes' => 54000,
                    'format' => 'webp',
                ], 200);
            },
        ]);

        $desktopPng = $this->makeValidPngFile('hero-desktop.png', 160, 80, 11);
        $mobilePng = $this->makeValidPngFile('hero-mobile.png', 80, 80, 22);

        // Reject unsafe secondary_cta_url (javascript:)
        $this->actingAs($catalogMgr)->post('/admin/cms', [
            'type' => 'hero_banner',
            'title' => 'Bad CTA Banner',
            'slug' => 'bad-cta-banner',
            'secondary_cta_url' => 'javascript:alert(1)',
            'status' => 'published',
        ])->assertRedirect('/admin/cms')->assertSessionHasErrors('secondary_cta_url');

        // Create Banner A with desktop+mobile Cloudinary uploads, alt, focal_point, CTA labels
        $this->actingAs($catalogMgr)->post('/admin/cms', [
            'type' => 'hero_banner',
            'title' => 'Banner Alpha STM32',
            'slug' => 'banner-alpha',
            'summary' => 'Ưu đãi vi điều khiển ARM cho sinh viên HUIT',
            'alt' => 'Ảnh banner STM32 HUIT',
            'focal_point' => 'top-right',
            'badge_label' => 'HUIT LAB',
            'cta_label' => 'Mua ngay',
            'link_url' => '/c/semiconductors-mcu',
            'secondary_cta_label' => 'Mở BOM',
            'secondary_cta_url' => '/bom',
            'desktop_image_file' => $desktopPng,
            'mobile_image_file' => $mobilePng,
            'status' => 'published',
            'sort_order' => 1,
        ])->assertRedirect('/admin/cms')->assertSessionHas('status');

        // Create Banner B (sort_order=2)
        $this->actingAs($catalogMgr)->post('/admin/cms', [
            'type' => 'hero_banner',
            'title' => 'Banner Beta Cảm biến',
            'slug' => 'banner-beta',
            'summary' => 'Cảm biến chính xác cho đồ án IoT',
            'image_path' => '/storage/banners/beta.webp',
            'focal_point' => '30% 70%',
            'link_url' => '/c/sensors',
            'status' => 'published',
            'sort_order' => 2,
        ])->assertRedirect('/admin/cms')->assertSessionHas('status');

        $bannerA = CmsContent::where('slug', 'banner-alpha')->firstOrFail();
        $bannerB = CmsContent::where('slug', 'banner-beta')->firstOrFail();

        // Unauthorized role gets 403 on reorder
        $this->actingAs($csStaff)->postJson('/admin/cms/reorder', [
            'ids' => [$bannerB->id, $bannerA->id],
        ])->assertForbidden();

        // Reorder B before A via JSON endpoint
        $this->actingAs($catalogMgr)->postJson('/admin/cms/reorder', [
            'ids' => [$bannerB->id, $bannerA->id],
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertTrue(AuditLog::where('action', 'cms.reordered')->exists());

        // Homepage reflects new order + rich metadata + Cloudinary responsive transforms
        $home = $this->get('/');
        $home->assertOk();
        $slides = $home->viewData('cmsCarouselSlides');
        $this->assertCount(2, $slides);
        $this->assertSame('banner-beta', $slides[0]['slug']);
        $this->assertSame('30% 70%', $slides[0]['focal_point']);
        $this->assertNull($slides[0]['desktop_srcset']); // local path has no Cloudinary srcset

        $this->assertSame('banner-alpha', $slides[1]['slug']);
        $this->assertSame('Ảnh banner STM32 HUIT', $slides[1]['alt']);
        $this->assertSame('right top', $slides[1]['focal_point']);
        $this->assertSame('Mua ngay', $slides[1]['cta_label']);
        $this->assertSame('Mở BOM', $slides[1]['secondary_cta_label']);
        $this->assertSame('/bom', $slides[1]['secondary_cta_url']);
        $this->assertStringContainsString('f_auto,q_auto,c_limit,w_1440', (string) $slides[1]['desktop_image']);
        $this->assertStringContainsString('1440w', (string) $slides[1]['desktop_srcset']);
        $this->assertStringContainsString('f_auto,q_auto,c_limit,w_768', (string) $slides[1]['mobile_image']);
        $this->assertStringContainsString('768w', (string) $slides[1]['mobile_srcset']);

        // CloudinaryUrlHelper pass-through safety check
        $helper = app(CloudinaryUrlHelper::class);
        $this->assertSame('/storage/local.png', $helper->transformUrl('/storage/local.png', 800));
        $this->assertNull($helper->buildSrcset('/storage/local.png'));
    }

    public function test_pdp_related_products_bounded_excludes_invalid_prioritizes_instock_and_eager_loads(): void
    {
        $target = Product::with(['brand', 'category', 'crossReferences'])
            ->where('elecweb_sku', 'EW-MCU-STM32F407VGT6')
            ->firstOrFail();

        $activeBrand = $target->brand;
        $inactiveBrand = Brand::create([
            'code' => 'DEADBR',
            'name' => 'Inactive Brand Corp',
            'slug' => 'inactive-brand-corp',
            'is_active' => false,
        ]);

        // 1. Out-of-stock same-category product (MUST rank AFTER in-stock sibling/other products!)
        $oosSameCat = Product::create([
            'category_id' => $target->category_id,
            'brand_id' => $activeBrand->id,
            'elecweb_sku' => 'EW-REL-OOS-CAT',
            'mpn' => 'REL-OOS-SAMECAT',
            'slug' => 'rel-oos-samecat',
            'name' => 'Out of Stock Same Category MCU',
            'moq' => 1,
            'order_multiple' => 1,
            'base_price' => '150000.0000',
            'is_active' => true,
            'lifecycle_status' => 'active',
        ]);
        InventoryBalance::create(['product_id' => $oosSameCat->id, 'on_hand' => 0, 'reserved' => 0]);
        ProductPriceTier::create(['product_id' => $oosSameCat->id, 'min_qty' => 1, 'unit_price' => '150000.0000', 'currency' => 'VND']);

        // 2. Draft product (MUST be excluded!)
        $draftProd = Product::create([
            'category_id' => $target->category_id,
            'brand_id' => $activeBrand->id,
            'elecweb_sku' => 'EW-REL-DRAFT',
            'mpn' => 'REL-DRAFT-MCU',
            'slug' => 'rel-draft-mcu',
            'name' => 'Draft Hidden MCU',
            'moq' => 1,
            'order_multiple' => 1,
            'base_price' => '120000.0000',
            'is_active' => true,
            'lifecycle_status' => 'draft',
        ]);
        InventoryBalance::create(['product_id' => $draftProd->id, 'on_hand' => 100, 'reserved' => 0]);

        // 3. Inactive brand product (MUST be excluded!)
        $inactiveBrandProd = Product::create([
            'category_id' => $target->category_id,
            'brand_id' => $inactiveBrand->id,
            'elecweb_sku' => 'EW-REL-INACT-BR',
            'mpn' => 'REL-INACT-BRAND',
            'slug' => 'rel-inact-brand',
            'name' => 'Inactive Brand MCU',
            'moq' => 1,
            'order_multiple' => 1,
            'base_price' => '120000.0000',
            'is_active' => true,
            'lifecycle_status' => 'active',
        ]);
        InventoryBalance::create(['product_id' => $inactiveBrandProd->id, 'on_hand' => 100, 'reserved' => 0]);

        // 4. Cross-referenced replacement product (MUST be excluded so Related != Cross-References!)
        $crossRefTarget = Product::where('id', '!=', $target->id)
            ->where('category_id', $target->category_id)
            ->where('is_active', true)
            ->first();
        if ($crossRefTarget !== null) {
            ProductCrossReference::firstOrCreate([
                'product_id' => $target->id,
                'related_product_id' => $crossRefTarget->id,
            ], [
                'relation_type' => 'direct_replacement',
                'target_mpn' => $crossRefTarget->mpn,
                'is_verified' => true,
            ]);
        }

        $pdpUrl = '/p/'.rawurlencode((string) $target->brand->slug)
            .'/'.rawurlencode((string) $target->mpn)
            .'/'.rawurlencode((string) $target->elecweb_sku);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $resp = $this->get($pdpUrl);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $resp->assertOk();
        $related = $resp->viewData('relatedProducts');

        $this->assertGreaterThanOrEqual(8, $related->count());
        $this->assertLessThanOrEqual(12, $related->count());
        $this->assertSame($related->count(), $related->pluck('id')->unique()->count(), 'Related products must be distinct.');

        $ids = $related->pluck('id')->all();
        $this->assertNotContains($target->id, $ids, 'Current product must be excluded.');
        $this->assertNotContains($draftProd->id, $ids, 'Draft product must be excluded.');
        $this->assertNotContains($inactiveBrandProd->id, $ids, 'Inactive brand product must be excluded.');
        if ($crossRefTarget !== null) {
            $this->assertNotContains($crossRefTarget->id, $ids, 'Cross-referenced replacement must be separated from Related.');
        }

        // Combined stock + category priority: out-of-stock same-category MUST NOT appear before in-stock items!
        $this->assertNotContains($oosSameCat->id, $ids, 'When >= 12 in-stock active products exist, OOS same-category must not displace in-stock items.');

        // Eager-loading verification: all card relations loaded without triggering lazy queries!
        foreach ($related as $item) {
            $this->assertTrue($item->relationLoaded('brand'));
            $this->assertTrue($item->relationLoaded('category'));
            $this->assertTrue($item->relationLoaded('priceTiers'));
            $this->assertTrue($item->relationLoaded('inventoryBalance'));
            $this->assertTrue($item->relationLoaded('documents'));
        }

        $this->assertLessThan(25, count($queries), 'PDP with Related Products must stay bounded without N+1.');
    }
}
