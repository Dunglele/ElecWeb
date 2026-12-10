<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Media\DatabaseMediaStorageService;
use App\Services\Media\ProductImageBackgroundRemover;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class DatabaseProductImageMediaTest extends TestCase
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

    private function makeJpegWithWhiteBackgroundAndDarkSubject(int $w = 120, int $h = 120): string
    {
        $img = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($img, 255, 255, 255);
        $darkChip = imagecolorallocate($img, 28, 34, 42);
        imagefill($img, 0, 0, $white);
        imagefilledrectangle($img, 30, 30, $w - 31, $h - 31, $darkChip);

        ob_start();
        imagejpeg($img, null, 95);

        return (string) ob_get_clean();
    }

    public function test_background_remover_converts_opaque_jpg_to_transparent_rgba_png(): void
    {
        $remover = app(ProductImageBackgroundRemover::class);
        $jpg = $this->makeJpegWithWhiteBackgroundAndDarkSubject(140, 140);

        $result = $remover->processToTransparentPng($jpg);

        $this->assertSame('png', $result['format']);
        $this->assertSame('image/png', $result['mime_type']);
        $this->assertTrue($result['background_removed']);
        $this->assertStringStartsWith("\x89PNG\r\n\x1A\n", $result['binary']);
        $this->assertGreaterThan(0.05, $result['transparent_ratio']);

        $decoded = imagecreatefromstring($result['binary']);
        $this->assertNotFalse($decoded);

        // Corner pixel should be transparent (GD alpha >= 115 out of 127)
        $cornerAlpha = (imagecolorat($decoded, 0, 0) >> 24) & 0x7F;
        $this->assertGreaterThanOrEqual(115, $cornerAlpha);

        // Center pixel of the dark chip should remain fully opaque (GD alpha <= 5)
        $centerX = intdiv(imagesx($decoded), 2);
        $centerY = intdiv(imagesy($decoded), 2);
        $centerAlpha = (imagecolorat($decoded, $centerX, $centerY) >> 24) & 0x7F;
        $this->assertLessThanOrEqual(5, $centerAlpha);
    }

    public function test_database_media_route_serves_png_binary_with_etag_and_blocks_private_scopes(): void
    {
        $storage = app(DatabaseMediaStorageService::class);
        $jpg = $this->makeJpegWithWhiteBackgroundAndDarkSubject();

        $asset = $storage->storeRawProductImage($jpg, 'STM32F407VGT6');

        $this->assertSame('database', $asset->provider);
        $this->assertSame('png', $asset->format);
        $this->assertSame('image/png', $asset->mime_type);
        $this->assertStringEndsWith('.png', $asset->secure_url);
        $this->assertArrayNotHasKey('binary_data', $asset->toArray());

        // Public route serves raw PNG bytes with cache headers and ETag
        $resp = $this->get($asset->secure_url);
        $resp->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith("\x89PNG\r\n\x1A\n", (string) $resp->getContent());

        $etag = (string) $resp->headers->get('ETag');
        $this->assertNotSame('', $etag);

        // Conditional GET with matching ETag returns 304 Not Modified
        $this->withHeader('If-None-Match', $etag)
            ->get($asset->secure_url)
            ->assertStatus(304);

        // Non-public scopes are NEVER served via public media endpoint
        $privateAsset = MediaAsset::create([
            'provider' => 'database',
            'scope' => 'huit_verification',
            'public_id' => 'private/test.png',
            'secure_url' => '/media/assets/private.png',
            'format' => 'png',
            'mime_type' => 'image/png',
            'binary_data' => $asset->binary_data,
        ]);

        $this->get('/media/assets/'.$privateAsset->id.'/test.png')->assertNotFound();
    }

    public function test_admin_product_upload_with_database_driver_auto_removes_bg_and_stores_png_in_db(): void
    {
        Config::set('media.public_driver', 'database');
        Config::set('media.product_images.auto_remove_background', true);

        $catalogMgr = $this->makeAdmin('catalog_inventory_manager');
        $product = Product::firstOrFail();

        $jpgUpload = UploadedFile::fake()->createWithContent(
            'component-photo.jpg',
            $this->makeJpegWithWhiteBackgroundAndDarkSubject(160, 160)
        );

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
            'image' => $jpgUpload,
        ])->assertRedirect("/admin/products/{$product->id}/edit");

        $fresh = $product->fresh();
        $this->assertNotNull($fresh);
        $this->assertStringStartsWith('/media/assets/', (string) $fresh->image_path);
        $this->assertStringEndsWith('.png', (string) $fresh->image_path);

        $asset = MediaAsset::query()->where('secure_url', $fresh->image_path)->first();
        $this->assertNotNull($asset);
        $this->assertSame('database', $asset->provider);
        $this->assertSame('png', $asset->format);
        $this->assertSame('image/png', $asset->mime_type);
        $this->assertNotEmpty($asset->binary_data);

        // Serving the updated product's image_path returns valid PNG bytes directly from database
        $imgResp = $this->get((string) $fresh->image_path);
        $imgResp->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG\r\n\x1A\n", (string) $imgResp->getContent());
    }

    public function test_pdp_related_products_render_real_database_png_images_instead_of_placeholder(): void
    {
        $storage = app(DatabaseMediaStorageService::class);
        $jpg = $this->makeJpegWithWhiteBackgroundAndDarkSubject(120, 120);

        $products = Product::query()->with('brand')->orderBy('id')->take(6)->get();
        foreach ($products as $p) {
            $asset = $storage->storeRawProductImage($jpg, $p->mpn);
            $p->forceFill(['image_path' => $asset->secure_url])->save();
        }

        $main = $products->firstOrFail()->fresh(['brand']);
        $related = $products->slice(1)->firstOrFail()->fresh();
        $pdpUrl = '/p/'.rawurlencode((string) $main->brand->slug)
            .'/'.rawurlencode((string) $main->mpn)
            .'/'.rawurlencode((string) $main->elecweb_sku);

        $html = (string) $this->get($pdpUrl)->assertOk()->getContent();

        $this->assertStringContainsString('src="'.$main->image_path.'"', $html);
        $this->assertStringContainsString('src="'.$related->image_path.'"', $html);
    }
}
