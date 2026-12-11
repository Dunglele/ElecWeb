<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Models\Product;
use App\Services\Media\CloudinarySignedUploadService;
use App\Services\Media\ProductImageBackgroundRemover;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\Binary;
use MongoDB\Laravel\Connection as MongoLaravelConnection;
use PDO;
use Throwable;

/**
 * Synchronizes product images to Cloudinary and purges legacy PNG binary data stored in the database.
 *
 * Supported sources:
 * 1. Existing database-stored `media_assets` binary documents in MongoDB (migrates -> Cloudinary -> deletes DB blobs).
 * 2. Local image directory (`--dir=/path/to/images`).
 * 3. Legacy MySQL database (`--from-mysql` with optional `--mysql-host`, `--mysql-port`, `--mysql-db`, `--mysql-user`, `--mysql-password`).
 */
class SyncProductImagesToCloudinaryCommand extends Command
{
    protected $signature = 'products:sync-cloudinary
        {--dir= : Optional local directory containing product image files}
        {--from-mysql : Pull legacy PNG binaries from MySQL `media_assets` & `products` and push to Cloudinary}
        {--mysql-host=127.0.0.1 : Legacy MySQL host}
        {--mysql-port=3307 : Legacy MySQL port}
        {--mysql-db=elecweb_huit : Legacy MySQL database name}
        {--mysql-user=elecweb_app : Legacy MySQL username}
        {--mysql-password= : Legacy MySQL password}
        {--fuzz=11 : Background color fuzz percentage when importing from --dir}
        {--no-remove-bg : Skip automatic background removal when importing from --dir}';

    protected $description = 'Sync product images to Cloudinary and purge all legacy database-stored PNG binaries';

    public function handle(
        CloudinarySignedUploadService $cloudinary,
        ProductImageBackgroundRemover $remover
    ): int {
        if (! $cloudinary->isConfigured()) {
            $this->error('Cloudinary chưa được cấu hình (CLOUDINARY_CLOUD_NAME / CLOUDINARY_API_KEY / CLOUDINARY_API_SECRET).');

            return self::FAILURE;
        }

        $synced = 0;

        // 1. Migrate any legacy `provider=database` binary assets currently in MongoDB
        $synced += $this->migrateMongoDatabaseAssets($cloudinary);

        // 2. Optionally pull legacy PNG binaries from a running MySQL database
        if ((bool) $this->option('from-mysql')) {
            $synced += $this->migrateFromLegacyMysql($cloudinary);
        }

        // 3. Optionally import from a local image directory
        $dir = trim((string) ($this->option('dir') ?? ''));
        if ($dir !== '') {
            $exitCode = $this->call('products:import-images', [
                'directory' => $dir,
                '--fuzz' => (float) $this->option('fuzz'),
                '--no-remove-bg' => (bool) $this->option('no-remove-bg'),
            ]);
            if ($exitCode !== self::SUCCESS) {
                return $exitCode;
            }
        }

        // 4. Purge any remaining legacy DB PNG records and stale `/media/assets/...` URLs
        $purgedAssets = $this->purgeLegacyDatabaseBinaries();
        $clearedPaths = Product::query()
            ->where('image_path', 'like', '/media/assets/%')
            ->update(['image_path' => null]);

        $cloudinaryCount = Product::query()
            ->where('image_path', 'like', 'https://res.cloudinary.com/%')
            ->count();
        $totalProducts = Product::query()->count();

        $this->info("Đồng bộ Cloudinary hoàn tất: đã đẩy mới {$synced} ảnh, xóa {$purgedAssets} bản ghi ảnh PNG trong database, dọn {$clearedPaths} đường dẫn /media/assets cũ.");
        $this->line("Tổng số sản phẩm đang dùng ảnh Cloudinary: {$cloudinaryCount}/{$totalProducts}.");

        return self::SUCCESS;
    }

