<?php

use App\Http\Controllers\Backoffice\CatalogTaxonomyController;
use App\Http\Controllers\Backoffice\CustomerController;
use App\Http\Controllers\Backoffice\DashboardController;
use App\Http\Controllers\Backoffice\MediaUploadController;
use App\Http\Controllers\Backoffice\ProductController;
use App\Http\Controllers\Backoffice\PromotionCmsController;
use App\Http\Controllers\Backoffice\QuoteRmaController;
use App\Http\Controllers\Backoffice\SystemController;
use Illuminate\Support\Facades\Route;

// Phase 7: Admin Backoffice Modules (strictly excludes Core worker's /admin/login, /admin/orders/*, /admin/inventory/*)
Route::prefix('admin')->name('admin.')->group(function (): void {
    // Module 1: Dashboard KPI
    Route::get('/', [DashboardController::class, 'index'])
        ->middleware('admin.permission:dashboard.view')
        ->name('dashboard');

    // Module 2: Products, Parametric Specs, Cross-References, Bulk Status/Price & CSV/XLSX Import/Export
    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('admin.permission:products.view')
        ->name('products.index');
    Route::get('/products/create', [ProductController::class, 'create'])
        ->middleware('admin.permission:products.create')
        ->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])
        ->middleware('admin.permission:products.create')
        ->name('products.store');
    Route::get('/products/export', [ProductController::class, 'export'])
        ->middleware('admin.permission:products.export')
        ->name('products.export');
    Route::post('/products/import', [ProductController::class, 'import'])
        ->middleware('admin.permission:products.create')
        ->name('products.import');
    Route::post('/products/bulk-status', [ProductController::class, 'bulkStatus'])
        ->middleware('admin.permission:products.update')
        ->name('products.bulk-status');
    Route::post('/products/bulk-price', [ProductController::class, 'bulkPrice'])
        ->middleware('admin.permission:products.update')
        ->name('products.bulk-price');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])
        ->whereNumber('product')
        ->middleware('admin.permission:products.update')
        ->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])
        ->whereNumber('product')
        ->middleware('admin.permission:products.update')
        ->name('products.update');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])
        ->whereNumber('product')
        ->middleware('admin.permission:products.delete')
        ->name('products.destroy');
    Route::post('/products/{product}/cross-references', [ProductController::class, 'storeCrossReference'])
        ->whereNumber('product')
        ->middleware('admin.permission:products.update')
        ->name('products.cross-references.store');
    Route::delete('/products/{product}/cross-references/{crossReference}', [ProductController::class, 'destroyCrossReference'])
        ->whereNumber(['product', 'crossReference'])
        ->middleware('admin.permission:products.update')
        ->name('products.cross-references.destroy');

    // Module 3: Categories (with schema & reparent cycle guard), Parametric Attributes & Brands
    Route::get('/categories', [CatalogTaxonomyController::class, 'categories'])
        ->middleware('admin.permission:categories.view')
        ->name('categories.index');
    Route::post('/categories', [CatalogTaxonomyController::class, 'storeCategory'])
        ->middleware('admin.permission:categories.create')
        ->name('categories.store');
    Route::put('/categories/{category}', [CatalogTaxonomyController::class, 'updateCategory'])
        ->whereNumber('category')
        ->middleware('admin.permission:categories.update')
        ->name('categories.update');
    Route::post('/categories/{category}/attributes', [CatalogTaxonomyController::class, 'syncCategoryAttributes'])
        ->whereNumber('category')
        ->middleware('admin.permission:categories.update')
        ->name('categories.attributes');
    Route::delete('/categories/{category}', [CatalogTaxonomyController::class, 'destroyCategory'])
        ->whereNumber('category')
        ->middleware('admin.permission:categories.delete')
        ->name('categories.destroy');

    Route::get('/attributes', [CatalogTaxonomyController::class, 'attributes'])
        ->middleware('admin.permission:attributes.view')
        ->name('attributes.index');
    Route::post('/attributes', [CatalogTaxonomyController::class, 'storeAttribute'])
        ->middleware('admin.permission:attributes.create')
        ->name('attributes.store');
    Route::put('/attributes/{attribute}', [CatalogTaxonomyController::class, 'updateAttribute'])
        ->whereNumber('attribute')
        ->middleware('admin.permission:attributes.update')
        ->name('attributes.update');
    Route::delete('/attributes/{attribute}', [CatalogTaxonomyController::class, 'destroyAttribute'])
        ->whereNumber('attribute')
        ->middleware('admin.permission:attributes.delete')
        ->name('attributes.destroy');

    Route::get('/brands', [CatalogTaxonomyController::class, 'brands'])
        ->middleware('admin.permission:brands.view')
        ->name('brands.index');
    Route::post('/brands', [CatalogTaxonomyController::class, 'storeBrand'])
        ->middleware('admin.permission:brands.create')
        ->name('brands.store');
    Route::put('/brands/{brand}', [CatalogTaxonomyController::class, 'updateBrand'])
        ->whereNumber('brand')
        ->middleware('admin.permission:brands.update')
        ->name('brands.update');
    Route::delete('/brands/{brand}', [CatalogTaxonomyController::class, 'destroyBrand'])
        ->whereNumber('brand')
        ->middleware('admin.permission:brands.delete')
        ->name('brands.destroy');

    // Module 6: Quotes (RFQ) & Returns (RMA)
    Route::get('/quotes', [QuoteRmaController::class, 'quotes'])
        ->middleware('admin.permission:quotes.view')
        ->name('quotes.index');
    Route::get('/quotes/{rfq}/pdf', [QuoteRmaController::class, 'downloadQuotePdf'])
        ->whereNumber('rfq')
        ->middleware('admin.permission:quotes.view')
        ->name('quotes.pdf');
    Route::post('/quotes/{rfq}/quote', [QuoteRmaController::class, 'quote'])
        ->whereNumber('rfq')
        ->middleware('admin.permission:quotes.approve')
        ->name('quotes.approve');

    Route::get('/rma', [QuoteRmaController::class, 'rmas'])
        ->middleware('admin.permission:rma.view')
        ->name('rma.index');
    Route::post('/rma/{rma}/transition', [QuoteRmaController::class, 'transitionRma'])
        ->whereNumber('rma')
        ->middleware('admin.permission:rma.update')
        ->name('rma.transition');
    Route::post('/rma/{rma}/resolve', [QuoteRmaController::class, 'resolveRma'])
        ->whereNumber('rma')
        ->middleware('admin.permission:rma.approve')
        ->name('rma.resolve');
    Route::get('/rma/{rma}/evidence/{index}', [QuoteRmaController::class, 'downloadRmaEvidence'])
        ->whereNumber(['rma', 'index'])
        ->middleware('admin.permission:rma.view')
        ->name('rma.evidence');

    // Module 7: Customers, HUIT/B2B Verifications & PO Credit Limit Management
    Route::get('/customers', [CustomerController::class, 'index'])
        ->middleware('admin.permission:customers.view')
        ->name('customers.index');
    Route::patch('/customers/{user}/credit', [CustomerController::class, 'updateCredit'])
        ->whereNumber('user')
        ->middleware(['admin.permission:customers.update', 'admin.permission:orders.approve_po'])
        ->name('customers.credit.update');
    Route::get('/verifications/{verification}/document', [CustomerController::class, 'downloadVerificationDocument'])
        ->whereNumber('verification')
        ->middleware('admin.permission:customers.view')
        ->name('verifications.document');
    Route::post('/verifications/{verification}/approve', [CustomerController::class, 'approveVerification'])
        ->whereNumber('verification')
        ->middleware('admin.permission:customers.approve')
        ->name('verifications.approve');
    Route::post('/verifications/{verification}/reject', [CustomerController::class, 'rejectVerification'])
        ->whereNumber('verification')
        ->middleware('admin.permission:customers.approve')
        ->name('verifications.reject');

    // Module 8: Promotions & CMS
    Route::get('/promotions', [PromotionCmsController::class, 'promotions'])
        ->middleware('admin.permission:promotions.view')
        ->name('promotions.index');
    Route::post('/promotions', [PromotionCmsController::class, 'storePromotion'])
        ->middleware('admin.permission:promotions.create')
        ->name('promotions.store');
    Route::put('/promotions/{coupon}', [PromotionCmsController::class, 'updatePromotion'])
        ->whereNumber('coupon')
        ->middleware('admin.permission:promotions.update')
        ->name('promotions.update');
    Route::delete('/promotions/{coupon}', [PromotionCmsController::class, 'destroyPromotion'])
        ->whereNumber('coupon')
        ->middleware('admin.permission:promotions.delete')
        ->name('promotions.destroy');

    // P9-02: Signed Public Media Upload (Cloudinary — strict public scopes, CSRF, rate-limited, scope RBAC)
    Route::post('/media/upload', [MediaUploadController::class, 'store'])
        ->middleware(['auth', 'throttle:20,1'])
        ->name('media.upload');

    Route::get('/cms', [PromotionCmsController::class, 'cms'])
        ->middleware('admin.permission:cms.view')
        ->name('cms.index');
    Route::post('/cms', [PromotionCmsController::class, 'storeCms'])
        ->middleware('admin.permission:cms.create')
        ->name('cms.store');
    Route::post('/cms/reorder', [PromotionCmsController::class, 'reorderCms'])
        ->middleware('admin.permission:cms.update')
        ->name('cms.reorder');
    Route::put('/cms/{cmsContent}', [PromotionCmsController::class, 'updateCms'])
        ->whereNumber('cmsContent')
        ->middleware('admin.permission:cms.update')
        ->name('cms.update');
    Route::delete('/cms/{cmsContent}', [PromotionCmsController::class, 'destroyCms'])
        ->whereNumber('cmsContent')
        ->middleware('admin.permission:cms.delete')
        ->name('cms.destroy');

    // Module 9: RBAC Roles, Staff Role Assignment, System Settings & Immutable Audit Logs
    Route::get('/roles', [SystemController::class, 'roles'])
        ->middleware('admin.permission:roles.view')
        ->name('roles.index');
    Route::post('/roles', [SystemController::class, 'storeRole'])
        ->middleware('admin.permission:roles.create')
        ->name('roles.store');
    Route::put('/roles/{role}/permissions', [SystemController::class, 'syncRolePermissions'])
        ->whereNumber('role')
        ->middleware('admin.permission:roles.update')
        ->name('roles.permissions');
    Route::delete('/roles/{role}', [SystemController::class, 'destroyRole'])
        ->whereNumber('role')
        ->middleware('admin.permission:roles.delete')
        ->name('roles.destroy');
    Route::put('/staff/{user}/roles', [SystemController::class, 'assignStaffRoles'])
        ->whereNumber('user')
        ->middleware('admin.permission:roles.update')
        ->name('staff.roles.assign');

    Route::get('/settings', [SystemController::class, 'settings'])
        ->middleware('admin.permission:settings.view')
        ->name('settings.index');
    Route::put('/settings', [SystemController::class, 'updateSettings'])
        ->middleware('admin.permission:settings.update')
        ->name('settings.update');

    Route::get('/audit-logs', [SystemController::class, 'auditLogs'])
        ->middleware('admin.permission:audit_logs.view')
        ->name('audit-logs.index');
});
