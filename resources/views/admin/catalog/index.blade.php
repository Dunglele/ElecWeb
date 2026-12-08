@php
    $activeTab = $activeTab ?? 'categories'; // categories | attributes | brands
    $categories = $categories ?? collect();
    $attributes = $attributes ?? collect();
    $brands = $brands ?? collect();
    $adminUser = auth()->user();
    $can = static fn (string $perm): bool => $adminUser !== null && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission($perm);
@endphp

@extends('layouts.admin', [
    'title' => 'Danh mục, Thuộc tính & Hãng | Admin',
    'activeModule' => 'catalog',
])

@section('content')
<div class="space-y-4">
    <div>
        <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Danh mục, Thuộc tính & Hãng']]" />
        <h1 class="mt-1 text-[#003366]">Quản lý Danh mục, Bộ thuộc tính &amp; Nhà sản xuất</h1>
    </div>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">{{ $errors->first() }}</div>
    @endif

    <div class="flex flex-wrap gap-2 border-b border-[#D0D7DE] pb-2">
        <a href="/admin/categories" class="inline-flex min-h-[44px] md:min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $activeTab === 'categories' ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">Danh mục</a>
        <a href="/admin/attributes" class="inline-flex min-h-[44px] md:min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $activeTab === 'attributes' ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">Bộ thuộc tính (Schema)</a>
        <a href="/admin/brands" class="inline-flex min-h-[44px] md:min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $activeTab === 'brands' ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">Nhà sản xuất</a>
    </div>

    @if ($activeTab === 'attributes')
        @if ($can('attributes.create'))
            <form method="POST" action="/admin/attributes" data-submit-lock class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                @csrf
                <h2 class="text-[15px] font-semibold text-[#004A85]">+ Thêm thuộc tính Parametric</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-6 items-end">
                    <x-input name="code" label="Code (snake_case)" placeholder="supply_voltage" :mono="true" :required="true" />
                    <x-input name="name" label="Tên thông số" :required="true" />
                    <x-input name="unit" label="Đơn vị" placeholder="V, Ω, MHz" :mono="true" />
                    <x-select name="data_type" label="Kiểu dữ liệu" :options="['numeric' => 'numeric', 'string' => 'string', 'boolean' => 'boolean', 'range' => 'range']" :required="true" />
                    <x-select name="filter_type" label="Kiểu lọc" :options="['multi_select' => 'multi_select', 'range' => 'range', 'toggle' => 'toggle']" :required="true" />
                    <x-button type="submit" variant="primary" size="md" full-width>Tạo thuộc tính</x-button>
                </div>
                <x-checkbox name="is_sortable" value="1" label="Cho phép sắp xếp số học (is_sortable)" :checked="true" />
            </form>
        @endif

        <x-table caption="Khuôn mẫu thuộc tính Parametric">
            <x-slot:head>
                <tr><th>Mã (code)</th><th>Tên thông số</th><th>Đơn vị</th><th>Kiểu dữ liệu / Lọc</th><th>Sortable</th>@if ($can('attributes.update') || $can('attributes.delete'))<th class="text-right">Thao tác</th>@endif</tr>
            </x-slot:head>
            @foreach ($attributes as $attr)
                <tr>
                    <td class="ew-mono font-semibold text-[#004A85]">{{ $attr->code }}</td>
                    <td>{{ $attr->name }}</td>
                    <td class="ew-mono">{{ $attr->unit ?: '—' }}</td>
                    <td class="ew-mono text-[12px]">{{ $attr->data_type }} / {{ $attr->filter_type }}</td>
                    <td><x-badge :variant="$attr->is_sortable ? 'in-stock' : 'neutral'">{{ $attr->is_sortable ? 'Có' : 'Không' }}</x-badge></td>
                    @if ($can('attributes.update') || $can('attributes.delete'))
                        <td class="text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5 justify-end">
                                @if ($can('attributes.update'))
                                    <details class="inline-block text-left">
                                        <summary class="cursor-pointer rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 py-1 text-[12px] font-semibold text-[#004A85] hover:bg-[#F4F6F9]">Sửa</summary>
                                        <form method="POST" action="/admin/attributes/{{ $attr->id }}" data-submit-lock class="mt-2 min-w-[260px] rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-2">
                                            @csrf
                                            @method('PUT')
                                            <x-input name="code" label="Code" :value="$attr->code" :mono="true" :required="true" />
                                            <x-input name="name" label="Tên thông số" :value="$attr->name" :required="true" />
                                            <x-input name="unit" label="Đơn vị" :value="$attr->unit" :mono="true" />
                                            <x-select name="data_type" label="Kiểu dữ liệu" :selected="$attr->data_type" :options="['numeric' => 'numeric', 'string' => 'string', 'boolean' => 'boolean', 'range' => 'range']" :required="true" />
                                            <x-select name="filter_type" label="Kiểu lọc" :selected="$attr->filter_type" :options="['multi_select' => 'multi_select', 'range' => 'range', 'toggle' => 'toggle']" :required="true" />
                                            <x-checkbox name="is_sortable" value="1" label="Sortable" :checked="(bool) $attr->is_sortable" />
                                            <x-button type="submit" variant="primary" size="sm" full-width>Lưu thay đổi</x-button>
                                        </form>
                                    </details>
                                @endif
                                @if ($can('attributes.delete'))
                                    <form method="POST" action="/admin/attributes/{{ $attr->id }}" data-submit-lock class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="danger" size="sm">Xóa</x-button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @endforeach
        </x-table>

    @elseif ($activeTab === 'brands')
        @if ($can('brands.create'))
            <form method="POST" action="/admin/brands" data-submit-lock class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                @csrf
                <h2 class="text-[15px] font-semibold text-[#004A85]">+ Thêm Nhà sản xuất</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-5 items-end">
                    <x-input name="code" label="Mã hãng" placeholder="NXP" :mono="true" :required="true" />
                    <x-input name="name" label="Tên nhà sản xuất" :required="true" />
                    <x-input name="country" label="Quốc gia" placeholder="Netherlands" />
                    <x-input name="website_url" type="url" label="Website" placeholder="https://..." />
                    <x-button type="submit" variant="primary" size="md" full-width>Tạo hãng</x-button>
                </div>
                <x-checkbox name="is_featured" value="1" label="Hiển thị nổi bật trên Trang chủ" />
            </form>
        @endif

        <x-table caption="Danh sách nhà sản xuất">
            <x-slot:head>
                <tr><th>Mã</th><th>Tên nhà sản xuất</th><th>Slug</th><th>Quốc gia</th><th>Nổi bật</th>@if ($can('brands.update') || $can('brands.delete'))<th class="text-right">Thao tác</th>@endif</tr>
            </x-slot:head>
            @foreach ($brands as $b)
                <tr>
                    <td class="ew-mono font-semibold">{{ $b->code }}</td>
                    <td class="font-semibold text-[#004A85]">{{ $b->name }}</td>
                    <td class="ew-mono text-[12px] text-[#4A5568]">{{ $b->slug }}</td>
                    <td>{{ $b->country ?: '—' }}</td>
                    <td><x-badge :variant="$b->is_featured ? 'in-stock' : 'neutral'">{{ $b->is_featured ? 'Featured' : 'Normal' }}</x-badge></td>
                    @if ($can('brands.update') || $can('brands.delete'))
                        <td class="text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5 justify-end">
                                @if ($can('brands.update'))
                                    <details class="inline-block text-left">
                                        <summary class="cursor-pointer rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 py-1 text-[12px] font-semibold text-[#004A85] hover:bg-[#F4F6F9]">Sửa</summary>
                                        <form method="POST" action="/admin/brands/{{ $b->id }}" data-submit-lock class="mt-2 min-w-[260px] rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-2">
                                            @csrf
                                            @method('PUT')
                                            <x-input name="code" label="Mã hãng" :value="$b->code" :mono="true" :required="true" />
                                            <x-input name="name" label="Tên hãng" :value="$b->name" :required="true" />
                                            <x-input name="country" label="Quốc gia" :value="$b->country" />
                                            <x-input name="website_url" type="url" label="Website" :value="$b->website_url" />
                                            <x-checkbox name="is_featured" value="1" label="Featured" :checked="(bool) $b->is_featured" />
                                            <x-button type="submit" variant="primary" size="sm" full-width>Lưu hãng</x-button>
                                        </form>
                                    </details>
                                @endif
                                @if ($can('brands.delete'))
                                    <form method="POST" action="/admin/brands/{{ $b->id }}" data-submit-lock class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="danger" size="sm">Xóa</x-button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @endforeach
        </x-table>

    @else
        @if ($can('categories.create'))
            <form method="POST" action="/admin/categories" data-submit-lock class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                @csrf
                <h2 class="text-[15px] font-semibold text-[#004A85]">+ Thêm Danh mục mới</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-5 items-end">
                    <x-select name="parent_id" label="Danh mục cha" placeholder="— Danh mục gốc —" :options="$categories->pluck('name', 'id')->all()" />
                    <x-input name="code" label="Mã danh mục" placeholder="CAT-NEW" :mono="true" :required="true" />
                    <x-input name="name" label="Tên danh mục" :required="true" />
                    <x-input name="slug" label="Slug (tùy chọn)" :mono="true" />
                    <x-button type="submit" variant="primary" size="md" full-width>Tạo danh mục</x-button>
                </div>
            </form>
        @endif

        <x-table caption="Cây danh mục linh kiện">
            <x-slot:head>
                <tr><th>Mã</th><th>Tên danh mục</th><th>Slug</th><th>Cấp</th><th class="text-right">Số SKU</th>@if ($can('categories.update') || $can('categories.delete'))<th class="text-right">Thao tác</th>@endif</tr>
            </x-slot:head>
            @foreach ($categories as $c)
                @php
                    $attachedAttrIds = $c->relationLoaded('attributes') ? $c->attributes->pluck('id')->all() : [];
                    $parentOptions = $categories->where('id', '!=', $c->id)->pluck('name', 'id')->all();
                @endphp
                <tr>
                    <td class="ew-mono font-semibold">{{ $c->code }}</td>
                    <td class="font-semibold text-[#004A85]">{{ str_repeat('— ', (int) ($c->level ?? 0)) }}{{ $c->name }}</td>
                    <td class="ew-mono text-[12px] text-[#4A5568]">{{ $c->slug }}</td>
                    <td class="ew-mono">Level {{ $c->level ?? 0 }}</td>
                    <td class="text-right ew-mono">{{ number_format((int) ($c->products_count ?? 0)) }}</td>
                    @if ($can('categories.update') || $can('categories.delete'))
                        <td class="text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5 justify-end">
                                @if ($can('categories.update'))
                                    <details class="inline-block text-left">
                                        <summary class="cursor-pointer rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 py-1 text-[12px] font-semibold text-[#004A85] hover:bg-[#F4F6F9]">Sửa / Schema</summary>
                                        <div class="mt-2 min-w-[290px] rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-3">
                                            <form method="POST" action="/admin/categories/{{ $c->id }}" data-submit-lock class="space-y-2">
                                                @csrf
                                                @method('PUT')
                                                <p class="text-[12px] font-semibold text-[#003366]">Cập nhật danh mục</p>
                                                <x-select name="parent_id" label="Danh mục cha" placeholder="— Danh mục gốc —" :selected="$c->parent_id" :options="$parentOptions" />
                                                <x-input name="code" label="Mã" :value="$c->code" :mono="true" :required="true" />
                                                <x-input name="name" label="Tên danh mục" :value="$c->name" :required="true" />
                                                <x-input name="slug" label="Slug" :value="$c->slug" :mono="true" />
                                                <x-button type="submit" variant="primary" size="sm" full-width>Lưu danh mục</x-button>
                                            </form>
                                            @if ($attributes->isNotEmpty())
                                                <form method="POST" action="/admin/categories/{{ $c->id }}/attributes" data-submit-lock class="border-t border-[#D0D7DE] pt-2.5 space-y-2">
                                                    @csrf
                                                    <p class="text-[12px] font-semibold text-[#003366]">Khuôn mẫu thông số (Schema)</p>
                                                    <div class="max-h-36 overflow-y-auto space-y-1.5 rounded-[4px] border border-[#D0D7DE] bg-white p-2">
                                                        @foreach ($attributes as $idx => $a)
                                                            <label class="flex items-center gap-2 text-[12px] text-[#1A202C]">
                                                                <input type="checkbox" name="schema[{{ $idx }}][attribute_id]" value="{{ $a->id }}" @checked(in_array($a->id, $attachedAttrIds, true)) class="h-4 w-4 accent-[#004A85]" />
                                                                <span class="ew-mono text-[11.5px]">{{ $a->code }}</span>
                                                                <span class="text-[#4A5568]">({{ $a->name }})</span>
                                                                <input type="hidden" name="schema[{{ $idx }}][is_filterable]" value="1" />
                                                                <input type="hidden" name="schema[{{ $idx }}][show_in_table]" value="1" />
                                                                <input type="hidden" name="schema[{{ $idx }}][display_order]" value="{{ $idx }}" />
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                    <x-button type="submit" variant="secondary" size="sm" full-width>Đồng bộ Schema</x-button>
                                                </form>
                                            @endif
                                        </div>
                                    </details>
                                @endif
                                @if ($can('categories.delete'))
                                    <form method="POST" action="/admin/categories/{{ $c->id }}" data-submit-lock class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="danger" size="sm">Xóa</x-button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @endforeach
        </x-table>
    @endif
</div>
@endsection
