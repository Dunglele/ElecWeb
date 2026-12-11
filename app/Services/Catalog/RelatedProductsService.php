<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryAttribute;
use App\Models\Product;
use App\Services\Media\CloudinaryUrlHelper;
use Illuminate\Support\Collection;

/**
 * PDP Related Products query service (P9-06, MongoDB-native).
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
 * - Eager-loads all relations required by storefront product cards.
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

        $activeBrandIds = Brand::query()
            ->where('is_active', true)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($activeBrandIds === []) {
            return collect();
        }

        $relatedCategorySet = array_flip($this->resolveRelatedCategoryIds($product));
        $targetCategoryId = (int) $product->category_id;
        $targetBrandId = (int) $product->brand_id;

        $candidates = Product::query()
            ->where('is_active', true)
            ->where('lifecycle_status', '!=', 'draft')
            ->whereIn('brand_id', $activeBrandIds)
            ->whereNotIn('id', $excludedIds)
            ->with([
                'brand',
                'category',
                'inventoryBalance',
                'priceTiers',
                'documents',
            ])
            ->get()
            ->unique('id')
            ->sort(static function (Product $a, Product $b) use ($targetCategoryId, $targetBrandId, $relatedCategorySet): int {
                $tierOf = static function (Product $p) use ($targetCategoryId, $targetBrandId, $relatedCategorySet): int {
                    $inv = $p->inventoryBalance;
                    $inStock = $inv !== null && ((int) $inv->on_hand > (int) $inv->reserved);
                    $catId = (int) $p->category_id;
                    $brandId = (int) $p->brand_id;

                    $affinity = 3;
                    if ($catId === $targetCategoryId) {
                        $affinity = 0;
                    } elseif (isset($relatedCategorySet[$catId])) {
                        $affinity = 1;
                    } elseif ($brandId === $targetBrandId) {
                        $affinity = 2;
                    }

                    return $inStock ? $affinity : ($affinity + 4);
                };

                $tierCmp = $tierOf($a) <=> $tierOf($b);
                if ($tierCmp !== 0) {
                    return $tierCmp;
                }

                $featCmp = ((int) (bool) $b->is_featured) <=> ((int) (bool) $a->is_featured);
                if ($featCmp !== 0) {
                    return $featCmp;
                }

                $newCmp = ((int) (bool) $b->is_new) <=> ((int) (bool) $a->is_new);
                if ($newCmp !== 0) {
                    return $newCmp;
                }

                return ((int) $a->id) <=> ((int) $b->id);
            })
            ->take($max)
            ->values();

        foreach ($candidates as $item) {
            $img = is_string($item->image_path) ? $item->image_path : null;
            $item->setAttribute('image_optimized_url', $this->cloudinaryUrls->transformUrl($img, 600));
            $item->setAttribute('image_srcset', $this->cloudinaryUrls->buildSrcset($img, [320, 600, 900]));
        }

        return $candidates;
    }

    /**
     * Resolve sibling category IDs and shared-schema category IDs via MongoDB queries.
     *
     * @return list<int>
     */
    private function resolveRelatedCategoryIds(Product $product): array
    {
        $catId = (int) $product->category_id;
        $relatedIds = [];

        $parentId = $product->relationLoaded('category') && $product->category !== null
            ? $product->category->parent_id
            : Category::query()->whereKey($catId)->value('parent_id');

        if ($parentId !== null) {
            $siblingIds = Category::query()
                ->where('parent_id', (int) $parentId)
                ->where('is_active', true)
                ->where('id', '!=', $catId)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $relatedIds = array_merge($relatedIds, $siblingIds);
        }

        $attrIds = CategoryAttribute::query()
            ->where('category_id', $catId)
            ->pluck('attribute_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($attrIds !== []) {
            $sharedSchemaIds = CategoryAttribute::query()
                ->whereIn('attribute_id', $attrIds)
                ->where('category_id', '!=', $catId)
                ->pluck('category_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $relatedIds = array_merge($relatedIds, $sharedSchemaIds);
        }

        return array_values(array_unique($relatedIds));
    }
}
