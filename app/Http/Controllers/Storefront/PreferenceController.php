<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Middleware\StorefrontPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

class PreferenceController extends Controller
{
    private const COOKIE_LIFETIME_MINUTES = 60 * 24 * 180; // 180 days

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'locale' => [
                'sometimes',
                'string',
                Rule::in(StorefrontPreferences::ALLOWED_LOCALES),
            ],
            'vat_mode' => [
                'sometimes',
                'string',
                Rule::in(StorefrontPreferences::ALLOWED_VAT_MODES),
            ],
            'currency' => [
                'sometimes',
                'string',
                Rule::in(['VND']),
            ],
        ]);

        if ($validated === []) {
            return $request->expectsJson()
                ? response()->json([
                    'message' => 'At least one preference field (locale, vat_mode, currency) is required.',
                    'errors' => ['preferences' => ['No valid preference field was supplied.']],
                ], 422)
                : back()->withErrors(['preferences' => 'No valid preference field was supplied.']);
        }

        $locale = (string) $request->attributes->get('storefront_locale', 'vi');
        $vatMode = (string) $request->attributes->get('storefront_vat_mode', 'excl');

        if (isset($validated['locale'])) {
            $locale = $validated['locale'];
            $request->session()->put(StorefrontPreferences::SESSION_LOCALE_KEY, $locale);
            App::setLocale($locale);
            Cookie::queue(cookie(
                StorefrontPreferences::LOCALE_COOKIE,
                $locale,
                self::COOKIE_LIFETIME_MINUTES,
                '/',
                null,
                $request->isSecure(),
                false,
                false,
                'lax'
            ));
        }

        if (isset($validated['vat_mode'])) {
            $vatMode = $validated['vat_mode'];
            $request->session()->put(StorefrontPreferences::SESSION_VAT_KEY, $vatMode);
            Cookie::queue(cookie(
                StorefrontPreferences::VAT_COOKIE,
                $vatMode,
                self::COOKIE_LIFETIME_MINUTES,
                '/',
                null,
                $request->isSecure(),
                false,
                false,
                'lax'
            ));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'locale' => $locale,
                'vat_mode' => $vatMode,
                'currency' => 'VND',
            ]);
        }

        return back();
    }
}
