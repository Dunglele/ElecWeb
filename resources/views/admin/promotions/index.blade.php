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
        @php
            $focalOptions = [
                'center' => 'Giữa (center)',
                'top' => 'Trên (top)',
                'bottom' => 'Dưới (bottom)',
                'left' => 'Trái (left)',
                'right' => 'Phải (right)',
                'top-left' => 'Trên trái',
                'top-right' => 'Trên phải',
                'bottom-left' => 'Dưới trái',
                'bottom-right' => 'Dưới phải',
            ];
            $heroSlides = $cmsItems->where('type', 'hero_banner')->sortBy('sort_order')->values();
        @endphp

        @if ($can('cms.create'))
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-4">
                <div>
                    <h2 class="text-[15px] font-semibold text-[#004A85]">Tạo nội dung CMS / Slide Carousel Trang chủ (hero_banner)</h2>
                    <p class="text-[12px] text-[#4A5568]">Slide loại <span class="ew-mono font-semibold">hero_banner</span> ở trạng thái <span class="ew-mono">published</span> sẽ hiển thị ưu tiên trong Carousel phía trên Hero trang chủ (mặc định fallback 3 slide kỹ thuật nếu chưa có).</p>
                </div>

                <form method="POST" action="/admin/cms" enctype="multipart/form-data" data-submit-lock class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-12 items-end">
                        <div class="sm:col-span-3"><x-select name="type" label="Loại nội dung" :options="['hero_banner' => 'Banner Hero (Carousel)', 'utility_notice' => 'Thông báo Utility Bar', 'guide' => 'Hướng dẫn kỹ thuật', 'faq' => 'FAQ', 'policy' => 'Chính sách']" :required="true" /></div>
                        <div class="sm:col-span-4"><x-input name="title" label="Tiêu đề" :required="true" /></div>
                        <div class="sm:col-span-3"><x-input name="slug" label="Slug" :mono="true" :required="true" /></div>
                        <div class="sm:col-span-2"><x-select name="status" label="Trạng thái" :options="['draft' => 'Bản nháp (draft)', 'published' => 'Xuất bản (published)', 'archived' => 'Lưu trữ (archived)']" /></div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                        <div class="sm:col-span-6"><x-input name="summary" label="Mô tả ngắn / Phụ đề" /></div>
                        <div class="sm:col-span-3"><x-input name="badge_label" label="Nhãn góc trên (Badge)" placeholder="VD: Catalog & Parametric" /></div>
                        <div class="sm:col-span-3"><x-input name="published_at" type="datetime-local" label="Lịch xuất bản (tùy chọn)" /></div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                        <div class="sm:col-span-3"><x-input name="cta_label" label="Nhãn nút CTA chính" placeholder="VD: Xem chi tiết" /></div>
                        <div class="sm:col-span-3"><x-input name="link_url" label="URL nút CTA chính" placeholder="/search" :mono="true" /></div>
                        <div class="sm:col-span-3"><x-input name="secondary_cta_label" label="Nhãn CTA phụ (tùy chọn)" /></div>
                        <div class="sm:col-span-3"><x-input name="secondary_cta_url" label="URL CTA phụ" placeholder="/bom" :mono="true" /></div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                        <div class="sm:col-span-5"><x-input name="alt" label="Mô tả ảnh (Alt text A11y)" placeholder="Mô tả ngắn nội dung ảnh banner" /></div>
                        <div class="sm:col-span-4"><x-select name="focal_point" label="Điểm lấy nét (Focal point)" :options="$focalOptions" /></div>
                        <div class="sm:col-span-3"><x-input name="sort_order" type="number" min="0" value="0" label="Thứ tự hiển thị" :mono="true" /></div>
                    </div>

                    {{-- Cloudinary / Public Desktop & Mobile Image Uploaders --}}
                    <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                        <div data-media-uploader data-media-scope="cms_banner_desktop" data-media-endpoint="/admin/media/upload" class="rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-2">
                            <div class="text-[12.5px] font-semibold text-[#003366]">Ảnh Desktop (16:9 · JPG/PNG/WebP/AVIF ≤ 5MB)</div>
                            <input type="hidden" name="desktop_asset_id" data-media-asset-id value="">
                            <x-input name="image_path" label="URL ảnh Desktop (tự điền sau upload)" placeholder="https://res.cloudinary.com/..." :mono="true" data-media-url-input />
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="file" name="desktop_image_file" accept=".jpg,.jpeg,.png,.webp,.avif" data-media-file class="text-[12px] flex-1 min-w-[160px]">
                                <x-button type="button" variant="outline" size="sm" data-media-upload-btn>Upload Cloudinary</x-button>
                            </div>
                            <p data-media-status role="status" class="hidden text-[12px]"></p>
                            <img data-media-preview alt="Xem trước ảnh desktop" class="hidden h-24 w-44 rounded-[4px] border border-[#D0D7DE] object-cover bg-white">
                        </div>

                        <div data-media-uploader data-media-scope="cms_banner_mobile" data-media-endpoint="/admin/media/upload" class="rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-2">
                            <div class="text-[12.5px] font-semibold text-[#003366]">Ảnh Mobile (tùy chọn · fallback ảnh Desktop)</div>
                            <input type="hidden" name="mobile_asset_id" data-media-asset-id value="">
                            <x-input name="mobile_image_path" label="URL ảnh Mobile" placeholder="https://res.cloudinary.com/..." :mono="true" data-media-url-input />
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="file" name="mobile_image_file" accept=".jpg,.jpeg,.png,.webp,.avif" data-media-file class="text-[12px] flex-1 min-w-[160px]">
                                <x-button type="button" variant="outline" size="sm" data-media-upload-btn>Upload Cloudinary</x-button>
                            </div>
                            <p data-media-status role="status" class="hidden text-[12px]"></p>
                            <img data-media-preview alt="Xem trước ảnh mobile" class="hidden h-24 w-44 rounded-[4px] border border-[#D0D7DE] object-cover bg-white">
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <x-button type="submit" variant="primary" size="md">Lưu nội dung CMS</x-button>
                    </div>
                </form>
            </section>
        @endif

        {{-- Carousel Slide Reorder Bar (POST /admin/cms/reorder) --}}
        @if ($can('cms.update') && $heroSlides->count() > 1)
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-[15px] font-semibold text-[#004A85]">Sắp xếp thứ tự Slide Carousel Trang chủ</h2>
                    <span class="text-[12px] text-[#4A5568]">Dùng nút Lên/Xuống rồi nhấn Lưu thứ tự</span>
                </div>
                <form method="POST" action="/admin/cms/reorder" data-submit-lock class="space-y-2">
                    @csrf
                    <ul data-cms-reorder-list class="divide-y divide-[#D0D7DE] rounded-[4px] border border-[#D0D7DE]">
                        @foreach ($heroSlides as $slideItem)
                            <li data-cms-reorder-item class="flex flex-wrap items-center justify-between gap-2 bg-white px-3 py-2">
                                <input type="hidden" name="ids[]" value="{{ $slideItem->id }}">
                                <div class="min-w-0">
                                    <span class="font-semibold text-[#003366]">{{ $slideItem->title }}</span>
                                    <span class="ml-2 ew-mono text-[11.5px] text-[#4A5568]">({{ $slideItem->slug }})</span>
                                    <x-badge :variant="$slideItem->status === 'published' ? 'in-stock' : 'neutral'" class="ml-1.5">{{ $slideItem->status }}</x-badge>
                                </div>
                                <div class="inline-flex items-center gap-1">
                                    <x-button type="button" variant="outline" size="sm" data-move-dir="up" aria-label="Đưa {{ $slideItem->title }} lên trên">↑ Lên</x-button>
                                    <x-button type="button" variant="outline" size="sm" data-move-dir="down" aria-label="Đưa {{ $slideItem->title }} xuống dưới">↓ Xuống</x-button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <div class="flex justify-end">
                        <x-button type="submit" variant="primary" size="sm">Lưu thứ tự Carousel</x-button>
                    </div>
                </form>
            </section>
        @endif

        <x-table caption="Danh sách nội dung CMS">
            <x-slot:head><tr><th>Loại</th><th>Tiêu đề</th><th>Slug</th><th>Trạng thái</th>@if ($can('cms.update') || $can('cms.delete'))<th class="text-right">Thao tác</th>@endif</tr></x-slot:head>
            @forelse ($cmsItems as $item)
                @php
                    $meta = is_array($item->metadata_json ?? null) ? $item->metadata_json : [];
                @endphp
                <tr>
                    <td><x-badge variant="info">{{ $item->type }}</x-badge></td>
                    <td class="font-semibold">{{ $item->title }}</td>
                    <td class="ew-mono text-[12px] text-[#4A5568]">{{ $item->slug }}</td>
                    <td><x-badge :variant="$item->status === 'published' ? 'in-stock' : 'neutral'">{{ $item->status }}</x-badge></td>
                    @if ($can('cms.update') || $can('cms.delete'))
                        <td class="text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5 justify-end">
                                @if ($can('cms.update'))
                                    <details class="inline-block text-left">
                                        <summary class="cursor-pointer rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 py-2 md:py-1 text-[12px] font-semibold text-[#004A85] hover:bg-[#F4F6F9]">Sửa</summary>
                                        <form method="POST" action="/admin/cms/{{ $item->id }}" enctype="multipart/form-data" data-submit-lock class="mt-2 min-w-[300px] rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-2">
                                            @csrf
                                            @method('PUT')
                                            <x-select name="type" label="Loại" :selected="$item->type" :options="['hero_banner' => 'Banner Hero (Carousel)', 'utility_notice' => 'Thông báo Utility Bar', 'guide' => 'Hướng dẫn kỹ thuật', 'faq' => 'FAQ', 'policy' => 'Chính sách']" :required="true" />
                                            <x-input name="title" label="Tiêu đề" :value="$item->title" :required="true" />
                                            <x-input name="slug" label="Slug" :value="$item->slug" :mono="true" :required="true" />
                                            <x-input name="summary" label="Mô tả ngắn" :value="$item->summary" />
                                            <x-input name="cta_label" label="Nhãn CTA" :value="$meta['cta_label'] ?? ''" />
                                            <x-input name="link_url" label="URL CTA" :value="$item->link_url" :mono="true" />
                                            <x-input name="alt" label="Alt text ảnh" :value="$meta['alt'] ?? ''" />
                                            <x-select name="focal_point" label="Focal point" :selected="$meta['focal_point'] ?? 'center'" :options="$focalOptions" />
                                            <div data-media-uploader data-media-scope="cms_banner_desktop" data-media-endpoint="/admin/media/upload" data-confirm-replace="true" class="rounded-[4px] border border-[#D0D7DE] bg-white p-2 space-y-1.5">
                                                <input type="hidden" name="desktop_asset_id" data-media-asset-id value="{{ $meta['desktop_asset_id'] ?? '' }}">
                                                <x-input name="image_path" label="Ảnh Desktop URL" :value="$item->image_path" :mono="true" data-media-url-input />
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <input type="file" name="desktop_image_file" accept=".jpg,.jpeg,.png,.webp,.avif" data-media-file class="text-[11.5px] max-w-[170px]">
                                                    <x-button type="button" variant="outline" size="sm" data-media-upload-btn>Thay ảnh</x-button>
                                                </div>
                                                <p data-media-status role="status" class="hidden text-[11.5px]"></p>
                                            </div>
                                            <x-select name="status" label="Trạng thái" :selected="$item->status" :options="['published' => 'published', 'draft' => 'draft', 'archived' => 'archived']" :required="true" />
                                            <x-button type="submit" variant="primary" size="sm" full-width>Lưu CMS</x-button>
                                        </form>
                                    </details>
                                @endif
                                @if ($can('cms.delete'))
                                    <form method="POST" action="/admin/cms/{{ $item->id }}" data-submit-lock class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="danger" size="sm">Xóa</x-button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ ($can('cms.update') || $can('cms.delete')) ? 5 : 4 }}" class="text-center text-[#4A5568] py-4">Chưa có nội dung CMS.</td></tr>
            @endforelse
        </x-table>
    @else
        @if ($can('promotions.create'))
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
        @endif

        <x-table caption="Danh sách mã giảm giá">
            <x-slot:head><tr><th>Code</th><th>Tên</th><th>Mức giảm</th><th>Đối tượng</th><th>Trạng thái</th>@if ($can('promotions.update') || $can('promotions.delete'))<th class="text-right">Thao tác</th>@endif</tr></x-slot:head>
            @forelse ($coupons as $cp)
                <tr>
                    <td class="ew-mono font-bold text-[#004A85]">{{ $cp->code }}</td>
                    <td>{{ $cp->name }}</td>
                    <td class="ew-mono">{{ $cp->discount_type === 'percent' ? $cp->discount_value . '%' : number_format(round((float) $cp->discount_value), 0, ',', '.') . ' ₫' }}</td>
                    <td><x-badge variant="neutral">{{ $cp->eligible_account_type ?? 'all' }}</x-badge></td>
                    <td><x-badge :variant="$cp->is_active ? 'in-stock' : 'neutral'">{{ $cp->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                    @if ($can('promotions.update') || $can('promotions.delete'))
                        <td class="text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5 justify-end">
                                @if ($can('promotions.update'))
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
                                @endif
                                @if ($can('promotions.delete'))
                                    <form method="POST" action="/admin/promotions/{{ $cp->id }}" data-submit-lock class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="danger" size="sm">Xóa</x-button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ ($can('promotions.update') || $can('promotions.delete')) ? 6 : 5 }}" class="text-center text-[#4A5568] py-4">Chưa có mã giảm giá nào.</td></tr>
            @endforelse
        </x-table>
    @endif
</div>
@endsection
