@php
    $activeKey = $activeModule ?? null;
    $currentPath = '/' . ltrim(request()->path(), '/');
    $adminName = $adminName ?? (auth()->check() ? (auth()->user()->name ?? 'Admin') : 'Quản trị viên');
    $adminRole = $adminRole ?? 'Admin';
    $pageTitle = $title ?? trim($__env->yieldContent('title', __('ui.brand.admin_title')));

    // All 9 Admin Modules from design.md Section 9.2
    $adminModules = [
        ['key' => 'dashboard', 'label' => __('ui.admin.module_dashboard'), 'url' => '/admin', 'icon' => 'dashboard'],
        ['key' => 'products', 'label' => __('ui.admin.module_products'), 'url' => '/admin/products', 'icon' => 'cpu'],
        ['key' => 'catalog', 'label' => __('ui.admin.module_catalog'), 'url' => '/admin/categories', 'icon' => 'layers', 'sub' => [
            ['label' => 'Danh mục', 'url' => '/admin/categories'],
            ['label' => 'Thuộc tính', 'url' => '/admin/attributes'],
            ['label' => 'Nhà sản xuất', 'url' => '/admin/brands'],
        ]],
        ['key' => 'inventory', 'label' => __('ui.admin.module_inventory'), 'url' => '/admin/inventory', 'icon' => 'warehouse'],
        ['key' => 'orders', 'label' => __('ui.admin.module_orders'), 'url' => '/admin/orders', 'icon' => 'truck'],
        ['key' => 'rfq_rma', 'label' => __('ui.admin.module_rfq_rma'), 'url' => '/admin/quotes', 'icon' => 'file-text', 'sub' => [
            ['label' => 'Báo giá (RFQ)', 'url' => '/admin/quotes'],
            ['label' => 'Đổi trả (RMA)', 'url' => '/admin/rma'],
        ]],
        ['key' => 'customers', 'label' => __('ui.admin.module_customers'), 'url' => '/admin/customers', 'icon' => 'users'],
        ['key' => 'promotions', 'label' => __('ui.admin.module_promotions'), 'url' => '/admin/promotions', 'icon' => 'tag', 'sub' => [
            ['label' => 'Khuyến mãi', 'url' => '/admin/promotions'],
            ['label' => 'Nội dung CMS', 'url' => '/admin/cms'],
        ]],
        ['key' => 'rbac', 'label' => __('ui.admin.module_rbac'), 'url' => '/admin/roles', 'icon' => 'settings', 'sub' => [
            ['label' => 'Phân quyền RBAC', 'url' => '/admin/roles'],
            ['label' => 'Cấu hình', 'url' => '/admin/settings'],
            ['label' => 'Audit Logs', 'url' => '/admin/audit-logs'],
        ]],
    ];

    $isModuleActive = function (array $mod) use ($activeKey, $currentPath) {
        if ($activeKey !== null) {
            return $activeKey === $mod['key'];
        }
        if ($mod['url'] === '/admin') {
            return $currentPath === '/admin';
        }
        if (str_starts_with($currentPath, $mod['url'])) {
            return true;
        }
        foreach ($mod['sub'] ?? [] as $s) {
            if (str_starts_with($currentPath, $s['url'])) {
                return true;
            }
        }
        return false;
    };
@endphp

@extends('layouts.base', [
    'title' => $pageTitle,
    'noindex' => true,
    'bodyClass' => 'bg-[#F4F6F9] text-[#1A202C]',
])

