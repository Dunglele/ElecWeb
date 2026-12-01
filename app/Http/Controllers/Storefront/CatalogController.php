<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\Catalog\CatalogQueryService;
use App\Services\Catalog\CatalogUrl;
use App\Services\Catalog\SeoMetadataBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function __construct(
        private readonly CatalogQueryService $catalogQuery,
        private readonly SeoMetadataBuilder $seoBuilder,
    ) {}

    public function search(Request $request): View
    {
        $result = $this->catalogQuery->search($request->query(), null, null, '/search');
        $q = is_scalar($request->query('q')) ? trim((string) $request->query('q')) : '';
        $seo = $this->seoBuilder->forSearch($q, $result['products']->total());

        return view('storefront.catalog', [
            'products' => $result['products'],
            'category' => $result['category'],
            'brands' => $result['brands'],
            'attributeFilters' => $result['attributeFilters'],
            'activeFilters' => $result['activeFilters'],
            'seo' => $seo,
            'canonical' => $seo['canonical'],
            'jsonLd' => $seo['json_ld'],
        ]);
    }

    public function category(Request $request, string $parent, ?string $child = null): View|RedirectResponse
    {
        $parentCategory = Category::query()
            ->where('slug', $parent)
            ->where('is_active', true)
            ->with(['parent', 'children' => function ($query): void {
                $query->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name');
            }])
            ->first();

        if ($parentCategory === null) {
            abort(404);
        }

        if ($child !== null) {
            $activeCategory = Category::query()
                ->where('slug', $child)
                ->where('parent_id', $parentCategory->id)
                ->where('is_active', true)
                ->with(['parent', 'children' => function ($query): void {
                    $query->where('is_active', true)
                        ->orderBy('sort_order')
                        ->orderBy('name');
                }])
                ->first();

            if ($activeCategory === null) {
                abort(404);
            }
        } else {
            // If someone hits /c/{child-slug} directly, redirect 301 to canonical /c/{parent}/{child}
            if ($parentCategory->parent_id !== null) {
                $realParent = $parentCategory->parent;
                if ($realParent === null || ! $realParent->is_active) {
                    abort(404);
                }

                $canonicalPath = CatalogUrl::categoryPath($parentCategory, $realParent);
                $qs = $request->getQueryString();

                return redirect($qs ? $canonicalPath.'?'.$qs : $canonicalPath, 301);
            }

            $activeCategory = $parentCategory;
        }

        $basePath = CatalogUrl::categoryPath(
            $activeCategory,
            $activeCategory->relationLoaded('parent') ? $activeCategory->parent : null
        );

        $result = $this->catalogQuery->search($request->query(), $activeCategory, null, $basePath);
        $seo = $this->seoBuilder->forCategory($activeCategory, $result['products']->total());

        return view('storefront.catalog', [
            'products' => $result['products'],
            'category' => $activeCategory,
            'brands' => $result['brands'],
            'attributeFilters' => $result['attributeFilters'],
            'activeFilters' => $result['activeFilters'],
            'seo' => $seo,
            'canonical' => $seo['canonical'],
            'jsonLd' => $seo['json_ld'],
        ]);
    }
}
