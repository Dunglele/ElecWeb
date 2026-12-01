<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;

class CatalogUrl
{
    public static function categoryPath(Category $category, ?Category $parent = null): string
    {
        $resolvedParent = $parent;
        if ($resolvedParent === null && $category->parent_id !== null) {
            $resolvedParent = $category->relationLoaded('parent')
                ? $category->parent
                : $category->parent()->first();
        }

        if ($resolvedParent !== null && filled($resolvedParent->slug)) {
            return '/c/'.rawurlencode((string) $resolvedParent->slug).'/'.rawurlencode((string) $category->slug);
        }

        return '/c/'.rawurlencode((string) $category->slug);
    }

    public static function productPath(Product $product): string
    {
        $brandSlug = $product->relationLoaded('brand')
            ? ($product->brand?->slug ?? 'generic')
            : ($product->brand()->value('slug') ?? 'generic');

        return '/p/'
            .rawurlencode((string) $brandSlug)
            .'/'.rawurlencode((string) $product->mpn)
            .'/'.rawurlencode((string) $product->elecweb_sku);
    }

    public static function brandPath(Brand $brand): string
    {
        return '/brands/'.rawurlencode((string) $brand->slug);
    }

    /**
     * Build a path + query URL while removing or adjusting a filter parameter and resetting page.
     *
     * @param  array<string, mixed>  $currentQuery
     */
    public static function withoutQueryParam(
        string $basePath,
        array $currentQuery,
        string $key,
        ?string $subKey = null,
        ?string $subValue = null
    ): string {
        $params = $currentQuery;
        unset($params['page']);

        if ($subKey === null) {
            unset($params[$key]);
        } elseif ($subValue === null) {
            if (isset($params[$key]) && is_array($params[$key])) {
                unset($params[$key][$subKey]);
                if ($params[$key] === []) {
                    unset($params[$key]);
                }
            }
        } elseif (isset($params[$key][$subKey]) && is_array($params[$key][$subKey])) {
            $params[$key][$subKey] = array_values(array_filter(
                $params[$key][$subKey],
                static fn ($v): bool => (string) $v !== $subValue
            ));
            if ($params[$key][$subKey] === []) {
                unset($params[$key][$subKey]);
            }
            if ($params[$key] === []) {
                unset($params[$key]);
            }
        }

        $qs = http_build_query($params);

        return $qs !== '' ? $basePath.'?'.$qs : $basePath;
    }
}
