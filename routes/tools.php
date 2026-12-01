<?php

use App\Http\Controllers\Tools\BomController;
use App\Http\Controllers\Tools\CompareController;
use App\Http\Controllers\Tools\SupportController;
use App\Http\Controllers\Tools\ToolsController;
use App\Http\Controllers\Tools\TrackOrderController;
use Illuminate\Support\Facades\Route;

// Phase 5: Compare, BOM Tool, Engineering Calculators, Guest Order Tracking & Support
Route::get('/compare', [CompareController::class, 'index'])->name('tools.compare');

Route::get('/bom', [BomController::class, 'index'])->name('tools.bom.index');
Route::post('/bom/import', [BomController::class, 'import'])->name('tools.bom.import');
Route::post('/bom/recalculate', [BomController::class, 'recalculate'])->name('tools.bom.recalculate');
Route::post('/bom/save', [BomController::class, 'save'])->name('tools.bom.save');
Route::post('/bom/add-to-cart', [BomController::class, 'addToCart'])->name('tools.bom.add-to-cart');
Route::get('/bom/{bom}/export', [BomController::class, 'export'])->whereNumber('bom')->name('tools.bom.export');
Route::get('/bom/share/{token}', [BomController::class, 'showShared'])
    ->where('token', '[A-Za-z0-9\-_]+')
    ->name('tools.bom.share');

Route::get('/tools', [ToolsController::class, 'index'])->name('tools.calculators');
Route::get('/track-order', [TrackOrderController::class, 'index'])->name('tools.track-order');

Route::get('/support', [SupportController::class, 'index'])->name('tools.support.index');
Route::post('/support', [SupportController::class, 'store'])->name('tools.support.store');
