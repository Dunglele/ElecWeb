@php
    $cartCount = $cartCount ?? 0;
    $userName = $userName ?? (auth()->check() ? (auth()->user()->name ?? null) : null);
    $rawSearchQuery = $searchQuery ?? request()->query('q', '');
    $searchQuery = is_scalar($rawSearchQuery) ? (string) $rawSearchQuery : '';
    $searchEndpoint = $searchEndpoint ?? '/api/search/suggest';
    $prefsEndpoint = $prefsEndpoint ?? '/preferences';
    $vatMode = $vatMode ?? (request()->cookie('elecweb_vat') === 'incl' ? 'incl' : 'excl');
    $locale = app()->getLocale() === 'en' ? 'en' : 'vi';

    $defaultCategories = [
        ['slug' => 'semiconductors-mcu', 'name' => 'Bán dẫn & MCU', 'url' => '/c/semiconductors-mcu', 'children' => [
            ['name' => 'Vi điều khiển (MCU)', 'url' => '/c/semiconductors-mcu/microcontrollers'],
            ['name' => 'IC Nguồn & MOSFET', 'url' => '/c/semiconductors-mcu/power-ic-mosfet'],
        ]],
        ['slug' => 'passive-components', 'name' => 'Linh kiện thụ động', 'url' => '/c/passive-components', 'children' => [
            ['name' => 'Điện trở SMD & Cắm', 'url' => '/c/passive-components/resistors'],
            ['name' => 'Tụ điện MLCC & Tụ hóa', 'url' => '/c/passive-components/capacitors'],
        ]],
        ['slug' => 'sensors', 'name' => 'Cảm biến', 'url' => '/c/sensors', 'children' => [
            ['name' => 'Cảm biến Nhiệt độ & Áp suất', 'url' => '/c/sensors/env-sensors'],
            ['name' => 'Cảm biến Dòng & Chuyển động', 'url' => '/c/sensors/current-motion-sensors'],
        ]],
        ['slug' => 'connectors-cables', 'name' => 'Đầu nối & Cáp', 'url' => '/c/connectors-cables', 'children' => [
            ['name' => 'Terminal Block & Header', 'url' => '/c/connectors-cables/terminal-headers'],
            ['name' => 'Đầu nối USB-C & Công nghiệp', 'url' => '/c/connectors-cables/usb-industrial-connectors'],
        ]],
        ['slug' => 'electromechanical-relays', 'name' => 'Cơ điện & Rơ-le', 'url' => '/c/electromechanical-relays', 'children' => [
            ['name' => 'Rơ-le Điện từ & SSR', 'url' => '/c/electromechanical-relays/relays'],
            ['name' => 'Công tắc & Nút nhấn', 'url' => '/c/electromechanical-relays/switches'],
        ]],
        ['slug' => 'power-supplies', 'name' => 'Nguồn & Quản lý năng lượng', 'url' => '/c/power-supplies', 'children' => [
            ['name' => 'Nguồn AC-DC & DIN-Rail', 'url' => '/c/power-supplies/ac-dc-supplies'],
            ['name' => 'Bộ chuyển đổi DC-DC', 'url' => '/c/power-supplies/dc-dc-converters'],
        ]],
        ['slug' => 'dev-kits-iot', 'name' => 'Kit phát triển & IoT', 'url' => '/c/dev-kits-iot', 'children' => [
            ['name' => 'Board phát triển MCU', 'url' => '/c/dev-kits-iot/mcu-dev-boards'],
            ['name' => 'Module Wi-Fi / BLE / IoT', 'url' => '/c/dev-kits-iot/wireless-iot-modules'],
        ]],
        ['slug' => 'tools-test-equipment', 'name' => 'Dụng cụ hàn & Đo kiểm', 'url' => '/c/tools-test-equipment', 'children' => [
            ['name' => 'Hàn & Chống tĩnh điện ESD', 'url' => '/c/tools-test-equipment/soldering-esd'],
            ['name' => 'Thiết bị Đo kiểm', 'url' => '/c/tools-test-equipment/test-measurement'],
        ]],
    ];

    // Header accepts $navCategories (array of nav items) separately so it never collides with $rootCategories Eloquent Collection
    $rawNavCategories = $navCategories ?? ($headerCategories ?? null);
    if (is_array($rawNavCategories) && count($rawNavCategories) > 0) {
        $resolvedNavCategories = $rawNavCategories;
    } else {
        $resolvedNavCategories = $defaultCategories;
    }

    $lazySubMap = [];
    foreach ($resolvedNavCategories as $cat) {
        if (is_array($cat) && isset($cat['slug'])) {
            $lazySubMap[$cat['slug']] = $cat['children'] ?? [];
        }
    }
