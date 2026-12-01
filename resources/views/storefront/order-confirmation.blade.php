@extends('layouts.storefront', ['title' => 'Đơn hàng '.$order->order_code.' | ElecWeb HUIT', 'noindex' => true])

@section('content')
<div class="ew-container py-5 space-y-5">
    <h1 class="text-[#003366]">Đã ghi nhận đơn hàng {{ $order->order_code }}</h1>
    <p>Vui lòng lưu mã đơn để liên hệ cửa hàng khi cần hỗ trợ.</p>
    <div class="rounded border bg-white p-4 space-y-2">
        <p>Trạng thái đơn: <strong>{{ ['pending_confirmation' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'picking' => 'Đang lấy hàng', 'packed' => 'Đã đóng gói', 'shipped' => 'Đang giao hàng', 'delivered' => 'Đã giao hàng', 'completed' => 'Hoàn tất', 'cancelled' => 'Đã hủy', 'refunded' => 'Đã hoàn tiền'][$order->status->value] ?? $order->status->value }}</strong></p>
    </div>
    @php($address = $order->shipping_address_snapshot_json)
    <section class="rounded border bg-white p-4 space-y-2">
        <h2 class="text-[#004A85]">Địa chỉ nhận hàng</h2>
        <p>{{ $address['name'] }} · {{ $address['phone'] }}</p>
        <p>{{ $address['address'] }}, {{ $address['ward'] }}, {{ $address['province'] }}</p>
        <p>{{ $address['email'] }}</p>
        @if ($order->customer_notes)<p>Ghi chú: {{ $order->customer_notes }}</p>@endif
    </section>
    <div class="ew-table-wrap">
        <table class="ew-table">
            <thead><tr><th>Linh kiện</th><th>Ký hiệu</th><th>Số lượng</th><th>Thành tiền có VAT</th></tr></thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr><td><strong>{{ $item->mpn_snapshot }}</strong><div>{{ $item->product_name_snapshot }}</div></td><td>{{ $item->customer_reference }}</td><td>{{ $item->quantity }}</td><td>{{ number_format((float) $item->line_total, 0, ',', '.') }} ₫</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @include('storefront.partials.purchase-totals', ['totals' => ['subtotal' => $order->subtotal_amount, 'vat' => $order->vat_amount, 'shipping' => $order->shipping_fee, 'total' => $order->grand_total]])
    <x-button :href="url('/search')" variant="outline">Tiếp tục mua hàng</x-button>
</div>
@endsection
