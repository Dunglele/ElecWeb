@php
    $cart = $cart ?? null;
    $items = $items ?? collect();
    $totals = $totals ?? [];
    $warnings = $warnings ?? [];

    $subtotal = (float) ($totals['subtotal'] ?? 0);
    $discount = (float) ($totals['discount'] ?? 0);
    $vat = (float) ($totals['vat'] ?? 0);
    $shipping = (float) ($totals['shipping'] ?? 0);
    $esd = (float) ($totals['esd'] ?? 0);
    $grandTotal = (float) ($totals['total'] ?? max(0, $subtotal - $discount + $vat + $shipping + $esd));

    $summaryItems = [];
    foreach ($items as $ci) {
        $prod = $ci->product ?? null;
        $qty = (int) ($ci->quantity ?? 1);
        $unit = (float) ($ci->unit_price_cached ?? ($prod ? (float) ($prod->resolveTierPricing($qty)['unit_price'] ?? $prod->base_price ?? 0) : 0));
        $summaryItems[] = [
            'mpn' => $prod->mpn ?? '—',
            'name' => $prod->name ?? '',
            'qty' => $qty,
            'line_total' => $unit * $qty,
        ];
    }

    $productUrl = function ($product): string {
        if (! $product) return '#';
        $brandSlug = $product->brand->slug ?? 'generic';
        return '/p/' . rawurlencode((string) $brandSlug)
            . '/' . rawurlencode((string) $product->mpn)
            . '/' . rawurlencode((string) $product->elecweb_sku);
    };
@endphp

@extends('layouts.storefront', [
    'title' => 'Giỏ hàng Kỹ thuật | ElecWeb HUIT',
    'noindex' => true,
    'cartCount' => $items->count(),
])

