<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;

class SeoMetadataBuilder
{
    /**
     * Private route prefixes that must always carry `noindex, nofollow`.
     *
     * @var list<string>
     */
    public const PRIVATE_PREFIXES = [
        'admin',
        'account',
        'cart',
        'checkout',
        'login',
        'register',
        'forgot-password',
        'reset-password',
        'verify-email',
        'ui-kit',
    ];

    public static function isPrivatePath(string $path): bool
    {
        $normalized = ltrim(strtolower(trim($path)), '/');
        if ($normalized === '') {
            return false;
        }

        foreach (self::PRIVATE_PREFIXES as $prefix) {
            if ($normalized === $prefix || str_starts_with($normalized, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{title: string, description: string, canonical: string, noindex: bool, json_ld: list<array<string, mixed>>}
     */
    public function forHome(): array
    {
        $homeUrl = url('/');
        $searchTarget = url('/search').'?q={search_term_string}';

        return [
            'title' => 'ElecWeb HUIT — Phân phối Linh kiện Điện tử & Kỹ thuật',
            'description' => __('ui.brand.tagline'),
            'canonical' => $homeUrl,
            'noindex' => false,
            'json_ld' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'Organization',
                    'name' => 'ElecWeb HUIT',
                    'url' => $homeUrl,
                    'logo' => url('/images/elecweb-huit-logo.svg'),
                ],
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'WebSite',
                    'name' => 'ElecWeb HUIT',
                    'url' => $homeUrl,
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => [
                            '@type' => 'EntryPoint',
                            'urlTemplate' => $searchTarget,
                        ],
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array{title: string, description: string, canonical: string, noindex: bool, json_ld: list<array<string, mixed>>}
     */
    public function forCategory(Category $category, int $totalResults): array
    {
        $parent = $category->relationLoaded('parent') ? $category->parent : null;
        $canonical = url(CatalogUrl::categoryPath($category, $parent));

        $breadcrumbs = [
            ['name' => 'Trang chủ', 'url' => url('/')],
        ];
        if ($parent !== null) {
            $breadcrumbs[] = [
                'name' => (string) $parent->name,
                'url' => url(CatalogUrl::categoryPath($parent)),
            ];
        }
        $breadcrumbs[] = [
            'name' => (string) $category->name,
            'url' => $canonical,
        ];

        $title = filled($category->meta_title)
            ? (string) $category->meta_title
            : "{$category->name} | ElecWeb HUIT";
        $description = filled($category->meta_description)
            ? (string) $category->meta_description
            : (filled($category->description) ? (string) $category->description : __('ui.brand.tagline'));

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'noindex' => false,
            'json_ld' => [
                $this->buildBreadcrumbList($breadcrumbs),
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => (string) $category->name,
                    'description' => $description,
                    'url' => $canonical,
                    'numberOfItems' => $totalResults,
                ],
            ],
        ];
    }

    /**
     * @return array{title: string, description: string, canonical: string, noindex: bool, json_ld: list<array<string, mixed>>}
     */
    public function forSearch(string $query, int $totalResults, ?Brand $brand = null): array
    {
        if ($brand !== null) {
            $canonical = url(CatalogUrl::brandPath($brand));
            $title = "{$brand->name} — Linh kiện chính hãng | ElecWeb HUIT";
            $description = filled($brand->description) ? (string) $brand->description : __('ui.brand.tagline');

            return [
                'title' => $title,
                'description' => $description,
                'canonical' => $canonical,
                'noindex' => false,
                'json_ld' => [
                    $this->buildBreadcrumbList([
                        ['name' => 'Trang chủ', 'url' => url('/')],
                        ['name' => __('ui.nav.brands'), 'url' => url('/brands')],
                        ['name' => (string) $brand->name, 'url' => $canonical],
                    ]),
                    [
                        '@context' => 'https://schema.org',
                        '@type' => 'CollectionPage',
                        'name' => (string) $brand->name,
                        'description' => $description,
                        'url' => $canonical,
                        'numberOfItems' => $totalResults,
                    ],
                ],
            ];
        }

        $canonical = url('/search');
        $title = $query !== ''
            ? "Tìm kiếm \"{$query}\" | ElecWeb HUIT"
            : 'Tra cứu Linh kiện | ElecWeb HUIT';

        return [
            'title' => $title,
            'description' => __('ui.brand.tagline'),
            'canonical' => $canonical,
            'noindex' => false,
            'json_ld' => [
                $this->buildBreadcrumbList([
                    ['name' => 'Trang chủ', 'url' => url('/')],
                    ['name' => 'Tìm kiếm linh kiện', 'url' => $canonical],
                ]),
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => $title,
                    'url' => $canonical,
                    'numberOfItems' => $totalResults,
                ],
            ],
        ];
    }

    /**
     * @return array{title: string, description: string, canonical: string, noindex: bool, json_ld: list<array<string, mixed>>}
     */
    public function forProduct(Product $product, string $vatMode = 'excl'): array
    {
        $brand = $product->relationLoaded('brand') ? $product->brand : null;
        $category = $product->relationLoaded('category') ? $product->category : null;
        $parent = ($category !== null && $category->relationLoaded('parent')) ? $category->parent : null;

        $canonical = url(CatalogUrl::productPath($product));
        $moq = max(1, (int) ($product->moq ?? 1));
        $tier = $product->resolveTierPricing($moq);
        $unitPrice = $vatMode === 'incl'
            ? $product->calculatePriceWithVat($tier['unit_price'], 2)
            : Product::roundDecimalHalfUp($tier['unit_price'], 2);

        $available = (int) ($product->inventoryBalance?->available ?? 0);
        $availability = $available > 0
            ? 'https://schema.org/InStock'
            : 'https://schema.org/OutOfStock';

        $breadcrumbs = [
            ['name' => 'Trang chủ', 'url' => url('/')],
        ];
        if ($parent !== null) {
            $breadcrumbs[] = ['name' => (string) $parent->name, 'url' => url(CatalogUrl::categoryPath($parent))];
        }
        if ($category !== null) {
            $breadcrumbs[] = ['name' => (string) $category->name, 'url' => url(CatalogUrl::categoryPath($category, $parent))];
        }
        $breadcrumbs[] = ['name' => (string) $product->mpn, 'url' => $canonical];

        $title = filled($product->meta_title)
            ? (string) $product->meta_title
            : trim("{$product->mpn} ".($brand?->name ?? '')).' | ElecWeb HUIT';
        $description = filled($product->meta_description)
            ? (string) $product->meta_description
            : (filled($product->short_description) ? (string) $product->short_description : (string) $product->name);

        $productSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => (string) $product->name,
            'sku' => (string) $product->elecweb_sku,
            'mpn' => (string) $product->mpn,
            'description' => $description,
            'brand' => [
                '@type' => 'Brand',
                'name' => (string) ($brand?->name ?? 'Generic'),
            ],
            'offers' => [
                '@type' => 'Offer',
                'url' => $canonical,
                'priceCurrency' => (string) ($product->currency ?: 'VND'),
                'price' => $unitPrice,
                'availability' => $availability,
            ],
        ];

        if (filled($product->image_path)) {
            $productSchema['image'] = url((string) $product->image_path);
        }

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'noindex' => false,
            'json_ld' => [
                $this->buildBreadcrumbList($breadcrumbs),
                $productSchema,
            ],
        ];
    }

    /**
     * @return array{title: string, description: string, canonical: string, noindex: bool, json_ld: list<array<string, mixed>>}
     */
    public function forBrands(int $brandCount): array
    {
        $canonical = url('/brands');

        return [
            'title' => 'Danh sách Nhà sản xuất A–Z | ElecWeb HUIT',
            'description' => 'Danh mục nhà sản xuất linh kiện điện tử chính hãng tại ElecWeb HUIT.',
            'canonical' => $canonical,
            'noindex' => false,
            'json_ld' => [
                $this->buildBreadcrumbList([
                    ['name' => 'Trang chủ', 'url' => url('/')],
                    ['name' => __('ui.nav.brands'), 'url' => $canonical],
                ]),
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => 'Danh sách Nhà sản xuất A–Z',
                    'url' => $canonical,
                    'numberOfItems' => $brandCount,
                ],
            ],
        ];
    }

    /**
     * @param  list<array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    private function buildBreadcrumbList(array $items): array
    {
        $list = [];
        foreach ($items as $idx => $item) {
            $list[] = [
                '@type' => 'ListItem',
                'position' => $idx + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $list,
        ];
    }
}