@section('body')
<div data-admin-shell data-sidebar-collapsed="false" class="ew-admin-shell flex min-h-screen">
    {{-- Desktop Admin Sidebar (#003366, 256px expanded / 64px collapsed) --}}
    <aside class="ew-admin-sidebar hidden lg:flex lg:w-[256px] lg:shrink-0 lg:flex-col bg-[#003366] text-white transition-[width] duration-150">
        <div class="flex h-[56px] items-center justify-between border-b border-white/15 px-3">
            <a href="/admin" class="ew-sidebar-brand-full inline-flex items-center gap-2 overflow-hidden">
                <img src="/images/elecweb-huit-logo-white.svg" alt="ElecWeb HUIT Admin" width="160" height="30" class="h-[28px] w-auto">
            </a>
            <a href="/admin" class="ew-sidebar-brand-compact hidden h-9 w-9 mx-auto items-center justify-center rounded-[4px] bg-[#0070C0] font-bold text-white" aria-label="ElecWeb Admin">
                EW
            </a>
        </div>

        <nav aria-label="{{ __('ui.a11y.admin_nav') }}" class="flex-1 overflow-y-auto px-2 py-3">
            <div class="ew-sidebar-section-title mb-2 px-2.5 text-[11px] font-semibold uppercase tracking-wider text-white/55">
                Backoffice (9 Modules)
            </div>
            <ul class="space-y-0.5">
                @foreach ($adminModules as $mod)
                    @php $active = $isModuleActive($mod); @endphp
                    <li>
                        <a
                            href="{{ $mod['url'] }}"
                            title="{{ $mod['label'] }}"
                            @if ($active) aria-current="page" @endif
                            class="ew-admin-nav-link flex items-center gap-2.5 rounded-[4px] px-2.5 py-2 text-[13px] transition-colors {{ $active ? 'bg-[#004A85] font-semibold text-white' : 'text-white/80 hover:bg-white/10 hover:text-white' }}"
                        >
                            <x-icon :name="$mod['icon']" size="17" class="shrink-0" />
                            <span class="ew-sidebar-label truncate">{{ $mod['label'] }}</span>
                        </a>
                        @if (! empty($mod['sub']) && $active)
                            <ul class="ew-sidebar-label mt-0.5 ml-7 space-y-0.5 border-l border-white/20 pl-2.5 pb-1">
                                @foreach ($mod['sub'] as $sub)
                                    <li>
                                        <a href="{{ $sub['url'] }}" class="block rounded-[2px] px-2 py-1 text-[12px] text-white/75 hover:bg-white/10 hover:text-white">
                                            {{ $sub['label'] }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="border-t border-white/15 p-2 space-y-1">
            <a href="/" class="ew-admin-nav-link flex min-h-[44px] items-center gap-2 rounded-[4px] px-2.5 text-[12.5px] text-white/80 hover:bg-white/10 hover:text-white">
                <x-icon name="chevron-left" size="15" />
                <span class="ew-sidebar-label">{{ __('ui.admin.back_to_store') }}</span>
            </a>
            <form method="POST" action="/admin/logout">
                @csrf
                <button
                    type="submit"
                    data-logout-button="admin-sidebar"
                    class="ew-admin-nav-link flex w-full min-h-[44px] items-center gap-2 rounded-[4px] px-2.5 text-[12.5px] font-semibold text-[#FCA5A5] hover:bg-white/10 hover:text-white cursor-pointer"
                >
                    <x-icon name="lock" size="15" class="shrink-0" />
                    <span class="ew-sidebar-label">Đăng xuất</span>
                </button>
            </form>
        </div>
    </aside>

    {{-- Admin Main Column --}}
    <div class="flex min-w-0 flex-1 flex-col">
        {{-- Admin Topbar (#FFFFFF, 56px) --}}
        <header class="sticky top-0 z-20 flex h-[56px] items-center justify-between gap-3 border-b border-[#D0D7DE] bg-white px-3 lg:px-5">
            <div class="flex min-w-0 flex-1 items-center gap-2">
                {{-- Mobile Admin Drawer Trigger --}}
                <button
                    type="button"
                    data-drawer-open="ew-admin-drawer"
                    aria-controls="ew-admin-drawer"
                    aria-expanded="false"
                    aria-label="{{ __('ui.a11y.open_menu') }}"
                    class="inline-flex h-[44px] w-[44px] items-center justify-center rounded-[4px] border border-[#D0D7DE] text-[#003366] hover:bg-[#F4F6F9] lg:hidden"
                >
                    <x-icon name="menu" size="20" />
                </button>

                {{-- Desktop Sidebar Collapse Toggle --}}
                <button
                    type="button"
                    data-admin-sidebar-toggle
                    aria-expanded="true"
                    aria-label="{{ __('ui.a11y.toggle_sidebar') }}"
                    class="hidden lg:inline-flex h-[36px] w-[36px] items-center justify-center rounded-[4px] border border-[#D0D7DE] text-[#4A5568] hover:bg-[#F4F6F9] hover:text-[#003366] cursor-pointer"
                >
                    <x-icon name="sidebar" size="17" />
                </button>

                {{-- Quick Admin Search --}}
                <form action="/admin/orders" method="GET" role="search" class="hidden sm:flex flex-1 max-w-md items-center">
                    <div class="relative w-full">
                        <span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-[#4A5568]">
                            <x-icon name="search" size="15" />
                        </span>
                        <input
                            type="search"
                            name="q"
                            aria-label="{{ __('ui.admin.search_placeholder') }}"
                            placeholder="{{ __('ui.admin.search_placeholder') }}"
                            class="h-[36px] w-full rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] pl-8 pr-3 text-[13px] text-[#1A202C] focus:bg-white focus:border-[#0070C0]"
                        >
                    </div>
                </form>
            </div>

            <div class="flex items-center gap-2">
                <a href="/admin/orders" aria-label="Thông báo quản trị" class="inline-flex h-[40px] w-[40px] items-center justify-center rounded-[4px] text-[#4A5568] hover:bg-[#F4F6F9] hover:text-[#004A85]">
                    <x-icon name="bell" size="18" />
                </a>
                <div class="flex items-center gap-2 border-l border-[#D0D7DE] pl-3 text-[13px]">
                    <div class="hidden sm:block text-right leading-tight">
                        <div class="font-semibold text-[#1A202C]">{{ $adminName }}</div>
                        <div class="text-[11px] text-[#4A5568]">{{ $adminRole }}</div>
                    </div>
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] bg-[#004A85] text-[12px] font-bold text-white">
                        {{ strtoupper(substr($adminName, 0, 2)) }}
                    </span>
                    <form method="POST" action="/admin/logout" class="inline-flex">
                        @csrf
                        <button
                            type="submit"
                            data-logout-button="admin-header"
                            class="inline-flex min-h-[44px] items-center rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 text-[12.5px] font-semibold text-[#B91C1C] hover:bg-[#FEE2E2] cursor-pointer"
                        >
                            Đăng xuất
                        </button>
                    </form>
                </div>
            </div>
        </header>

        {{-- Workspace (#F4F6F9, padding 20-24px) --}}
        <main id="main-content" tabindex="-1" class="flex-1 p-4 lg:p-6">
            @if (isset($slot))
                {{ $slot }}
            @else
                @yield('content')
            @endif
        </main>
    </div>
</div>

{{-- Mobile Admin Drawer (< 1024px) --}}
<x-drawer id="ew-admin-drawer" :title="__('ui.brand.admin_title')" side="left">
    <nav aria-label="{{ __('ui.a11y.admin_nav') }}" class="space-y-1">
        @foreach ($adminModules as $mod)
            @php $active = $isModuleActive($mod); @endphp
            <a
                href="{{ $mod['url'] }}"
                @if ($active) aria-current="page" @endif
                class="flex min-h-[44px] items-center gap-2.5 rounded-[4px] px-3 text-[13.5px] {{ $active ? 'bg-[#EBF3FA] font-semibold text-[#004A85]' : 'text-[#1A202C] hover:bg-[#F4F6F9]' }}"
            >
                <x-icon :name="$mod['icon']" size="17" />
                <span>{{ $mod['label'] }}</span>
            </a>
            @if (! empty($mod['sub']))
                <div class="ml-7 space-y-0.5 pb-1">
                    @foreach ($mod['sub'] as $sub)
                        <a href="{{ $sub['url'] }}" class="flex min-h-[38px] items-center rounded-[4px] px-2.5 text-[12.5px] text-[#4A5568] hover:bg-[#F4F6F9]">
                            {{ $sub['label'] }}
                        </a>
                    @endforeach
                </div>
            @endif
        @endforeach
        <div class="border-t border-[#D0D7DE] pt-2 space-y-1.5">
            <a href="/" class="flex min-h-[44px] items-center gap-2 rounded-[4px] px-3 text-[13.5px] font-medium text-[#004A85]">
                <x-icon name="chevron-left" size="16" />
                <span>{{ __('ui.admin.back_to_store') }}</span>
            </a>
            <form method="POST" action="/admin/logout">
                @csrf
                <button
                    type="submit"
                    data-logout-button="admin-drawer"
                    class="flex w-full min-h-[44px] items-center justify-center rounded-[4px] border border-[#B91C1C]/35 bg-[#FEE2E2]/60 px-3 text-[13.5px] font-semibold text-[#B91C1C] hover:bg-[#FEE2E2] cursor-pointer"
                >
                    Đăng xuất
                </button>
            </form>
        </div>
    </nav>
</x-drawer>
@endsection
