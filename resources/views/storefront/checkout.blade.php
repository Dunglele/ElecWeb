@extends('layouts.storefront', ['title' => 'Đặt hàng | ElecWeb HUIT', 'noindex' => true])

@section('content')
<div class="ew-container py-5 space-y-5">
    <h1 class="text-[#003366]">Thông tin giao hàng &amp; xác nhận đơn</h1>
    @include('storefront.partials.purchase-messages')
    <div class="grid gap-5 lg:grid-cols-2 items-start">
        <form method="POST" action="{{ route('storefront.checkout.store') }}" class="rounded border bg-white p-5 space-y-4" data-submit-lock>
            @csrf
            <input type="hidden" name="checkout_token" value="{{ $checkoutToken }}">
            <x-input name="name" label="Họ tên người nhận" :required="true" maxlength="150" autocomplete="name" />
            <x-input name="phone" label="Số điện thoại" type="tel" :required="true" maxlength="21" autocomplete="tel" />
            <x-input name="email" label="Email" type="email" :required="true" maxlength="190" autocomplete="email" />
            <x-input name="address" label="Số nhà, tên đường" :required="true" maxlength="350" autocomplete="street-address" />
            <x-input name="ward" label="Phường / Xã" :required="true" maxlength="100" />
            <x-input name="province" label="Tỉnh / Thành phố" :required="true" maxlength="100" autocomplete="address-level1" />
            <label class="block space-y-1" for="order-notes"><span>Ghi chú giao hàng (tùy chọn)</span>
                <textarea id="order-notes" name="notes" maxlength="1000" rows="3" class="w-full rounded border p-2">{{ old('notes') }}</textarea>
            </label>
            <x-button type="submit" variant="cta" size="lg" full-width>Xác nhận đặt hàng</x-button>
            <a href="{{ route('storefront.cart') }}" class="block text-[#0070C0] underline">Quay lại giỏ hàng</a>
        </form>
        <section class="space-y-4">
            <h2 class="text-[#004A85]">Kiểm tra đơn hàng</h2>
            <ul class="rounded border bg-white p-4 divide-y">
                @foreach ($lines as $line)
                    <li class="py-3">
                        <strong>{{ $line['product']->mpn }}</strong> × {{ $line['item']->quantity }}
                        <div>{{ $line['product']->name }}</div>
                        @if ($line['item']->customer_reference)<div>Ký hiệu: {{ $line['item']->customer_reference }}</div>@endif
                        <div>{{ number_format((float) $line['pricing']['line_total'], 0, ',', '.') }} ₫ (đã gồm VAT)</div>
                    </li>
                @endforeach
            </ul>
            @include('storefront.partials.purchase-totals')
            <p class="text-[13px]">Giao hàng tiêu chuẩn: {{ number_format((float) config('checkout.shipping_fee'), 0, ',', '.') }} ₫. Miễn phí giao hàng khi tiền hàng chưa VAT từ {{ number_format((float) config('checkout.free_shipping_subtotal'), 0, ',', '.') }} ₫.</p>
        </section>
    </div>
</div>
@endsection
