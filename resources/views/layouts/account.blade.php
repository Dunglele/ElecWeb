@php
    $activeKey = $activeMenu ?? null;
    $currentPath = '/' . ltrim(request()->path(), '/');
    $accountMenus = [
        ['key' => 'overview', 'label' => __('ui.account.menu_overview'), 'url' => '/account', 'icon' => 'dashboard'],
        ['key' => 'profile', 'label' => __('ui.account.menu_profile'), 'url' => '/account/profile', 'icon' => 'user'],
        ['key' => 'orders', 'label' => __('ui.account.menu_orders'), 'url' => '/account/orders', 'icon' => 'package'],
        ['key' => 'boms', 'label' => __('ui.account.menu_boms'), 'url' => '/account/boms', 'icon' => 'bom'],
        ['key' => 'quotes', 'label' => __('ui.account.menu_quotes'), 'url' => '/account/quotes', 'icon' => 'file-text'],
        ['key' => 'addresses', 'label' => __('ui.account.menu_addresses'), 'url' => '/account/addresses', 'icon' => 'map-pin'],
        ['key' => 'watchlist', 'label' => __('ui.account.menu_watchlist'), 'url' => '/account/watchlist', 'icon' => 'heart'],
        ['key' => 'rma', 'label' => __('ui.account.menu_rma'), 'url' => '/account/rma', 'icon' => 'rotate-ccw'],
        ['key' => 'security', 'label' => __('ui.account.menu_security'), 'url' => '/account/security', 'icon' => 'lock'],
    ];

    $isMenuActive = function (array $item) use ($activeKey, $currentPath) {
        if ($activeKey !== null) {
            return $activeKey === $item['key'];
        }
        if ($item['url'] === '/account') {
            return $currentPath === '/account';
        }
        return str_starts_with($currentPath, $item['url']);
    };

    $accountName = $accountName ?? (auth()->check() ? (auth()->user()->name ?? 'Thành viên ElecWeb') : 'Khách hàng ElecWeb');
    $accountTier = $accountTier ?? 'Thành viên';
@endphp

@extends('layouts.storefront', [
    'title' => $title ?? trim($__env->yieldContent('title', __('ui.account.title'))),
    'noindex' => true,
])

@section('content')
<div class="ew-container py-4 lg:py-6">
    {{-- Mobile Account Menu Trigger & Horizontal Quick Strip (< 1024px) --}}
    <div class="mb-4 flex items-center justify-between gap-2 rounded-[6px] border border-[#D0D7DE] bg-white p-2.5 lg:hidden">
        <div class="min-w-0">
            <div class="text-[13px] font-semibold text-[#1A202C] truncate">{{ $accountName }}</div>
            <div class="text-[11.5px] text-[#004A85]">{{ $accountTier }}</div>
        </div>
        <button
            type="button"
            data-drawer-open="ew-account-drawer"
            aria-controls="ew-account-drawer"
            aria-expanded="false"
            class="inline-flex h-[44px] items-center gap-1.5 rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] px-3 text-[13px] font-semibold text-[#004A85]"
        >
            <x-icon name="menu" size="17" />
            <span>{{ __('ui.account.open_menu') }}</span>
        </button>
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-[240px_minmax(0,1fr)]">
        {{-- Desktop Account Sidebar (240px, 9 menus) --}}
        <aside class="hidden lg:block">
            <div class="rounded-[6px] border border-[#D0D7DE] bg-white overflow-hidden">
                <div class="border-b border-[#D0D7DE] bg-[#003366] px-4 py-3 text-white">
                    <div class="text-[14px] font-semibold truncate">{{ $accountName }}</div>
                    <div class="mt-0.5 inline-block rounded-[2px] bg-[#0070C0] px-1.5 py-0.5 text-[11px] font-semibold">
                        {{ $accountTier }}
                    </div>
                </div>

                <nav aria-label="{{ __('ui.a11y.account_nav') }}" class="p-2">
                    <ul class="space-y-0.5">
                        @foreach ($accountMenus as $item)
                            @php $active = $isMenuActive($item); @endphp
                            <li>
                                <a
                                    href="{{ $item['url'] }}"
                                    @if ($active) aria-current="page" @endif
                                    class="flex items-center gap-2.5 rounded-[4px] px-3 py-2 text-[13px] transition-colors {{ $active ? 'bg-[#EBF3FA] font-semibold text-[#004A85]' : 'text-[#1A202C] hover:bg-[#F4F6F9]' }}"
                                >
                                    <x-icon :name="$item['icon']" size="16" class="{{ $active ? 'text-[#004A85]' : 'text-[#4A5568]' }}" />
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </nav>

                <div class="border-t border-[#D0D7DE] p-2">
                    <form method="POST" action="/logout">
                        @csrf
                        <button
                            type="submit"
                            data-logout-button="account-sidebar"
                            class="flex w-full min-h-[44px] items-center justify-center gap-2 rounded-[4px] border border-[#B91C1C]/30 bg-white px-3 text-[13px] font-semibold text-[#B91C1C] hover:bg-[#FEE2E2] cursor-pointer"
                        >
                            <span>Đăng xuất</span>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        {{-- Account Page Content --}}
        <div class="min-w-0">
            @if (isset($slot))
                {{ $slot }}
            @else
                @yield('account_content')
            @endif
        </div>
    </div>
</div>

{{-- Mobile Account Drawer --}}
<x-drawer id="ew-account-drawer" :title="__('ui.account.title')" side="left">
    <nav aria-label="{{ __('ui.a11y.account_nav') }}">
        <ul class="space-y-1">
            @foreach ($accountMenus as $item)
                @php $active = $isMenuActive($item); @endphp
                <li>
                    <a
                        href="{{ $item['url'] }}"
                        @if ($active) aria-current="page" @endif
                        class="flex min-h-[44px] items-center gap-2.5 rounded-[4px] px-3 text-[13.5px] {{ $active ? 'bg-[#EBF3FA] font-semibold text-[#004A85]' : 'text-[#1A202C] hover:bg-[#F4F6F9]' }}"
                    >
                        <x-icon :name="$item['icon']" size="17" />
                        <span>{{ $item['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        <div class="mt-3 border-t border-[#D0D7DE] pt-3">
            <form method="POST" action="/logout">
                @csrf
                <button
                    type="submit"
                    data-logout-button="account-drawer"
                    class="flex w-full min-h-[44px] items-center justify-center rounded-[4px] border border-[#B91C1C]/35 bg-[#FEE2E2]/60 px-3 text-[13.5px] font-semibold text-[#B91C1C] hover:bg-[#FEE2E2] cursor-pointer"
                >
                    Đăng xuất
                </button>
            </form>
        </div>
    </nav>
</x-drawer>
@endsection
