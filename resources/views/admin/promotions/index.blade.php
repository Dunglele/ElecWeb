@php
    $coupons = $coupons ?? collect();
    $cmsItems = $cmsItems ?? collect();
    $activeTab = $activeTab ?? 'promotions'; // promotions | cms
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

    <div class="flex flex-wrap gap-2 border-b border-[#D0D7DE] pb-2">
        <a href="/admin/promotions" class="inline-flex min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $activeTab === 'promotions' ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">Mã giảm giá</a>
        <a href="/admin/cms" class="inline-flex min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $activeTab === 'cms' ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">Banner &amp; Bài viết CMS</a>
    </div>

    @if ($activeTab === 'cms')
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
            <h2 class="text-[15px] font-semibold text-[#004A85]">Tạo / Cập nhật nội dung CMS</h2>
            <form method="POST" action="/admin/cms" data-submit-lock class="grid grid-cols-1 gap-3 sm:grid-cols-12 items-end">
                @csrf
                <div class="sm:col-span-3"><x-select name="type" label="Loại nội dung" :options="['hero_banner' => 'Banner Hero', 'utility_notice' => 'Thông báo Utility Bar', 'faq' => 'FAQ', 'guide' => 'Hướng dẫn kỹ thuật']" :required="true" /></div>
                <div class="sm:col-span-4"><x-input name="title" label="Tiêu đề" :required="true" /></div>
                <div class="sm:col-span-3"><x-input name="slug" label="Slug" :mono="true" :required="true" /></div>
                <div class="sm:col-span-2"><x-button type="submit" variant="primary" size="md" full-width>Lưu CMS</x-button></div>
            </form>
        </section>

        <x-table caption="Danh sách nội dung CMS">
            <x-slot:head><tr><th>Loại</th><th>Tiêu đề</th><th>Slug</th><th>Trạng thái</th></tr></x-slot:head>
            @forelse ($cmsItems as $item)
                <tr>
                    <td><x-badge variant="info">{{ $item->type }}</x-badge></td>
                    <td class="font-semibold">{{ $item->title }}</td>
                    <td class="ew-mono text-[12px] text-[#4A5568]">{{ $item->slug }}</td>
                    <td><x-badge :variant="$item->status === 'published' ? 'in-stock' : 'neutral'">{{ $item->status }}</x-badge></td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-[#4A5568] py-4">Chưa có nội dung CMS.</td></tr>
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
            <x-slot:head><tr><th>Code</th><th>Tên</th><th>Mức giảm</th><th>Đối tượng</th><th>Trạng thái</th></tr></x-slot:head>
            @forelse ($coupons as $cp)
                <tr>
                    <td class="ew-mono font-bold text-[#004A85]">{{ $cp->code }}</td>
                    <td>{{ $cp->name }}</td>
                    <td class="ew-mono">{{ $cp->discount_type === 'percent' ? $cp->discount_value . '%' : number_format(round((float) $cp->discount_value), 0, ',', '.') . ' ₫' }}</td>
                    <td><x-badge variant="neutral">{{ $cp->eligible_account_type ?? 'all' }}</x-badge></td>
                    <td><x-badge :variant="$cp->is_active ? 'in-stock' : 'neutral'">{{ $cp->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-[#4A5568] py-4">Chưa có mã giảm giá nào.</td></tr>
            @endforelse
        </x-table>
    @endif
</div>
@endsection
