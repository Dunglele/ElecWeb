<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Product;
use App\Services\Catalog\CategoryTreeService;
use App\Services\Catalog\SeoMetadataBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Schema;

class HomeController extends Controller
{
    public function __construct(
        private readonly CategoryTreeService $categoryTree,
        private readonly SeoMetadataBuilder $seoBuilder,
    ) {}

    public function index(): View
    {
        $rootCategories = Schema::hasTable('categories')
            ? $this->categoryTree->rootCategoriesWithCounts()
            : collect();

        $featuredProducts = Schema::hasTable('products')
            ? Product::query()
                ->where('is_active', true)
                ->where('lifecycle_status', '!=', 'draft')
                ->whereHas('brand', static fn ($b) => $b->where('brands.is_active', true))
                ->with(['brand', 'inventoryBalance', 'priceTiers', 'documents'])
                ->orderByDesc('is_featured')
                ->orderByDesc('is_new')
                ->orderByDesc('id')
                ->limit(8)
                ->get()
            : collect();

        $brands = Schema::hasTable('brands')
            ? Brand::query()
                ->where('is_active', true)
                ->orderByDesc('is_featured')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->limit(8)
                ->get()
            : collect();

        $seo = $this->seoBuilder->forHome();

        return view('storefront.home', [
            'rootCategories' => $rootCategories,
            'featuredProducts' => $featuredProducts,
            'brands' => $brands,
            'seo' => $seo,
            'canonical' => $seo['canonical'],
            'jsonLd' => $seo['json_ld'],
        ]);
    }
}
