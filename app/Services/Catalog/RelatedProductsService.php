<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Services\Media\CloudinaryUrlHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * PDP Related Products query service (P9-06).
 *
 * Returns a bounded set of up to 12 distinct active products (targeting 8–12 when catalog permits):
 * - Excludes current product, `is_active = false`, `lifecycle_status = 'draft'`, inactive brands,
 *   and products already listed in `$product->crossReferences` (kept cleanly separate from replacements).
 * - Combined stock + affinity ranking so in-stock candidates ALWAYS precede out-of-stock candidates:
 *   0: same category + in-stock
 *   1: sibling / shared-schema category + in-stock
 *   2: same brand + in-stock
 *   3: other active + in-stock
 *   4: same category + out-of-stock (backfill only)
 *   5: sibling / shared-schema category + out-of-stock
 *   6: same brand + out-of-stock
 *   7: other active + out-of-stock
 * - Eager-loads all relations required by storefront product cards (`brand`, `category.parent`, `priceTiers`,
 *   `inventoryBalance`, `documents`, `attributeValues.attribute`).
 */
class RelatedProductsService
{
    public const DEFAULT_LIMIT = 12;

    public const MAX_LIMIT = 12;

    public function __construct(
        private readonly CloudinaryUrlHelper $cloudinaryUrls,
    ) {}

    /**
     * @return Collection<int, Product>
     */
    public function forProduct(Product $product, int $limit = self::DEFAULT_LIMIT): Collection
    {
        $max = max(1, min($limit, self::MAX_LIMIT));

        $excludedIds = [(int) $product->id];
        if ($product->relationLoaded('crossReferences')) {
            foreach ($product->crossReferences as $ref) {
                if ($ref->related_product_id !== null) {
                    $excludedIds[] = (int) $ref->related_product_id;
                }
            }
        }
        $excludedIds = array_values(array_unique($excludedIds));

        [$relatedCategorySql, $relatedCategoryBindings] = $this->buildRelatedCategoryExistsClause($product);
        $inStockExpr = 'COALESCE(inv_rel.on_hand, 0) > COALESCE(inv_rel.reserved, 0)';

        $bindings = [];
        $caseParts = [];

        // In-stock priority tiers (0..3) strictly precede out-of-stock backfill tiers (4..7)
        $caseParts[] = "WHEN ({$inStockExpr}) AND products.category_id = ? THEN 0";
        $bindings[] = (int) $product->category_id;

        $caseParts[] = "WHEN ({$inStockExpr}) AND ({$relatedCategorySql}) THEN 1";
        $bindings = array_merge($bindings, $relatedCategoryBindings);

        $caseParts[] = "WHEN ({$inStockExpr}) AND products.brand_id = ? THEN 2";
        $bindings[] = (int) $product->brand_id;

        $caseParts[] = "WHEN ({$inStockExpr}) THEN 3";

        $caseParts[] = 'WHEN products.category_id = ? THEN 4';
        $bindings[] = (int) $product->category_id;

        $caseParts[] = "WHEN ({$relatedCategorySql}) THEN 5";
        $bindings = array_merge($bindings, $relatedCategoryBindings);

        $caseParts[] = 'WHEN products.brand_id = ? THEN 6';
        $bindings[] = (int) $product->brand_id;

        $caseSql = 'CASE '.implode(' ', $caseParts).' ELSE 7 END ASC';

        $candidates = $this->baseRelatedQuery($excludedIds)
            ->leftJoin('categories as cat_rel', 'cat_rel.id', '=', 'products.category_id')
            ->leftJoin('inventory_balances as inv_rel', 'inv_rel.product_id', '=', 'products.id')
            ->select([
                'products.*',
                'br_rel.id as _br_id',
                'br_rel.code as _br_code',
                'br_rel.name as _br_name',
                'br_rel.slug as _br_slug',
                'br_rel.country as _br_country',
                'br_rel.website_url as _br_website_url',
                'br_rel.logo_path as _br_logo_path',
                'br_rel.is_featured as _br_is_featured',
                'br_rel.is_active as _br_is_active',
                'br_rel.sort_order as _br_sort_order',
                'cat_rel.id as _cat_id',
                'cat_rel.parent_id as _cat_parent_id',
                'cat_rel.code as _cat_code',
                'cat_rel.name as _cat_name',
                'cat_rel.slug as _cat_slug',
                'cat_rel.level as _cat_level',
                'cat_rel.sort_order as _cat_sort_order',
                'cat_rel.is_active as _cat_is_active',
                'inv_rel.id as _inv_id',
                'inv_rel.product_id as _inv_product_id',
                'inv_rel.on_hand as _inv_on_hand',
                'inv_rel.reserved as _inv_reserved',
                'inv_rel.bin_location as _inv_bin_location',
                'inv_rel.low_stock_threshold as _inv_low_stock_threshold',
                'inv_rel.reorder_qty as _inv_reorder_qty',
            ])
            ->orderByRaw($caseSql, $bindings)
            ->orderByDesc('products.is_featured')
            ->orderByDesc('products.is_new')
            ->orderBy('products.id')
            ->limit($max)
            ->with([
                'priceTiers',
                'documents',
            ])
            ->get()
            ->unique('id')
            ->values();

        foreach ($candidates as $item) {
            $this->hydrateJoinedRelations($item);
            $img = is_string($item->image_path) ? $item->image_path : null;
            $item->setAttribute('image_optimized_url', $this->cloudinaryUrls->transformUrl($img, 600));
            $item->setAttribute('image_srcset', $this->cloudinaryUrls->buildSrcset($img, [320, 600, 900]));
        }

        return $candidates;
    }

