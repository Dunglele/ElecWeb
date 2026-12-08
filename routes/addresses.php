<?php

use App\Http\Controllers\Api\VnAddressController;
use Illuminate\Support\Facades\Route;

// Phase 9 (P9-08..P9-10): Local cached Vietnam 2026 2-level administrative addresses API
Route::prefix('api/vn-addresses')->name('api.vn-addresses.')->group(function (): void {
    Route::get('/provinces', [VnAddressController::class, 'provinces'])->name('provinces');
    Route::get('/wards', [VnAddressController::class, 'wards'])->name('wards');
});
