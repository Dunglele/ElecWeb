@props([
    'productId' => null,
    'mpn' => '',
    'stock' => 0,
    'packaging' => 'Cut Tape (CT)',
    'moq' => 1,
    'multiple' => 1,
    'vatRate' => 0.1,
    'leadTimeDays' => null,
    'esdSensitive' => false,
    'tiers' => [],
    'basePriceExcl' => 0,
    'actionUrl' => '/cart/items',
    'demoOnly' => false,
])

@php
    $stockCount = (int) $stock;
    $safeMoq = max(1, (int) $moq);
    $safeMultiple = max(1, (int) $multiple);
    $defaultQty = (int) (ceil($safeMoq / $safeMultiple) * $safeMultiple);
    $stockVariant = $stockCount > 50 ? 'in-stock' : ($stockCount > 0 ? 'warn' : 'out-of-stock');

    $normalizedTiers = [];
    foreach ($tiers as $t) {
        if (is_array($t)) {
            $normalizedTiers[] = [
                'min' => (int) ($t['min'] ?? $t['min_qty'] ?? 1),
                'price_excl' => (float) ($t['price_excl'] ?? $t['unit_price'] ?? 0),
            ];
        } elseif (is_object($t)) {
            $normalizedTiers[] = [
                'min' => (int) ($t->min_qty ?? 1),
                'price_excl' => (float) ($t->unit_price ?? 0),
            ];
        }
    }
    usort($normalizedTiers, static fn ($a, $b) => $a['min'] <=> $b['min']);

    if (count($normalizedTiers) === 0 && (float) $basePriceExcl > 0) {
        $normalizedTiers[] = ['min' => $safeMoq, 'price_excl' => (float) $basePriceExcl];
    }

    // Resolve highest tier with min <= $defaultQty (not hardcoded index 0)
    $initialTierIdx = 0;
    foreach ($normalizedTiers as $i => $tier) {
        if ($tier['min'] <= $defaultQty) {
            $initialTierIdx = $i;
        }
    }

    $initialTierPrice = $normalizedTiers[$initialTierIdx]['price_excl'] ?? (float) $basePriceExcl;
    $uid = uniqid();
    $qtyInputId = 'ew-buybox-qty-' . $uid;
    $refInputId = 'ew-buybox-ref-' . $uid;
@endphp

<aside
    data-pdp-buybox
    data-vat-rate="{{ $vatRate }}"
    {{ $attributes->merge(['class' => 'rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-4 lg:sticky lg:top-4']) }}
