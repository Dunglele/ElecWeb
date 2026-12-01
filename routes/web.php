<?php

use App\Http\Controllers\Storefront\BrandController;
use App\Http\Controllers\Storefront\CatalogController;
use App\Http\Controllers\Storefront\HomeController;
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

Route::post('/preferences', [PreferenceController::class, 'update'])->name('storefront.preferences.update');

// Dev/Testing-only UI Kit Showcase route
if (app()->environment(['local', 'testing'])) {
    Route::view('/ui-kit', 'ui-kit')->name('dev.ui-kit');
}
