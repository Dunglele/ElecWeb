@props([
    'id' => 'ew-checkout-summary',
    'items' => [],
    'subtotalExcl' => 0,
    'discount' => 0,
    'vatAmount' => 0,
    'shipping' => 0,
    'total' => 0,
    'itemCount' => null,
    'esdPackaging' => false,
])

@php
    $count = $itemCount ?? count($items);
    $panelId = $id . '-panel';
@endphp

<aside {{ $attributes->merge(['class' => 'rounded-[6px] border border-[#D0D7DE] bg-white lg:sticky lg:top-4']) }}>
    {{-- Mobile/Tablet Accordion Trigger (< 1024px) --}}
    <button
        type="button"
        data-accordion-trigger
        aria-expanded="false"
        aria-controls="{{ $panelId }}"
        class="flex w-full min-h-[48px] items-center justify-between gap-2 px-4 py-3 text-left lg:hidden"
    >
        <span class="flex items-center gap-2 text-[14px] font-semibold text-[#004A85]">
            <x-icon name="cart" size="17" />
            <span>{{ __('ui.checkout.order_summary') }} ({{ $count }})</span>
            <x-icon name="chevron-down" size="16" data-accordion-chevron class="transition-transform" />
        </span>
        <span class="ew-mono text-[15px] font-bold text-[#1A202C]">
            {{ number_format($total, 0, ',', '.') }} ₫
        </span>
    </button>

    {{-- Desktop Static Header --}}
    <div class="hidden border-b border-[#D0D7DE] px-4 py-3 lg:flex lg:items-center lg:justify-between">
        <h2 class="text-[15px] font-semibold text-[#1A202C]">
            {{ __('ui.checkout.order_summary') }} ({{ $count }})
        </h2>
        <span class="ew-mono text-[13px] font-semibold text-[#004A85]">VND</span>
    </div>

    <div id="{{ $panelId }}" class="hidden border-t border-[#D0D7DE] px-4 py-3 space-y-3 lg:block lg:border-t-0">
        @if (count($items) > 0)
            <ul class="divide-y divide-[#D0D7DE] max-h-60 overflow-y-auto pr-1">
                @foreach ($items as $item)
                    <li class="flex items-start justify-between gap-2 py-2 text-[13px]">
                        <div class="min-w-0 flex-1">
                            <div class="ew-mono font-semibold text-[#004A85] truncate">{{ $item['mpn'] ?? '' }}</div>
                            <div class="text-[12px] text-[#4A5568] truncate">{{ $item['name'] ?? '' }}</div>
                            <div class="ew-mono text-[12px] text-[#4A5568]">SL: {{ $item['qty'] ?? 1 }}</div>
                        </div>
                        <div class="ew-mono shrink-0 font-semibold text-[#1A202C]">
                            {{ number_format($item['line_total'] ?? 0, 0, ',', '.') }} ₫
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        <dl class="space-y-1.5 border-t border-[#D0D7DE] pt-3 text-[13px]">
            <div class="flex justify-between text-[#4A5568]">
                <dt>{{ __('ui.checkout.subtotal') }}</dt>
                <dd class="ew-mono text-[#1A202C]">{{ number_format($subtotalExcl, 0, ',', '.') }} ₫</dd>
            </div>
            @if ($discount > 0)
                <div class="flex justify-between text-[#157347]">
                    <dt>{{ __('ui.checkout.discount') }}</dt>
                    <dd class="ew-mono">-{{ number_format($discount, 0, ',', '.') }} ₫</dd>
                </div>
            @endif
            <div class="flex justify-between text-[#4A5568]">
                <dt>{{ __('ui.checkout.vat') }}</dt>
                <dd class="ew-mono text-[#1A202C]">{{ number_format($vatAmount, 0, ',', '.') }} ₫</dd>
            </div>
            <div class="flex justify-between text-[#4A5568]">
                <dt>{{ __('ui.checkout.shipping') }}</dt>
                <dd class="ew-mono text-[#1A202C]">{{ $shipping > 0 ? number_format($shipping, 0, ',', '.') . ' ₫' : 'Miễn phí' }}</dd>
            </div>
            <div class="flex justify-between border-t border-[#D0D7DE] pt-2 text-[15px] font-bold text-[#1A202C]">
                <dt>{{ __('ui.checkout.total') }}</dt>
                <dd class="ew-mono text-[#004A85]">{{ number_format($total, 0, ',', '.') }} ₫</dd>
            </div>
        </dl>

        @if ($esdPackaging)
            <div class="flex items-start gap-2 rounded-[4px] bg-[#F4F6F9] px-2.5 py-2 text-[12px] text-[#4A5568]">
                <x-icon name="shield" size="15" class="mt-0.5 text-[#0F766E]" />
                <span>Đã chọn gói đóng gói chống tĩnh điện (ESD Safe Packaging).</span>
            </div>
        @endif

        @if (trim((string) $slot) !== '')
            <div class="pt-1">
                {{ $slot }}
            </div>
        @endif
    </div>
</aside>