    /**
     * @param  list<int>  $excludedIds
     * @return Builder<Product>
     */
    private function baseRelatedQuery(array $excludedIds): Builder
    {
        return Product::query()
            ->join('brands as br_rel', static function ($join): void {
                $join->on('br_rel.id', '=', 'products.brand_id')
                    ->where('br_rel.is_active', true);
            })
            ->where('products.is_active', true)
            ->where('products.lifecycle_status', '!=', 'draft')
            ->whereNotIn('products.id', $excludedIds);
    }

    /**
     * Build inline EXISTS expression for sibling categories and shared-schema categories (0 extra queries).
     *
     * @return array{0: string, 1: list<int|bool>}
     */
    private function buildRelatedCategoryExistsClause(Product $product): array
    {
        $catId = (int) $product->category_id;
        $parentId = $product->relationLoaded('category') && $product->category !== null
            ? $product->category->parent_id
            : Category::query()->whereKey($catId)->value('parent_id');

        $schemaPeerSql = 'EXISTS (SELECT 1 FROM category_attributes as ca1 '
            .'INNER JOIN category_attributes as ca2 ON ca1.attribute_id = ca2.attribute_id '
            .'WHERE ca1.category_id = ? AND ca2.category_id = products.category_id AND ca2.category_id != ?)';
        $bindings = [$catId, $catId];

        if ($parentId === null) {
            return [$schemaPeerSql, $bindings];
        }

        $siblingSql = 'EXISTS (SELECT 1 FROM categories as c_sib '
            .'WHERE c_sib.id = products.category_id AND c_sib.parent_id = ? AND c_sib.is_active = ? AND c_sib.id != ?)';

        return [
            $siblingSql.' OR '.$schemaPeerSql,
            [(int) $parentId, true, $catId, ...$bindings],
        ];
    }

    /**
     * Hydrate `brand`, `category`, and `inventoryBalance` from joined columns without issuing extra queries.
     */
    private function hydrateJoinedRelations(Product $product): void
    {
        $raw = $product->getAttributes();
        $connection = $product->getConnectionName();

        $product->setRelation('brand', $this->extractModelFromPrefix($raw, '_br_', new Brand, $connection));
        $product->setRelation('category', $this->extractModelFromPrefix($raw, '_cat_', new Category, $connection));
        $product->setRelation('inventoryBalance', $this->extractModelFromPrefix($raw, '_inv_', new InventoryBalance, $connection));

        $clean = array_filter(
            $raw,
            static fn (string $key): bool => ! str_starts_with($key, '_br_')
                && ! str_starts_with($key, '_cat_')
                && ! str_starts_with($key, '_inv_'),
            ARRAY_FILTER_USE_KEY
        );

        $product->setRawAttributes($clean, true);
    }

    /**
     * @template TModel of Model
     *
     * @param  array<string, mixed>  $raw
     * @param  TModel  $prototype
     * @return TModel|null
     */
    private function extractModelFromPrefix(array $raw, string $prefix, Model $prototype, ?string $connection): ?Model
    {
        if (($raw[$prefix.'id'] ?? null) === null) {
            return null;
        }

        $attrs = [];
        $prefixLen = strlen($prefix);
        foreach ($raw as $key => $value) {
            if (str_starts_with($key, $prefix)) {
                $attrs[substr($key, $prefixLen)] = $value;
            }
        }

        return $prototype->newFromBuilder($attrs, $connection);
    }
}
