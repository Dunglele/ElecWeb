<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Catalog\RelatedProductsService;
use App\Services\Catalog\SeoMetadataBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(
        private readonly SeoMetadataBuilder $seoBuilder,
        private readonly RelatedProductsService $relatedProducts,
    ) {}

    public function show(Request $request, string $brand, string $mpn, string $sku): View
    {
        $product = Product::query()
            ->where('elecweb_sku', $sku)
            ->where('is_active', true)
            ->where('lifecycle_status', '!=', 'draft')
            ->with([
                'brand',
                'category.parent',
                'priceTiers',
                'attributeValues.attribute',
                'inventoryBalance',
                'documents',
                'crossReferences.relatedProduct.brand',
            ])
            ->first();

        if ($product === null || $product->brand === null || ! $product->brand->is_active) {
            abort(404);
        }

        $decodedMpn = rawurldecode($mpn);

        // Enforce strict canonical triple validation: (brand.slug, product.mpn, product.elecweb_sku)
        if (
            $brand !== (string) $product->brand->slug
            || $decodedMpn !== (string) $product->mpn
            || $sku !== (string) $product->elecweb_sku
        ) {
            abort(404);
        }

        $vatMode = (string) $request->attributes->get('storefront_vat_mode', 'excl');
        $pricingSummary = $product->calculateLinePricing(max(1, (int) ($product->moq ?? 1)));
        $seo = $this->seoBuilder->forProduct($product, $vatMode);
        $relatedProducts = $this->relatedProducts->forProduct($product);

        return view('storefront.product', [
            'product' => $product,
            'pricingSummary' => $pricingSummary,
            'relatedProducts' => $relatedProducts,
            'seo' => $seo,
            'canonical' => $seo['canonical'],
            'jsonLd' => $seo['json_ld'],
        ]);
    }
}
