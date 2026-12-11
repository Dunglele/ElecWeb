@php
    $seoData = is_array($seo ?? null) ? $seo : [];

    $resolvedTitle = (isset($seoData['title']) && is_string($seoData['title']) && trim($seoData['title']) !== '')
        ? trim($seoData['title'])
        : ($title ?? trim($__env->yieldContent('title', 'ElecWeb HUIT')));
    $fullTitle = str_contains($resolvedTitle, 'ElecWeb HUIT') ? $resolvedTitle : $resolvedTitle . ' | ElecWeb HUIT';

    $metaDescription = (isset($seoData['description']) && is_string($seoData['description']) && trim($seoData['description']) !== '')
        ? trim($seoData['description'])
        : ($description ?? trim($__env->yieldContent('description', __('ui.brand.tagline'))));

    $robotsContent = (isset($seoData['robots']) && is_string($seoData['robots']) && trim($seoData['robots']) !== '')
        ? trim($seoData['robots'])
        : null;
    $noindexFlag = (bool) ($seoData['noindex'] ?? $noindex ?? ($__env->hasSection('noindex') ? true : false));

    $canonicalUrl = '';
    if (isset($seoData['canonical']) && is_string($seoData['canonical']) && trim($seoData['canonical']) !== '') {
        $canonicalUrl = trim($seoData['canonical']);
    } elseif (isset($canonical) && is_string($canonical) && trim($canonical) !== '') {
        $canonicalUrl = trim($canonical);
    } else {
        $canonicalUrl = trim($__env->yieldContent('canonical', ''));
    }

    // Collect & deduplicate JSON-LD schemas (accepts single schema array or list of schema arrays)
    $rawJsonLd = $jsonLd ?? ($seoData['json_ld'] ?? ($seoData['jsonLd'] ?? null));
    $jsonLdBlocks = [];
    $seenFingerprints = [];
    if (is_array($rawJsonLd) && count($rawJsonLd) > 0) {
        $candidates = (isset($rawJsonLd['@context']) || isset($rawJsonLd['@type']))
            ? [$rawJsonLd]
            : array_values($rawJsonLd);

        foreach ($candidates as $schema) {
            if (! is_array($schema) || count($schema) === 0) {
                continue;
            }
            $encoded = json_encode(
                $schema,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            );
            if (! is_string($encoded) || $encoded === '') {
                continue;
            }
            $fp = md5($encoded);
            if (! isset($seenFingerprints[$fp])) {
                $seenFingerprints[$fp] = true;
                $jsonLdBlocks[] = $encoded;
            }
        }
    }

    $locale = app()->getLocale() === 'en' ? 'en' : 'vi';
    $vatMode = $vatMode ?? (request()->cookie('elecweb_vat') === 'incl' ? 'incl' : 'excl');
    $bodyClass = $bodyClass ?? trim($__env->yieldContent('body_class', 'bg-white text-[#1A202C]'));
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" data-vat-mode="{{ $vatMode }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#003366">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    @if ($robotsContent !== null)
        <meta name="robots" content="{{ $robotsContent }}">
    @elseif ($noindexFlag)
        <meta name="robots" content="noindex, nofollow">
    @endif
    @if ($canonicalUrl !== '')
        <link rel="canonical" href="{{ $canonicalUrl }}">
    @endif

    @foreach ($jsonLdBlocks as $ldJson)
        <script type="application/ld+json">{!! $ldJson !!}</script>
    @endforeach

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
    {{ $head ?? '' }}
</head>
<body class="{{ $bodyClass }}" data-firebase-sign-out="{{ session('firebase_sign_out') ? 'true' : 'false' }}">
    <a href="#main-content" class="ew-skip-link">{{ __('ui.a11y.skip_to_main') }}</a>

    @if (isset($slot))
        {{ $slot }}
    @else
        @yield('body')
    @endif

    <x-toast-container />

    @stack('scripts')
    {{ $scripts ?? '' }}
</body>
</html>
