@php
    $product = $product ?? null;
    $isEdit = $product !== null;
    $categories = $categories ?? collect();
    $brands = $brands ?? collect();
    $attributes = $attributes ?? collect();
    $crossReferences = ($isEdit && $product->relationLoaded('crossReferences')) ? $product->crossReferences : collect();
    $allProducts = $allProducts ?? collect();
    $formAction = $isEdit ? '/admin/products/' . $product->id : '/admin/products';
    $adminUser = auth()->user();
    $canUpdate = $adminUser !== null && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission('products.update');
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
                <div class="space-y-2">
                    <label for="ew-prod-img" class="block text-[13px] font-semibold">Ảnh linh kiện (tự động tách nền → đồng bộ lên Cloudinary)</label>
                    @if ($isEdit && filled($product->image_path))
                        <div class="flex items-center gap-3 rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-2.5">
                            <img
                                src="{{ $product->image_path }}"
                                alt="{{ $product->mpn }}"
                                class="h-16 w-16 rounded-[4px] border border-[#D0D7DE] bg-[repeating-conic-gradient(#e5e7eb_0%_25%,#ffffff_0%_50%)] [background-size:12px_12px] object-contain p-1"
                            >
                            <div class="min-w-0 text-[12px] text-[#4A5568]">
                                <div class="font-semibold text-[#1A202C]">Ảnh hiện tại</div>
                                <div class="ew-mono truncate">{{ $product->image_path }}</div>
                            </div>
                        </div>
                    @endif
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

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">{{ $errors->first() }}</div>
    @endif

    {{-- Section 6: Cross-References (only on Edit SKU, RBAC guarded by products.update) --}}
    @if ($isEdit)
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
            <h2 class="text-[16px] font-semibold text-[#004A85]">6. Tham chiếu chéo &amp; Linh kiện thay thế (Cross-Reference)</h2>

            @if ($canUpdate)
                <form method="POST" action="/admin/products/{{ $product->id }}/cross-references" data-submit-lock class="grid grid-cols-1 gap-3 rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3.5 sm:grid-cols-12 items-end">
                    @csrf
                    <div class="sm:col-span-3">
                        <x-select
                            name="relation_type"
                            label="Loại liên kết"
                            :required="true"
                            :options="[
                                'direct_replacement' => 'Thay thế trực tiếp (Pin-to-pin)',
                                'functional_equivalent' => 'Tương đương chức năng',
                                'accessory' => 'Phụ kiện đi kèm',
                                'mating_connector' => 'Đầu nối khớp (Mating)',
                                'upgrade' => 'Phiên bản nâng cấp',
                            ]"
                        />
                    </div>
                    <div class="sm:col-span-3">
                        <x-input name="target_brand_name" label="Hãng mục tiêu (nếu ngoài hệ thống)" placeholder="VD: STMicroelectronics" />
                    </div>
                    <div class="sm:col-span-3">
                        <x-input name="target_mpn" label="Mã MPN mục tiêu" placeholder="VD: STM32F103C8T6" :mono="true" />
                    </div>
                    <div class="sm:col-span-3">
                        <x-input name="related_product_id" type="number" min="1" label="ID SKU nội bộ (tùy chọn)" :mono="true" />
                    </div>
                    <div class="sm:col-span-8">
                        <x-input name="compatibility_notes" label="Ghi chú tương thích chân / điện áp" placeholder="VD: Giống sơ đồ chân LQFP-48, cùng điện áp 3.3V" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-checkbox name="is_verified" value="1" label="Đã kiểm chứng" :checked="true" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-button type="submit" variant="primary" size="md" full-width>+ Thêm liên kết</x-button>
                    </div>
                </form>
            @endif

            @if ($crossReferences->isEmpty())
                <p class="text-[13px] text-[#4A5568]">Chưa có linh kiện tham chiếu chéo nào cho mã {{ $product->mpn }}.</p>
            @else
                <x-table caption="Danh sách tham chiếu chéo">
                    <x-slot:head>
                        <tr>
                            <th>Loại liên kết</th>
                            <th>Hãng / MPN mục tiêu</th>
                            <th>Ghi chú tương thích</th>
                            @if ($canUpdate)<th class="text-right">Thao tác</th>@endif
                        </tr>
                    </x-slot:head>
                    @foreach ($crossReferences as $ref)
                        <tr>
                            <td><x-badge variant="info">{{ $ref->relation_type }}</x-badge></td>
                            <td>
                                <div class="ew-mono font-semibold text-[#004A85]">{{ $ref->relatedProduct->mpn ?? $ref->target_mpn ?? '—' }}</div>
                                <div class="text-[12px] text-[#4A5568]">{{ $ref->relatedProduct->brand->name ?? $ref->target_brand_name ?? '—' }}</div>
                            </td>
                            <td class="text-[#4A5568]">{{ $ref->compatibility_notes ?: '—' }}</td>
                            @if ($canUpdate)
                                <td class="text-right">
                                    <form method="POST" action="/admin/products/{{ $product->id }}/cross-references/{{ $ref->id }}" data-submit-lock class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="danger" size="sm">Xóa</x-button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </x-table>
            @endif
        </section>
    @endif
</div>
@endsection