@section('content')
<div class="ew-container py-5 space-y-5">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <div>
            <x-breadcrumb :items="[['label' => 'Trang chủ', 'url' => '/'], ['label' => 'Giỏ hàng kỹ thuật']]" />
            <h1 class="mt-1 text-[#003366]">Giỏ hàng Kỹ thuật ({{ $items->count() }} dòng)</h1>
        </div>
        <a href="/search" class="text-[13px] font-semibold text-[#0070C0] hover:underline">← Tiếp tục tìm linh kiện</a>
    </div>

    {{-- Inline Warnings (stock/price drift from server) --}}
    @if (count($warnings) > 0)
        <div role="alert" class="rounded-[6px] border border-[#B45309]/40 bg-[#FEF3C7] p-3.5 text-[13px] text-[#92400E] space-y-1">
            <div class="font-semibold flex items-center gap-1.5">
                <x-icon name="alert" size="16" />
                <span>Lưu ý cập nhật tồn kho / đơn giá từ máy chủ:</span>
            </div>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach ($warnings as $w)
                    <li>{{ $w }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-[6px] border border-[#B91C1C]/40 bg-[#FEE2E2] p-3 text-[13px] text-[#B91C1C]">
            {{ $errors->first() }}
        </div>
    @endif

    @if ($items->isEmpty())
        <x-empty-state
            icon="cart"
            title="Giỏ hàng của bạn đang trống"
            description="Hãy tìm kiếm theo mã linh kiện (MPN), nhập nhanh theo SKU bên dưới hoặc tải file BOM."
        >
            <x-button href="/search" variant="primary" size="md">Tra cứu linh kiện</x-button>
            <x-button href="/bom" variant="outline" size="md">Mở công cụ BOM</x-button>
        </x-empty-state>
    @else
        {{-- Mobile Summary Accordion (< 1024px) --}}
        <div class="lg:hidden">
            <x-checkout-summary-accordion
                id="ew-cart-summary-mobile"
                :items="$summaryItems"
                :subtotal-excl="$subtotal"
                :discount="$discount"
                :vat-amount="$vat"
                :shipping="$shipping + $esd"
                :total="$grandTotal"
            >
                <x-button href="/checkout?step=1" variant="cta" size="lg" full-width>
                    Tiến hành thanh toán →
                </x-button>
            </x-checkout-summary-accordion>
        </div>

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 items-start">
            {{-- Left 70% (8 cols): Technical Cart Table + Quick Add + Actions --}}
            <div class="lg:col-span-8 space-y-4 min-w-0">
                <div class="ew-table-wrap">
                    <table class="ew-table">
                        <thead>
                            <tr>
                                <th class="min-w-[230px]">Linh kiện (MPN / SKU)</th>
                                <th class="min-w-[140px]">Designator / Ghi chú</th>
                                <th class="min-w-[130px]">Số lượng</th>
                                <th class="text-right">Đơn giá</th>
                                <th class="text-right">Thành tiền</th>
                                <th class="text-right">Xóa</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                @php
                                    $prod = $item->product;
                                    $qty = (int) $item->quantity;
                                    $moq = max(1, (int) ($prod->moq ?? 1));
                                    $multiple = max(1, (int) ($prod->order_multiple ?? 1));
                                    $minValidQty = (int) (ceil($moq / $multiple) * $multiple);
                                    $displayQty = max($minValidQty, $qty);
                                    $avail = (int) ($prod->inventoryBalance->available ?? 0);
                                    $unitExcl = (float) ($item->unit_price_cached ?? ($prod ? (float) ($prod->resolveTierPricing($qty)['unit_price'] ?? $prod->base_price ?? 0) : 0));
                                    $vatRate = (float) ($prod->vat_rate ?? 0.1);
                                    $lineExcl = $unitExcl * $qty;
                                    $sv = $avail >= $qty ? 'in-stock' : ($avail > 0 ? 'warn' : 'out-of-stock');
                                    $img = ($prod && filled($prod->image_path)) ? $prod->image_path : '/images/component-placeholder.svg';
                                @endphp
                                <tr>
                                    <td>
                                        <div class="flex items-start gap-2.5">
                                            <img src="{{ $img }}" alt="{{ $prod->mpn ?? '' }}" width="44" height="44" loading="lazy" class="h-[44px] w-[44px] shrink-0 rounded-[2px] border border-[#D0D7DE] bg-white object-contain">
                                            <div class="min-w-0">
                                                <a href="{{ $productUrl($prod) }}" class="ew-mono font-bold text-[#0070C0] hover:underline break-all">
                                                    {{ $prod->mpn ?? 'SKU #' . $item->product_id }}
                                                </a>
                                                <div class="ew-mono text-[11.5px] text-[#4A5568]">{{ $prod->elecweb_sku ?? '' }} · {{ $prod->brand->name ?? '' }}</div>
                                                <div class="mt-1">
                                                    <x-badge :variant="$sv">
                                                        Tồn khả dụng: {{ number_format($avail) }}
                                                    </x-badge>
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <td colspan="2">
                                        <form method="POST" action="/cart/items/{{ $item->id }}" data-submit-lock class="flex flex-col gap-1.5 sm:flex-row sm:items-center">
                                            @csrf
                                            @method('PATCH')
                                            <input
                                                type="text"
                                                name="customer_reference"
                                                value="{{ old('customer_reference', $item->customer_reference) }}"
                                                maxlength="120"
                                                placeholder="VD: R1-R10"
                                                aria-label="Ký hiệu mạch {{ $prod->mpn ?? '' }}"
                                                class="h-[34px] w-full sm:w-[130px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 ew-mono text-[12.5px]"
                                            >
                                            <div class="flex items-center gap-1.5">
                                                <input
                                                    type="number"
                                                    name="quantity"
                                                    value="{{ $displayQty }}"
                                                    min="{{ $minValidQty }}"
                                                    step="{{ $multiple }}"
                                                    required
                                                    aria-label="Số lượng {{ $prod->mpn ?? '' }}"
                                                    class="h-[44px] md:h-[34px] w-[72px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-right ew-mono text-[13px]"
                                                >
                                                <x-button type="submit" variant="outline" size="sm">Lưu</x-button>
                                            </div>
                                        </form>
                                    </td>

                                    <td class="text-right whitespace-nowrap">
                                        <x-price :amount-excl="$unitExcl" :vat-rate="$vatRate" class="font-medium text-[#1A202C]" />
                                    </td>

                                    <td class="text-right whitespace-nowrap">
                                        <x-price :amount-excl="$lineExcl" :vat-rate="$vatRate" class="font-bold text-[#004A85]" />
                                    </td>

                                    <td class="text-right">
                                        <form method="POST" action="/cart/items/{{ $item->id }}">
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="submit"
                                                aria-label="Xóa {{ $prod->mpn ?? 'mục' }}"
                                                class="inline-flex h-[36px] w-[36px] items-center justify-center rounded-[4px] text-[#B91C1C] hover:bg-[#FEE2E2] cursor-pointer"
                                            >
                                                <x-icon name="close" size="16" />
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Utility Actions Bar: Save BOM, Export CSV/PDF, Clear Cart --}}
                <div class="flex flex-col gap-3 rounded-[6px] border border-[#D0D7DE] bg-white p-3.5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                    <form method="POST" action="/cart/save-bom" data-submit-lock class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input
                            type="text"
                            name="name"
                            value="{{ old('name') }}"
                            required
                            maxlength="120"
                            placeholder="Tên dự án BOM để lưu..."
                            aria-label="Tên dự án BOM"
                            class="h-[36px] w-52 rounded-[4px] border border-[#D0D7DE] px-2.5 text-[13px]"
                        >
                        <x-button type="submit" variant="outline" size="md">
                            <x-icon name="bom" size="15" />
                            Lưu thành BOM
                        </x-button>
                    </form>

                    <div class="flex flex-wrap items-center gap-2">
                        <x-button href="/cart/export?format=csv" variant="outline" size="sm">Xuất CSV</x-button>
                        <x-button href="/cart/export?format=pdf" variant="outline" size="sm" title="Phiếu báo giá tham khảo (không phải hóa đơn thuế)">
                            Xuất Báo giá PDF
                        </x-button>
                        <form method="POST" action="/cart">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" variant="ghost" size="sm" class="text-[#B91C1C] hover:bg-[#FEE2E2]">
                                Xóa giỏ hàng
                            </x-button>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Right 30% (4 cols): Sticky Order Summary + Coupon --}}
            <aside class="lg:col-span-4 space-y-4 lg:sticky lg:top-4">
                <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-4">
                    <h2 class="text-[16px] font-semibold text-[#003366] border-b border-[#D0D7DE] pb-2">
                        Tóm tắt đơn hàng
                    </h2>

                    {{-- Coupon Form --}}
                    <form method="POST" action="/cart/coupon" data-submit-lock class="flex gap-2">
                        @csrf
                        <input
                            type="text"
                            name="code"
                            value="{{ old('code', $cart->coupon_code ?? '') }}"
                            placeholder="Mã giảm giá / HUIT..."
                            aria-label="Mã giảm giá"
                            class="h-[36px] min-w-0 flex-1 rounded-[4px] border border-[#D0D7DE] px-2.5 ew-mono text-[13px] uppercase"
                        >
                        <x-button type="submit" variant="secondary" size="md">Áp dụng</x-button>
                    </form>

                    <dl class="space-y-1.5 text-[13.5px]">
                        <div class="flex justify-between text-[#4A5568]">
                            <dt>Tạm tính (chưa VAT)</dt>
                            <dd class="ew-mono text-[#1A202C]">{{ number_format(round($subtotal), 0, ',', '.') }} ₫</dd>
                        </div>
                        @if ($discount > 0)
                            <div class="flex justify-between text-[#157347]">
                                <dt>Chiết khấu</dt>
                                <dd class="ew-mono">-{{ number_format(round($discount), 0, ',', '.') }} ₫</dd>
                            </div>
                        @endif
                        <div class="flex justify-between text-[#4A5568]">
                            <dt>Thuế VAT (ước tính)</dt>
                            <dd class="ew-mono text-[#1A202C]">{{ number_format(round($vat), 0, ',', '.') }} ₫</dd>
                        </div>
                        <div class="flex justify-between text-[#4A5568]">
                            <dt>Vận chuyển &amp; ESD</dt>
                            <dd class="ew-mono text-[#1A202C]">{{ ($shipping + $esd) > 0 ? number_format(round($shipping + $esd), 0, ',', '.') . ' ₫' : 'Tính ở Checkout' }}</dd>
                        </div>
                        <div class="flex justify-between border-t border-[#D0D7DE] pt-2.5 text-[16px] font-bold text-[#1A202C]">
                            <dt>Tổng cộng</dt>
                            <dd class="ew-mono text-[#004A85]">{{ number_format(round($grandTotal), 0, ',', '.') }} ₫</dd>
                        </div>
                    </dl>

                    <p class="text-[11.5px] leading-[16px] text-[#4A5568]">
                        Đơn giá bậc thang và tồn kho thực tế được máy chủ xác thực lại và khóa tại thời điểm tạo đơn ở bước Checkout.
                    </p>

                    <div class="space-y-2">
                        <x-button href="/checkout?step=1" variant="cta" size="lg" full-width>
                            Tiến hành thanh toán →
                        </x-button>
                        @if (auth()->check())
                            <form method="POST" action="/account/quotes/from-cart" data-submit-lock>
                                @csrf
                                <x-button type="submit" variant="outline" size="md" full-width>
                                    <x-icon name="file-text" size="15" />
                                    Gửi yêu cầu báo giá (RFQ) từ giỏ hàng
                                </x-button>
                            </form>
                        @else
                            <x-button href="/login?redirect=%2Fcart" variant="outline" size="md" full-width>
                                <x-icon name="file-text" size="15" />
                                Đăng nhập để gửi yêu cầu báo giá (RFQ)
                            </x-button>
                        @endif
                    </div>
                </div>
            </aside>
        </div>
    @endif

    {{-- Quick Add by SKU / MPN Bar --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-2.5">
        <h2 class="text-[15px] font-semibold text-[#004A85]">Đặt nhanh theo mã ElecWeb SKU / MPN</h2>
        <form method="POST" action="/cart/items" data-submit-lock class="grid grid-cols-1 gap-2.5 sm:grid-cols-12 items-end">
            @csrf
            <div class="sm:col-span-5">
                <x-input name="sku" label="Mã ElecWeb SKU hoặc MPN" placeholder="VD: EW-MCU-00103 hoặc STM32F103C8T6" :mono="true" :required="true" />
            </div>
            <div class="sm:col-span-2">
                <x-input name="quantity" type="number" label="Số lượng" value="1" min="1" :mono="true" :required="true" />
            </div>
            <div class="sm:col-span-3">
                <x-input name="customer_reference" label="Designator (tùy chọn)" placeholder="VD: U1, C1-C4" :mono="true" />
            </div>
            <div class="sm:col-span-2">
                <x-button type="submit" variant="primary" size="md" full-width>
                    + Thêm vào giỏ
                </x-button>
            </div>
        </form>
    </section>
</div>
@endsection
