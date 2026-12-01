@php
    $brands = $brands ?? collect();
    $grouped = $brands
        ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
        ->groupBy(function ($brand) {
            $first = strtoupper(mb_substr(trim((string) $brand->name), 0, 1));
            return preg_match('/^[A-Z]$/', $first) ? $first : '#';
        });
    $letters = $grouped->keys()->all();
@endphp

@extends('layouts.storefront', [
    'title' => 'Danh sách Nhà sản xuất A–Z | ElecWeb HUIT',
    'canonical' => (is_array($seo ?? null) && ! empty($seo['canonical'])) ? $seo['canonical'] : ($canonical ?? url('/brands')),
    'seo' => $seo ?? null,
    'jsonLd' => $jsonLd ?? null,
])

@section('content')
<div class="ew-container py-5 space-y-5">
    <div>
        <x-breadcrumb :items="[['label' => 'Trang chủ', 'url' => '/'], ['label' => __('ui.nav.brands')]]" />
        <div class="mt-2 flex flex-wrap items-baseline justify-between gap-2">
            <h1 class="text-[#003366]">Danh sách Nhà sản xuất (A–Z)</h1>
            <span class="ew-mono text-[13px] text-[#4A5568]">{{ number_format($brands->count()) }} nhà sản xuất</span>
        </div>
        <p class="mt-1 text-[14px] text-[#4A5568]">
            Chọn nhà sản xuất để lọc toàn bộ linh kiện chính hãng theo thương hiệu trên ElecWeb HUIT.
        </p>
    </div>

    @if ($brands->isEmpty())
        <x-empty-state
            icon="layers"
            title="Chưa có dữ liệu nhà sản xuất"
            description="Danh mục nhà sản xuất sẽ hiển thị khi dữ liệu catalog được nạp."
        >
            <x-button href="/" variant="primary">{{ __('ui.actions.back_home') }}</x-button>
        </x-empty-state>
    @else
        {{-- A-Z Quick Jump Bar --}}
        <nav aria-label="Điều hướng chữ cái A đến Z" class="flex flex-wrap gap-1 rounded-[6px] border border-[#D0D7DE] bg-white p-2.5">
            @foreach ($letters as $letter)
                <a
                    href="#brand-group-{{ $letter === '#' ? 'other' : $letter }}"
                    class="inline-flex h-[36px] min-w-[36px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] px-2 ew-mono text-[13px] font-semibold text-[#004A85] hover:border-[#0070C0] hover:bg-[#EBF3FA]"
                >
                    {{ $letter }}
                </a>
            @endforeach
        </nav>

        {{-- Alphabetical Brand Sections --}}
        <div class="space-y-6">
            @foreach ($grouped as $letter => $groupBrands)
                <section id="brand-group-{{ $letter === '#' ? 'other' : $letter }}" class="space-y-2.5 scroll-mt-4">
                    <h2 class="border-b border-[#D0D7DE] pb-1 ew-mono text-[18px] font-bold text-[#004A85]">
                        {{ $letter }}
                    </h2>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($groupBrands as $brand)
                            <article class="flex flex-col justify-between rounded-[6px] border border-[#D0D7DE] bg-white p-4 hover:border-[#0070C0] transition-colors">
                                <div class="space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <h3 class="text-[15px] font-semibold text-[#004A85]">
                                                <a href="/brands/{{ rawurlencode((string) $brand->slug) }}" class="hover:underline">
                                                    {{ $brand->name }}
                                                </a>
                                            </h3>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-2 text-[12px] text-[#4A5568]">
                                                @if (filled($brand->code))
                                                    <span class="ew-mono font-semibold">{{ $brand->code }}</span>
                                                @endif
                                                @if (filled($brand->country))
                                                    <span>· {{ $brand->country }}</span>
                                                @endif
                                            </div>
                                        </div>

                                        @if (isset($brand->products_count))
                                            <span class="ew-mono shrink-0 rounded-[2px] bg-[#EBF3FA] px-2 py-0.5 text-[11.5px] font-semibold text-[#004A85]">
                                                {{ number_format((int) $brand->products_count) }} SKU
                                            </span>
                                        @endif
                                    </div>

                                    @if (filled($brand->description))
                                        <p class="text-[13px] leading-[18px] text-[#4A5568] line-clamp-2">
                                            {{ $brand->description }}
                                        </p>
                                    @endif
                                </div>

                                <div class="mt-3 flex items-center justify-between gap-2 border-t border-[#D0D7DE] pt-2.5 text-[12.5px]">
                                    <a href="/brands/{{ rawurlencode((string) $brand->slug) }}" class="font-semibold text-[#0070C0] hover:underline">
                                        Xem sản phẩm {{ $brand->name }} →
                                    </a>
                                    @if (filled($brand->website_url))
                                        <a href="{{ $brand->website_url }}" target="_blank" rel="noopener noreferrer" class="text-[#4A5568] hover:text-[#004A85] hover:underline">
                                            Website hãng
                                        </a>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</div>
@endsection
