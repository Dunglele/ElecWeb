@php
    $coupons = $coupons ?? collect();
    $cmsItems = $cmsItems ?? collect();
    $activeTab = $activeTab ?? 'promotions'; // promotions | cms
    $adminUser = auth()->user();
    $can = static fn (string $perm): bool => $adminUser !== null && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission($perm);
@endphp

@extends('layouts.admin', [
    'title' => 'Khuyến mãi & Nội dung CMS | Admin',
    'activeModule' => 'promotions',
])

@section('content')
<div class="space-y-5">
    <div>
        <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Khuyến mãi & CMS']]" />
        <h1 class="mt-1 text-[#003366]">Quản lý Khuyến mãi &amp; Nội dung (CMS)</h1>
    </div>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">{{ $errors->first() }}</div>
    @endif

    <div class="flex flex-wrap gap-2 border-b border-[#D0D7DE] pb-2">
        <a href="/admin/promotions" class="inline-flex min-h-[44px] md:min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $activeTab === 'promotions' ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">Mã giảm giá</a>
        <a href="/admin/cms" class="inline-flex min-h-[44px] md:min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $activeTab === 'cms' ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">Banner &amp; Bài viết CMS</a>
    </div>

    @if ($activeTab === 'cms')
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
            <h2 class="text-[15px] font-semibold text-[#004A85]">Tạo / Cập nhật nội dung CMS</h2>
            <form method="POST" action="/admin/cms" data-submit-lock class="grid grid-cols-1 gap-3 sm:grid-cols-12 items-end">
                @csrf
                <div class="sm:col-span-3"><x-select name="type" label="Loại nội dung" :options="['hero_banner' => 'Banner Hero', 'utility_notice' => 'Thông báo Utility Bar', 'faq' => 'FAQ', 'guide' => 'Hướng dẫn kỹ thuật', 'policy' => 'Chính sách']" :required="true" /></div>
                <div class="sm:col-span-4"><x-input name="title" label="Tiêu đề" :required="true" /></div>
                <div class="sm:col-span-3"><x-input name="slug" label="Slug" :mono="true" :required="true" /></div>
                <div class="sm:col-span-2"><x-button type="submit" variant="primary" size="md" full-width>Lưu CMS</x-button></div>
            </form>
        </section>

        <x-table caption="Danh sách nội dung CMS">
            <x-slot:head><tr><th>Loại</th><th>Tiêu đề</th><th>Slug</th><th>Trạng thái</th><th class="text-right">Thao tác</th></tr></x-slot:head>
            @forelse ($cmsItems as $item)
                <tr>
                    <td><x-badge variant="info">{{ $item->type }}</x-badge></td>
                    <td class="font-semibold">{{ $item->title }}</td>
                    <td class="ew-mono text-[12px] text-[#4A5568]">{{ $item->slug }}</td>
                    <td><x-badge :variant="$item->status === 'published' ? 'in-stock' : 'neutral'">{{ $item->status }}</x-badge></td>
                    <td class="text-right whitespace-nowrap">
                        <div class="inline-flex items-center gap-1.5 justify-end">
                            <details class="inline-block text-left">
                                <summary class="cursor-pointer rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 py-1 text-[12px] font-semibold text-[#004A85] hover:bg-[#F4F6F9]">Sửa</summary>
                                <form method="POST" action="/admin/cms/{{ $item->id }}" data-submit-lock class="mt-2 min-w-[260px] rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-2">
                                    @csrf
                                    @method('PUT')
                                    <x-select name="type" label="Loại" :selected="$item->type" :options="['hero_banner' => 'Banner Hero', 'utility_notice' => 'Thông báo Utility Bar', 'faq' => 'FAQ', 'guide' => 'Hướng dẫn kỹ thuật', 'policy' => 'Chính sách']" :required="true" />
                                    <x-input name="title" label="Tiêu đề" :value="$item->title" :required="true" />
                                    <x-input name="slug" label="Slug" :value="$item->slug" :mono="true" :required="true" />
                                    <x-select name="status" label="Trạng thái" :selected="$item->status" :options="['published' => 'published', 'draft' => 'draft']" :required="true" />
                                    <x-button type="submit" variant="primary" size="sm" full-width>Lưu CMS</x-button>
                                </form>
                            </details>
                            <form method="POST" action="/admin/cms/{{ $item->id }}" data-submit-lock class="inline">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" variant="danger" size="sm">Xóa</x-button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-[#4A5568] py-4">Chưa có nội dung CMS.</td></tr>
            @endforelse
        </x-table>
    @else
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
            <h2 class="text-[15px] font-semibold text-[#004A85]">Tạo mã khuyến mãi mới</h2>
            <form method="POST" action="/admin/promotions" data-submit-lock class="grid grid-cols-1 gap-3 sm:grid-cols-12 items-end">
                @csrf
                <div class="sm:col-span-2"><x-input name="code" label="Mã Code" :mono="true" :required="true" /></div>
                <div class="sm:col-span-3"><x-input name="name" label="Tên chương trình" :required="true" /></div>
                <div class="sm:col-span-2"><x-select name="discount_type" label="Loại giảm" :options="['percent' => '%', 'fixed' => 'VND']" :required="true" /></div>
                <div class="sm:col-span-2"><x-input name="discount_value" type="number" step="0.01" label="Giá trị" :mono="true" :required="true" /></div>
                <div class="sm:col-span-2"><x-select name="eligible_account_type" label="Đối tượng" :options="['all' => 'Tất cả', 'huit_student' => 'SV HUIT', 'b2b' => 'B2B']" /></div>
                <div class="sm:col-span-1"><x-button type="submit" variant="primary" size="md" full-width>Tạo</x-button></div>
            </form>
        </section>

        <x-table caption="Danh sách mã giảm giá">
            <x-slot:head><tr><th>Code</th><th>Tên</th><th>Mức giảm</th><th>Đối tượng</th><th>Trạng thái</th><th class="text-right">Thao tác</th></tr></x-slot:head>
            @forelse ($coupons as $cp)
                <tr>
                    <td class="ew-mono font-bold text-[#004A85]">{{ $cp->code }}</td>
                    <td>{{ $cp->name }}</td>
                    <td class="ew-mono">{{ $cp->discount_type === 'percent' ? $cp->discount_value . '%' : number_format(round((float) $cp->discount_value), 0, ',', '.') . ' ₫' }}</td>
                    <td><x-badge variant="neutral">{{ $cp->eligible_account_type ?? 'all' }}</x-badge></td>
                    <td><x-badge :variant="$cp->is_active ? 'in-stock' : 'neutral'">{{ $cp->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                    <td class="text-right whitespace-nowrap">
                        <div class="inline-flex items-center gap-1.5 justify-end">
                            <details class="inline-block text-left">
                                <summary class="cursor-pointer rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 py-1 text-[12px] font-semibold text-[#004A85] hover:bg-[#F4F6F9]">Sửa</summary>
                                <form method="POST" action="/admin/promotions/{{ $cp->id }}" data-submit-lock class="mt-2 min-w-[260px] rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-2">
                                    @csrf
                                    @method('PUT')
                                    <x-input name="code" label="Mã Code" :value="$cp->code" :mono="true" :required="true" />
                                    <x-input name="name" label="Tên chương trình" :value="$cp->name" :required="true" />
                                    <x-select name="discount_type" label="Loại giảm" :selected="$cp->discount_type" :options="['percent' => '%', 'fixed' => 'VND']" :required="true" />
                                    <x-input name="discount_value" type="number" step="0.01" label="Giá trị" :value="$cp->discount_value" :mono="true" :required="true" />
                                    <x-select name="eligible_account_type" label="Đối tượng" :selected="$cp->eligible_account_type ?? 'all'" :options="['all' => 'Tất cả', 'individual' => 'Cá nhân', 'huit_student' => 'SV HUIT', 'b2b' => 'B2B']" />
                                    <x-checkbox name="is_active" value="1" label="Đang kích hoạt" :checked="(bool) $cp->is_active" />
                                    <x-button type="submit" variant="primary" size="sm" full-width>Lưu mã</x-button>
                                </form>
                            </details>
                            <form method="POST" action="/admin/promotions/{{ $cp->id }}" data-submit-lock class="inline">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" variant="danger" size="sm">Xóa</x-button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-[#4A5568] py-4">Chưa có mã giảm giá nào.</td></tr>
            @endforelse
        </x-table>
    @endif
</div>
@endsection
