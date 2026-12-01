@php
    $product = $product ?? null;
    $isEdit = $product !== null;
    $categories = $categories ?? collect();
    $brands = $brands ?? collect();
    $attributes = $attributes ?? collect();
    $formAction = $isEdit ? '/admin/products/' . $product->id : '/admin/products';
@endphp

@extends('layouts.admin', [
    'title' => ($isEdit ? 'Sửa linh kiện ' . $product->mpn : 'Thêm linh kiện mới') . ' | Admin',
    'activeModule' => 'products',
])

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Sản phẩm', 'url' => '/admin/products'], ['label' => $isEdit ? $product->mpn : 'Thêm mới']]" />
            <h1 class="mt-1 text-[#003366]">{{ $isEdit ? 'Chỉnh sửa linh kiện: ' . $product->mpn : 'Thêm linh kiện mới (5 Phần kỹ thuật)' }}</h1>
        </div>
        <x-button href="/admin/products" variant="outline" size="md">← Danh sách sản phẩm</x-button>
    </div>

    <form method="POST" action="{{ $formAction }}" enctype="multipart/form-data" data-submit-lock class="space-y-5">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        {{-- Section 1: Basic Info --}}
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
            <h2 class="text-[16px] font-semibold text-[#004A85]">1. Thông tin cơ bản</h2>
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-3">
                <x-input name="mpn" label="Mã nhà sản xuất (MPN)" :value="$product->mpn ?? ''" :mono="true" :required="true" />
                <x-input name="elecweb_sku" label="ElecWeb SKU" :value="$product->elecweb_sku ?? ''" :mono="true" :required="true" />
                <x-select name="lifecycle_status" label="Trạng thái vòng đời" :selected="$product->lifecycle_status ?? 'active'" :options="['active' => 'Active', 'nrnd' => 'NRND', 'obsolete' => 'Obsolete', 'draft' => 'Draft']" />
                <x-select name="brand_id" label="Nhà sản xuất" :selected="$product->brand_id ?? ''" :options="$brands->pluck('name', 'id')->all()" :required="true" />
                <x-select name="category_id" label="Danh mục" :selected="$product->category_id ?? ''" :options="$categories->pluck('name', 'id')->all()" :required="true" />
                <x-input name="packaging_type" label="Quy cách đóng gói" :value="$product->packaging_type ?? 'Cut Tape'" />
                <x-input name="moq" type="number" min="1" label="MOQ" :value="$product->moq ?? 1" :mono="true" :required="true" />
                <x-input name="order_multiple" type="number" min="1" label="Bội số đặt hàng" :value="$product->order_multiple ?? 1" :mono="true" :required="true" />
                <x-input name="base_price" type="number" step="0.01" label="Đơn giá cơ bản (VND chưa VAT)" :value="$product->base_price ?? ''" :mono="true" :required="true" />
            </div>
            <x-input name="name" label="Tên sản phẩm" :value="$product->name ?? ''" :required="true" />
            <x-input name="short_description" label="Mô tả ngắn kỹ thuật" :value="$product->short_description ?? ''" />
            <div class="flex flex-wrap gap-4">
                <x-checkbox name="rohs_compliant" value="1" label="Tuân thủ RoHS" :checked="(bool) ($product->rohs_compliant ?? true)" />
                <x-checkbox name="esd_sensitive" value="1" label="Nhạy cảm tĩnh điện (ESD)" :checked="(bool) ($product->esd_sensitive ?? false)" />
                <x-checkbox name="is_new" value="1" label="Đánh dấu sản phẩm mới" :checked="(bool) ($product->is_new ?? false)" />
            </div>
        </section>

        {{-- Section 2: Tier Pricing --}}
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-3">
            <h2 class="text-[16px] font-semibold text-[#004A85]">2. Bảng giá bậc thang (Tier Pricing)</h2>
            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                @foreach ([0 => 1, 1 => 10, 2 => 100] as $i => $defaultMin)
                    @php $tier = ($isEdit && $product->relationLoaded('priceTiers')) ? $product->priceTiers->get($i) : null; @endphp
                    <div class="rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-2">
                        <x-input name="tiers[{{ $i }}][min_qty]" type="number" min="1" label="Bậc {{ $i + 1 }} — SL tối thiểu" :value="$tier->min_qty ?? $defaultMin" :mono="true" />
                        <x-input name="tiers[{{ $i }}][unit_price]" type="number" step="0.01" label="Đơn giá (VND)" :value="$tier->unit_price ?? ''" :mono="true" />
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Section 3: Parametric Specs --}}
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-3">
            <h2 class="text-[16px] font-semibold text-[#004A85]">3. Thông số kỹ thuật (Parametric Attributes)</h2>
            @if ($attributes->isEmpty())
                <p class="text-[13px] text-[#4A5568]">Chọn danh mục để nạp danh sách thuộc tính khuôn mẫu từ backend.</p>
            @else
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    @foreach ($attributes as $attr)
                        <x-input name="attributes[{{ $attr->id }}][value_text]" :label="$attr->name . ($attr->unit ? ' (' . $attr->unit . ')' : '')" :mono="true" />
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Section 4: Media & Datasheet --}}
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-3">
            <h2 class="text-[16px] font-semibold text-[#004A85]">4. Hình ảnh, Pinout &amp; Datasheet PDF</h2>
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <div class="space-y-1">
                    <label for="ew-prod-img" class="block text-[13px] font-semibold">Ảnh linh kiện (WebP/PNG/JPG)</label>
                    <input id="ew-prod-img" type="file" name="image" accept=".webp,.png,.jpg,.jpeg" class="block w-full text-[13px]">
                </div>
                <div class="space-y-1">
                    <label for="ew-prod-ds" class="block text-[13px] font-semibold">Tệp Datasheet PDF</label>
                    <input id="ew-prod-ds" type="file" name="datasheet_pdf" accept="application/pdf" class="block w-full text-[13px]">
                </div>
            </div>
        </section>

        {{-- Section 5: SEO --}}
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-3">
            <h2 class="text-[16px] font-semibold text-[#004A85]">5. SEO &amp; Metadata</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-input name="meta_title" label="Meta Title" :value="$product->meta_title ?? ''" />
                <x-input name="meta_description" label="Meta Description" :value="$product->meta_description ?? ''" />
            </div>
        </section>

        <div class="flex justify-end gap-2">
            <x-button href="/admin/products" variant="outline" size="lg">Hủy</x-button>
            <x-button type="submit" variant="cta" size="lg">{{ $isEdit ? 'Lưu cập nhật SKU' : 'Tạo linh kiện mới' }}</x-button>
        </div>
    </form>
</div>
@endsection
