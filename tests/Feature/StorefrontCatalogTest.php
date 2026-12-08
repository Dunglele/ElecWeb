<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\CatalogUrl;
use App\Services\Catalog\SeoMetadataBuilder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StorefrontCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_homepage_renders_with_root_categories_descendant_counts_featured_products_and_plain_nav_array(): void
    {
        DB::enableQueryLog();
        $response = $this->get('/');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk();
        $response->assertViewIs('storefront.home');
        $response->assertViewHas('rootCategories', function (Collection $roots): bool {
            if ($roots->count() !== 8) {
                return false;
            }
            foreach ($roots as $root) {
                if (! $root->relationLoaded('children') || (int) $root->products_count <= 0) {
                    return false;
                }
            }

            return true;
        });
        $response->assertViewHas('featuredProducts', function (Collection $products): bool {
            if ($products->isEmpty()) {
                return false;
            }
            $first = $products->first();

            return $first->relationLoaded('brand')
                && $first->relationLoaded('inventoryBalance')
                && $first->relationLoaded('priceTiers')
                && $first->relationLoaded('documents');
        });
        $response->assertViewHas('brands', fn (Collection $brands): bool => $brands->count() === 8);

        // Verify storefront header endpoints & plain-array nav categories rendered without model collision
        $response->assertSee('data-search-endpoint="/api/search/suggest"', false);
        $response->assertSee('data-prefs-endpoint="/preferences"', false);
        $response->assertSee('/c/semiconductors-mcu/microcontrollers', false);

        // Reasonable query count (no N+1 explosion across 8 categories + 8 products + 8 brands)
        $this->assertLessThan(20, count($queries));
    }

    public function test_predictive_search_returns_phase_2_json_contract_with_partial_mpn_category_scope_and_vat_sync(): void
    {
        // Partial normalized MPN with dash inserted
        $response = $this->getJson('/api/search/suggest?q=stm32-f407');

        $response->assertOk()
            ->assertJsonStructure([
                'parts' => [
                    '*' => ['mpn', 'brand', 'description', 'price_display', 'stock_text', 'url'],
                ],
                'categories',
                'brands',
            ]);

        $parts = $response->json('parts');
        $this->assertNotEmpty($parts);
        $this->assertSame('STM32F407VGT6', $parts[0]['mpn']);
        $this->assertSame('STMicroelectronics', $parts[0]['brand']);
        $this->assertSame('165.000 ₫', $parts[0]['price_display']);
        $this->assertSame('/p/stmicroelectronics/STM32F407VGT6/EW-MCU-STM32F407VGT6', $parts[0]['url']);

        // VAT incl unencrypted cookie (matching JS search.js credentials:'same-origin' & EncryptCookies except) updates price_display (165,000 * 1.10 = 181,500 ₫)
        $inclResponse = $this->withCredentials()
            ->withUnencryptedCookie('elecweb_vat', 'incl')
            ->getJson('/api/search/suggest?q=STM32F407VGT6');
        $inclResponse->assertOk();
        $this->assertSame('181.500 ₫', $inclResponse->json('parts.0.price_display'));

        // Category scoping restricts parts to descendants of chosen category
        $scopedOut = $this->getJson('/api/search/suggest?q=STM32F407&category=passive-components');
        $scopedOut->assertOk();
        $this->assertSame([], $scopedOut->json('parts'));

        $scopedIn = $this->getJson('/api/search/suggest?q=STM32F407&category=semiconductors-mcu');
        $scopedIn->assertOk();
        $this->assertCount(1, $scopedIn->json('parts'));

        // Matching categories and brands follow exact contract keys
        $brandAndCat = $this->getJson('/api/search/suggest?q=murata');
        $brandAndCat->assertOk();
        $this->assertSame('Murata Electronics', $brandAndCat->json('brands.0.name'));
        $this->assertSame('/brands/murata', $brandAndCat->json('brands.0.url'));

        $catQuery = $this->getJson('/api/search/suggest?q=Bán dẫn');
        $catQuery->assertOk();
        $this->assertNotEmpty($catQuery->json('categories'));
        $this->assertSame('/c/semiconductors-mcu', $catQuery->json('categories.0.url'));
        $this->assertSame(4, $catQuery->json('categories.0.count'));

        // Empty query returns empty arrays safely
        $this->getJson('/api/search/suggest?q=%20%20%20')
            ->assertOk()
            ->assertExactJson(['parts' => [], 'categories' => [], 'brands' => []]);
    }

    public function test_category_parent_filters_all_descendants_and_rejects_mismatched_child(): void
    {
        // Parent category must include products from both resistors and capacitors
        $parentResponse = $this->get('/c/passive-components');
        $parentResponse->assertOk();
        $parentResponse->assertViewIs('storefront.catalog');

        /** @var LengthAwarePaginator $parentProducts */
        $parentProducts = $parentResponse->viewData('products');
        $this->assertSame(4, $parentProducts->total());

        // Child category filters only its own products
        $childResponse = $this->get('/c/passive-components/capacitors');
        $childResponse->assertOk();

        /** @var LengthAwarePaginator $childProducts */
        $childProducts = $childResponse->viewData('products');
        $this->assertSame(2, $childProducts->total());

        // Mismatched parent/child returns 404
        $this->get('/c/passive-components/microcontrollers')->assertNotFound();

        // Unknown category returns 404
        $this->get('/c/does-not-exist')->assertNotFound();

        // Direct child slug redirects 301 to canonical /c/{parent}/{child} preserving query string
        $this->get('/c/capacitors?sort=capacitance')
            ->assertRedirect('/c/passive-components/capacitors?sort=capacitance')
            ->assertStatus(301);
    }

    public function test_parametric_filtering_combines_three_numeric_filters_enum_attrs_toggles_and_chips(): void
    {
        // Reserve all stock on IRLZ44NPBF so on_hand=310, reserved=310 => available=0
        $mosfet = Product::where('elecweb_sku', 'EW-MOS-IRLZ44NPBF')->firstOrFail();
        $mosfet->inventoryBalance()->update(['reserved' => $mosfet->inventoryBalance->on_hand]);

        // Combine >= 3 numeric normalized filters + enum attr + rohs + stock
        $query = http_build_query([
            'min' => [
                'supply_voltage' => '5',
                'current_rating' => '2',
                'operating_temp_max' => '70',
            ],
            'max' => [
                'supply_voltage' => '60',
            ],
            'attrs' => [
                'mounting_type' => ['Through Hole'],
            ],
            'rohs' => '1',
            'stock' => '1',
        ]);

        $response = $this->get('/search?'.$query);
        $response->assertOk();

        /** @var LengthAwarePaginator $products */
        $products = $response->viewData('products');
        $skus = collect($products->items())->pluck('elecweb_sku')->all();

        // G5LE-14-DC5 (5V, 10A, 85C, Through Hole) and G3MB-202P-DC5 (5V, 2A, 80C, Through Hole) match;
        // IRLZ44NPBF (55V, 47A, 175C, Through Hole) MUST be excluded because available = on_hand - reserved = 0!
        $this->assertContains('EW-RLY-G5LE-14-DC5', $skus);
        $this->assertContains('EW-RLY-G3MB-202P-DC5', $skus);
        $this->assertNotContains('EW-MOS-IRLZ44NPBF', $skus);

        // Verify chips & remove_url preserve sibling filters while removing only the target filter
        $activeFilters = $response->viewData('activeFilters');
        $this->assertGreaterThanOrEqual(6, count($activeFilters));
        $stockChip = collect($activeFilters)->first(fn (array $c): bool => str_contains($c['label'], 'còn hàng'));
        $this->assertNotNull($stockChip);
        $this->assertStringNotContainsString('stock=1', $stockChip['remove_url']);
        $this->assertStringContainsString('rohs=1', $stockChip['remove_url']);

        // Packaging filter supports both UI display label ('Cut Tape') and canonical enum ('cut_tape')
        $packLabel = $this->get('/search?packaging='.rawurlencode('Cut Tape'));
        $packEnum = $this->get('/search?packaging=cut_tape');
        $packLabel->assertOk();
        $packEnum->assertOk();
        $this->assertSame(
            $packLabel->viewData('products')->total(),
            $packEnum->viewData('products')->total()
        );
        $this->assertGreaterThan(0, $packEnum->viewData('products')->total());

        // New products quick filter
        $newResp = $this->get('/search?is_new=1');
        $newResp->assertOk();
        $newItems = collect($newResp->viewData('products')->items());
        $this->assertNotEmpty($newItems);
        $this->assertTrue($newItems->every(fn (Product $p): bool => $p->is_new));
    }

    public function test_numeric_attribute_sorting_orders_100nf_before_10uf_and_supports_standard_sorts(): void
    {
        // Numeric attribute ascending: 100 nF (1e-7 F) MUST come before 10 µF (1e-5 F)
        $ascResp = $this->get('/c/passive-components/capacitors?sort=capacitance');
        $ascResp->assertOk();
        $ascMpns = collect($ascResp->viewData('products')->items())->pluck('mpn')->all();
        $this->assertSame(['GRM188R71H104KA93D', 'GRM21BR61E106KA73L'], $ascMpns);

        // Numeric attribute descending: 10 µF MUST come before 100 nF
        $descResp = $this->get('/c/passive-components/capacitors?sort=capacitance_desc');
        $descResp->assertOk();
        $descMpns = collect($descResp->viewData('products')->items())->pluck('mpn')->all();
        $this->assertSame(['GRM21BR61E106KA73L', 'GRM188R71H104KA93D'], $descMpns);

        // Standard price_asc & price_desc sorts
        $priceAsc = $this->get('/c/passive-components?sort=price_asc');
        $priceAsc->assertOk();
        $ascPrices = collect($priceAsc->viewData('products')->items())->pluck('base_price')->map(fn ($p): float => (float) $p)->all();
        $sortedAsc = $ascPrices;
        sort($sortedAsc);
        $this->assertSame($sortedAsc, $ascPrices);

        $priceDesc = $this->get('/c/passive-components?sort=price_desc');
        $priceDesc->assertOk();
        $descPrices = collect($priceDesc->viewData('products')->items())->pluck('base_price')->map(fn ($p): float => (float) $p)->all();
        $sortedDesc = $descPrices;
        rsort($sortedDesc);
        $this->assertSame($sortedDesc, $descPrices);

        // MPN alphabetical sort
        $mpnResp = $this->get('/c/passive-components?sort=mpn');
        $mpnResp->assertOk();
        $mpns = collect($mpnResp->viewData('products')->items())->pluck('mpn')->all();
        $sortedMpns = $mpns;
        sort($sortedMpns);
        $this->assertSame($sortedMpns, $mpns);
    }

    public function test_pagination_whitelists_25_50_100_and_preserves_query_string(): void
    {
        $r25 = $this->get('/search?rohs=1&sort=mpn&page_size=25');
        $r25->assertOk();
        /** @var LengthAwarePaginator $p25 */
        $p25 = $r25->viewData('products');
        $this->assertSame(25, $p25->perPage());
        $this->assertStringContainsString('rohs=1', $p25->url(2));
        $this->assertStringContainsString('sort=mpn', $p25->url(2));
        $this->assertStringContainsString('page_size=25', $p25->url(2));

        $r50 = $this->get('/search?page_size=50');
        $r50->assertOk();
        $this->assertSame(50, $r50->viewData('products')->perPage());

        $r100 = $this->get('/search?page_size=100');
        $r100->assertOk();
        $this->assertSame(100, $r100->viewData('products')->perPage());

        // Invalid page_size falls back to 25
        $rInvalid = $this->get('/search?page_size=999');
        $rInvalid->assertOk();
        $this->assertSame(25, $rInvalid->viewData('products')->perPage());
    }

    public function test_invalid_filters_and_sql_injection_payloads_are_safely_ignored(): void
    {
        $initialCount = Product::count();

        $maliciousQuery = http_build_query([
            'q' => "'; DROP TABLE products; -- %_\\",
            'sort' => 'base_price; DROP TABLE products; --',
            'brand' => "unknown' OR '1'='1",
            'packaging' => 'invalid_packaging_type',
            'page_size' => '-50',
            'attrs' => [
                'nonexistent_attr; DROP TABLE products' => ['foo'],
                'package_case' => [''],
            ],
            'min' => [
                'supply_voltage' => 'not-a-number',
                'package_case' => '10', // string attribute cannot be used as numeric range
                'unknown_numeric' => '5',
            ],
            'max' => [
                'current_rating' => 'INF',
            ],
        ]);

        $response = $this->get('/search?'.$maliciousQuery);
        $response->assertOk();

        // Database untouched
        $this->assertSame($initialCount, Product::count());

        // Invalid brand/packaging/attrs/min/max must NOT leak into active filter chips
        $chips = $response->viewData('activeFilters');
        $labels = collect($chips)->pluck('label')->implode(' | ');
        $this->assertStringNotContainsString('unknown', $labels);
        $this->assertStringNotContainsString('invalid_packaging_type', $labels);
        $this->assertStringNotContainsString('not-a-number', $labels);
        $this->assertStringNotContainsString('nonexistent_attr', $labels);
    }

    public function test_product_detail_validates_canonical_triple_handles_slash_mpn_and_returns_404_on_mismatch(): void
    {
        // Standard MPN PDP
        $product = Product::with('brand')->where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $canonicalPath = CatalogUrl::productPath($product);
        $this->assertSame('/p/stmicroelectronics/STM32F407VGT6/EW-MCU-STM32F407VGT6', $canonicalPath);

        $resp = $this->get($canonicalPath);
        $resp->assertOk();
        $resp->assertViewIs('storefront.product');
        $resp->assertViewHas('product', function (Product $p): bool {
            return $p->relationLoaded('brand')
                && $p->relationLoaded('category')
                && $p->relationLoaded('priceTiers')
                && $p->relationLoaded('attributeValues')
                && $p->relationLoaded('inventoryBalance')
                && $p->relationLoaded('documents')
                && $p->relationLoaded('crossReferences');
        });
        $resp->assertSee('STM32F407VGT6');
        $resp->assertSee('EW-MCU-STM32F407VGT6');

        $pricingSummary = $resp->viewData('pricingSummary');
        $this->assertSame('165000.0000', $pricingSummary['unit_price_excl_vat']);
        $this->assertSame('181500.0000', $pricingSummary['unit_price_incl_vat']);

        // MPN containing slash character '/' (LM2596S-5.0/NOPB) encoded via rawurlencode works with consistent canonical
        $slashProduct = Product::with('brand')->where('elecweb_sku', 'EW-IC-LM2596S-5.0')->firstOrFail();
        $slashPath = CatalogUrl::productPath($slashProduct);
        $this->assertSame('/p/texas-instruments/LM2596S-5.0%2FNOPB/EW-IC-LM2596S-5.0', $slashPath);

        $slashResp = $this->get($slashPath);
        $slashResp->assertOk();
        $slashResp->assertSee('LM2596S-5.0/NOPB');
        $this->assertSame(url($slashPath), $slashResp->viewData('canonical'));

        // Canonical triple mismatches MUST return 404
        $this->get('/p/vishay/STM32F407VGT6/EW-MCU-STM32F407VGT6')->assertNotFound(); // wrong brand
        $this->get('/p/stmicroelectronics/STM32F103C8T6/EW-MCU-STM32F407VGT6')->assertNotFound(); // wrong MPN
        $this->get('/p/stmicroelectronics/STM32F407VGT6/EW-WRONG-SKU')->assertNotFound(); // wrong SKU
        $this->get('/p/texas-instruments/LM2596S-5.0/EW-IC-LM2596S-5.0')->assertNotFound(); // truncated MPN

        // Inactive / draft product returns 404
        $product->update(['is_active' => false]);
        $this->get($canonicalPath)->assertNotFound();
    }

    public function test_brands_directory_and_brand_catalog_routes_work_and_404_on_unknown(): void
    {
        $indexResp = $this->get('/brands');
        $indexResp->assertOk();
        $indexResp->assertViewIs('storefront.brands');
        $indexResp->assertViewHas('brands', function (Collection $brands): bool {
            return $brands->count() === 8
                && $brands->every(fn (Brand $b): bool => (int) $b->products_count > 0);
        });

        $brandResp = $this->get('/brands/stmicroelectronics');
        $brandResp->assertOk();
        $brandResp->assertViewIs('storefront.catalog');
        /** @var LengthAwarePaginator $stProducts */
        $stProducts = $brandResp->viewData('products');
        $this->assertGreaterThan(0, $stProducts->total());
        $this->assertTrue(
            collect($stProducts->items())->every(fn (Product $p): bool => $p->brand->slug === 'stmicroelectronics')
        );
        $this->assertSame(url('/brands/stmicroelectronics'), $brandResp->viewData('canonical'));

        $this->get('/brands/nonexistent-brand')->assertNotFound();
    }

    public function test_preferences_endpoint_and_middleware_enforce_whitelist_and_persist_cookie_and_session(): void
    {
        // Valid JSON update
        $resp = $this->postJson('/preferences', [
            'locale' => 'en',
            'vat_mode' => 'incl',
        ]);

        $resp->assertOk()
            ->assertExactJson([
                'locale' => 'en',
                'vat_mode' => 'incl',
                'currency' => 'VND',
            ])
            ->assertPlainCookie('elecweb_locale', 'en')
            ->assertPlainCookie('elecweb_vat', 'incl')
            ->assertSessionHas('storefront.locale', 'en')
            ->assertSessionHas('storefront.vat_mode', 'incl');

        // Subsequent page render picks up session/cookie preferences BEFORE rendering HTML
        $homeResp = $this->get('/');
        $homeResp->assertOk();
        $homeResp->assertSee('<html lang="en" data-vat-mode="incl">', false);

        // Invalid preferences rejected with 422 without corrupting stored values
        $this->postJson('/preferences', ['locale' => 'fr'])->assertStatus(422);
        $this->postJson('/preferences', ['vat_mode' => 'exempt'])->assertStatus(422);
        $this->postJson('/preferences', ['currency' => 'GBP'])->assertStatus(422);
        $this->postJson('/preferences', [])->assertStatus(422);

        $this->assertSame('en', session('storefront.locale'));
        $this->assertSame('incl', session('storefront.vat_mode'));

        // Invalid unencrypted cookies on a fresh request fall back to safe defaults ('vi', 'excl')
        $freshResp = $this->flushSession()
            ->withUnencryptedCookies([
                'elecweb_locale' => 'xx',
                'elecweb_vat' => 'tampered',
            ])
            ->get('/');
        $freshResp->assertOk();
        $freshResp->assertSee('<html lang="vi" data-vat-mode="excl">', false);

        // Valid unencrypted cookies apply directly without session
        $cookieOnlyResp = $this->flushSession()
            ->withUnencryptedCookies([
                'elecweb_locale' => 'en',
                'elecweb_vat' => 'incl',
            ])
            ->get('/');
        $cookieOnlyResp->assertOk();
        $cookieOnlyResp->assertSee('<html lang="en" data-vat-mode="incl">', false);
    }

    public function test_dev_only_ui_kit_route_seo_metadata_and_cart_count_sharing(): void
    {
        // /ui-kit renders 200 in testing env and enforces noindex header
        $uiKit = $this->get('/ui-kit');
        $uiKit->assertOk();
        $uiKit->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // Private path detection covers all private areas for future GĐ4-7 controllers
        $this->assertTrue(SeoMetadataBuilder::isPrivatePath('/admin'));
        $this->assertTrue(SeoMetadataBuilder::isPrivatePath('/admin/products'));
        $this->assertTrue(SeoMetadataBuilder::isPrivatePath('/account/orders'));
        $this->assertTrue(SeoMetadataBuilder::isPrivatePath('/cart'));
        $this->assertTrue(SeoMetadataBuilder::isPrivatePath('/checkout'));
        $this->assertTrue(SeoMetadataBuilder::isPrivatePath('/login'));
        $this->assertTrue(SeoMetadataBuilder::isPrivatePath('/register'));
        $this->assertFalse(SeoMetadataBuilder::isPrivatePath('/'));
        $this->assertFalse(SeoMetadataBuilder::isPrivatePath('/search'));
        $this->assertFalse(SeoMetadataBuilder::isPrivatePath('/c/semiconductors-mcu'));

        // JSON-LD builders return valid non-duplicate schemas
        $seoBuilder = app(SeoMetadataBuilder::class);
        $homeSeo = $seoBuilder->forHome();
        $this->assertSame(['Organization', 'WebSite'], array_column($homeSeo['json_ld'], '@type'));

        $cat = Category::with('parent')->where('slug', 'capacitors')->firstOrFail();
        $catSeo = $seoBuilder->forCategory($cat, 2);
        $this->assertSame(['BreadcrumbList', 'CollectionPage'], array_column($catSeo['json_ld'], '@type'));

        $product = Product::with(['brand', 'category.parent', 'priceTiers', 'inventoryBalance'])
            ->where('elecweb_sku', 'EW-MCU-STM32F407VGT6')
            ->firstOrFail();
        $prodSeo = $seoBuilder->forProduct($product, 'excl');
        $this->assertSame(['BreadcrumbList', 'Product'], array_column($prodSeo['json_ld'], '@type'));
        $this->assertSame('EW-MCU-STM32F407VGT6', $prodSeo['json_ld'][1]['sku']);
        $this->assertSame('STM32F407VGT6', $prodSeo['json_ld'][1]['mpn']);
        $this->assertSame('https://schema.org/InStock', $prodSeo['json_ld'][1]['offers']['availability']);

        // Cart count is 0 for guest without active cart, and reflects real DB count when an active cart exists
        $guestHome = $this->get('/');
        $guestHome->assertOk();
        $this->assertMatchesRegularExpression('/href="\/cart"[^>]*>.*?Giỏ hàng.*?<span[^>]*>\s*0\s*<\/span>/su', (string) $guestHome->getContent());

        $user = User::factory()->create();
        $cart = Cart::create([
            'user_id' => $user->id,
            'status' => 'active',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
        ]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'customer_reference' => 'U1',
            'saved_for_later' => false,
        ]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'customer_reference' => 'U2-SAVED',
            'saved_for_later' => true,
        ]);

        $authHome = $this->actingAs($user)->get('/');
        $authHome->assertOk();
        $this->assertMatchesRegularExpression('/href="\/cart"[^>]*>.*?Giỏ hàng.*?<span[^>]*>\s*1\s*<\/span>/su', (string) $authHome->getContent());
    }

    public function test_price_sort_uses_authoritative_moq_tier_price_when_base_price_differs_from_tier_price(): void
    {
        // Product A: base_price = 500,000, but MOQ=10 tier unit_price = 100 VND (authoritative displayed price = 100)
        // Product B: base_price = 200,000, MOQ=10 tier unit_price = 2,000 VND (authoritative displayed price = 2,000)
        // Sorting by base_price would wrongly put B before A; authoritative tier sort MUST put A before B!
        $capA = Product::where('elecweb_sku', 'EW-CAP-GRM188R71H104KA93D')->firstOrFail();
        $capB = Product::where('elecweb_sku', 'EW-CAP-GRM21BR61E106KA73L')->firstOrFail();

        $capA->update(['base_price' => '500000.0000', 'moq' => 10]);
        $capA->priceTiers()->where('min_qty', 10)->update(['unit_price' => '100.0000']);

        $capB->update(['base_price' => '200000.0000', 'moq' => 10]);
        $capB->priceTiers()->where('min_qty', 10)->update(['unit_price' => '2000.0000']);

        $ascResp = $this->get('/c/passive-components/capacitors?sort=price_asc');
        $ascResp->assertOk();
        $ascSkus = collect($ascResp->viewData('products')->items())->pluck('elecweb_sku')->all();
        $this->assertSame(['EW-CAP-GRM188R71H104KA93D', 'EW-CAP-GRM21BR61E106KA73L'], $ascSkus);

        $descResp = $this->get('/c/passive-components/capacitors?sort=price_desc');
        $descResp->assertOk();
        $descSkus = collect($descResp->viewData('products')->items())->pluck('elecweb_sku')->all();
        $this->assertSame(['EW-CAP-GRM21BR61E106KA73L', 'EW-CAP-GRM188R71H104KA93D'], $descSkus);
    }

    public function test_inactive_brand_products_are_hidden_from_home_catalog_and_predictive_search(): void
    {
        $murata = Brand::where('slug', 'murata')->firstOrFail();
        $murata->update(['is_active' => false]);

        // Homepage featured products & brands exclude deactivated Murata
        $homeResp = $this->get('/');
        $homeResp->assertOk();
        $featuredBrandIds = $homeResp->viewData('featuredProducts')->pluck('brand_id')->all();
        $this->assertNotContains($murata->id, $featuredBrandIds);

        // Catalog & category search exclude deactivated Murata
        $catResp = $this->get('/c/passive-components/capacitors');
        $catResp->assertOk();
        $this->assertSame(0, $catResp->viewData('products')->total());

        // Predictive search excludes deactivated Murata parts and brand
        $suggestResp = $this->getJson('/api/search/suggest?q=GRM188R71H104KA93D');
        $suggestResp->assertOk();
        $this->assertSame([], $suggestResp->json('parts'));
    }

    public function test_facet_counts_apply_other_active_filters_while_excluding_current_facet(): void
    {
        // Reserve all stock on Murata's 100nF capacitor so only 1 Murata capacitor remains in stock
        $cap100 = Product::where('elecweb_sku', 'EW-CAP-GRM188R71H104KA93D')->firstOrFail();
        $cap100->inventoryBalance()->update(['reserved' => $cap100->inventoryBalance->on_hand]);

        // In /c/passive-components?stock=1:
        // Vishay has 2 resistors in stock, Murata has 1 capacitor in stock (NOT 2!)
        $resp = $this->get('/c/passive-components?stock=1&brand=vishay');
        $resp->assertOk();

        $brands = $resp->viewData('brands');
        $murataFacet = $brands->firstWhere('slug', 'murata');
        $vishayFacet = $brands->firstWhere('slug', 'vishay');

        // Brand facet excludes 'brand' itself so Murata shows 1 (in-stock only), Vishay shows 2
        $this->assertSame(1, (int) $murataFacet->products_count);
        $this->assertSame(2, (int) $vishayFacet->products_count);

        // Attribute facet 'package_case' applies stock=1 AND brand=vishay -> only Vishay's 0603 & 0805 packages (count 1 each), NOT Murata's
        $attrFilters = collect($resp->viewData('attributeFilters'));
        $pkgBox = $attrFilters->firstWhere('code', 'package_case');
        $this->assertNotNull($pkgBox);
        $opts = collect($pkgBox['options'])->keyBy('value');
        $this->assertSame(1, (int) ($opts->get('0603 (1608)')['count'] ?? 0));
        $this->assertSame(1, (int) ($opts->get('0805 (2012)')['count'] ?? 0));
    }
}
