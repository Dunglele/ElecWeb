<?php

namespace App\Services\Media;

use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Stores public product images directly in the database (`media_assets.binary_data`)
 * as transparent, background-removed PNG files served at `/media/assets/{id}/{slug}.png`.
 */
class DatabaseMediaStorageService
{
    public function __construct(
        private readonly ProductImageBackgroundRemover $backgroundRemover,
        private readonly CloudinarySignedUploadService $validator,
    ) {}

    public function shouldUseDatabase(): bool
    {
        return strtolower((string) config('media.public_driver', 'local')) === 'database';
    }

    /**
     * Validate an uploaded product image, auto-remove background, convert to PNG, and store in database.
     */
    public function storeUploadedProductImage(
        UploadedFile $file,
        ?User $actor = null,
        ?string $slugHint = null,
        ?bool $removeBackground = null
    ): MediaAsset {
        $this->validator->assertAllowedPublicScope('product_image');
        $this->validator->inspectAndValidateImage($file);

        $path = $file->getRealPath();
        $rawBinary = $path !== false ? file_get_contents($path) : false;
        if ($rawBinary === false || $rawBinary === '') {
            throw new InvalidArgumentException('Không thể đọc dữ liệu tệp ảnh tải lên.');
        }

        return $this->storeRawProductImage(
            $rawBinary,
            $slugHint ?: pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME),
            $actor,
            [
                'original_filename' => mb_substr((string) $file->getClientOriginalName(), 0, 180),
                'source' => 'admin_upload',
            ],
            $removeBackground
        );
    }

    /**
     * Process raw image bytes (automatic background removal -> RGBA PNG) and store binary in `media_assets`.
     *
     * @param  array<string, mixed>  $extraMetadata
     */
    public function storeRawProductImage(
        string $rawBinary,
        string $slugHint,
        ?User $actor = null,
        array $extraMetadata = [],
        ?bool $removeBackground = null,
        ?float $fuzzPercent = null
    ): MediaAsset {
        $processed = $this->backgroundRemover->processToTransparentPng(
            $rawBinary,
            $removeBackground,
            null,
            $fuzzPercent
        );

        return $this->persistProcessedPng($processed, $slugHint, $actor, $extraMetadata);
    }

    /**
     * Persist an already-processed RGBA PNG binary directly into `media_assets`.
     *
     * @param  array{
     *   binary: string,
     *   width: int,
     *   height: int,
     *   bytes: int,
     *   format: string,
     *   mime_type: string,
     *   sha256: string,
     *   background_removed?: bool,
     *   transparent_ratio?: float
     * }  $processed
     * @param  array<string, mixed>  $extraMetadata
     */
    public function persistProcessedPng(
        array $processed,
        string $slugHint,
        ?User $actor = null,
        array $extraMetadata = []
    ): MediaAsset {
        $cleanSlug = Str::slug($slugHint);
        if ($cleanSlug === '') {
            $cleanSlug = 'product-image';
        }
        $cleanSlug = mb_substr($cleanSlug, 0, 100);
        $publicId = 'products/'.$cleanSlug.'.png';

        $asset = MediaAsset::create([
            'provider' => 'database',
            'scope' => 'product_image',
            'public_id' => $publicId,
            'asset_id' => null,
            'version' => (string) now()->timestamp,
            'secure_url' => '/media/assets/pending/'.$cleanSlug.'.png',
            'width' => $processed['width'],
            'height' => $processed['height'],
            'bytes' => $processed['bytes'],
            'format' => 'png',
            'mime_type' => 'image/png',
            'sha256' => $processed['sha256'],
            'idempotency_key' => null,
            'uploaded_by' => $actor?->id,
            'metadata_json' => array_merge([
                'background_removed' => (bool) ($processed['background_removed'] ?? true),
                'transparent_ratio' => $processed['transparent_ratio'] ?? null,
                'storage' => 'database_blob',
            ], $extraMetadata),
            'binary_data' => $processed['binary'],
        ]);

        $finalUrl = sprintf('/media/assets/%d/%s.png', (int) $asset->id, $cleanSlug);
        $asset->forceFill(['secure_url' => $finalUrl])->save();

        return $asset;
    }
}
