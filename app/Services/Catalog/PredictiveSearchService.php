<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

class PredictiveSearchService
{
    public function __construct(
        private readonly CategoryTreeService $categoryTree,
        private readonly PricingFormatter $pricingFormatter,
        private readonly CatalogQueryService $catalogQuery,
    ) {}

    /**
     * Build predictive search payload matching phase-2-ui.md JSON contract:
     * parts[{mpn, brand, description, price_display, stock_text, url}],
     * categories[{name, count, url}],
     * brands[{name, url}].
     *
     * @return array{
     *   parts: list<array{mpn: string, brand: string, description: string, price_display: string, stock_text: string, url: string}>,
     *   categories: list<array{name: string, count: int, url: string}>,
     *   brands: list<array{name: string, url: string}>
     * }
     */
    public function suggest(string $rawQuery, ?string $categorySlug = null, string $vatMode = 'excl'): array
    {
        $query = trim(mb_substr($rawQuery, 0, 120));
        if ($query === '') {
            return [
                'parts' => [],
                'categories' => [],
                'brands' => [],
            ];
        }

        $escaped = CatalogQueryService::escapeLike($query);
        $like = "%{$escaped}%";
        $normalized = Product::normalizeMpn($query);
        $normalizedPrefix = $normalized !== '' ? CatalogQueryService::escapeLike($normalized).'%' : null;
        $normalizedLike = $normalized !== '' ? '%'.CatalogQueryService::escapeLike($normalized).'%' : null;

        // Optional category scoping (active category + descendants)
        $scopedCategoryIds = null;
        $cleanCatSlug = $categorySlug !== null ? trim($categorySlug) : '';
        if ($cleanCatSlug !== '') {
            $cat = Category::query()
                ->where('slug', $cleanCatSlug)
                ->where('is_active', true)
                ->first();
            if ($cat !== null) {
                $scopedCategoryIds = $this->categoryTree->descendantIds($cat);
            }
        }

        // 1. Parts (max 6, prioritize exact/prefix normalized MPN matches, zero N+1)
        $partsQuery = $this->catalogQuery->baseActiveProductQuery()
            ->with(['brand', 'inventoryBalance', 'priceTiers']);

        if ($scopedCategoryIds !== null) {
            $partsQuery->whereIn('products.category_id', $scopedCategoryIds);
        }

        $partsQuery->where(function (Builder $w) use ($like, $normalizedLike): void {
            if ($normalizedLike !== null) {
                $w->where('products.mpn_normalized', 'like', $normalizedLike)
                    ->orWhere('products.mpn', 'like', $like);
            } else {
                $w->where('products.mpn', 'like', $like);
            }
            $w->orWhere('products.elecweb_sku', 'like', $like)
                ->orWhere('products.name', 'like', $like)
                ->orWhere('products.short_description', 'like', $like);
        });

        if ($normalizedPrefix !== null) {
            $partsQuery->orderByRaw(
                'CASE WHEN products.mpn_normalized = ? THEN 0 WHEN products.mpn_normalized LIKE ? THEN 1 ELSE 2 END ASC',
                [$normalized, $normalizedPrefix]
            );
        }

        $parts = $partsQuery
            ->orderByDesc('products.is_featured')
            ->orderBy('products.mpn')
            ->limit(6)
            ->get()
            ->map(function (Product $product) use ($vatMode): array {
                return [
                    'mpn' => (string) $product->mpn,
                    'brand' => (string) ($product->brand?->name ?? ''),
                    'description' => (string) ($product->short_description ?: $product->name),
                    'price_display' => $this->pricingFormatter->formatStartingPrice($product, $vatMode),
                    'stock_text' => $this->pricingFormatter->formatStockText($product),
                    'url' => CatalogUrl::productPath($product),
                ];
            })
            ->values()
            ->all();

        // 2. Categories (max 4, with accurate descendant active product counts)
        $matchedCategories = Category::query()
            ->where('is_active', true)
            ->with('parent')
            ->where(function (Builder $w) use ($like): void {
                $w->where('name', 'like', $like)
                    ->orWhere('slug', 'like', $like)
                    ->orWhere('code', 'like', $like);
            })
            ->orderBy('level')
            ->orderBy('sort_order')
            ->limit(4)
            ->get();

        $subtreeCounts = $matchedCategories->isNotEmpty()
            ? $this->categoryTree->subtreeProductCounts()
            : [];

        $categories = $matchedCategories
            ->map(static function (Category $category) use ($subtreeCounts): array {
                return [
                    'name' => (string) $category->name,
                    'count' => $subtreeCounts[(int) $category->id] ?? 0,
                    'url' => CatalogUrl::categoryPath($category, $category->parent),
                ];
            })
            ->values()
            ->all();

        // 3. Brands (max 4)
        $brands = Brand::query()
            ->where('is_active', true)
            ->where(function (Builder $w) use ($like): void {
                $w->where('name', 'like', $like)
                    ->orWhere('slug', 'like', $like)
                    ->orWhere('code', 'like', $like);
            })
            ->orderByDesc('is_featured')
            ->orderBy('name')
            ->limit(4)
            ->get()
            ->map(static function (Brand $brand): array {
                return [
                    'name' => (string) $brand->name,
                    'url' => CatalogUrl::brandPath($brand),
                ];
            })
            ->values()
            ->all();

        return [
            'parts' => $parts,
            'categories' => $categories,
            'brands' => $brands,
        ];
    }
}
