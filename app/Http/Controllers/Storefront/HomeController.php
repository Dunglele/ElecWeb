<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Product;
use App\Services\Catalog\CategoryTreeService;
use App\Services\Catalog\CmsReadService;
use App\Services\Catalog\SeoMetadataBuilder;
use Illuminate\Contracts\View\View;
use Throwable;

class HomeController extends Controller
{
    public function __construct(
        private readonly CategoryTreeService $categoryTree,
        private readonly SeoMetadataBuilder $seoBuilder,
        private readonly CmsReadService $cmsRead,
    ) {}

    public function index(): View
    {
        try {
            $rootCategories = $this->categoryTree->rootCategoriesWithCounts();
        } catch (Throwable) {
            $rootCategories = collect();
        }

        try {
            $featuredProducts = Product::query()
                ->where('is_active', true)
                ->where('lifecycle_status', '!=', 'draft')
                ->whereHas('brand', static fn ($b) => $b->where('brands.is_active', true))
                ->with(['brand', 'inventoryBalance', 'priceTiers', 'documents'])
                ->orderByDesc('is_featured')
                ->orderByDesc('is_new')
                ->orderByDesc('id')
                ->limit(8)
                ->get();
        } catch (Throwable) {
            $featuredProducts = collect();
        }

        try {
            $brands = Brand::query()
                ->where('is_active', true)
                ->orderByDesc('is_featured')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->limit(8)
                ->get();
        } catch (Throwable) {
            $brands = collect();
        }

        $seo = $this->seoBuilder->forHome();
        $cmsCarouselSlides = $this->cmsRead->carouselSlides(6);
        $cmsUtilityNotice = $this->cmsRead->utilityNotice();
        $cmsGuides = $this->cmsRead->publishedArticles(6);

        return view('storefront.home', [
            'rootCategories' => $rootCategories,
            'featuredProducts' => $featuredProducts,
            'brands' => $brands,
            'cmsCarouselSlides' => $cmsCarouselSlides,
            'cmsUtilityNotice' => $cmsUtilityNotice,
            'cmsGuides' => $cmsGuides,
            'seo' => $seo,
            'canonical' => $seo['canonical'],
            'jsonLd' => $seo['json_ld'],
        ]);
    }
}