>
    <div class="flex items-start justify-between gap-2 border-b border-[#D0D7DE] pb-3">
        <div class="space-y-1">
            <x-badge :variant="$stockVariant">
                {{ $stockCount > 0 ? number_format($stockCount) . ' ' . __('ui.status.in_stock') : __('ui.status.out_of_stock') }}
            </x-badge>
            <p class="text-[12px] text-[#4A5568]">
                Đóng gói: <strong class="text-[#1A202C]">{{ $packaging ?: 'Tiêu chuẩn' }}</strong>
            </p>
            <p class="text-[12px] text-[#4A5568]">
                MOQ: <span class="ew-mono font-semibold text-[#1A202C]">{{ $safeMoq }}</span> · Bội số: <span class="ew-mono font-semibold text-[#1A202C]">{{ $safeMultiple }}</span>
                @if ($leadTimeDays !== null)
                    · Lead time: <span class="ew-mono">{{ $leadTimeDays }} ngày</span>
                @endif
            </p>
        </div>
        <span
            data-vat-indicator
            data-label-excl="{{ __('ui.utility.vat_excl') }}"
            data-label-incl="{{ __('ui.utility.vat_incl') }}"
            class="shrink-0 rounded-[2px] bg-[#F4F6F9] border border-[#D0D7DE] px-2 py-0.5 text-[11px] font-semibold text-[#4A5568]"
        >{{ __('ui.utility.vat_excl') }}</span>
    </div>

    @if ($esdSensitive)
        <div class="flex items-start gap-2 rounded-[4px] border border-[#0F766E]/25 bg-[#CCFBF1]/40 px-2.5 py-2 text-[12px] text-[#0F766E]">
            <x-icon name="shield" size="15" class="mt-0.5 shrink-0" />
            <span>Linh kiện nhạy cảm tĩnh điện (ESD) — khuyến nghị đóng gói chống tĩnh điện khi đặt hàng.</span>
        </div>
    @endif

    @if (count($normalizedTiers) > 0)
        <div>
            <div class="mb-1.5 text-[12.5px] font-semibold text-[#1A202C]">Bảng giá bậc thang (Tier Pricing)</div>
            <div class="overflow-hidden rounded-[4px] border border-[#D0D7DE]">
                <table class="w-full text-[13px] ew-mono">
                    <thead class="bg-[#F4F6F9] text-[12px] text-[#4A5568]">
                        <tr>
                            <th class="px-2.5 py-1.5 text-left font-semibold">SL tối thiểu</th>
                            <th class="px-2.5 py-1.5 text-right font-semibold">Đơn giá</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#D0D7DE]">
                        @foreach ($normalizedTiers as $idx => $tier)
                            <tr
                                data-tier-min="{{ $tier['min'] }}"
                                data-tier-price-excl="{{ $tier['price_excl'] }}"
                                class="{{ $idx === $initialTierIdx ? 'bg-[#EBF3FA] font-semibold text-[#004A85]' : '' }}"
                            >
                                <td class="px-2.5 py-1.5">{{ number_format($tier['min']) }}+</td>
                                <td class="px-2.5 py-1.5 text-right">
                                    <x-price :amount-excl="$tier['price_excl']" :vat-rate="$vatRate" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <form
        method="POST"
        action="{{ $actionUrl }}"
        @if (! $demoOnly && $productId) data-submit-lock @endif
        class="space-y-3"
    >
        @if (! $demoOnly)
            @csrf
            <input type="hidden" name="product_id" value="{{ $productId }}">
        @endif

        <div class="space-y-2.5 rounded-[4px] bg-[#F4F6F9] p-3">
            <div class="flex items-center justify-between gap-2 text-[13px]">
                <label for="{{ $qtyInputId }}" class="font-semibold text-[#1A202C]">Số lượng đặt</label>
                <input
                    id="{{ $qtyInputId }}"
                    name="quantity"
                    type="number"
                    min="{{ $defaultQty }}"
                    step="{{ $safeMultiple }}"
                    value="{{ $defaultQty }}"
                    required
                    data-tier-qty-input
                    class="h-[44px] md:h-[40px] w-28 rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 text-right text-[14px] ew-mono font-semibold"
                />
            </div>

            <div>
                <label for="{{ $refInputId }}" class="mb-1 block text-[12px] font-medium text-[#4A5568]">
                    Ký hiệu mạch / Designator (tùy chọn)
                </label>
                <input
                    id="{{ $refInputId }}"
                    name="customer_reference"
                    type="text"
                    maxlength="120"
                    placeholder="VD: U1, R1-R10"
                    class="h-[44px] md:h-[36px] w-full rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 text-[13px] ew-mono text-[#1A202C]"
                />
            </div>

            <div class="flex items-center justify-between text-[13px] text-[#4A5568]">
                <span>Đơn giá áp dụng</span>
                <span data-tier-selected-price data-price-excl="{{ $initialTierPrice }}" data-vat-rate="{{ $vatRate }}" class="ew-mono font-semibold text-[#1A202C]">
                    {{ number_format(round($initialTierPrice), 0, ',', '.') }} ₫
                </span>
            </div>
            <div class="flex items-center justify-between border-t border-[#D0D7DE] pt-2 text-[14px]">
                <span class="font-semibold text-[#1A202C]">Tạm tính dòng</span>
                <span data-tier-ext-total data-price-excl="{{ $initialTierPrice * $defaultQty }}" data-vat-rate="{{ $vatRate }}" class="ew-mono text-[16px] font-bold text-[#004A85]">
                    {{ number_format(round($initialTierPrice * $defaultQty), 0, ',', '.') }} ₫
                </span>
            </div>
        </div>

        @if ($stockCount > 0)
            <x-button
                variant="cta"
                size="lg"
                full-width
                :type="$demoOnly ? 'button' : 'submit'"
                :disabled="$demoOnly || ! $productId"
            >
                <x-icon name="cart" size="16" />
                {{ __('ui.actions.add_to_cart') }}
            </x-button>
        @endif
    </form>

    @if ($stockCount <= 0 && ! $demoOnly && $productId)
        @if (auth()->check())
            <form method="POST" action="/account/watchlist" data-submit-lock>
                @csrf
                <input type="hidden" name="product_id" value="{{ $productId }}">
                <input type="hidden" name="notify_on_restock" value="1">
                <x-button variant="outline" size="lg" full-width type="submit">
                    <x-icon name="bell" size="16" />
                    {{ __('ui.actions.notify_stock') }}
                </x-button>
            </form>
        @else
            <x-button href="/login?redirect={{ rawurlencode(request()->getRequestUri()) }}" variant="outline" size="lg" full-width>
                <x-icon name="bell" size="16" />
                Đăng nhập để theo dõi khi có hàng
            </x-button>
        @endif
    @endif

    @php
        $bomHref = $mpn !== '' ? '/bom?mpn=' . rawurlencode((string) $mpn) : '/bom';
        $rfqTarget = '/account/quotes' . ($mpn !== '' ? '?' . http_build_query(['mpn' => $mpn, 'quantity' => $defaultQty]) : '');
        $rfqHref = auth()->check() ? $rfqTarget : '/login?redirect=' . rawurlencode($rfqTarget);
    @endphp
    <div class="border-t border-[#D0D7DE] pt-3">
        <div class="grid grid-cols-2 gap-2">
            <x-button :href="$demoOnly ? null : $bomHref" :disabled="$demoOnly" variant="outline" size="md" full-width>
                <x-icon name="bom" size="15" />
                {{ __('ui.actions.add_to_bom') }}
            </x-button>
            <x-button :href="$demoOnly ? null : $rfqHref" :disabled="$demoOnly" variant="secondary" size="md" full-width>
                <x-icon name="file-text" size="15" />
                {{ __('ui.actions.request_quote') }}
            </x-button>
        </div>
    </div>
</aside>