@endphp

@extends('layouts.base', [
    'title' => $title ?? trim($__env->yieldContent('title', 'ElecWeb HUIT')),
    'description' => $description ?? trim($__env->yieldContent('description', __('ui.brand.tagline'))),
    'noindex' => $noindex ?? false,
    'canonical' => $canonical ?? '',
    'seo' => $seo ?? null,
    'jsonLd' => $jsonLd ?? null,
    'vatMode' => $vatMode,
])

@section('body')
<div class="flex min-h-screen flex-col">
    {{-- Global 3-Tier Storefront Header (kept < 350 DOM nodes via lazy level-3 mega-menu) --}}
    <header class="sticky top-0 z-30 border-b border-[#D0D7DE] bg-white lg:static">
        {{-- Tier 1: Utility Bar (#003366, 32px) --}}
        <div class="bg-[#003366] text-white text-[12px]">
            <div class="ew-container flex min-h-[32px] flex-wrap items-center justify-between gap-2 py-1">
                <div class="flex flex-wrap items-center gap-3 sm:gap-4">
                    <span class="font-medium text-white/95">
                        {{ ! empty($hotlineTechnical) ? ('Hotline Kỹ thuật: ' . $hotlineTechnical) : __('ui.brand.hotline') }}
                    </span>
                    @if (is_array($cmsUtilityNotice ?? null) && ! empty($cmsUtilityNotice['title']))
                        <span class="hidden lg:inline-flex items-center gap-1.5 rounded-[2px] bg-[#004A85] px-2 py-0.5 text-[11.5px] text-[#FDE68A]">
                            @if (! empty($cmsUtilityNotice['link']))
                                <a href="{{ $cmsUtilityNotice['link'] }}" class="hover:underline">{{ $cmsUtilityNotice['title'] }}</a>
                            @else
                                <span>{{ $cmsUtilityNotice['title'] }}</span>
                            @endif
                        </span>
                    @endif
                    <a href="/track-order" class="hidden sm:inline text-white/85 hover:text-white hover:underline">{{ __('ui.utility.track_order') }}</a>
                    <a href="/support" class="hidden md:inline text-white/85 hover:text-white hover:underline">{{ __('ui.utility.support') }}</a>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    {{-- Language VI / EN --}}
                    <div class="inline-flex items-center gap-1" role="group" aria-label="{{ __('ui.utility.language') }}">
                        <button
                            type="button"
                            data-pref-locale="vi"
                            data-prefs-endpoint="{{ $prefsEndpoint }}"
                            data-locale-notice="Đã lưu ưu tiên tiếng Việt (VI)."
                            aria-pressed="{{ $locale === 'vi' ? 'true' : 'false' }}"
                            class="px-1 py-0.5 text-[12px] cursor-pointer {{ $locale === 'vi' ? 'font-semibold text-white underline' : 'text-white/75 hover:text-white' }}"
                        >VI</button>
                        <span class="text-white/40" aria-hidden="true">/</span>
                        <button
                            type="button"
                            data-pref-locale="en"
                            data-prefs-endpoint="{{ $prefsEndpoint }}"
                            data-locale-notice="Saved English (EN) preference."
                            aria-pressed="{{ $locale === 'en' ? 'true' : 'false' }}"
                            class="px-1 py-0.5 text-[12px] cursor-pointer {{ $locale === 'en' ? 'font-semibold text-white underline' : 'text-white/75 hover:text-white' }}"
                        >EN</button>
                    </div>

                    {{-- Currency VND / GBP (GBP disabled until official exchange rate exists) --}}
                    <div class="inline-flex items-center gap-1 border-l border-white/20 pl-3" role="group" aria-label="{{ __('ui.utility.currency') }}">
                        <span class="ew-mono font-semibold text-white">VND</span>
                        <span class="text-white/40" aria-hidden="true">/</span>
                        <button
                            type="button"
                            data-currency-disabled
                            data-currency-disabled-message="{{ __('ui.utility.currency_gbp_disabled') }}"
                            aria-disabled="true"
                            title="{{ __('ui.utility.currency_gbp_disabled') }}"
                            class="ew-mono text-white/45 line-through cursor-not-allowed px-0.5"
                        >GBP</button>
                    </div>

                    {{-- Global VAT Toggle --}}
                    <div class="inline-flex items-center gap-1 border-l border-white/20 pl-3" role="group" aria-label="{{ __('ui.utility.vat_label') }}">
                        <span class="hidden sm:inline text-white/75">{{ __('ui.utility.vat_label') }}:</span>
                        <div class="inline-flex rounded-[2px] border border-white/30 bg-[#00284F] p-0.5">
                            <button
                                type="button"
                                data-pref-vat="excl"
                                data-prefs-endpoint="{{ $prefsEndpoint }}"
                                aria-pressed="{{ $vatMode === 'excl' ? 'true' : 'false' }}"
                                class="rounded-[2px] px-1.5 py-0.5 text-[11px] leading-none cursor-pointer {{ $vatMode === 'excl' ? 'bg-white text-[#003366] font-semibold' : 'text-white/85' }}"
                            >{{ __('ui.utility.vat_excl') }}</button>
                            <button
                                type="button"
                                data-pref-vat="incl"
                                data-prefs-endpoint="{{ $prefsEndpoint }}"
                                aria-pressed="{{ $vatMode === 'incl' ? 'true' : 'false' }}"
                                class="rounded-[2px] px-1.5 py-0.5 text-[11px] leading-none cursor-pointer {{ $vatMode === 'incl' ? 'bg-white text-[#003366] font-semibold' : 'text-white/85' }}"
                            >{{ __('ui.utility.vat_incl') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tier 2: Main Header (#FFFFFF, 68px) --}}
        <div class="bg-white">
            <div class="ew-container flex flex-wrap items-center justify-between gap-2 py-2 lg:min-h-[68px] lg:flex-nowrap lg:gap-4">
                <div class="flex items-center gap-2">
                    {{-- Mobile Menu Trigger (44x44px) --}}
                    <button
                        type="button"
                        data-drawer-open="ew-mobile-nav-drawer"
                        aria-controls="ew-mobile-nav-drawer"
                        aria-expanded="false"
                        aria-label="{{ __('ui.a11y.open_menu') }}"
                        class="inline-flex h-[44px] w-[44px] items-center justify-center rounded-[4px] border border-[#D0D7DE] text-[#003366] hover:bg-[#F4F6F9] lg:hidden"
                    >
                        <x-icon name="menu" size="20" />
                    </button>

                    <a href="/" class="inline-flex items-center shrink-0" aria-label="ElecWeb HUIT">
                        <img
                            src="/images/elecweb-huit-logo.svg"
                            alt="ElecWeb HUIT"
                            width="184"
                            height="34"
                            class="h-[32px] w-auto sm:h-[36px]"
                        >
                    </a>
                </div>

                {{-- Omnibox Predictive Search (45-55% width on desktop, full width row on mobile) --}}
                <div
                    data-omnibox
                    data-search-endpoint="{{ $searchEndpoint }}"
                    data-debounce-ms="200"
                    data-label-parts="{{ __('ui.search.group_parts') }}"
                    data-label-categories="{{ __('ui.search.group_categories') }}"
                    data-label-brands="{{ __('ui.search.group_brands') }}"
                    data-label-empty="{{ __('ui.search.no_results') }}"
                    data-label-view-all="{{ __('ui.search.view_all') }}"
                    class="relative order-3 w-full lg:order-2 lg:flex-1 lg:max-w-[680px]"
                >
                    <form action="/search" method="GET" role="search" class="flex h-[40px] w-full overflow-hidden rounded-[4px] border border-[#8C959F] bg-white focus-within:border-[#0070C0] focus-within:ring-1 focus-within:ring-[#0070C0]">
                        <select
                            name="category"
                            data-omnibox-category
                            aria-label="{{ __('ui.header.all_categories') }}"
                            class="hidden sm:block max-w-[155px] border-r border-[#D0D7DE] bg-[#F4F6F9] px-2.5 text-[13px] text-[#1A202C] focus:outline-none"
                        >
                            <option value="">{{ __('ui.header.all_categories') }}</option>
                            @foreach ($resolvedNavCategories as $cat)
                                <option value="{{ $cat['slug'] }}">{{ $cat['name'] }}</option>
                            @endforeach
                        </select>

                        <input
                            type="search"
                            name="q"
                            value="{{ $searchQuery }}"
                            data-omnibox-input
                            autocomplete="off"
                            role="combobox"
                            aria-autocomplete="list"
                            aria-expanded="false"
                            aria-controls="ew-omnibox-listbox"
                            aria-label="{{ __('ui.a11y.search_label') }}"
                            placeholder="{{ __('ui.header.search_placeholder') }}"
                            class="min-w-0 flex-1 px-3 text-[14px] text-[#1A202C] placeholder:text-[#4A5568]/75 focus:outline-none"
                        >

                        <button
                            type="submit"
                            aria-label="{{ __('ui.header.search_button') }}"
                            class="inline-flex h-full items-center gap-1.5 bg-[#004A85] px-3.5 text-[13px] font-semibold text-white hover:bg-[#003366] cursor-pointer"
                        >
                            <x-icon name="search" size="16" />
                            <span class="hidden sm:inline">{{ __('ui.header.search_button') }}</span>
                        </button>
                    </form>

                    <div
                        id="ew-omnibox-listbox"
                        role="listbox"
                        data-omnibox-dropdown
                        class="hidden absolute left-0 right-0 top-[calc(100%+4px)] z-40 max-h-[420px] overflow-y-auto rounded-[4px] border border-[#D0D7DE] bg-white shadow-[0_4px_12px_rgba(0,35,70,0.12)]"
                    ></div>
                </div>

                {{-- Account / BOM / Cart Actions --}}
                <div class="order-2 flex items-center gap-1.5 sm:gap-2 lg:order-3">
                    @if (auth()->check())
                        {{-- Mobile (< md): compact Account link (Logout is in Mobile Drawer & Account Drawer) --}}
                        <a
                            href="/account"
                            aria-label="Tài khoản {{ $userName ?: 'Thành viên' }}"
                            class="inline-flex md:hidden min-h-[44px] min-w-[44px] items-center justify-center rounded-[4px] px-2 text-[#1A202C] hover:bg-[#F4F6F9]"
                        >
                            <x-icon name="user" size="18" class="text-[#004A85]" />
                        </a>

                        {{-- Desktop (>= md): Account Dropdown with POST /logout --}}
                        <details class="relative hidden md:block" data-account-dropdown>
                            <summary
                                aria-label="Menu tài khoản {{ $userName ?: 'Thành viên' }}"
                                class="list-none inline-flex min-h-[44px] items-center gap-1.5 rounded-[4px] border border-transparent px-2.5 text-[13px] font-medium text-[#1A202C] hover:border-[#D0D7DE] hover:bg-[#F4F6F9] cursor-pointer"
                            >
                                <x-icon name="user" size="18" class="text-[#004A85]" />
                                <span class="max-w-[130px] truncate">{{ $userName ?: 'Tài khoản' }}</span>
                                <x-icon name="chevron-down" size="14" class="text-[#4A5568]" />
                            </summary>
                            <div class="absolute right-0 top-[calc(100%+4px)] z-50 w-56 rounded-[6px] border border-[#D0D7DE] bg-white p-1.5 shadow-[0_4px_12px_rgba(0,35,70,0.14)]">
                                <div class="border-b border-[#D0D7DE] px-2.5 py-2 mb-1">
                                    <div class="text-[13px] font-semibold text-[#003366] truncate">{{ $userName ?: 'Thành viên ElecWeb' }}</div>
                                    <div class="text-[11.5px] text-[#4A5568] truncate">{{ auth()->user()->email ?? '' }}</div>
                                </div>
                                <a href="/account" class="flex min-h-[40px] items-center rounded-[4px] px-2.5 text-[13px] text-[#1A202C] hover:bg-[#EBF3FA] hover:text-[#004A85]">Tổng quan tài khoản</a>
                                <a href="/account/orders" class="flex min-h-[40px] items-center rounded-[4px] px-2.5 text-[13px] text-[#1A202C] hover:bg-[#EBF3FA] hover:text-[#004A85]">Đơn hàng của tôi</a>
                                <a href="/account/boms" class="flex min-h-[40px] items-center rounded-[4px] px-2.5 text-[13px] text-[#1A202C] hover:bg-[#EBF3FA] hover:text-[#004A85]">Danh sách BOM đã lưu</a>
                                <a href="/account/quotes" class="flex min-h-[40px] items-center rounded-[4px] px-2.5 text-[13px] text-[#1A202C] hover:bg-[#EBF3FA] hover:text-[#004A85]">Báo giá (RFQ)</a>
                                <form method="POST" action="/logout" class="mt-1 border-t border-[#D0D7DE] pt-1.5">
                                    @csrf
                                    <button
                                        type="submit"
                                        data-logout-button="header"
                                        class="flex w-full min-h-[44px] items-center justify-center rounded-[4px] border border-[#B91C1C]/30 bg-[#FEE2E2]/50 px-3 text-[13px] font-semibold text-[#B91C1C] hover:bg-[#FEE2E2] cursor-pointer"
                                    >
                                        Đăng xuất
                                    </button>
                                </form>
                            </div>
                        </details>
                    @else
                        <a
                            href="/login"
                            aria-label="{{ __('ui.header.login_register') }}"
                            class="inline-flex min-h-[44px] items-center gap-1.5 rounded-[4px] px-2.5 text-[13px] font-medium text-[#1A202C] hover:bg-[#F4F6F9]"
                        >
                            <x-icon name="user" size="18" class="text-[#004A85]" />
                            <span class="hidden md:inline max-w-[130px] truncate">{{ __('ui.header.login_register') }}</span>
                        </a>
                    @endif

                    <a
                        href="/bom"
                        class="hidden sm:inline-flex h-[38px] items-center gap-1.5 rounded-[4px] border border-[#E66E00]/40 bg-[#FFF7ED] px-2.5 text-[13px] font-semibold text-[#9A3F00] hover:bg-[#FFEDD5]"
                    >
                        <x-icon name="bom" size="16" />
                        <span>{{ __('ui.header.bom') }}</span>
                    </a>

                    <a
                        href="/cart"
                        class="inline-flex h-[44px] items-center gap-1.5 rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] px-2.5 text-[13px] font-semibold text-[#003366] hover:bg-[#EBF3FA] lg:h-[38px]"
                    >
                        <x-icon name="cart" size="18" class="text-[#004A85]" />
                        <span class="sr-only sm:not-sr-only">{{ __('ui.header.cart') }}</span>
                        <span class="ew-mono inline-flex min-w-[20px] items-center justify-center rounded-[2px] bg-[#008037] px-1.5 py-0.5 text-[11px] font-bold text-white">
                            {{ $cartCount }}
                        </span>
                    </a>
                </div>
            </div>
        </div>

        {{-- Tier 3: Primary Nav (#004A85, 42px Desktop) --}}
        <nav aria-label="{{ __('ui.a11y.primary_nav') }}" class="hidden bg-[#004A85] text-white lg:block">
            <div class="ew-container relative flex h-[42px] items-center gap-1 text-[13.5px] font-semibold">
                {{-- Mega-Menu Root (Level 1-2 static, Level 3 lazy mounted) --}}
                <div data-mega-menu class="relative">
                    <button
                        type="button"
                        data-mega-trigger
                        aria-expanded="false"
                        aria-controls="ew-mega-panel"
                        class="inline-flex h-[42px] items-center gap-1.5 px-3 hover:bg-[#003366] cursor-pointer"
                    >
                        <x-icon name="layers" size="15" />
                        <span>{{ __('ui.nav.products') }}</span>
                        <x-icon name="chevron-down" size="14" />
                    </button>

                    <div
                        id="ew-mega-panel"
                        data-mega-panel
                        class="hidden absolute left-0 top-full z-40 w-[680px] rounded-b-[4px] border border-[#D0D7DE] bg-white text-[#1A202C] shadow-[0_4px_12px_rgba(0,35,70,0.12)]"
                    >
                        <div class="grid grid-cols-12">
                            <ul class="col-span-5 divide-y divide-[#D0D7DE]/60 border-r border-[#D0D7DE] bg-[#F4F6F9] py-1">
                                @foreach ($resolvedNavCategories as $cat)
                                    <li>
                                        <a
                                            href="{{ $cat['url'] }}"
                                            data-mega-category="{{ $cat['slug'] }}"
                                            data-mega-title="{{ $cat['name'] }}"
                                            class="flex items-center justify-between px-3 py-2 text-[13px] font-medium text-[#1A202C] hover:bg-[#EBF3FA] hover:text-[#004A85]"
                                        >
                                            <span>{{ $cat['name'] }}</span>
                                            <x-icon name="chevron-right" size="14" class="text-[#8C959F]" />
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                            <div data-mega-detail class="col-span-7 p-4">
                                <div data-mega-detail-title class="mb-2 border-b border-[#D0D7DE] pb-1.5 text-[14px] font-semibold text-[#004A85]">
                                    {{ $resolvedNavCategories[0]['name'] ?? __('ui.nav.products') }}
                                </div>
                                <ul data-mega-detail-list class="space-y-1"></ul>
                                <div class="mt-4 border-t border-[#D0D7DE] pt-2.5">
                                    <a href="/search" class="text-[12.5px] font-semibold text-[#0070C0] hover:underline">
                                        {{ __('ui.nav.view_all_categories') }} →
                                    </a>
                                </div>
                            </div>
                        </div>
                        <script type="application/json" data-mega-subcategories>@json($lazySubMap)</script>
                    </div>
                </div>

                <a href="/brands" class="inline-flex h-[42px] items-center px-3 hover:bg-[#003366]">{{ __('ui.nav.brands') }}</a>
                <a href="/bom" class="inline-flex h-[42px] items-center px-3 hover:bg-[#003366]">{{ __('ui.nav.bom_tool') }}</a>
                <a href="/search?sort=newest" class="inline-flex h-[42px] items-center px-3 hover:bg-[#003366]">{{ __('ui.nav.newest') }}</a>
                <a href="/tools" class="inline-flex h-[42px] items-center px-3 hover:bg-[#003366]">{{ __('ui.nav.tools') }}</a>
                <a href="/support#huit" class="inline-flex h-[42px] items-center gap-1.5 px-3 text-[#FDE68A] hover:bg-[#003366]">
                    <span>{{ __('ui.nav.huit_offers') }}</span>
                </a>
            </div>
        </nav>
    </header>

    {{-- Mobile Navigation Drawer (< 1024px) --}}
    <x-drawer id="ew-mobile-nav-drawer" :title="__('ui.brand.name')" side="left">
        <nav aria-label="{{ __('ui.a11y.primary_nav') }}" class="space-y-4">
            <div class="space-y-1">
                <a href="/search" class="flex min-h-[44px] items-center justify-between rounded-[4px] px-3 text-[14px] font-semibold text-[#004A85] bg-[#EBF3FA]">
                    <span>{{ __('ui.nav.products') }}</span>
                    <x-icon name="chevron-right" size="16" />
                </a>
                <a href="/brands" class="flex min-h-[44px] items-center rounded-[4px] px-3 text-[14px] text-[#1A202C] hover:bg-[#F4F6F9]">{{ __('ui.nav.brands') }}</a>
                <a href="/bom" class="flex min-h-[44px] items-center rounded-[4px] px-3 text-[14px] text-[#1A202C] hover:bg-[#F4F6F9]">{{ __('ui.nav.bom_tool') }}</a>
                <a href="/search?sort=newest" class="flex min-h-[44px] items-center rounded-[4px] px-3 text-[14px] text-[#1A202C] hover:bg-[#F4F6F9]">{{ __('ui.nav.newest') }}</a>
                <a href="/tools" class="flex min-h-[44px] items-center rounded-[4px] px-3 text-[14px] text-[#1A202C] hover:bg-[#F4F6F9]">{{ __('ui.nav.tools') }}</a>
                <a href="/support#huit" class="flex min-h-[44px] items-center rounded-[4px] px-3 text-[14px] font-semibold text-[#9A3F00] hover:bg-[#FFF7ED]">{{ __('ui.nav.huit_offers') }}</a>
            </div>

            <div class="border-t border-[#D0D7DE] pt-3">
                <div class="mb-2 px-3 text-[11.5px] font-semibold uppercase tracking-wide text-[#4A5568]">Danh mục chính</div>
                <ul class="space-y-0.5">
                    @foreach ($resolvedNavCategories as $cat)
                        <li>
                            <a href="{{ $cat['url'] }}" class="flex min-h-[44px] items-center justify-between rounded-[4px] px-3 text-[13.5px] text-[#1A202C] hover:bg-[#F4F6F9]">
                                <span>{{ $cat['name'] }}</span>
                                <x-icon name="chevron-right" size="15" class="text-[#8C959F]" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            

            <div class="border-t border-[#D0D7DE] pt-3 space-y-1">
                <a href="/track-order" class="flex min-h-[44px] items-center rounded-[4px] px-3 text-[13.5px] text-[#4A5568] hover:bg-[#F4F6F9]">{{ __('ui.utility.track_order') }}</a>
                <a href="/support" class="flex min-h-[44px] items-center rounded-[4px] px-3 text-[13.5px] text-[#4A5568] hover:bg-[#F4F6F9]">{{ __('ui.utility.support') }}</a>
                @if (auth()->check())
                    <a href="/account" class="flex min-h-[44px] items-center rounded-[4px] px-3 text-[13.5px] font-semibold text-[#004A85] hover:bg-[#EBF3FA]">Tài khoản ({{ $userName ?: 'Thành viên' }})</a>
                    <form method="POST" action="/logout" class="pt-1">
                        @csrf
                        <button
                            type="submit"
                            data-logout-button="mobile-drawer"
                            class="flex w-full min-h-[44px] items-center justify-center rounded-[4px] border border-[#B91C1C]/35 bg-[#FEE2E2]/60 px-3 text-[13.5px] font-semibold text-[#B91C1C] hover:bg-[#FEE2E2] cursor-pointer"
                        >
                            Đăng xuất
                        </button>
                    </form>
                @else
                    <a href="/login" class="flex min-h-[44px] items-center rounded-[4px] px-3 text-[13.5px] font-semibold text-[#004A85] hover:bg-[#EBF3FA]">{{ __('ui.header.login_register') }}</a>
                @endif
            </div>
        </nav>
    </x-drawer>

    {{-- Main Content --}}
    <main id="main-content" tabindex="-1" class="flex-1 bg-[#F4F6F9]">
        @if (isset($slot))
            {{ $slot }}
        @else
            @yield('content')
        @endif
    </main>

    {{-- Storefront Footer --}}
    <footer class="border-t border-[#00284F] bg-[#003366] text-white/90">
        <div class="ew-container grid grid-cols-1 gap-6 py-8 sm:grid-cols-2 lg:grid-cols-4 text-[13px]">
            <div class="space-y-2.5">
                <img src="/images/elecweb-huit-logo-white.svg" alt="ElecWeb HUIT" width="184" height="34" class="h-[34px] w-auto">
                <p class="text-[12.5px] leading-[19px] text-white/75">{{ __('ui.footer.about_desc') }}</p>
            </div>

            <div>
                <h2 class="mb-2.5 text-[13px] font-semibold uppercase tracking-wide text-white">{{ __('ui.footer.customer_service') }}</h2>
                <ul class="space-y-1.5 text-white/80">
                    <li><a href="/track-order" class="hover:text-white hover:underline">{{ __('ui.utility.track_order') }}</a></li>
                    <li><a href="/support" class="hover:text-white hover:underline">{{ __('ui.utility.support') }}</a></li>
                    <li><a href="/account/orders" class="hover:text-white hover:underline">{{ __('ui.account.menu_orders') }}</a></li>
                    <li><a href="/account/rma" class="hover:text-white hover:underline">{{ __('ui.account.menu_rma') }}</a></li>
                </ul>
            </div>

            <div>
                <h2 class="mb-2.5 text-[13px] font-semibold uppercase tracking-wide text-white">{{ __('ui.footer.engineering') }}</h2>
                <ul class="space-y-1.5 text-white/80">
                    <li><a href="/bom" class="hover:text-white hover:underline">{{ __('ui.nav.bom_tool') }}</a></li>
                    <li><a href="/compare" class="hover:text-white hover:underline">So sánh linh kiện</a></li>
                    <li><a href="/tools" class="hover:text-white hover:underline">{{ __('ui.nav.tools') }}</a></li>
                    <li><a href="/brands" class="hover:text-white hover:underline">{{ __('ui.nav.brands') }}</a></li>
                </ul>
            </div>

            <div>
                <h2 class="mb-2.5 text-[13px] font-semibold uppercase tracking-wide text-white">{{ __('ui.footer.policies') }}</h2>
                <ul class="space-y-1.5 text-white/80">
                    <li><a href="/support#vat" class="hover:text-white hover:underline">Chính sách hóa đơn VAT & B2B</a></li>
                    <li><a href="/support#esd" class="hover:text-white hover:underline">Tiêu chuẩn đóng gói ESD & Bảo hành</a></li>
                    <li><a href="/support#huit" class="hover:text-white hover:underline">Ưu đãi Sinh viên & Lab HUIT</a></li>
                </ul>
            </div>
        </div>

        <div class="border-t border-white/15 bg-[#00284F] py-3 text-[12px] text-white/70">
            <div class="ew-container flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <span>© {{ date('Y') }} {{ __('ui.footer.copyright') }}</span>
                <span class="ew-mono">140 Lê Trọng Tấn, Tân Phú, TP.HCM · HUIT</span>
            </div>
        </div>
    </footer>

    {{-- n8n AI Chatbot Floating Widget (renders when N8N_CHATBOT_ENABLED=true) --}}
    <x-n8n-chatbot-widget />
</div>
@endsection
