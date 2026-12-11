<?php

namespace App\Providers;

use App\Events\ProductStockBecameAvailable;
use App\Models\Cart;
use App\Models\Product;
use App\Services\Account\WatchlistService;
use App\Services\Catalog\CategoryTreeService;
use App\Services\Catalog\CmsReadService;
use App\Services\Settings\RuntimeSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(RuntimeSettings::class);
        $this->app->scoped(CmsReadService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (
            $this->app->environment('production')
            && (
                (bool) env('VERCEL', false)
                || str_starts_with((string) config('app.url', ''), 'https://')
            )
        ) {
            URL::forceScheme('https');
        }

        View::composer(['layouts.storefront', 'storefront.*'], function (BladeView $view): void {
            $data = $view->getData();
            $settings = app(RuntimeSettings::class);

            if (! array_key_exists('storeName', $data)) {
                $view->with('storeName', $settings->storeName());
            }

            if (! array_key_exists('hotlineTechnical', $data)) {
                $view->with('hotlineTechnical', $settings->hotlineTechnical());
            }

            if (! array_key_exists('runtimeSettings', $data)) {
                $view->with('runtimeSettings', $settings->publicSettings());
            }

            if (! array_key_exists('cmsUtilityNotice', $data)) {
                $view->with('cmsUtilityNotice', app(CmsReadService::class)->utilityNotice());
            }
        });

        View::composer('layouts.storefront', function (BladeView $view): void {
            $data = $view->getData();

            if (! array_key_exists('searchEndpoint', $data) || $data['searchEndpoint'] === '') {
                $view->with('searchEndpoint', '/api/search/suggest');
            }

            if (! array_key_exists('prefsEndpoint', $data) || $data['prefsEndpoint'] === '') {
                $view->with('prefsEndpoint', '/preferences');
            }

            if (! array_key_exists('headerCategories', $data) && ! array_key_exists('resolvedNavCategories', $data)) {
                $navCategories = app(CategoryTreeService::class)->headerNavCategories();
                if ($navCategories !== []) {
                    $view->with('headerCategories', $navCategories);
                    $view->with('navCategories', $navCategories);
                }
            }

            if (! array_key_exists('cartCount', $data)) {
                $view->with('cartCount', $this->resolveActiveCartLineCount());
            }
        });

        // Subscribe Watchlist queued restock alerts to Core Inventory's ProductStockBecameAvailable event
        Event::listen(ProductStockBecameAvailable::class, function (ProductStockBecameAvailable $event): void {
            $product = Product::with('inventoryBalance')->find($event->productId);
            if ($product !== null) {
                app(WatchlistService::class)->dispatchRestockAlertsForProduct($product);
            }
        });
    }

    private function resolveActiveCartLineCount(): int
    {
        try {
            $cart = null;

            if (Auth::check()) {
                $cart = Cart::query()
                    ->where('user_id', Auth::id())
                    ->where('status', 'active')
                    ->latest('id')
                    ->first();
            } else {
                $request = request();
                $sessionId = $request->hasSession() ? $request->session()->getId() : null;
                if (is_string($sessionId) && $sessionId !== '') {
                    $cart = Cart::query()
                        ->whereNull('user_id')
                        ->where('session_id', $sessionId)
                        ->where('status', 'active')
                        ->latest('id')
                        ->first();
                }
            }

            if ($cart === null) {
                return 0;
            }

            return (int) $cart->items()
                ->where('saved_for_later', false)
                ->count();
        } catch (Throwable) {
            return 0;
        }
    }
}
