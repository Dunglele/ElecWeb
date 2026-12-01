<?php

use App\Http\Controllers\Admin\AdminInventoryController;
use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Middleware\AdminAccess;
use App\Http\Middleware\RequirePermission;
use Illuminate\Support\Facades\Route;

// Phase 4 Minimal Admin Auth & Backoffice routes (using middleware classes directly to avoid bootstrap conflicts)
Route::prefix('admin')->group(function (): void {
    Route::get('/login', [AdminLoginController::class, 'show'])->name('admin.login');
    Route::post('/login', [AdminLoginController::class, 'store']);
    Route::post('/logout', [AdminLoginController::class, 'destroy'])
        ->middleware(AdminAccess::class)
        ->name('admin.logout');

    Route::middleware([AdminAccess::class])->group(function (): void {
        Route::get('/orders', [AdminOrderController::class, 'index'])
            ->middleware(RequirePermission::class.':orders.view')
            ->name('admin.orders.index');
        Route::get('/orders/{id}', [AdminOrderController::class, 'show'])
            ->middleware(RequirePermission::class.':orders.view')
            ->name('admin.orders.show');
        Route::post('/orders/{id}/transition', [AdminOrderController::class, 'transition'])
            ->middleware(RequirePermission::class.':orders.update')
            ->name('admin.orders.transition');
        Route::get('/orders/{id}/picking-list', [AdminOrderController::class, 'pickingList'])
            ->middleware(RequirePermission::class.':orders.view')
            ->name('admin.orders.picking-list');
        Route::post('/orders/{id}/po/approve', [AdminOrderController::class, 'approvePo'])
            ->middleware(RequirePermission::class.':orders.approve_po')
            ->name('admin.orders.po.approve');
        Route::post('/orders/{id}/po/reject', [AdminOrderController::class, 'rejectPo'])
            ->middleware(RequirePermission::class.':orders.approve_po')
            ->name('admin.orders.po.reject');
        Route::post('/orders/{id}/po/settle', [AdminOrderController::class, 'settlePo'])
            ->middleware(RequirePermission::class.':orders.approve_po')
            ->name('admin.orders.po.settle');
        Route::get('/orders/{id}/vat-invoice', [AdminOrderController::class, 'downloadVatInvoice'])
            ->middleware(RequirePermission::class.':orders.view')
            ->name('admin.orders.vat-invoice.download');
        Route::post('/orders/{id}/vat-invoice', [AdminOrderController::class, 'uploadVatInvoice'])
            ->middleware(RequirePermission::class.':orders.update')
            ->name('admin.orders.vat-invoice.upload');

        Route::get('/inventory', [AdminInventoryController::class, 'index'])
            ->middleware(RequirePermission::class.':inventory.view')
            ->name('admin.inventory.index');
        Route::get('/inventory/ledger', [AdminInventoryController::class, 'ledger'])
            ->middleware(RequirePermission::class.':inventory.view')
            ->name('admin.inventory.ledger');
        Route::post('/inventory/receipts', [AdminInventoryController::class, 'storeReceipt'])
            ->middleware(RequirePermission::class.':inventory.create')
            ->name('admin.inventory.receipts.store');
        Route::post('/inventory/adjust', [AdminInventoryController::class, 'adjust'])
            ->middleware(RequirePermission::class.':inventory.update')
            ->name('admin.inventory.adjust');
    });
});
