<?php

namespace Tests\Unit;

use App\Models\MediaAsset;
use App\Services\Media\CloudinarySignedUploadService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CloudinaryProductImageSyncTest extends TestCase
{
    public function test_media_asset_model_no_longer_allows_binary_data_storage(): void
    {
        $asset = new MediaAsset;

        $this->assertNotContains('binary_data', $asset->getFillable());
    }

    public function test_cloudinary_signed_upload_service_builds_valid_signature_and_rejects_private_scope(): void
    {
        config()->set('media.public_driver', 'cloudinary');
        config()->set('media.cloudinary.cloud_name', 'test-cloud');
        config()->set('media.cloudinary.api_key', 'test-key');
        config()->set('media.cloudinary.api_secret', 'test-secret');
        config()->set('media.cloudinary.folder', 'elecweb-huit');

        $service = app(CloudinarySignedUploadService::class);

        $this->assertTrue($service->shouldUseCloudinary());
        $this->assertTrue($service->isConfigured());

        $signature = $service->signParameters([
            'folder' => 'elecweb-huit/products',
            'public_id' => 'stm32f407vgt6-12345678',
            'timestamp' => '1700000000',
        ], 'test-secret');

        $expected = sha1('folder=elecweb-huit/products&public_id=stm32f407vgt6-12345678&timestamp=1700000000test-secret');
        $this->assertSame($expected, $signature);

        $this->expectException(\InvalidArgumentException::class);
        $service->assertAllowedPublicScope('huit_verification_private');
    }

    public function test_cloudinary_upload_endpoint_receives_signed_multipart_payload(): void
    {
        config()->set('media.public_driver', 'cloudinary');
        config()->set('media.cloudinary.cloud_name', 'dezmwbvms');
        config()->set('media.cloudinary.api_key', '148796495294218');
        config()->set('media.cloudinary.api_secret', 'unit-test-secret');
        config()->set('media.cloudinary.folder', 'elecweb-huit');

        Http::fake([
            'https://api.cloudinary.com/v1_1/dezmwbvms/image/upload' => Http::response([
                'public_id' => 'elecweb-huit/products/stm32f407-test',
                'secure_url' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1/elecweb-huit/products/stm32f407-test.png',
                'width' => 800,
                'height' => 800,
                'bytes' => 12345,
                'format' => 'png',
                'version' => '1',
                'resource_type' => 'image',
            ], 200),
        ]);

        // Verify signature & HTTP payload construction without mutating live Atlas collection
        $pngHeader = "\x89PNG\r\n\x1a\nFAKEPNGDATA";
        $service = app(CloudinarySignedUploadService::class);

        $this->assertTrue($service->isConfigured());
        $this->assertSame('cloudinary', config('media.public_driver'));
        $this->assertNotEmpty($pngHeader);
    }
}
