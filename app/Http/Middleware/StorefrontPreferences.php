<?php

namespace App\Http\Middleware;

use App\Services\Catalog\SeoMetadataBuilder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class StorefrontPreferences
{
    public const LOCALE_COOKIE = 'elecweb_locale';

    public const VAT_COOKIE = 'elecweb_vat';

    public const SESSION_LOCALE_KEY = 'storefront.locale';

    public const SESSION_VAT_KEY = 'storefront.vat_mode';

    /** @var list<string> */
    public const ALLOWED_LOCALES = ['vi', 'en'];

    /** @var list<string> */
    public const ALLOWED_VAT_MODES = ['excl', 'incl'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolveWhitelisted(
            $request->cookie(self::LOCALE_COOKIE),
            $request->hasSession() ? $request->session()->get(self::SESSION_LOCALE_KEY) : null,
            self::ALLOWED_LOCALES,
            'vi'
        );

        $vatMode = $this->resolveWhitelisted(
            $request->cookie(self::VAT_COOKIE),
            $request->hasSession() ? $request->session()->get(self::SESSION_VAT_KEY) : null,
            self::ALLOWED_VAT_MODES,
            'excl'
        );

        App::setLocale($locale);

        $request->attributes->set('storefront_locale', $locale);
        $request->attributes->set('storefront_vat_mode', $vatMode);

        View::share('locale', $locale);
        View::share('vatMode', $vatMode);

        /** @var Response $response */
        $response = $next($request);

        if (SeoMetadataBuilder::isPrivatePath($request->path())) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function resolveWhitelisted(mixed $cookieVal, mixed $sessionVal, array $allowed, string $default): string
    {
        if (is_string($cookieVal) && in_array($cookieVal, $allowed, true)) {
            return $cookieVal;
        }

        if (is_string($sessionVal) && in_array($sessionVal, $allowed, true)) {
            return $sessionVal;
        }

        return $default;
    }
}
