<?php

use App\Http\Controllers\Storefront\BrandController;
use App\Http\Controllers\Storefront\CatalogController;
use App\Http\Controllers\Storefront\GuideController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\MediaAssetController;
use App\Http\Controllers\Storefront\PreferenceController;
use App\Http\Controllers\Storefront\ProductController;
use App\Http\Controllers\Storefront\SearchSuggestController;
use Illuminate\Support\Facades\Route;

// Storefront Catalog, Parametric Search, PDP & Brands (Phase 3)
Route::get('/', [HomeController::class, 'index'])->name('storefront.home');

Route::get('/search', [CatalogController::class, 'search'])->name('storefront.search');
Route::get('/api/search/suggest', SearchSuggestController::class)->name('storefront.search.suggest');

Route::get('/c/{parent}/{child?}', [CatalogController::class, 'category'])
    ->where([
        'parent' => '[A-Za-z0-9\-_]+',
        'child' => '[A-Za-z0-9\-_]+',
    ])
    ->name('storefront.category');

Route::get('/p/{brand}/{mpn}/{sku}', [ProductController::class, 'show'])
    ->where([
        'brand' => '[^/]+',
        'mpn' => '.+',
        'sku' => '[^/]+',
    ])
    ->name('storefront.product.show');

Route::get('/brands', [BrandController::class, 'index'])->name('storefront.brands.index');
Route::get('/brands/{slug}', [BrandController::class, 'show'])
    ->where('slug', '[A-Za-z0-9\-_]+')
    ->name('storefront.brands.show');

// Public Database-backed PNG Media Assets (transparent product photos stored in `media_assets.binary_data`)
Route::get('/media/assets/{mediaAsset}/{filename?}', [MediaAssetController::class, 'show'])
    ->where([
        'mediaAsset' => '[0-9]+',
        'filename' => '[A-Za-z0-9\-_.]+',
    ])
    ->name('storefront.media.show');

// Public Published CMS Technical Guides / Articles / FAQ / Policies
Route::get('/guides', [GuideController::class, 'index'])->name('storefront.guides.index');
Route::get('/guides/{slug}', [GuideController::class, 'show'])
    ->where('slug', '[A-Za-z0-9\-_]+')
    ->name('storefront.guides.show');

Route::post('/preferences', [PreferenceController::class, 'update'])->name('storefront.preferences.update');

// Dev/Testing-only UI Kit Showcase route
if (app()->environment(['local', 'testing'])) {
    Route::view('/ui-kit', 'ui-kit')->name('dev.ui-kit');
}

// Phase 9: Vietnam 2026 2-level Administrative Addresses internal API
require __DIR__.'/addresses.php';

// Phase 5: Compare, BOM Tool, Calculators, Guest Tracking & Support
require __DIR__.'/tools.php';

// Phase 6: Customer Account Portal (9 menus)
require __DIR__.'/account.php';

// Phase 7: Admin Backoffice Modules (RBAC-enforced)
require __DIR__.'/backoffice.php';

// Phase 4: Auth, Cart, Checkout, Payments & Minimal Admin Orders/Inventory (Core Backend)
if (is_file(__DIR__.'/commerce.php')) {
    require __DIR__.'/commerce.php';
}
if (is_file(__DIR__.'/admin.php')) {
    require __DIR__.'/admin.php';
}
