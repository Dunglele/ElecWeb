<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;
use Throwable;

class CategoryTreeService
{
    /**
     * Collect the given category ID plus all active descendant category IDs (cycle-safe).
     *
     * @return list<int>
     */
    public function descendantIds(Category $category): array
    {
        $rows = Category::query()
            ->where('is_active', true)
            ->get(['id', 'parent_id']);

        $childrenByParent = [];
        foreach ($rows as $row) {
            $parentKey = $row->parent_id !== null ? (int) $row->parent_id : 0;
            $childrenByParent[$parentKey][] = (int) $row->id;
        }

        return $this->collectFromMap((int) $category->id, $childrenByParent);
    }

    /**
     * Compute active product counts per category including all active descendants in 2 lightweight queries.
     *
     * @return array<int, int> map of category_id => total active products in subtree
     */
    public function subtreeProductCounts(): array
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->get(['id', 'parent_id']);

        $childrenByParent = [];
        foreach ($categories as $cat) {
            $parentKey = $cat->parent_id !== null ? (int) $cat->parent_id : 0;
            $childrenByParent[$parentKey][] = (int) $cat->id;
        }

        $activeBrandIds = Brand::query()
            ->where('is_active', true)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $directCounts = [];
        if ($activeBrandIds !== []) {
            $cursor = Product::raw(static fn ($collection) => $collection->aggregate([
                [
                    '$match' => [
                        'deleted_at' => null,
                        'is_active' => true,
                        'lifecycle_status' => ['$ne' => 'draft'],
                        'brand_id' => ['$in' => $activeBrandIds],
                    ],
                ],
                [
                    '$group' => [
                        '_id' => '$category_id',
                        'aggregate' => ['$sum' => 1],
                    ],
                ],
            ]));

            foreach ($cursor as $row) {
                $catId = (int) ($row['_id'] ?? 0);
                if ($catId > 0) {
                    $directCounts[$catId] = (int) ($row['aggregate'] ?? 0);
                }
            }
        }

        $totals = [];
        foreach ($categories as $cat) {
            $ids = $this->collectFromMap((int) $cat->id, $childrenByParent);
            $sum = 0;
            foreach ($ids as $id) {
                $sum += $directCounts[$id] ?? 0;
            }
            $totals[(int) $cat->id] = $sum;
        }

        return $totals;
    }

    /**
     * Load active root categories with active children and accurate subtree `products_count`.
     *
     * @return Collection<int, Category>
     */
    public function rootCategoriesWithCounts(): Collection
    {
        $roots = Category::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->with(['children' => function ($query): void {
                $query->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name');
            }])
            ->get();

        $counts = $this->subtreeProductCounts();

        foreach ($roots as $root) {
            $root->setAttribute('products_count', $counts[(int) $root->id] ?? 0);
            foreach ($root->children as $child) {
                $child->setAttribute('products_count', $counts[(int) $child->id] ?? 0);
            }
        }

        return $roots;
    }

    /**
     * Build plain-array header navigation categories (never Eloquent models) so Header never collides with views.
     *
     * @return list<array{slug: string, name: string, url: string, children: list<array{slug: string, name: string, url: string}>}>
     */
    public function headerNavCategories(): array
    {
        try {
            $roots = Category::query()
                ->whereNull('parent_id')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->with(['children' => function ($query): void {
                    $query->where('is_active', true)
                        ->orderBy('sort_order')
                        ->orderBy('name');
                }])
                ->get(['id', 'parent_id', 'name', 'slug', 'sort_order']);
        } catch (Throwable) {
            return [];
        }

        $nav = [];
        foreach ($roots as $root) {
            $children = [];
            foreach ($root->children as $child) {
                $children[] = [
                    'slug' => (string) $child->slug,
                    'name' => (string) $child->name,
                    'url' => CatalogUrl::categoryPath($child, $root),
                ];
            }

            $nav[] = [
                'slug' => (string) $root->slug,
                'name' => (string) $root->name,
                'url' => CatalogUrl::categoryPath($root),
                'children' => $children,
            ];
        }

        return $nav;
    }

    /**
     * @param  array<int, list<int>>  $childrenByParent
     * @return list<int>
     */
    private function collectFromMap(int $rootId, array $childrenByParent): array
    {
        $result = [];
        $visited = [];
        $queue = [$rootId];

        while ($queue !== []) {
            $current = array_shift($queue);
            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;
            $result[] = $current;

            foreach ($childrenByParent[$current] ?? [] as $childId) {
                if (! isset($visited[$childId])) {
                    $queue[] = $childId;
                }
            }
        }

        return $result;
    }
}
