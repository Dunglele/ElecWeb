@php
    $st = is_object($order->status) ? $order->status->value : (string) $order->status;
    $canCancel = is_object($order->status) && method_exists($order->status, 'allowsReservationRelease')
        ? $order->status->allowsReservationRelease()
        : in_array($st, ['pending_payment', 'pending_confirmation', 'confirmed'], true);
    $canRma = is_object($order->status) && method_exists($order->status, 'allowsRma')
        ? $order->status->allowsRma()
        : in_array($st, ['delivered', 'completed'], true);
    $orderItems = $order->relationLoaded('items') ? $order->items : collect();
@endphp

@extends('layouts.account', [
    'title' => 'Đơn hàng ' . $order->order_code . ' | ElecWeb HUIT',
    'activeMenu' => 'orders',
])

@section('account_content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <a href="/account/orders" class="text-[12.5px] font-semibold text-[#0070C0] hover:underline">← Quay lại danh sách đơn</a>
            <h1 class="mt-1 ew-mono text-[#003366]">Đơn hàng {{ $order->order_code }}</h1>
        </div>
        <x-order-status-badge :status="$order->status" />
    </div>

    {{-- Action Buttons --}}
    <div class="flex flex-wrap items-center gap-2 rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
        <form method="POST" action="/account/orders/{{ rawurlencode((string) $order->order_code) }}/reorder" data-submit-lock>
            @csrf
            <x-button type="submit" variant="cta" size="md">Mua lại toàn bộ (Reorder)</x-button>
        </form>

        @if ($order->requires_vat_invoice || filled($order->vat_invoice_path))
            <x-button href="/account/orders/{{ rawurlencode((string) $order->order_code) }}/invoice" target="_blank" variant="outline" size="md">
                Tải phiếu / Hóa đơn PDF {{ $order->vat_invoice_is_mock ? '[MOCK]' : '' }}
            </x-button>
        @endif

        @if ($canRma)
            <x-button href="/account/rma?order_code={{ rawurlencode((string) $order->order_code) }}" variant="outline" size="md">
                Yêu cầu Đổi trả / Bảo hành (RMA)
            </x-button>
        @endif

        @if ($canCancel)
            <form method="POST" action="/account/orders/{{ rawurlencode((string) $order->order_code) }}/cancel" data-submit-lock>
                @csrf
                <x-button type="submit" variant="danger" size="md">Hủy đơn hàng</x-button>
            </form>
        @endif
    </div>

    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
        <h2 class="text-[16px] font-semibold text-[#003366]">Linh kiện trong đơn</h2>
        <x-table caption="Chi tiết linh kiện đơn hàng">
            <x-slot:head>
                <tr>
                    <th>MPN / SKU</th>
                    <th>Designator</th>
                    <th class="text-right">SL</th>
                    <th class="text-right">Đơn giá</th>
                    <th class="text-right">Thành tiền</th>
                </tr>
            </x-slot:head>
            @foreach ($orderItems as $item)
                <tr>
                    <td>
                        <div class="ew-mono font-semibold text-[#004A85]">{{ $item->mpn_snapshot }}</div>
                        <div class="text-[12px] text-[#4A5568]">{{ $item->sku_snapshot }}</div>
                    </td>
                    <td class="ew-mono text-[12px]">{{ $item->customer_reference ?: '—' }}</td>
                    <td class="text-right ew-mono">{{ number_format((int) $item->quantity) }}</td>
                    <td class="text-right ew-mono">{{ number_format(round((float) $item->unit_price_snapshot), 0, ',', '.') }} ₫</td>
                    <td class="text-right ew-mono font-semibold">{{ number_format(round((float) $item->line_total), 0, ',', '.') }} ₫</td>
                </tr>
            @endforeach
        </x-table>
    </section>
</div>
@endsection
