<?php

namespace App\Services\Backoffice;

use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductCrossReference;
use App\Models\ProductDocument;
use App\Models\ProductPriceTier;
use App\Models\User;
use App\Services\Catalog\CatalogQueryService;
use App\Services\Catalog\EngineeringUnitNormalizer;
use App\Services\Media\CloudinarySignedUploadService;
use App\Services\Media\ProductImageBackgroundRemover;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ProductAdminService
{
    public function __construct(
        private readonly CatalogQueryService $catalogQuery,
        private readonly AuditLogger $auditLogger,
        private readonly ProductSpreadsheetCodec $spreadsheetCodec,
        private readonly EngineeringUnitNormalizer $unitNormalizer,
        private readonly ?CloudinarySignedUploadService $cloudinaryUpload = null,
        private readonly ?ProductImageBackgroundRemover $backgroundRemover = null,
    ) {}

    /**
     * Create or update a product with tiers, parametric attribute values, optional image/datasheet, and AuditLog.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveProduct(
        array $data,
        ?Product $existing,
        User $actor,
        ?UploadedFile $imageFile = null,
        ?UploadedFile $datasheetFile = null,
        ?Request $request = null
    ): Product {
        $oldSnapshot = $existing ? $existing->only(['elecweb_sku', 'mpn', 'base_price', 'lifecycle_status', 'is_active']) : null;

        // Upload/process new product image BEFORE mutating DB so failures retain the existing image untouched!
        $uploadedImageUrl = null;
        if ($imageFile !== null) {
            $uploader = $this->cloudinaryUpload ?? app(CloudinarySignedUploadService::class);

            if ($uploader->shouldUseCloudinary()) {
                $autoRemoveBg = (bool) config('media.product_images.auto_remove_background', true);
                if ($autoRemoveBg) {
                    $uploader->assertAllowedPublicScope('product_image');
                    $uploader->inspectAndValidateImage($imageFile);
                    $rawPath = $imageFile->getRealPath();
                    $rawBinary = $rawPath !== false ? file_get_contents($rawPath) : false;

                    if (is_string($rawBinary) && $rawBinary !== '') {
                        $remover = $this->backgroundRemover ?? app(ProductImageBackgroundRemover::class);
                        $processed = $remover->processToTransparentPng($rawBinary, true);
                        $slugHint = trim((string) ($data['mpn'] ?? $data['elecweb_sku'] ?? $existing?->mpn ?? 'product'));
                        $asset = $uploader->uploadRawPublicImageBinary(
                            $processed['binary'],
                            'product_image',
                            $slugHint,
                            $actor,
                            'png',
                            'image/png',
                            $processed['width'],
                            $processed['height'],
                            [
                                'original_filename' => mb_substr((string) $imageFile->getClientOriginalName(), 0, 180),
                                'background_removed' => (bool) ($processed['background_removed'] ?? true),
                                'transparent_ratio' => $processed['transparent_ratio'] ?? null,
                                'source' => 'admin_upload',
                            ]
                        );
                        $uploadedImageUrl = (string) $asset->secure_url;
                    }
                }

                if ($uploadedImageUrl === null) {
                    $uploaded = $uploader->uploadPublicImage($imageFile, 'product_image', $actor);
                    $uploadedImageUrl = (string) $uploaded['asset']->secure_url;
                }
            } else {
                $uploadedImageUrl = '/storage/'.$imageFile->store('products/images', 'public');
            }
        }

        return DB::transaction(function () use ($data, $existing, $actor, $uploadedImageUrl, $datasheetFile, $request, $oldSnapshot): Product {
            $packaging = $this->catalogQuery->normalizePackaging($data['packaging_type'] ?? null) ?? 'cut_tape';
            $brand = Brand::findOrFail((int) $data['brand_id']);
            $mpn = trim((string) $data['mpn']);
            $sku = trim((string) $data['elecweb_sku']);

            $slugBase = Str::slug($brand->slug.'-'.$mpn.'-'.$packaging);
            $slug = $existing !== null ? (string) $existing->slug : ($slugBase !== '' ? $slugBase : Str::slug($sku));
            if ($existing === null && Product::withTrashed()->where('slug', $slug)->exists()) {
                $slug .= '-'.strtolower(Str::random(4));
            }

            $attributesPayload = [
                'category_id' => (int) $data['category_id'],
                'brand_id' => $brand->id,
                'elecweb_sku' => $sku,
                'mpn' => $mpn,
                'mpn_normalized' => Product::normalizeMpn($mpn),
                'slug' => $slug,
                'name' => trim((string) $data['name']),
                'short_description' => isset($data['short_description']) ? trim((string) $data['short_description']) : null,
                'description' => isset($data['description']) ? trim((string) $data['description']) : ($existing?->description),
                'lifecycle_status' => (string) ($data['lifecycle_status'] ?? 'active'),
                'packaging_type' => $packaging,
                'moq' => max(1, (int) ($data['moq'] ?? 1)),
                'order_multiple' => max(1, (int) ($data['order_multiple'] ?? 1)),
                'rohs_compliant' => (bool) ($data['rohs_compliant'] ?? false),
                'rohs_status' => ! empty($data['rohs_compliant']) ? 'compliant' : 'non_compliant',
                'esd_sensitive' => (bool) ($data['esd_sensitive'] ?? false),
                'base_price' => Product::roundDecimalHalfUp((string) $data['base_price'], 4),
                'currency' => 'VND',
                'is_new' => (bool) ($data['is_new'] ?? false),
                'is_active' => ($data['lifecycle_status'] ?? 'active') !== 'draft',
                'meta_title' => isset($data['meta_title']) && trim((string) $data['meta_title']) !== '' ? trim((string) $data['meta_title']) : null,
                'meta_description' => isset($data['meta_description']) && trim((string) $data['meta_description']) !== '' ? trim((string) $data['meta_description']) : null,
            ];

            if ($uploadedImageUrl !== null) {
                $attributesPayload['image_path'] = $uploadedImageUrl;
            } elseif (isset($data['image_path']) && is_string($data['image_path']) && trim($data['image_path']) !== '') {
                $attributesPayload['image_path'] = trim($data['image_path']);
            }

            if ($existing !== null) {
                $existing->update($attributesPayload);
                $product = $existing;
            } else {
                $product = Product::create($attributesPayload);
                InventoryBalance::firstOrCreate(
                    ['product_id' => $product->id],
                    ['on_hand' => 0, 'reserved' => 0, 'low_stock_threshold' => 10, 'reorder_qty' => 30]
                );
            }

            // Sync price tiers if provided
            $tiers = is_array($data['tiers'] ?? null) ? $data['tiers'] : [];
            $validTiers = [];
            foreach ($tiers as $tierRow) {
                if (! is_array($tierRow)) {
                    continue;
                }
                $minQty = isset($tierRow['min_qty']) && is_numeric($tierRow['min_qty']) ? (int) $tierRow['min_qty'] : 0;
                $unitPrice = isset($tierRow['unit_price']) && is_numeric($tierRow['unit_price']) ? (string) $tierRow['unit_price'] : '';
                if ($minQty >= 1 && $unitPrice !== '' && bccomp($unitPrice, '0', 4) >= 0) {
                    $validTiers[$minQty] = Product::roundDecimalHalfUp($unitPrice, 4);
                }
            }
            if ($validTiers !== []) {
                $product->priceTiers()->delete();
                ksort($validTiers);
                foreach ($validTiers as $minQty => $unitPrice) {
                    ProductPriceTier::create([
                        'product_id' => $product->id,
                        'min_qty' => $minQty,
                        'unit_price' => $unitPrice,
                        'currency' => 'VND',
                    ]);
                }
            } elseif (! $product->priceTiers()->exists()) {
                ProductPriceTier::create([
                    'product_id' => $product->id,
                    'min_qty' => $product->moq,
                    'unit_price' => $product->base_price,
                    'currency' => 'VND',
                ]);
            }

            // Sync parametric attributes if provided
            $rawAttrs = is_array($data['attributes'] ?? null) ? $data['attributes'] : [];
            if ($rawAttrs !== []) {
                $knownAttrs = Attribute::query()->whereIn('id', array_keys($rawAttrs))->get()->keyBy('id');
                foreach ($rawAttrs as $attrId => $valData) {
                    $attr = $knownAttrs->get((int) $attrId);
                    if ($attr === null || ! is_array($valData)) {
                        continue;
                    }
                    $valText = trim((string) ($valData['value_text'] ?? ''));
                    if ($valText === '') {
                        continue;
                    }
                    $valNumeric = null;
                    if (in_array($attr->data_type, ['numeric', 'range'], true)) {
                        $rawNumericInput = isset($valData['value_numeric']) && trim((string) $valData['value_numeric']) !== ''
                            ? (string) $valData['value_numeric']
                            : $valText;
                        $valNumeric = $this->unitNormalizer->normalize($rawNumericInput, $attr->base_unit, $attr->unit);
                    } elseif (isset($valData['value_numeric']) && trim((string) $valData['value_numeric']) !== '') {
                        $valNumeric = $this->unitNormalizer->normalize((string) $valData['value_numeric'], $attr->base_unit, $attr->unit);
                    }

                    ProductAttributeValue::updateOrCreate(
                        ['product_id' => $product->id, 'attribute_id' => $attr->id],
                        [
                            'value_text' => mb_substr($valText, 0, 200),
                            'value_numeric' => $valNumeric,
                            'display_unit' => $attr->unit,
                        ]
                    );
                }
            }

            if ($datasheetFile !== null) {
                $dsPath = '/storage/'.$datasheetFile->store('products/datasheets', 'public');
                ProductDocument::updateOrCreate(
                    ['product_id' => $product->id, 'doc_type' => 'datasheet'],
                    [
                        'title' => "Datasheet {$product->mpn}",
                        'file_path' => $dsPath,
                        'mime_type' => 'application/pdf',
                        'file_size_bytes' => $datasheetFile->getSize() ?: null,
                        'sort_order' => 1,
                    ]
                );
            }

            $this->auditLogger->record(
                $actor,
                'products',
                $existing ? 'product.updated' : 'product.created',
                Product::class,
                (int) $product->id,
                $oldSnapshot,
                $product->only(['elecweb_sku', 'mpn', 'base_price', 'lifecycle_status', 'is_active']),
                $request
            );

            return $product;
        });
    }

    /**
     * Bulk update prices using exact BCMath DECIMAL arithmetic (all-or-nothing transaction + AuditLog).
     *
     * @param  list<int>  $productIds
     * @return array{updated_count: int, changes: array<int, array{old_base_price: string, new_base_price: string}>}
     */
    public function bulkUpdatePrices(
        array $productIds,
        string $mode,
        string $value,
        bool $applyToTiers,
        User $actor,
        ?Request $request = null
    ): array {
        if (! in_array($mode, ['percent_increase', 'percent_decrease', 'fixed_delta', 'set_fixed'], true)) {
            throw new InvalidArgumentException('Chế độ cập nhật giá hàng loạt không hợp lệ.');
        }

        if (! is_numeric($value)) {
            throw new InvalidArgumentException('Giá trị điều chỉnh giá phải là số hợp lệ.');
        }

        $numericValue = Product::roundDecimalHalfUp(trim($value), 4);

        if (in_array($mode, ['percent_increase', 'percent_decrease', 'set_fixed'], true) && bccomp($numericValue, '0', 4) < 0) {
            throw new InvalidArgumentException('Giá trị phần trăm hoặc đơn giá cố định không được âm.');
        }

        if ($mode === 'percent_decrease' && bccomp($numericValue, '100', 4) > 0) {
            throw new InvalidArgumentException('Phần trăm giảm giá không được vượt quá 100%.');
        }

        $cleanIds = array_values(array_unique(array_map('intval', $productIds)));
        sort($cleanIds, SORT_NUMERIC);

        return DB::transaction(function () use ($cleanIds, $mode, $numericValue, $applyToTiers, $actor, $request): array {
            $products = Product::query()
                ->whereIn('id', $cleanIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->with('priceTiers')
                ->get();

            $changes = [];
            $oldValues = [];
            $newValues = [];

            foreach ($products as $product) {
                $oldBase = Product::roundDecimalHalfUp((string) $product->base_price, 4);
                $newBase = $this->applyBcPriceAdjustment($oldBase, $mode, $numericValue);

                if (bccomp($newBase, '0', 4) < 0) {
                    throw new InvalidArgumentException("SKU {$product->elecweb_sku}: Đơn giá sau điều chỉnh ({$newBase}) không được nhỏ hơn 0.");
                }

                $product->update(['base_price' => $newBase]);

                if ($applyToTiers) {
                    foreach ($product->priceTiers as $tier) {
                        $oldTier = Product::roundDecimalHalfUp((string) $tier->unit_price, 4);
                        $newTier = $this->applyBcPriceAdjustment($oldTier, $mode, $numericValue);

                        if (bccomp($newTier, '0', 4) < 0) {
                            throw new InvalidArgumentException("SKU {$product->elecweb_sku} (bậc SL {$tier->min_qty}): Đơn giá bậc thang sau điều chỉnh ({$newTier}) không được nhỏ hơn 0.");
                        }

                        $tier->update(['unit_price' => $newTier]);
                    }
                }

                $pid = (int) $product->id;
                $oldValues[$pid] = $oldBase;
                $newValues[$pid] = $newBase;
                $changes[$pid] = [
                    'old_base_price' => $oldBase,
                    'new_base_price' => $newBase,
                ];
            }

            $this->auditLogger->record(
                $actor,
                'products',
                'product.bulk_price_updated',
                Product::class,
                null,
                ['prices' => $oldValues],
                [
                    'mode' => $mode,
                    'value' => $numericValue,
                    'apply_to_tiers' => $applyToTiers,
                    'updated_count' => count($changes),
                    'prices' => $newValues,
                ],
                $request
            );

            return [
                'updated_count' => count($changes),
                'changes' => $changes,
            ];
        });
    }

    /**
     * Add a cross-reference / replacement / mating part for a product (blocks self-reference + writes AuditLog).
     *
     * @param  array<string, mixed>  $data
     */
    public function addCrossReference(Product $product, array $data, User $actor, ?Request $request = null): ProductCrossReference
    {
        $relatedId = isset($data['related_product_id']) && $data['related_product_id'] !== '' && $data['related_product_id'] !== null
            ? (int) $data['related_product_id']
            : null;

        if ($relatedId !== null && $relatedId === (int) $product->id) {
            throw new InvalidArgumentException('Sản phẩm không thể tự tham chiếu chéo (cross-reference) đến chính nó.');
        }

        $relatedProduct = $relatedId !== null ? Product::query()->with('brand')->findOrFail($relatedId) : null;
        $targetMpn = trim((string) ($data['target_mpn'] ?? ($relatedProduct?->mpn ?? '')));
        $targetBrand = trim((string) ($data['target_brand_name'] ?? ($relatedProduct?->brand?->name ?? '')));

        if ($relatedProduct === null && $targetMpn === '') {
            throw new InvalidArgumentException('Cần chọn sản phẩm liên kết trong kho hoặc nhập mã MPN mục tiêu.');
        }

        $crossRef = ProductCrossReference::create([
            'product_id' => $product->id,
            'related_product_id' => $relatedProduct?->id,
            'relation_type' => (string) ($data['relation_type'] ?? 'direct_replacement'),
            'target_brand_name' => $targetBrand !== '' ? mb_substr($targetBrand, 0, 150) : null,
            'target_mpn' => $targetMpn !== '' ? mb_substr($targetMpn, 0, 120) : null,
            'compatibility_notes' => isset($data['compatibility_notes']) && trim((string) $data['compatibility_notes']) !== ''
                ? mb_substr(trim((string) $data['compatibility_notes']), 0, 500)
                : null,
            'is_verified' => array_key_exists('is_verified', $data) ? (bool) $data['is_verified'] : true,
        ]);

        $this->auditLogger->record(
            $actor,
            'products',
            'product.cross_reference_added',
            ProductCrossReference::class,
            (int) $crossRef->id,
            null,
            $crossRef->only(['product_id', 'related_product_id', 'relation_type', 'target_brand_name', 'target_mpn', 'is_verified']),
            $request
        );

        return $crossRef;
    }

    public function deleteCrossReference(Product $product, ProductCrossReference $crossReference, User $actor, ?Request $request = null): void
    {
        if ((int) $crossReference->product_id !== (int) $product->id) {
            throw new InvalidArgumentException('Bản ghi tham chiếu chéo không thuộc sản phẩm này.');
        }

        $snapshot = $crossReference->only(['id', 'product_id', 'related_product_id', 'relation_type', 'target_mpn']);
        $id = (int) $crossReference->id;
        $crossReference->delete();

        $this->auditLogger->record(
            $actor,
            'products',
            'product.cross_reference_deleted',
            ProductCrossReference::class,
            $id,
            $snapshot,
            null,
            $request
        );
    }

    /**
     * Import products & price tiers from CSV or XLSX with strict security limits and row-by-row validation report.
     *
     * @return array{imported: int, errors: list<string>}
     */
    public function importSpreadsheet(UploadedFile $file, User $actor, ?Request $request = null): array
    {
        $matrix = $this->spreadsheetCodec->readMatrix($file);
        if (count($matrix) < 2) {
            return ['imported' => 0, 'errors' => ['Tệp bảng tính cần ít nhất 1 dòng tiêu đề và 1 dòng dữ liệu.']];
        }

        $header = array_map(static fn (string $h): string => strtolower(trim($h)), $matrix[0]);
        $brandsBySlug = Brand::query()->get()->keyBy('slug');
        $categoriesBySlug = Category::query()->get()->keyBy('slug');

        $imported = 0;
        $errors = [];

        foreach (array_slice($matrix, 1) as $idx => $cells) {
            $rowNum = $idx + 2;
            $nonEmpty = array_filter($cells, static fn (string $v): bool => trim($v) !== '');
            if ($nonEmpty === []) {
                continue;
            }

            $row = [];
            foreach ($header as $colIdx => $colName) {
                if ($colName !== '') {
                    $row[$colName] = trim((string) ($cells[$colIdx] ?? ''));
                }
            }

            $sku = $row['elecweb_sku'] ?? ($row['sku'] ?? '');
            $mpn = $row['mpn'] ?? '';
            $name = $row['name'] ?? '';
            $brandSlug = $row['brand_slug'] ?? '';
            $catSlug = $row['category_slug'] ?? '';
            $basePrice = $row['base_price'] ?? '';

            if ($sku === '' || $mpn === '' || $name === '' || ! is_numeric($basePrice) || bccomp($basePrice, '0', 4) < 0) {
                $errors[] = "Dòng {$rowNum}: thiếu SKU/MPN/Name hoặc base_price không hợp lệ.";

                continue;
            }

            $brand = $brandsBySlug->get($brandSlug);
            $category = $categoriesBySlug->get($catSlug);
            if ($brand === null || $category === null) {
                $errors[] = "Dòng {$rowNum}: brand_slug ({$brandSlug}) hoặc category_slug ({$catSlug}) không tồn tại.";

                continue;
            }

            $parsedTiers = [];
            $rawTiers = $row['price_tiers'] ?? '';
            if ($rawTiers !== '') {
                $tierError = $this->parsePriceTiersCell($rawTiers, $parsedTiers);
                if ($tierError !== null) {
                    $errors[] = "Dòng {$rowNum}: {$tierError}";

                    continue;
                }
            }

            $moq = isset($row['moq']) && $row['moq'] !== '' ? (int) $row['moq'] : 1;
            $orderMultiple = isset($row['order_multiple']) && $row['order_multiple'] !== '' ? (int) $row['order_multiple'] : 1;
            if ($moq < 1 || $orderMultiple < 1) {
                $errors[] = "Dòng {$rowNum}: moq và order_multiple phải >= 1.";

                continue;
            }

            $existing = Product::where('elecweb_sku', $sku)->first();
            if ($existing !== null && ! $actor->hasPermission('products.update')) {
                $errors[] = "Dòng {$rowNum}: không có quyền cập nhật SKU đã tồn tại '{$sku}' (yêu cầu quyền products.update).";

                continue;
            }
            if ($existing === null && ! $actor->hasPermission('products.create')) {
                $errors[] = "Dòng {$rowNum}: không có quyền tạo mới SKU '{$sku}' (yêu cầu quyền products.create).";

                continue;
            }

            $this->saveProduct([
                'elecweb_sku' => $sku,
                'mpn' => $mpn,
                'name' => $name,
                'brand_id' => $brand->id,
                'category_id' => $category->id,
                'base_price' => $basePrice,
                'packaging_type' => ($row['packaging_type'] ?? '') !== '' ? $row['packaging_type'] : 'cut_tape',
                'moq' => $moq,
                'order_multiple' => $orderMultiple,
                'lifecycle_status' => in_array($row['lifecycle_status'] ?? 'active', ['active', 'nrnd', 'obsolete', 'draft'], true)
                    ? ($row['lifecycle_status'] ?? 'active')
                    : 'active',
                'rohs_compliant' => ($row['rohs_compliant'] ?? '1') !== '0',
                'tiers' => $parsedTiers,
            ], $existing, $actor, null, null, $request);

            $imported++;
        }

        $this->auditLogger->record(
            $actor,
            'products',
            'product.spreadsheet_imported',
            Product::class,
            null,
            null,
            [
                'filename' => $file->getClientOriginalName(),
                'imported' => $imported,
                'error_count' => count($errors),
            ],
            $request
        );

        return ['imported' => $imported, 'errors' => $errors];
    }

    /**
     * Backwards-compatible alias for CSV import.
     *
     * @return array{imported: int, errors: list<string>}
     */
    public function importCsv(UploadedFile $file, User $actor, ?Request $request = null): array
    {
        return $this->importSpreadsheet($file, $actor, $request);
    }

    public function exportCsv(): string
    {
        [$headers, $rows] = $this->buildExportDataset();

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers);

        foreach ($rows as $row) {
            fputcsv($handle, array_map(
                fn ($cell): string|int|float => is_string($cell)
                    ? $this->spreadsheetCodec->neutralizeSpreadsheetCell($cell)
                    : $cell,
                $row
            ));
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }

    public function exportXlsx(): string
    {
        [$headers, $rows] = $this->buildExportDataset();

        return $this->spreadsheetCodec->buildXlsx($headers, $rows, 'ElecWeb_Products');
    }

    /**
     * @return array{0: list<string>, 1: list<list<string|int|float>>}
     */
    private function buildExportDataset(): array
    {
        $products = Product::query()
            ->with(['brand', 'category', 'inventoryBalance', 'priceTiers'])
            ->orderBy('id')
            ->get();

        $headers = [
            'elecweb_sku',
            'mpn',
            'name',
            'brand_slug',
            'category_slug',
            'packaging_type',
            'moq',
            'order_multiple',
            'base_price',
            'price_tiers',
            'lifecycle_status',
            'rohs_compliant',
            'available_stock',
        ];

        $rows = [];
        foreach ($products as $p) {
            $tiersEncoded = $p->priceTiers
                ->sortBy('min_qty')
                ->map(static fn (ProductPriceTier $t): string => $t->min_qty.':'.Product::roundDecimalHalfUp((string) $t->unit_price, 4))
                ->implode(';');

            $rows[] = [
                (string) $p->elecweb_sku,
                (string) $p->mpn,
                (string) $p->name,
                (string) ($p->brand?->slug ?? ''),
                (string) ($p->category?->slug ?? ''),
                (string) $p->packaging_type,
                (int) $p->moq,
                (int) $p->order_multiple,
                (string) $p->base_price,
                $tiersEncoded,
                (string) $p->lifecycle_status,
                $p->rohs_compliant ? 1 : 0,
                (int) ($p->inventoryBalance?->available ?? 0),
            ];
        }

        return [$headers, $rows];
    }

    private function applyBcPriceAdjustment(string $currentPrice, string $mode, string $value): string
    {
        $result = match ($mode) {
            'percent_increase' => bcmul($currentPrice, bcadd('1', bcdiv($value, '100', 8), 8), 8),
            'percent_decrease' => bcmul($currentPrice, bcsub('1', bcdiv($value, '100', 8), 8), 8),
            'fixed_delta' => bcadd($currentPrice, $value, 8),
            'set_fixed' => $value,
            default => throw new InvalidArgumentException('Chế độ điều chỉnh giá không hợp lệ.'),
        };

        return Product::roundDecimalHalfUp($result, 4);
    }

    /**
     * Parse `min_qty:unit_price;min_qty:unit_price` cell into validated tier entries.
     *
     * @param  list<array{min_qty: int, unit_price: string}>  $outTiers
     */
    private function parsePriceTiersCell(string $raw, array &$outTiers): ?string
    {
        $segments = array_values(array_filter(array_map('trim', explode(';', $raw)), static fn (string $s): bool => $s !== ''));
        foreach ($segments as $segment) {
            $parts = explode(':', $segment);
            if (count($parts) !== 2) {
                return "định dạng price_tiers '{$segment}' không hợp lệ (cần min_qty:unit_price).";
            }
            $minQtyStr = trim($parts[0]);
            $priceStr = trim($parts[1]);
            if (! ctype_digit($minQtyStr) || (int) $minQtyStr < 1 || ! is_numeric($priceStr) || bccomp($priceStr, '0', 4) < 0) {
                return "bậc giá '{$segment}' có số lượng hoặc đơn giá không hợp lệ.";
            }
            $outTiers[] = [
                'min_qty' => (int) $minQtyStr,
                'unit_price' => Product::roundDecimalHalfUp($priceStr, 4),
            ];
        }

        return null;
    }
}
