@props([
    'productId' => null,
    'mpn' => '',
    'sku' => '',
    'brand' => '',
    'description' => '',
    'stock' => 0,
    'priceExcl' => 0,
    'vatRate' => 0.1,
    'moq' => 1,
    'multiple' => 1,
    'specs' => [], // ['Package' => 'LQFP-48', ...]
    'url' => '#',
    'imageUrl' => null,
    'datasheetUrl' => null,
    'rohs' => false,
    'actionUrl' => '/cart/items',
    'showCompare' => false,
    'demoOnly' => false,
])

@php
    $safeMoq = max(1, (int) $moq);
    $safeMultiple = max(1, (int) $multiple);
    $defaultQty = (int) (ceil($safeMoq / $safeMultiple) * $safeMultiple);
    $stockCount = (int) $stock;
    $stockVariant = $stockCount > 50 ? 'in-stock' : ($stockCount > 0 ? 'warn' : 'out-of-stock');
    $stockLabel = $stockCount > 0 ? number_format($stockCount) . ' ' . __('ui.status.in_stock') : __('ui.status.out_of_stock');
    $resolvedImage = filled($imageUrl) ? $imageUrl : '/images/component-placeholder.svg';
    $qtyInputId = 'ew-card-qty-' . ($productId ?? uniqid());
@endphp

<article {{ $attributes->merge(['class' => 'rounded-[6px] border border-[#D0D7DE] bg-white p-3 space-y-2.5']) }}>
    <div class="flex items-start gap-2.5">
        <a href="{{ $url }}" class="shrink-0 overflow-hidden rounded-[4px] border border-[#D0D7DE] bg-white">
            <img
                src="{{ $resolvedImage }}"
                alt="{{ $mpn }}"
                width="56"
                height="56"
                loading="lazy"
                class="h-[56px] w-[56px] object-contain"
            >
        </a>

        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-1">
                <a href="{{ $url }}" class="ew-mono text-[14px] font-bold text-[#0070C0] hover:underline break-all">
                    {{ $mpn }}
                </a>
                <button
                    type="button"
                    data-copy="{{ $mpn }}"
                    data-copied-label="{{ __('ui.actions.copied') }}"
                    aria-label="{{ __('ui.actions.copy') }} {{ $mpn }}"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-[2px] text-[#4A5568] hover:bg-[#F4F6F9]"
                >
                    <x-icon name="copy" size="14" />
                </button>
            </div>
            <div class="text-[12px] text-[#4A5568] break-words">{{ $brand }} · <span class="ew-mono">{{ $sku }}</span></div>
        </div>

        @if ($datasheetUrl)
            <a
                href="{{ $datasheetUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex h-[44px] w-[44px] shrink-0 items-center justify-center rounded-[4px] border border-[#D0D7DE] text-[#B91C1C] hover:bg-[#FEE2E2]/40"
                title="Datasheet PDF"
                aria-label="Datasheet PDF {{ $mpn }}"
            >
                <x-icon name="pdf" size="18" />
            </a>
        @else
            <span class="shrink-0 rounded-[2px] border border-[#D0D7DE] bg-[#F4F6F9] px-1.5 py-1 text-[10.5px] text-[#4A5568]">
                Chưa có PDF
            </span>
        @endif
    </div>

    @if ($description !== '')
        <p class="text-[13px] leading-[18px] text-[#1A202C] line-clamp-2">{{ $description }}</p>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-1.5">
        <div class="flex flex-wrap items-center gap-1.5">
            <x-badge :variant="$stockVariant">{{ $stockLabel }}</x-badge>
            @if ($rohs)
                <x-badge variant="rohs">{{ __('ui.status.rohs') }}</x-badge>
            @endif
        </div>

        @if ($showCompare && $productId)
            <label class="inline-flex min-h-[44px] items-center gap-1.5 px-1 text-[12.5px] text-[#004A85] cursor-pointer">
                <input
                    type="checkbox"
                    value="{{ $productId }}"
                    data-compare-checkbox
                    class="h-4 w-4 rounded-[2px] border-[#8C959F] accent-[#004A85]"
                >
                <span>So sánh</span>
            </label>
        @endif
    </div>

    @if (count($specs) > 0)
        <dl class="grid grid-cols-3 gap-1.5 rounded-[4px] bg-[#F4F6F9] p-2 text-[12px]">
            @foreach (array_slice($specs, 0, 3, true) as $k => $v)
                <div class="min-w-0">
                    <dt class="truncate text-[#4A5568]">{{ $k }}</dt>
                    <dd class="truncate ew-mono font-semibold text-[#1A202C]">{{ $v }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    <div class="border-t border-[#D0D7DE] pt-2.5">
        <div class="mb-2 flex items-baseline justify-between gap-2">
            <div>
                <div class="text-[11px] text-[#4A5568]">Đơn giá (MOQ {{ $safeMoq }})</div>
                <x-price :amount-excl="$priceExcl" :vat-rate="$vatRate" show-vat-label class="text-[14px] font-bold text-[#1A202C]" />
            </div>
        </div>

        @if ($demoOnly || ! $productId)
            <div class="flex items-center gap-2">
                <input
                    id="{{ $qtyInputId }}"
                    type="number"
                    min="{{ $defaultQty }}"
                    step="{{ $safeMultiple }}"
                    value="{{ $defaultQty }}"
                    aria-label="Số lượng {{ $mpn }}"
                    class="h-[44px] w-[76px] rounded-[4px] border border-[#D0D7DE] px-2 text-center text-[13px] ew-mono"
                />
                <x-button variant="cta" size="lg" full-width :disabled="true" title="Chế độ minh họa UI Kit">
                    {{ __('ui.actions.buy_now') }}
                </x-button>
            </div>
        @else
            <form method="POST" action="{{ $actionUrl }}" data-submit-lock class="flex items-center gap-2">
                @csrf
                <input type="hidden" name="product_id" value="{{ $productId }}">
                <input type="hidden" name="customer_reference" value="">
                <input
                    id="{{ $qtyInputId }}"
                    type="number"
                    name="quantity"
                    min="{{ $defaultQty }}"
                    step="{{ $safeMultiple }}"
                    value="{{ $defaultQty }}"
                    required
                    aria-label="Số lượng {{ $mpn }}"
                    class="h-[44px] w-[76px] rounded-[4px] border border-[#D0D7DE] px-2 text-center text-[13px] ew-mono"
                />
                <x-button type="submit" variant="cta" size="lg" full-width :disabled="$stockCount <= 0">
                    {{ __('ui.actions.add_to_cart') }}
                </x-button>
            </form>
        @endif
    </div>
</article>
