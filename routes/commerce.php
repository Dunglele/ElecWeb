<?php

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\FirebaseAuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\OAuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Commerce\CartController;
use App\Http\Controllers\Commerce\CheckoutController;
use App\Http\Controllers\Commerce\OrderConfirmationController;
use App\Http\Controllers\Commerce\PaymentWebhookController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Firebase Google OAuth2 public config endpoint (P9-11, P9-12)
Route::get('/auth/firebase/config', [FirebaseAuthController::class, 'config'])
    ->name('auth.firebase.config');

// Auth routes (P4-01, P4-02, P9-12)
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::post('/auth/firebase/google', [FirebaseAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('auth.firebase.google');
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/forgot-password', [PasswordResetController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:5,1');
    Route::get('/reset-password/{token?}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'show']);
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:5,1');
    Route::get('/auth/{provider}/redirect', [OAuthController::class, 'redirect']);
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'throttle:10,1'])->group(function (): void {
    Route::post('/account/security/oauth/google/link', [FirebaseAuthController::class, 'link'])
        ->name('account.security.oauth.google.link');
    Route::delete('/account/security/oauth/google/link', [FirebaseAuthController::class, 'unlink'])
        ->name('account.security.oauth.google.unlink');
});

Route::get('/verify-email', [EmailVerificationController::class, 'notice'])
    ->middleware('auth')
    ->name('verification.notice');
Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');
Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
    ->middleware(['auth', 'throttle:6,1'])
    ->name('verification.send');

// Technical Cart routes (P4-03, P4-04)
Route::get('/cart', [CartController::class, 'show'])->name('cart.show');
Route::post('/cart/items', [CartController::class, 'addItem'])->name('cart.items.store');
Route::patch('/cart/items/{id}', [CartController::class, 'updateItem'])->name('cart.items.update');
Route::delete('/cart/items/{id}', [CartController::class, 'destroyItem'])->name('cart.items.destroy');
Route::delete('/cart', [CartController::class, 'clear'])->name('cart.clear');
Route::post('/cart/coupon', [CartController::class, 'applyCoupon'])->name('cart.coupon');
Route::post('/cart/save-bom', [CartController::class, 'saveBom'])->name('cart.save-bom');
Route::get('/cart/export', [CartController::class, 'export'])->name('cart.export');

// Checkout 3-step & Order Confirmation routes (P4-05..P4-08)
Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout.show');
Route::post('/checkout/details', [CheckoutController::class, 'saveDetails'])->name('checkout.details');
Route::post('/checkout/order', [CheckoutController::class, 'placeOrder'])->name('checkout.order');

Route::get('/order-confirmation/{code}', [OrderConfirmationController::class, 'show'])->name('orders.confirmation');
Route::get('/orders/{code}/status', [OrderConfirmationController::class, 'status'])->name('orders.status');
Route::post('/orders/{code}/payment', [OrderConfirmationController::class, 'retryPayment'])->name('orders.payment.retry');

// Verified Payment Gateway Callback / Webhook (P4-09 — CSRF exempt via actual Laravel 13 PreventRequestForgery class; HMAC verified in controller/service)
Route::post('/payment/callback/{gateway?}', [PaymentWebhookController::class, 'handle'])
    ->withoutMiddleware([PreventRequestForgery::class, ValidateCsrfToken::class])
    ->name('payment.callback');