    private function migrateMongoDatabaseAssets(CloudinarySignedUploadService $cloudinary): int
    {
        $connection = DB::connection();
        if (! $connection instanceof MongoLaravelConnection) {
            return 0;
        }

        $cursor = $connection->getCollection('media_assets')->find([
            '$or' => [
                ['provider' => 'database'],
                ['binary_data' => ['$exists' => true, '$ne' => null]],
            ],
        ]);

        $synced = 0;
        foreach ($cursor as $doc) {
            $raw = $doc['binary_data'] ?? null;
            $bytes = $raw instanceof Binary ? $raw->getData() : (is_string($raw) ? $raw : '');
            if ($bytes === '') {
                continue;
            }

            $oldId = $doc['_id'] ?? null;
            $meta = isset($doc['metadata_json']) ? (array) $doc['metadata_json'] : [];
            $sku = (string) ($meta['elecweb_sku'] ?? '');
            $mpn = (string) ($meta['mpn'] ?? '');
            $productId = isset($meta['product_id']) ? (int) $meta['product_id'] : null;

            $product = null;
            if ($productId !== null && $productId > 0) {
                $product = Product::find($productId);
            }
            if ($product === null && $sku !== '') {
                $product = Product::where('elecweb_sku', $sku)->first();
            }
            if ($product === null && is_numeric($oldId)) {
                $product = Product::where('image_path', 'like', '/media/assets/'.(int) $oldId.'/%')->first();
            }

            $slugHint = $product?->mpn ?: ($product?->elecweb_sku ?: ($mpn ?: ($sku ?: 'product-'.$oldId)));

            $asset = $cloudinary->uploadRawPublicImageBinary(
                $bytes,
                'product_image',
                $slugHint,
                null,
                (string) ($doc['format'] ?? 'png'),
                (string) ($doc['mime_type'] ?? 'image/png'),
                isset($doc['width']) ? (int) $doc['width'] : null,
                isset($doc['height']) ? (int) $doc['height'] : null,
                array_merge($meta, ['migrated_from' => 'mongodb_database_blob'])
            );

            if ($product !== null) {
                $product->forceFill(['image_path' => $asset->secure_url])->save();
            }

            $this->line("  [MIGRATED] {$slugHint} -> {$asset->secure_url}");
            $synced++;
        }

        return $synced;
    }

    private function migrateFromLegacyMysql(CloudinarySignedUploadService $cloudinary): int
    {
        $host = (string) $this->option('mysql-host');
        $port = (string) $this->option('mysql-port');
        $db = (string) $this->option('mysql-db');
        $user = (string) $this->option('mysql-user');
        $pass = (string) $this->option('mysql-password');

        try {
            $pdo = new PDO(
                "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4",
                $user,
                $pass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (Throwable $e) {
            $this->error("Không kết nối được MySQL cũ ({$host}:{$port}/{$db}): ".$e->getMessage());

            return 0;
        }

        $sql = 'SELECT p.elecweb_sku, p.mpn, m.format, m.mime_type, m.width, m.height, m.binary_data '
            .'FROM products p '
            .'INNER JOIN media_assets m ON p.image_path LIKE CONCAT("/media/assets/", m.id, "/%") '
            .'WHERE m.binary_data IS NOT NULL';

        $stmt = $pdo->query($sql);
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $synced = 0;
        foreach ($rows as $row) {
            $bytes = $row['binary_data'] ?? '';
            if (! is_string($bytes) || $bytes === '') {
                continue;
            }

            $product = Product::where('elecweb_sku', (string) $row['elecweb_sku'])->first();
            if ($product === null) {
                continue;
            }

            $asset = $cloudinary->uploadRawPublicImageBinary(
                $bytes,
                'product_image',
                $product->mpn ?: $product->elecweb_sku,
                null,
                (string) ($row['format'] ?: 'png'),
                (string) ($row['mime_type'] ?: 'image/png'),
                isset($row['width']) ? (int) $row['width'] : null,
                isset($row['height']) ? (int) $row['height'] : null,
                [
                    'product_id' => (int) $product->id,
                    'elecweb_sku' => (string) $product->elecweb_sku,
                    'mpn' => (string) $product->mpn,
                    'migrated_from' => 'legacy_mysql_blob',
                ]
            );

            $product->forceFill(['image_path' => $asset->secure_url])->save();
            $this->line("  [MYSQL -> CLOUDINARY] {$product->elecweb_sku} -> {$asset->secure_url}");
            $synced++;
        }

        return $synced;
    }

    private function purgeLegacyDatabaseBinaries(): int
    {
        $connection = DB::connection();
        if ($connection instanceof MongoLaravelConnection) {
            $collection = $connection->getCollection('media_assets');
            $deleted = $collection->deleteMany(['provider' => 'database'])->getDeletedCount();
            $collection->updateMany(
                ['binary_data' => ['$exists' => true]],
                ['$unset' => ['binary_data' => '']]
            );

            return (int) $deleted;
        }

        return (int) MediaAsset::query()->where('provider', 'database')->delete();
    }
}
