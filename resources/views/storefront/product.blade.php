@php
    $brand = $product->brand ?? null;
    $category = $product->category ?? null;
    $parentCategory = ($category && $category->relationLoaded('parent')) ? $category->parent : null;
    $brandSlug = $brand->slug ?? 'generic';

    $canonicalPath = '/p/' . rawurlencode((string) $brandSlug)
        . '/' . rawurlencode((string) $product->mpn)
        . '/' . rawurlencode((string) $product->elecweb_sku);

    $categoryUrl = function ($cat, $parent = null): string {
        if ($parent && filled($parent->slug)) {
            return '/c/' . rawurlencode((string) $parent->slug) . '/' . rawurlencode((string) $cat->slug);
        }
        return '/c/' . rawurlencode((string) $cat->slug);
    };

    $filterBaseUrl = $category ? $categoryUrl($category, $parentCategory) : '/search';

    $breadcrumbs = [['label' => 'Trang chủ', 'url' => '/']];
    if ($parentCategory) {
        $breadcrumbs[] = ['label' => $parentCategory->name, 'url' => $categoryUrl($parentCategory)];
    }
    if ($category) {
        $breadcrumbs[] = ['label' => $category->name, 'url' => $categoryUrl($category, $parentCategory)];
    }
    $breadcrumbs[] = ['label' => $product->mpn];

    $avail = (int) ($product->inventoryBalance->available ?? 0);
    $stockVariant = $avail > 50 ? 'in-stock' : ($avail > 0 ? 'warn' : 'out-of-stock');
    $tiers = $product->relationLoaded('priceTiers') ? $product->priceTiers : collect();
    $docs = $product->relationLoaded('documents') ? $product->documents : collect();
    $attrValues = $product->relationLoaded('attributeValues') ? $product->attributeValues : collect();
    $crossRefs = $product->relationLoaded('crossReferences') ? $product->crossReferences : collect();

    $mainImage = filled($product->image_path) ? $product->image_path : '/images/component-placeholder.svg';
    $hasPinout = filled($product->pinout_image_path);

    $lifecycle = strtoupper((string) ($product->lifecycle_status ?? 'ACTIVE'));
    $lifecycleVariant = match ($lifecycle) {
        'ACTIVE' => 'in-stock',
        'NRND' => 'warn',
        'OBSOLETE', 'EOL' => 'out-of-stock',
        default => 'neutral',
    };

    $resolveDocUrl = function ($doc): ?string {
        if (filled($doc->external_url)) {
            return $doc->external_url;
        }
        if (filled($doc->file_path)) {
            return $doc->file_path;
        }
        return null;
    };

    $pageTitle = $product->meta_title ?: ($product->mpn . ' ' . ($brand->name ?? '') . ' | ElecWeb HUIT');
    $pageDesc = $product->meta_description ?: ($product->short_description ?: $product->name);
@endphp

@extends('layouts.storefront', [
    'title' => $pageTitle,
    'description' => $pageDesc,
    'canonical' => (is_array($seo ?? null) && ! empty($seo['canonical'])) ? $seo['canonical'] : ($canonical ?? url($canonicalPath)),
    'seo' => $seo ?? null,
    'jsonLd' => $jsonLd ?? null,
])

