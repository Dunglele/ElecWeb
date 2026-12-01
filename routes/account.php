<?php

use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\BomController;
use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\Account\OverviewController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\QuoteController;
use App\Http\Controllers\Account\RmaController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\WatchlistController;
use Illuminate\Support\Facades\Route;

// Phase 6: My ElecWeb HUIT Customer Account Portal (9 menus, strict auth + owner checks)
Route::middleware('auth')->prefix('account')->name('account.')->group(function (): void {
    // 1. Overview
    Route::get('/', [OverviewController::class, 'index'])->name('overview');

    // 2. Profile & HUIT/B2B Verification
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/verifications', [ProfileController::class, 'submitVerification'])->name('verifications.store');
    Route::get('/verifications/{verification}/document', [ProfileController::class, 'downloadVerificationDocument'])
        ->whereNumber('verification')
        ->name('verifications.document');

    // 3. Orders (list, detail, reorder, invoice PDF, pre-dispatch cancel)
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{code}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{code}/reorder', [OrderController::class, 'reorder'])->name('orders.reorder');
    Route::get('/orders/{code}/invoice', [OrderController::class, 'invoice'])->name('orders.invoice');
    Route::post('/orders/{code}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

    // 4. Saved BOMs
    Route::get('/boms', [BomController::class, 'index'])->name('boms.index');
    Route::post('/boms/{bom}/duplicate', [BomController::class, 'duplicate'])->whereNumber('bom')->name('boms.duplicate');
    Route::delete('/boms/{bom}', [BomController::class, 'destroy'])->whereNumber('bom')->name('boms.destroy');

    // 5. Quotes (RFQ)
    Route::get('/quotes', [QuoteController::class, 'index'])->name('quotes.index');
    Route::post('/quotes', [QuoteController::class, 'store'])->name('quotes.store');
    Route::post('/quotes/from-cart', [QuoteController::class, 'storeFromCart'])->name('quotes.from-cart');
    Route::post('/quotes/{rfq}/convert', [QuoteController::class, 'convert'])->whereNumber('rfq')->name('quotes.convert');

    // 6. Addresses & VAT Profiles
    Route::get('/addresses', [AddressController::class, 'index'])->name('addresses.index');
    Route::post('/addresses', [AddressController::class, 'storeAddress'])->name('addresses.store');
    Route::patch('/addresses/{address}/default', [AddressController::class, 'setDefaultAddress'])->whereNumber('address')->name('addresses.default');
    Route::delete('/addresses/{address}', [AddressController::class, 'destroyAddress'])->whereNumber('address')->name('addresses.destroy');

    Route::post('/vat-profiles', [AddressController::class, 'storeVatProfile'])->name('vat-profiles.store');
    Route::patch('/vat-profiles/{vatProfile}/default', [AddressController::class, 'setDefaultVatProfile'])->whereNumber('vatProfile')->name('vat-profiles.default');
    Route::delete('/vat-profiles/{vatProfile}', [AddressController::class, 'destroyVatProfile'])->whereNumber('vatProfile')->name('vat-profiles.destroy');

    // 7. Watchlist & Restock Alerts
    Route::get('/watchlist', [WatchlistController::class, 'index'])->name('watchlist.index');
    Route::post('/watchlist', [WatchlistController::class, 'store'])->name('watchlist.store');
    Route::delete('/watchlist/{watchlist}', [WatchlistController::class, 'destroy'])->whereNumber('watchlist')->name('watchlist.destroy');

    // 8. RMA & Warranty
    Route::get('/rma', [RmaController::class, 'index'])->name('rma.index');
    Route::post('/rma', [RmaController::class, 'store'])->name('rma.store');
    Route::get('/rma/{rma}/evidence/{index}', [RmaController::class, 'downloadEvidence'])
        ->whereNumber(['rma', 'index'])
        ->name('rma.evidence');

    // 9. Password, 2FA & Active Sessions
    Route::get('/security', [SecurityController::class, 'index'])->name('security.index');
    Route::put('/security/password', [SecurityController::class, 'updatePassword'])->name('security.password');
    Route::post('/security/two-factor', [SecurityController::class, 'enableTwoFactor'])->name('security.2fa.enable');
    Route::delete('/security/two-factor', [SecurityController::class, 'disableTwoFactor'])->name('security.2fa.disable');
    Route::post('/security/logout-others', [SecurityController::class, 'logoutOtherSessions'])->name('security.logout-others');
});
