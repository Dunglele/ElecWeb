@php
    $products = $products ?? collect();

    $productUrl = function ($product): string {
        $brandSlug = $product->brand->slug ?? 'generic';
        return '/p/' . rawurlencode((string) $brandSlug)
            . '/' . rawurlencode((string) $product->mpn)
            . '/' . rawurlencode((string) $product->elecweb_sku);
    };

    $resolveDatasheet = function ($product): ?string {
        $docs = $product->relationLoaded('documents') ? $product->documents : collect();
        $ds = $docs->first(fn ($d) => strtolower((string) ($d->doc_type ?? '')) === 'datasheet') ?? $docs->first();
        if (! $ds) return null;
        return filled($ds->external_url) ? $ds->external_url : (filled($ds->file_path) ? $ds->file_path : null);
    };

    // Collect union of all attribute codes across compared products
    $attrMatrix = [];
    foreach ($products as $p) {
        if ($p->relationLoaded('attributeValues')) {
            foreach ($p->attributeValues as $av) {
                $code = $av->attribute->code ?? null;
                if (! $code) continue;
                if (! isset($attrMatrix[$code])) {
                    $attrMatrix[$code] = [
                        'name' => $av->attribute->name ?? $code,
                        'unit' => $av->attribute->unit ?? null,
                        'values' => [],
                    ];
                }
                $attrMatrix[$code]['values'][$p->id] = trim((string) $av->value_text);
            }
        }
    }
@endphp

@extends('layouts.storefront', [
    'title' => 'So sánh Linh kiện | ElecWeb HUIT',
    'noindex' => true,
])

@section('content')
<div class="ew-container py-5 space-y-5">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <x-breadcrumb :items="[['label' => 'Trang chủ', 'url' => '/'], ['label' => 'So sánh linh kiện']]" />
            <h1 class="mt-1 text-[#003366]">So sánh Linh kiện song song ({{ $products->count() }}/5)</h1>
        </div>

        @if ($products->count() >= 2)
            <div class="flex items-center gap-3">
                <x-checkbox name="diff_only" label="Chỉ hiện thông số khác biệt" data-compare-diff-toggle />
                <x-button href="/search" variant="outline" size="sm">+ Thêm linh kiện</x-button>
            </div>
        @endif
    </div>

    @if ($products->count() < 2)
        <x-empty-state
            icon="layers"
            title="Chọn từ 2 đến 5 mã linh kiện để so sánh"
            description="Đánh dấu chọn các mã linh kiện trong trang Danh mục hoặc Tìm kiếm để mở bảng so sánh thông số kỹ thuật song song."
        >
            <x-button href="/search" variant="primary" size="md">Đi tới danh mục linh kiện</x-button>
        </x-empty-state>
    @else
        {{-- Localized horizontal scroll strictly inside table wrapper --}}
        <div class="ew-table-wrap">
            <table class="ew-table ew-table-sticky-col">
                <caption class="sr-only">Bảng so sánh thông số kỹ thuật song song</caption>
                <thead>
                    <tr>
                        <th class="min-w-[170px]">Tiêu chí / Thông số</th>
                        @foreach ($products as $p)
                            @php
                                $avail = (int) ($p->inventoryBalance->available ?? 0);
                                $tiers = $p->relationLoaded('priceTiers') ? $p->priceTiers : collect();
                                $unitExcl = (float) ($tiers->first()->unit_price ?? $p->base_price ?? 0);
                                $dsUrl = $resolveDatasheet($p);
                                $moq = max(1, (int) ($p->moq ?? 1));
                                $multiple = max(1, (int) ($p->order_multiple ?? 1));
                            @endphp
                            <th class="min-w-[220px] align-top whitespace-normal bg-white">
                                <div class="space-y-2 text-left font-normal">
                                    <a href="{{ $productUrl($p) }}" class="ew-mono block text-[14px] font-bold text-[#0070C0] hover:underline break-all">
                                        {{ $p->mpn }}
                                    </a>
                                    <div class="text-[12px] text-[#4A5568]">{{ $p->brand->name ?? '—' }} · <span class="ew-mono">{{ $p->elecweb_sku }}</span></div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <x-price :amount-excl="$unitExcl" :vat-rate="(float) ($p->vat_rate ?? 0.1)" show-vat-label class="text-[13.5px] font-bold text-[#1A202C]" />
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <form method="POST" action="/cart/items" data-submit-lock class="flex-1">
                                            @csrf
                                            <input type="hidden" name="product_id" value="{{ $p->id }}">
                                            <input type="hidden" name="quantity" value="{{ $moq }}">
                                            <input type="hidden" name="customer_reference" value="">
                                            <x-button type="submit" variant="cta" size="sm" full-width :disabled="$avail <= 0">Mua</x-button>
                                        </form>
                                        @if ($dsUrl)
                                            <a href="{{ $dsUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-[30px] items-center gap-1 rounded-[4px] border border-[#D0D7DE] px-2 text-[12px] font-semibold text-[#B91C1C] hover:bg-[#FEE2E2]/40">
                                                <x-icon name="pdf" size="14" /> PDF
                                            </a>
                                        @endif
                                    </div>
                                </div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @php
                        $baseRows = [
                            ['label' => 'Tồn kho khả dụng', 'fn' => fn ($p) => number_format((int) ($p->inventoryBalance->available ?? 0))],
                            ['label' => 'Quy cách đóng gói', 'fn' => fn ($p) => $p->packaging_type ?: '—'],
                            ['label' => 'MOQ / Bội số', 'fn' => fn ($p) => ($p->moq ?? 1) . ' / ' . ($p->order_multiple ?? 1)],
                            ['label' => 'RoHS', 'fn' => fn ($p) => $p->rohs_compliant ? 'Có (RoHS)' : 'Không'],
                            ['label' => 'Vòng đời (Lifecycle)', 'fn' => fn ($p) => strtoupper((string) ($p->lifecycle_status ?? 'ACTIVE'))],
                        ];
                    @endphp

                    @foreach ($baseRows as $row)
                        @php
                            $vals = $products->map($row['fn'])->all();
                            $isSame = count(array_unique($vals)) <= 1;
                        @endphp
                        <tr data-compare-row data-compare-same="{{ $isSame ? 'true' : 'false' }}">
                            <td class="font-semibold text-[#4A5568]">{{ $row['label'] }}</td>
                            @foreach ($vals as $v)
                                <td class="ew-mono text-[#1A202C]">{{ $v }}</td>
                            @endforeach
                        </tr>
                    @endforeach

                    @foreach ($attrMatrix as $code => $meta)
                        @php
                            $vals = $products->map(fn ($p) => $meta['values'][$p->id] ?? '—')->all();
                            $isSame = count(array_unique($vals)) <= 1;
                        @endphp
                        <tr data-compare-row data-compare-same="{{ $isSame ? 'true' : 'false' }}">
                            <td class="font-semibold text-[#4A5568]">
                                {{ $meta['name'] }}
                                @if ($meta['unit'])
                                    <span class="ew-mono text-[11px]">({{ $meta['unit'] }})</span>
                                @endif
                            </td>
                            @foreach ($vals as $v)
                                <td class="ew-mono {{ $isSame ? 'text-[#4A5568]' : 'font-semibold text-[#004A85]' }}">{{ $v }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
