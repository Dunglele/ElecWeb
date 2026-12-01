@php
    $orders = $orders ?? collect();
    $q = is_scalar($v = request()->query('q', '')) ? trim((string) $v) : '';
    $statusFilter = is_scalar($v = request()->query('status', '')) ? trim((string) $v) : '';
    $paymentFilter = is_scalar($v = request()->query('payment_status', '')) ? trim((string) $v) : '';
@endphp

@extends('layouts.admin', [
    'title' => 'Quản lý Đơn hàng & Vận đơn | ElecWeb HUIT Admin',
    'activeModule' => 'orders',
])

@section('content')
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Đơn hàng & Vận đơn']]" />
            <h1 class="mt-1 text-[#003366]">Đơn hàng &amp; Vận đơn</h1>
        </div>
    </div>

    <form method="GET" action="/admin/orders" class="grid grid-cols-1 gap-2.5 rounded-[6px] border border-[#D0D7DE] bg-white p-3.5 sm:grid-cols-12 items-end">
        <div class="sm:col-span-5">
            <x-input name="q" label="Tìm mã đơn / email / SĐT" :value="$q" placeholder="VD: DH2026..." :mono="true" />
        </div>
        <div class="sm:col-span-3">
            <x-select
                name="status"
                label="Trạng thái đơn"
                placeholder="Tất cả trạng thái"
                :selected="$statusFilter"
                :options="[
                    'pending_payment' => 'Chờ thanh toán',
                    'pending_confirmation' => 'Chờ xác nhận',
                    'pending_po_approval' => 'Chờ duyệt PO',
                    'confirmed' => 'Đã xác nhận',
                    'picking' => 'Đang soạn hàng',
                    'packed' => 'Đã đóng gói',
                    'shipped' => 'Đang vận chuyển',
                    'delivered' => 'Đã giao',
                    'completed' => 'Hoàn tất',
                    'cancelled' => 'Đã hủy',
                    'expired' => 'Hết hạn',
                    'refunded' => 'Đã hoàn tiền',
                ]"
            />
        </div>
        <div class="sm:col-span-2">
            <x-select
                name="payment_status"
                label="Thanh toán"
                placeholder="Tất cả"
                :selected="$paymentFilter"
                :options="['pending' => 'Chờ TT', 'succeeded' => 'Đã TT', 'failed' => 'Thất bại', 'refunded' => 'Hoàn tiền']"
            />
        </div>
        <div class="sm:col-span-2 flex gap-1.5">
            <x-button type="submit" variant="primary" size="md" full-width>Lọc</x-button>
            <x-button href="/admin/orders" variant="outline" size="md">Xóa</x-button>
        </div>
    </form>

    @if (is_countable($orders) && count($orders) === 0)
        <x-empty-state icon="truck" title="Không có đơn hàng nào khớp bộ lọc" />
    @else
        <x-table caption="Danh sách đơn hàng quản trị">
            <x-slot:head>
                <tr>
                    <th>Mã đơn</th>
                    <th>Khách hàng</th>
                    <th>Trạng thái đơn</th>
                    <th>Thanh toán</th>
                    <th>Vận chuyển</th>
                    <th class="text-right">Tổng tiền</th>
                    <th class="text-right">Thao tác</th>
                </tr>
            </x-slot:head>
            @foreach ($orders as $order)
                @php
                    $st = is_object($order->status) ? $order->status->value : (string) $order->status;
                    $stVariant = match ($st) {
                        'completed', 'delivered', 'confirmed' => 'in-stock',
                        'pending_payment', 'pending_confirmation', 'pending_po_approval', 'picking', 'packed' => 'warn',
                        'cancelled', 'expired', 'refunded' => 'out-of-stock',
                        default => 'info',
                    };
                @endphp
                <tr>
                    <td class="whitespace-nowrap">
                        <a href="/admin/orders/{{ $order->id }}" class="ew-mono font-bold text-[#0070C0] hover:underline">{{ $order->order_code }}</a>
                        <div class="text-[11.5px] text-[#4A5568]">{{ optional($order->created_at)->format('d/m/Y H:i') }}</div>
                    </td>
                    <td>
                        <div class="font-medium text-[#1A202C]">{{ $order->user->name ?? $order->guest_name ?? 'Khách vãng lai' }}</div>
                        <div class="text-[12px] text-[#4A5568]">{{ $order->user->email ?? $order->guest_email ?? '' }}</div>
                    </td>
                    <td class="whitespace-nowrap"><x-order-status-badge :status="$order->status" /></td>
                    <td class="whitespace-nowrap">
                        <div class="ew-mono text-[12px] font-semibold uppercase">{{ $order->payment_method }}</div>
                        <x-order-status-badge :status="$order->payment_status" type="payment" class="mt-0.5" />
                    </td>
                    <td class="whitespace-nowrap text-[12.5px]">
                        <div>{{ $order->shipping_method }}</div>
                        @if ($order->tracking_number)
                            <div class="ew-mono text-[11.5px] text-[#004A85]">{{ $order->tracking_number }}</div>
                        @endif
                    </td>
                    <td class="text-right whitespace-nowrap ew-mono font-semibold">
                        {{ number_format(round((float) $order->grand_total), 0, ',', '.') }} ₫
                    </td>
                    <td class="text-right whitespace-nowrap">
                        <div class="inline-flex gap-1.5">
                            <x-button href="/admin/orders/{{ $order->id }}" variant="primary" size="sm">Chi tiết</x-button>
                            <x-button href="/admin/orders/{{ $order->id }}/picking-list" target="_blank" variant="outline" size="sm">Picking</x-button>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>

        @if (is_object($orders) && method_exists($orders, 'currentPage'))
            <x-pagination :paginator="$orders" base-url="/admin/orders" class="rounded-[4px] border border-[#D0D7DE]" />
        @endif
    @endif
</div>
@endsection