@section('content')
<div class="ew-container py-4 lg:py-5 space-y-5">
    <x-breadcrumb :items="$breadcrumbs" />

    {{-- Main 65/35 Grid on Desktop --}}
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 items-start">
        {{-- Left Column (65% -> 8 cols) --}}
        <div class="lg:col-span-8 space-y-5 min-w-0">
            {{-- Product Identity Card --}}
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-12">
                    {{-- Image / Pinout Gallery --}}
                    <div data-pdp-gallery class="md:col-span-5 space-y-2.5">
                        <div
                            id="ew-pdp-panel-photo"
                            role="tabpanel"
                            aria-labelledby="ew-pdp-tab-photo"
                            data-pdp-media-panel="photo"
                            class="flex h-[220px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white p-3"
                        >
                            <img
                                src="{{ $mainImage }}"
                                alt="{{ $product->mpn }}"
                                width="240"
                                height="180"
                                fetchpriority="high"
                                class="max-h-[196px] w-auto object-contain"
                            >
                        </div>

                        @if ($hasPinout)
                            <div
                                id="ew-pdp-panel-pinout"
                                role="tabpanel"
                                aria-labelledby="ew-pdp-tab-pinout"
                                data-pdp-media-panel="pinout"
                                hidden
                                class="hidden flex h-[220px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white p-3"
                            >
                                <img
                                    src="{{ $product->pinout_image_path }}"
                                    alt="Sơ đồ chân {{ $product->mpn }}"
                                    width="240"
                                    height="180"
                                    loading="lazy"
                                    class="max-h-[196px] w-auto object-contain"
                                >
                            </div>

                            <div class="grid grid-cols-2 gap-2" role="tablist" aria-label="Hình ảnh linh kiện">
                                <button
                                    id="ew-pdp-tab-photo"
                                    type="button"
                                    role="tab"
                                    aria-selected="true"
                                    aria-controls="ew-pdp-panel-photo"
                                    tabindex="0"
                                    data-pdp-media-tab="photo"
                                    class="min-h-[44px] md:min-h-[36px] rounded-[4px] border border-[#004A85] bg-[#EBF3FA] px-2 text-[12px] font-semibold text-[#004A85] cursor-pointer"
                                >Ảnh linh kiện</button>
                                <button
                                    id="ew-pdp-tab-pinout"
                                    type="button"
                                    role="tab"
                                    aria-selected="false"
                                    aria-controls="ew-pdp-panel-pinout"
                                    tabindex="-1"
                                    data-pdp-media-tab="pinout"
                                    class="min-h-[44px] md:min-h-[36px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-[12px] font-semibold text-[#4A5568] cursor-pointer"
                                >Sơ đồ chân (Pinout)</button>
                            </div>
                        @elseif (! filled($product->image_path))
                            <p class="text-center text-[11.5px] text-[#4A5568]">Ảnh linh kiện đang dùng hình minh họa chung.</p>
                        @endif
                    </div>

                    {{-- Core Part Identity --}}
                    <div class="md:col-span-7 space-y-3 min-w-0">
                        <div>
                            <div class="text-[13px] font-semibold text-[#4A5568]">
                                @if ($brand)
                                    <a href="/search?brand={{ rawurlencode((string) $brand->slug) }}" class="text-[#004A85] hover:underline">
                                        {{ $brand->name }}
                                    </a>
                                @else
                                    Nhà sản xuất chưa xác định
                                @endif
                            </div>

                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <h1 class="ew-mono text-[22px] leading-[30px] sm:text-[26px] sm:leading-[34px] text-[#003366] break-all">
                                    {{ $product->mpn }}
                                </h1>
                                <button
                                    type="button"
                                    data-copy="{{ $product->mpn }}"
                                    data-copied-label="{{ __('ui.actions.copied') }}"
                                    aria-label="{{ __('ui.actions.copy') }} MPN {{ $product->mpn }}"
                                    class="inline-flex h-[36px] items-center gap-1 rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] px-2.5 text-[12px] font-semibold text-[#004A85] hover:bg-[#EBF3FA] cursor-pointer"
                                >
                                    <x-icon name="copy" size="14" />
                                    <span>Copy MPN</span>
                                </button>
                            </div>

                            <p class="mt-1.5 text-[14.5px] font-medium text-[#1A202C]">{{ $product->name }}</p>
                            @if (filled($product->short_description))
                                <p class="mt-1 text-[13.5px] text-[#4A5568]">{{ $product->short_description }}</p>
                            @endif
                        </div>

                        <dl class="grid grid-cols-1 gap-1.5 rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 text-[13px] sm:grid-cols-2">
                            <div>
                                <dt class="text-[11.5px] text-[#4A5568]">ElecWeb SKU</dt>
                                <dd class="mt-0.5 flex items-center gap-1.5 ew-mono font-semibold text-[#1A202C]">
                                    <span>{{ $product->elecweb_sku }}</span>
                                    <button
                                        type="button"
                                        data-copy="{{ $product->elecweb_sku }}"
                                        data-copied-label="{{ __('ui.actions.copied') }}"
                                        aria-label="{{ __('ui.actions.copy') }} SKU {{ $product->elecweb_sku }}"
                                        class="inline-flex h-6 w-6 items-center justify-center rounded-[2px] text-[#004A85] hover:bg-white cursor-pointer"
                                    >
                                        <x-icon name="copy" size="13" />
                                    </button>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[11.5px] text-[#4A5568]">Danh mục</dt>
                                <dd class="mt-0.5 font-medium text-[#1A202C]">
                                    @if ($category)
                                        <a href="{{ $categoryUrl($category, $parentCategory) }}" class="text-[#0070C0] hover:underline">{{ $category->name }}</a>
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        <div class="flex flex-wrap items-center gap-1.5">
                            <x-badge :variant="$stockVariant">
                                {{ $avail > 0 ? number_format($avail) . ' Còn hàng' : 'Hết hàng' }}
                            </x-badge>
                            <x-badge :variant="$lifecycleVariant">{{ $lifecycle }}</x-badge>
                            @if ($product->rohs_compliant)
                                <x-badge variant="rohs" icon="shield">{{ $product->rohs_status ?: 'RoHS Compliant' }}</x-badge>
                            @endif
                            @if ($product->esd_sensitive)
                                <x-badge variant="warn">ESD Sensitive</x-badge>
                            @endif
                            @if ($product->is_new)
                                <x-badge variant="new">Mới</x-badge>
                            @endif
                        </div>
                    </div>
                </div>
            </section>

            {{-- Mobile/Tablet Buy Box placement (immediately after identity on < 1024px) --}}
            <div class="lg:hidden">
                <x-pdp-buy-box
                    :product-id="$product->id"
                    :mpn="$product->mpn"
                    action-url="/cart/items"
                    :stock="$avail"
                    :packaging="$product->packaging_type ?: 'Cut Tape (CT)'"
                    :moq="(int) ($product->moq ?? 1)"
                    :multiple="(int) ($product->order_multiple ?? 1)"
                    :vat-rate="(float) ($product->vat_rate ?? 0.1)"
                    :lead-time-days="$product->lead_time_days"
                    :esd-sensitive="(bool) $product->esd_sensitive"
                    :tiers="$tiers"
                    :base-price-excl="(float) ($product->base_price ?? 0)"
                />
            </div>

            {{-- Technical Documents (Datasheet PDF & CAD — only real DB links) --}}
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-3">
                <h2 class="text-[#003366]">Tài liệu Kỹ thuật &amp; Datasheet</h2>

                @php
                    $validDocs = $docs->filter(fn ($d) => $resolveDocUrl($d) !== null);
                @endphp

                @if ($validDocs->isEmpty())
                    <p class="rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] px-3 py-2.5 text-[13px] text-[#4A5568]">
                        Chưa có tài liệu Datasheet hoặc CAD/Footprint cho mã linh kiện này trong hệ thống.
                    </p>
                @else
                    <ul class="divide-y divide-[#D0D7DE] rounded-[4px] border border-[#D0D7DE]">
                        @foreach ($validDocs as $doc)
                            @php $dUrl = $resolveDocUrl($doc); @endphp
                            <li class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 text-[13px]">
                                <div class="flex items-center gap-2 min-w-0">
                                    <x-icon name="pdf" size="18" class="text-[#B91C1C]" />
                                    <div class="min-w-0">
                                        <div class="font-semibold text-[#1A202C] truncate">{{ $doc->title ?: strtoupper((string) $doc->doc_type) }}</div>
                                        <div class="text-[11.5px] uppercase text-[#4A5568]">{{ $doc->doc_type ?: 'document' }}</div>
                                    </div>
                                </div>
                                <x-button :href="$dUrl" target="_blank" rel="noopener noreferrer" variant="outline" size="sm">
                                    Mở tài liệu ↗
                                </x-button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Technical Specifications Key-Value Table (click value to filter similar parts) --}}
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-3">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-[#003366]">Thông số Kỹ thuật (Specifications)</h2>
                    <span class="text-[12px] text-[#4A5568]">Nhấn vào giá trị thông số để lọc linh kiện tương đương</span>
                </div>

                @if ($attrValues->isEmpty())
                    <p class="text-[13px] text-[#4A5568]">Chưa có bảng thông số kỹ thuật chi tiết cho mã linh kiện này.</p>
                @else
                    <x-table caption="Thông số kỹ thuật {{ $product->mpn }}">
                        <x-slot:head>
                            <tr>
                                <th class="w-5/12">Thuộc tính</th>
                                <th>Giá trị</th>
                            </tr>
                        </x-slot:head>
                        @foreach ($attrValues as $av)
                            @php
                                $attr = $av->attribute ?? null;
                                $attrCode = $attr->code ?? '';
                                $attrName = $attr->name ?? $attrCode;
                                $displayVal = trim((string) $av->value_text);
                                $filterHref = $attrCode !== ''
                                    ? $filterBaseUrl . '?' . http_build_query(['attrs' => [$attrCode => [$displayVal]]])
                                    : null;
                            @endphp
                            <tr>
                                <td class="font-medium text-[#4A5568]">
                                    {{ $attrName }}
                                    @if ($attr && filled($attr->unit))
                                        <span class="ew-mono text-[11.5px]">({{ $attr->unit }})</span>
                                    @endif
                                </td>
                                <td class="ew-mono font-semibold text-[#1A202C]">
                                    @if ($filterHref)
                                        <a href="{{ $filterHref }}" class="text-[#0070C0] hover:underline">
                                            {{ $displayVal }}
                                        </a>
                                    @else
                                        {{ $displayVal }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </x-table>
                @endif
            </section>

            {{-- Detailed Description --}}
            @if (filled($product->description))
                <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-2">
                    <h2 class="text-[#003366]">Mô tả Chi tiết</h2>
                    <div class="text-[14px] leading-[22px] text-[#1A202C] whitespace-pre-line">{{ $product->description }}</div>
                </section>
            @endif

            {{-- Cross-References / Compatible Parts --}}
            @if ($crossRefs->isNotEmpty())
                <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-3">
                    <h2 class="text-[#003366]">Linh kiện Thay thế &amp; Tương thích (Cross-Reference)</h2>
                    <x-table caption="Danh sách linh kiện thay thế tương thích">
                        <x-slot:head>
                            <tr>
                                <th>Loại liên kết</th>
                                <th>Hãng / Mã MPN</th>
                                <th>Ghi chú tương thích</th>
                            </tr>
                        </x-slot:head>
                        @foreach ($crossRefs as $ref)
                            @php
                                $rel = $ref->relationLoaded('relatedProduct') ? $ref->relatedProduct : null;
                                $relUrl = $rel
                                    ? '/p/' . rawurlencode((string) ($rel->brand->slug ?? 'generic'))
                                        . '/' . rawurlencode((string) $rel->mpn)
                                        . '/' . rawurlencode((string) $rel->elecweb_sku)
                                    : null;
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap">
                                    <x-badge variant="info">{{ strtoupper((string) ($ref->relation_type ?? 'ALTERNATIVE')) }}</x-badge>
                                </td>
                                <td>
                                    @if ($rel && $relUrl)
                                        <a href="{{ $relUrl }}" class="ew-mono font-bold text-[#0070C0] hover:underline">{{ $rel->mpn }}</a>
                                        <div class="text-[12px] text-[#4A5568]">{{ $rel->brand->name ?? $ref->target_brand_name }}</div>
                                    @else
                                        <div class="ew-mono font-semibold text-[#1A202C]">{{ $ref->target_mpn ?: '—' }}</div>
                                        <div class="text-[12px] text-[#4A5568]">{{ $ref->target_brand_name ?: '—' }}</div>
                                    @endif
                                </td>
                                <td class="text-[#4A5568]">{{ $ref->compatibility_notes ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </x-table>
                </section>
            @endif
        </div>

        {{-- Right Column Desktop Sticky Buy Box (35% -> 4 cols) --}}
        <div class="hidden lg:block lg:col-span-4">
            <x-pdp-buy-box
                :product-id="$product->id"
                :mpn="$product->mpn"
                action-url="/cart/items"
                :stock="$avail"
                :packaging="$product->packaging_type ?: 'Cut Tape (CT)'"
                :moq="(int) ($product->moq ?? 1)"
                :multiple="(int) ($product->order_multiple ?? 1)"
                :vat-rate="(float) ($product->vat_rate ?? 0.1)"
                :lead-time-days="$product->lead_time_days"
                :esd-sensitive="(bool) $product->esd_sensitive"
                :tiers="$tiers"
                :base-price-excl="(float) ($product->base_price ?? 0)"
            />
        </div>
    </div>

    {{-- Related Products Horizontal Scroll-Snap Slider (hides cleanly when empty) --}}
    @php
        $relatedItems = collect($relatedProducts ?? [])->filter(fn ($rp) => $rp && (int) ($rp->id ?? 0) !== (int) $product->id)->values();
    @endphp
    @if ($relatedItems->isNotEmpty())
        <section
            data-slider
            aria-label="Linh kiện liên quan &amp; tương đương"
            class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-3"
        >
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-[#003366]">Linh kiện Liên quan &amp; Cùng danh mục</h2>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        data-slider-prev
                        aria-label="Cuộn sang trái"
                        class="inline-flex h-[44px] w-[44px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white text-[#004A85] hover:bg-[#EBF3FA] disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                    >
                        <x-icon name="chevron-left" size="18" />
                    </button>
                    <button
                        type="button"
                        data-slider-next
                        aria-label="Cuộn sang phải"
                        class="inline-flex h-[44px] w-[44px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white text-[#004A85] hover:bg-[#EBF3FA] disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                    >
                        <x-icon name="chevron-right" size="18" />
                    </button>
                </div>
            </div>

            <div
                data-slider-track
                tabindex="0"
                aria-label="Danh sách linh kiện liên quan"
                class="flex items-stretch gap-3 overflow-x-auto pb-2 snap-x snap-mandatory scroll-smooth"
            >
                @foreach ($relatedItems as $rp)
                    @php
                        $rpBrandSlug = $rp->brand->slug ?? 'generic';
                        $rpUrl = '/p/' . rawurlencode((string) $rpBrandSlug) . '/' . rawurlencode((string) $rp->mpn) . '/' . rawurlencode((string) $rp->elecweb_sku);
                        $rpAvail = $rp->relationLoaded('inventoryBalance') && $rp->inventoryBalance
                            ? max(0, (int) $rp->inventoryBalance->on_hand - (int) $rp->inventoryBalance->reserved)
                            : 0;
                        $rpPrice = (float) ($rp->base_price ?? 0);
                        $rpTiers = $rp->relationLoaded('priceTiers') ? $rp->priceTiers : collect();
                        if ($rpPrice <= 0 && $rpTiers->isNotEmpty()) {
                            $rpPrice = (float) $rpTiers->sortBy('min_qty')->first()->unit_price;
                        }
                        $rpDatasheet = null;
                        if ($rp->relationLoaded('documents')) {
                            $dsDoc = $rp->documents->first(fn ($d) => ($d->doc_type ?? '') === 'datasheet');
                            if ($dsDoc) {
                                $rpDatasheet = $resolveDocUrl($dsDoc);
                            }
                        }
                    @endphp
                    <div class="flex w-[276px] sm:w-[292px] shrink-0 snap-start">
                        <x-compact-product-card
                            class="w-full"
                            :product-id="$rp->id"
                            :mpn="$rp->mpn"
                            :sku="$rp->elecweb_sku"
                            :brand="$rp->brand->name ?? '—'"
                            :description="$rp->short_description ?: $rp->name"
                            :url="$rpUrl"
                            :image-url="$rp->image_optimized_url ?? ($rp->image_path ?: '/images/component-placeholder.svg')"
                            :datasheet-url="$rpDatasheet"
                            :stock="$rpAvail"
                            :price-excl="$rpPrice"
                            :vat-rate="(float) ($rp->vat_rate ?? 0.1)"
                            :moq="(int) ($rp->moq ?? 1)"
                            :multiple="(int) ($rp->order_multiple ?? 1)"
                            :rohs="(bool) $rp->rohs_compliant"
                        />
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
