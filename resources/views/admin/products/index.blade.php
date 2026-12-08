@php
    $products = $products ?? collect();
    $q = is_scalar($v = request()->query('q', '')) ? trim((string) $v) : '';
    $lifecycle = is_scalar($v = request()->query('lifecycle_status', '')) ? trim((string) $v) : '';
    $adminUser = auth()->user();
    $can = static fn (string $perm): bool => $adminUser !== null && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission($perm);
@endphp

@extends('layouts.admin', [
    'title' => 'Quản lý Sản phẩm & Thông số | Admin',
    'activeModule' => 'products',
])

@section('content')
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Sản phẩm & Thông số']]" />
            <h1 class="mt-1 text-[#003366]">Danh mục Sản phẩm (SKU / MPN)</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($can('products.export'))
                <x-button href="/admin/products/export?format=csv" variant="outline" size="md">Export CSV</x-button>
                <x-button href="/admin/products/export?format=xlsx" variant="outline" size="md">Export XLSX</x-button>
            @endif
            @if ($can('products.create'))
                <x-button href="/admin/products/create" variant="primary" size="md">+ Thêm linh kiện</x-button>
            @endif
        </div>
    </div>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">{{ $errors->first() }}</div>
    @endif

    <form method="GET" action="/admin/products" class="grid grid-cols-1 gap-2.5 rounded-[6px] border border-[#D0D7DE] bg-white p-3.5 sm:grid-cols-12 items-end">
        <div class="sm:col-span-6"><x-input name="q" label="Tìm MPN / ElecWeb SKU / Tên" :value="$q" :mono="true" /></div>
        <div class="sm:col-span-3">
            <x-select name="lifecycle_status" label="Vòng đời" placeholder="Tất cả" :selected="$lifecycle" :options="['active' => 'Active', 'nrnd' => 'NRND', 'obsolete' => 'Obsolete', 'draft' => 'Draft']" />
        </div>
        <div class="sm:col-span-3 flex gap-1.5">
            <x-button type="submit" variant="primary" size="md" full-width>Lọc</x-button>
            <x-button href="/admin/products" variant="outline" size="md">Xóa</x-button>
        </div>
    </form>

    {{-- CSV / XLSX Import Bar --}}
    @if ($can('products.create'))
        <form method="POST" action="/admin/products/import" enctype="multipart/form-data" data-submit-lock class="flex flex-wrap items-center justify-between gap-2 rounded-[6px] border border-[#D0D7DE] bg-white px-3.5 py-2.5 text-[13px]">
            @csrf
            <div class="flex flex-wrap items-center gap-2">
                <label for="ew-prod-import" class="font-semibold text-[#004A85]">Import CSV / XLSX danh mục &amp; bậc giá:</label>
                <input id="ew-prod-import" type="file" name="file" accept=".csv,.xlsx,.txt" required class="text-[12.5px]">
            </div>
            <x-button type="submit" variant="outline" size="sm">Tải lên CSV / XLSX</x-button>
        </form>
    @endif

    @if (is_countable($products) && count($products) === 0)
        <x-empty-state icon="cpu" title="Chưa có sản phẩm nào khớp bộ lọc" />
    @else
        {{-- Bulk Lifecycle Status & Bulk Price Action Bars --}}
        @if ($can('products.update'))
            <div class="grid grid-cols-1 gap-2.5 lg:grid-cols-2">
                <form id="ew-bulk-status-form" method="POST" action="/admin/products/bulk-status" data-submit-lock class="flex flex-wrap items-center gap-2 rounded-[6px] border border-[#D0D7DE] bg-[#F4F6F9] px-3.5 py-2 text-[13px]">
                    @csrf
                    <span class="font-semibold text-[#1A202C]">Bulk vòng đời:</span>
                    <select name="lifecycle_status" aria-label="Chọn vòng đời hàng loạt" class="h-[34px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-[12.5px]">
                        <option value="active">Active</option>
                        <option value="nrnd">NRND</option>
                        <option value="obsolete">Obsolete</option>
                        <option value="draft">Draft</option>
                    </select>
                    <x-button type="submit" variant="primary" size="sm">Áp dụng vòng đời</x-button>
                </form>

                <form id="ew-bulk-price-form" method="POST" action="/admin/products/bulk-price" data-submit-lock class="flex flex-wrap items-center gap-2 rounded-[6px] border border-[#D0D7DE] bg-[#F4F6F9] px-3.5 py-2 text-[13px]">
                    @csrf
                    <span class="font-semibold text-[#1A202C]">Bulk giá:</span>
                    <select name="mode" aria-label="Chế độ đổi giá" class="h-[34px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-[12.5px]">
                        <option value="percent_increase">Tăng theo % (+)</option>
                        <option value="percent_decrease">Giảm theo % (-)</option>
                        <option value="fixed_delta">Cộng/Trừ VND (+/-)</option>
                        <option value="set_fixed">Đặt giá mới (VND)</option>
                    </select>
                    <input type="number" step="0.01" name="value" placeholder="VD: 5 hoặc -10" required aria-label="Giá trị thay đổi giá" class="h-[34px] w-28 rounded-[4px] border border-[#D0D7DE] bg-white px-2 ew-mono text-[12.5px]">
                    <label class="inline-flex items-center gap-1 text-[12px]">
                        <input type="checkbox" name="apply_to_tiers" value="1" checked class="accent-[#004A85]">
                        <span>Áp bậc giá</span>
                    </label>
                    <x-button type="submit" variant="outline" size="sm">Cập nhật giá</x-button>
                </form>
            </div>
        @endif

        <x-table caption="Danh sách sản phẩm quản trị">
            <x-slot:head>
                <tr>
                    @if ($can('products.update'))
                        <th class="w-10">Chọn</th>
                    @endif
                    <th>MPN / ElecWeb SKU</th>
                    <th>Hãng / Danh mục</th>
                    <th>Vòng đời</th>
                    <th class="text-right">Giá cơ bản</th>
                    <th class="text-right">Tồn khả dụng</th>
                    @if ($can('products.update') || $can('products.delete'))
                        <th class="text-right">Thao tác</th>
                    @endif
                </tr>
            </x-slot:head>
            @foreach ($products as $p)
                <tr>
                    @if ($can('products.update'))
                        <td>
                            <input
                                type="checkbox"
                                form="ew-bulk-status-form"
                                name="product_ids[]"
                                value="{{ $p->id }}"
                                aria-label="Chọn {{ $p->mpn }}"
                                class="h-4 w-4 accent-[#004A85]"
                            >
                        </td>
                    @endif
                    <td>
                        <div class="ew-mono font-bold text-[#004A85]">{{ $p->mpn }}</div>
                        <div class="ew-mono text-[11.5px] text-[#4A5568]">{{ $p->elecweb_sku }}</div>
                    </td>
                    <td>
                        <div class="font-medium">{{ $p->brand->name ?? '—' }}</div>
                        <div class="text-[12px] text-[#4A5568]">{{ $p->category->name ?? '—' }}</div>
                    </td>
                    <td><x-badge variant="info">{{ strtoupper((string) ($p->lifecycle_status ?? 'ACTIVE')) }}</x-badge></td>
                    <td class="text-right ew-mono font-semibold">{{ number_format(round((float) ($p->base_price ?? 0)), 0, ',', '.') }} ₫</td>
                    <td class="text-right ew-mono">{{ number_format((int) ($p->inventoryBalance->available ?? 0)) }}</td>
                    @if ($can('products.update') || $can('products.delete'))
                        <td class="text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                @if ($can('products.update'))
                                    <x-button href="/admin/products/{{ $p->id }}/edit" variant="outline" size="sm">Sửa</x-button>
                                @endif
                                @if ($can('products.delete'))
                                    <form method="POST" action="/admin/products/{{ $p->id }}" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="ghost" size="sm" class="text-[#B91C1C]">Xóa</x-button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @endforeach
        </x-table>

        @if (is_object($products) && method_exists($products, 'currentPage'))
            <x-pagination :paginator="$products" base-url="/admin/products" class="rounded-[4px] border border-[#D0D7DE]" />
        @endif
    @endif
</div>
@endsection
