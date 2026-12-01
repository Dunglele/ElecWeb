@extends('layouts.storefront', ['title' => 'Giỏ hàng | ElecWeb HUIT', 'noindex' => true, 'cartCount' => $items->count()])

@section('content')
<div class="ew-container py-5 space-y-5">
    <h1 class="text-[#003366]">Giỏ hàng ({{ $items->count() }} dòng)</h1>
    @include('storefront.partials.purchase-messages')
    @if ($items->isEmpty())
        <x-empty-state icon="cart" title="Giỏ hàng của bạn đang trống" description="Tìm linh kiện và thêm sản phẩm vào giỏ hàng.">
            <x-button :href="url('/search')">Tra cứu linh kiện</x-button>
        </x-empty-state>
    @else
        <div class="ew-table-wrap">
            <table class="ew-table">
                <thead><tr><th>Linh kiện</th><th>Số lượng / Ký hiệu mạch</th><th>Đơn giá chưa VAT</th><th>Thành tiền có VAT</th><th>Thao tác</th></tr></thead>
                <tbody>
                    @foreach ($lines as $line)
                        @php($item = $line['item'])
                        @php($product = $line['product'])
                        <tr>
                            <td>
                                <strong>{{ $product?->mpn ?? 'Sản phẩm ngừng bán' }}</strong>
                                <div>{{ $product?->name }}</div>
                                <div class="text-[12px]">{{ $product?->elecweb_sku }} · Tồn khả dụng: {{ number_format($line['available']) }}</div>
                            </td>
                            <td>
                                <form method="POST" action="{{ route('storefront.cart.update', $item->id) }}" class="space-y-2">
                                    @csrf
                                    @method('PATCH')
                                    <label class="block">Số lượng
                                        <input class="rounded border p-2 w-28" name="quantity" type="number" min="1" max="{{ config('checkout.max_quantity') }}" value="{{ $item->quantity }}" required>
                                    </label>
                                    <label class="block">Ký hiệu mạch
                                        <input class="rounded border p-2" name="customer_reference" maxlength="120" value="{{ $item->customer_reference }}" placeholder="VD: R1-R10">
                                    </label>
                                    <div class="text-[12px]">Tối thiểu {{ $product?->moq ?? 1 }}; bội số {{ $product?->order_multiple ?? 1 }}.</div>
                                    <x-button type="submit" size="sm" variant="outline">Cập nhật</x-button>
                                </form>
                            </td>
                            <td>{{ number_format((float) ($line['pricing']['unit_price_excl_vat'] ?? 0), 4, ',', '.') }} ₫</td>
                            <td>{{ number_format((float) ($line['pricing']['line_total'] ?? 0), 2, ',', '.') }} ₫</td>
                            <td>
                                <form method="POST" action="{{ route('storefront.cart.destroy', $item->id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-button type="submit" size="sm" variant="outline">Xóa</x-button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('storefront.partials.purchase-totals')
        <p class="text-[13px]">Giá được cập nhật theo số lượng hiện tại. Sản phẩm chỉ được giữ kho khi đặt hàng thành công.</p>
        <div class="flex flex-wrap gap-3">
            <x-button :href="url('/search')" variant="outline">Tiếp tục mua hàng</x-button>
            @if (empty($warnings))
                <x-button :href="route('storefront.checkout')" variant="cta">Tiến hành đặt hàng →</x-button>
            @endif
        </div>
    @endif
</div>
@endsection
