@php
    $pageTitle = $title ?? trim($__env->yieldContent('title', 'ElecWeb HUIT'));
    $fullTitle = str_contains($pageTitle, 'ElecWeb HUIT') ? $pageTitle : $pageTitle . ' | ElecWeb HUIT';
    $metaDescription = $description ?? trim($__env->yieldContent('description', __('ui.brand.tagline')));
    $noindexFlag = $noindex ?? ($__env->hasSection('noindex') ? true : false);
    $canonicalUrl = $canonical ?? trim($__env->yieldContent('canonical', ''));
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
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    @if ($noindexFlag)
        <meta name="robots" content="noindex, nofollow">
    @endif
    @if ($canonicalUrl !== '')
        <link rel="canonical" href="{{ $canonicalUrl }}">
    @endif

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
    {{ $head ?? '' }}
</head>
<body class="{{ $bodyClass }}">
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
