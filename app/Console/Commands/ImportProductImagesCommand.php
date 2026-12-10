<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Models\Product;
use App\Services\Media\DatabaseMediaStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Imports product images from a local directory (named `{elecweb_sku}.{ext}` or `{id:02d}_{elecweb_sku}.{ext}`),
 * automatically removes backgrounds into transparent RGBA `.png`, stores binaries in `media_assets.binary_data`,
 * and updates `products.image_path` to `/media/assets/{id}/{slug}.png`.
 */
class ImportProductImagesCommand extends Command
{
    protected $signature = 'products:import-images
        {directory : Directory containing product image files}
        {--fuzz=11 : Background color fuzz percentage (2-35)}
        {--replace-old : Delete previously replaced database product_image assets}';

    protected $description = 'Auto-remove backgrounds, convert product photos to transparent PNG, and store them in the database';

    public function handle(DatabaseMediaStorageService $storage): int
    {
        $dir = rtrim((string) $this->argument('directory'), '/');
        if (! is_dir($dir)) {
            $this->error("Directory not found: {$dir}");

            return self::FAILURE;
        }

        $defaultFuzz = (float) $this->option('fuzz');
        $replaceOld = (bool) $this->option('replace-old');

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
                    strcasecmp($stem, $product->elecweb_sku) === 0
                    || preg_match('/^\d+_'.preg_quote($product->elecweb_sku, '/').'$/i', $stem) === 1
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

            $oldAssetId = null;
            if (is_string($product->image_path) && preg_match('#^/media/assets/(\d+)/#', $product->image_path, $m) === 1) {
                $oldAssetId = (int) $m[1];
            }

            $asset = DB::transaction(function () use ($storage, $raw, $product, $defaultFuzz, $matchedFile, $replaceOld, $oldAssetId): MediaAsset {
                $newAsset = $storage->storeRawProductImage(
                    $raw,
                    $product->mpn ?: $product->elecweb_sku,
                    null,
                    [
                        'product_id' => (int) $product->id,
                        'elecweb_sku' => (string) $product->elecweb_sku,
                        'mpn' => (string) $product->mpn,
                        'original_filename' => basename($matchedFile),
                        'source' => 'artisan_import',
                    ],
                    true,
                    $defaultFuzz
                );

                $product->forceFill(['image_path' => $newAsset->secure_url])->save();

                if ($replaceOld && $oldAssetId !== null && $oldAssetId !== (int) $newAsset->id) {
                    MediaAsset::query()
                        ->whereKey($oldAssetId)
                        ->where('provider', 'database')
                        ->where('scope', 'product_image')
                        ->delete();
                }

                return $newAsset;
            });

            $meta = is_array($asset->metadata_json) ? $asset->metadata_json : [];
            $ratio = isset($meta['transparent_ratio']) ? round(((float) $meta['transparent_ratio']) * 100, 1).'%' : 'n/a';
            $this->line(sprintf(
                '  [OK] #%02d %-26s -> %s (%dx%d, %.1f KB, transparent=%s)',
                $product->id,
                $product->elecweb_sku,
                $asset->secure_url,
                (int) $asset->width,
                (int) $asset->height,
                ((int) $asset->bytes) / 1024,
                $ratio
            ));
            $updated++;
        }

        $this->info("Done! Stored {$updated}/{$products->count()} transparent PNG product images in database.");

        return self::SUCCESS;
    }
}
