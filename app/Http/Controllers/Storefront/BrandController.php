<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Services\Catalog\CatalogQueryService;
use App\Services\Catalog\CatalogUrl;
use App\Services\Catalog\SeoMetadataBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BrandController extends Controller
{
    public function __construct(
        private readonly CatalogQueryService $catalogQuery,
        private readonly SeoMetadataBuilder $seoBuilder,
    ) {}

    public function index(): View
    {
        $brands = Brand::query()
            ->where('is_active', true)
            ->withCount(['products' => function ($query): void {
                $query->where('is_active', true)
                    ->where('lifecycle_status', '!=', 'draft');
            }])
            ->orderBy('name')
            ->get();

        $seo = $this->seoBuilder->forBrands($brands->count());

        return view('storefront.brands', [
            'brands' => $brands,
            'seo' => $seo,
            'canonical' => $seo['canonical'],
            'jsonLd' => $seo['json_ld'],
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $brand = Brand::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if ($brand === null) {
            abort(404);
        }

        $request->query->set('brand', (string) $brand->slug);

        $basePath = CatalogUrl::brandPath($brand);
        $result = $this->catalogQuery->search($request->query(), null, $brand, $basePath);
        $q = is_scalar($request->query('q')) ? trim((string) $request->query('q')) : '';
        $seo = $this->seoBuilder->forSearch($q, $result['products']->total(), $brand);

        return view('storefront.catalog', [
            'products' => $result['products'],
            'category' => $result['category'],
            'brands' => $result['brands'],
            'attributeFilters' => $result['attributeFilters'],
            'activeFilters' => $result['activeFilters'],
            'brand' => $brand,
            'seo' => $seo,
            'canonical' => $seo['canonical'],
            'jsonLd' => $seo['json_ld'],
        ]);
    }
}
