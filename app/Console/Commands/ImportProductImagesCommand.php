<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Models\Product;
use App\Services\Media\CloudinarySignedUploadService;
use App\Services\Media\ProductImageBackgroundRemover;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Imports product images from a local directory (named `{elecweb_sku}.{ext}`, `{mpn}.{ext}`,
 * or `{id:02d}_{elecweb_sku}.{ext}`), optionally removes backgrounds into transparent RGBA PNG,
 * uploads directly to Cloudinary, updates `products.image_path` to the Cloudinary HTTPS `secure_url`,
 * and purges any legacy database-stored binary PNG assets.
 */
class ImportProductImagesCommand extends Command
{
    protected $signature = 'products:import-images
        {directory : Directory containing product image files}
        {--fuzz=11 : Background color fuzz percentage (2-35)}
        {--no-remove-bg : Skip automatic background removal and upload original image}
        {--keep-legacy-db : Do not purge legacy database-stored binary media_assets}';

    protected $description = 'Process product photos (optional background removal) and upload directly to Cloudinary';

    public function handle(
        CloudinarySignedUploadService $cloudinary,
        ProductImageBackgroundRemover $remover
    ): int {
        $dir = rtrim((string) $this->argument('directory'), '/');
        if (! is_dir($dir)) {
            $this->error("Directory not found: {$dir}");

            return self::FAILURE;
        }

        if (! $cloudinary->isConfigured()) {
            $this->error('Cloudinary chưa được cấu hình (CLOUDINARY_CLOUD_NAME / CLOUDINARY_API_KEY / CLOUDINARY_API_SECRET).');

            return self::FAILURE;
        }

        $defaultFuzz = (float) $this->option('fuzz');
        $removeBg = ! (bool) $this->option('no-remove-bg');
        $purgeLegacy = ! (bool) $this->option('keep-legacy-db');

        $products = Product::query()->orderBy('id')->get();
        $files = scandir($dir) ?: [];
        $updated = 0;

        foreach ($products as $product) {
            $matchedFile = null;
            foreach ($files as $fname) {
                if ($fname === '.' || $fname === '..') {
                    continue;
                }
                $stem = pathinfo($fname, PATHINFO_FILENAME);
                if (
                    strcasecmp($stem, (string) $product->elecweb_sku) === 0
                    || strcasecmp($stem, (string) $product->mpn) === 0
                    || strcasecmp($stem, (string) $product->mpn_normalized) === 0
                    || preg_match('/^\d+_'.preg_quote((string) $product->elecweb_sku, '/').'$/i', $stem) === 1
                ) {
                    $matchedFile = $dir.'/'.$fname;
                    break;
                }
            }

            if ($matchedFile === null || ! is_file($matchedFile)) {
                $this->warn("Skip #{$product->id} {$product->elecweb_sku}: no matching image file");

                continue;
            }

            $raw = file_get_contents($matchedFile);
            if ($raw === false || $raw === '') {
                $this->error("Failed reading {$matchedFile}");

                continue;
            }

            $processed = $remover->processToTransparentPng($raw, $removeBg, null, $defaultFuzz);

            $asset = $cloudinary->uploadRawPublicImageBinary(
                $processed['binary'],
                'product_image',
                $product->mpn ?: $product->elecweb_sku,
                null,
                'png',
                'image/png',
                $processed['width'],
                $processed['height'],
                [
                    'product_id' => (int) $product->id,
                    'elecweb_sku' => (string) $product->elecweb_sku,
                    'mpn' => (string) $product->mpn,
                    'original_filename' => basename($matchedFile),
                    'background_removed' => (bool) ($processed['background_removed'] ?? $removeBg),
                    'transparent_ratio' => $processed['transparent_ratio'] ?? null,
                    'source' => 'artisan_cloudinary_import',
                ]
            );

            DB::transaction(function () use ($product, $asset): void {
                $product->forceFill(['image_path' => $asset->secure_url])->save();
            });

            $this->line(sprintf(
                '  [OK] #%02d %-26s -> %s (%dx%d, %.1f KB)',
                $product->id,
                $product->elecweb_sku,
                $asset->secure_url,
                (int) $asset->width,
                (int) $asset->height,
                ((int) $asset->bytes) / 1024
            ));
            $updated++;
        }

        if ($purgeLegacy) {
            $purged = MediaAsset::query()
                ->where(function ($q): void {
                    $q->where('provider', 'database')
                        ->orWhereNotNull('binary_data');
                })
                ->delete();

            if ($purged > 0) {
                $this->info("Purged {$purged} legacy database-stored binary media_assets.");
            }
        }

        $this->info("Done! Synced {$updated}/{$products->count()} product images to Cloudinary.");

        return self::SUCCESS;
    }
}
