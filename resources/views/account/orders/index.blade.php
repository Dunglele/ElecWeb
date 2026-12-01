@php
    $orders = $orders ?? collect();
    $rawStatus = request()->query('status', '');
    $rawQ = request()->query('q', '');
    $status = is_scalar($rawStatus) ? trim((string) $rawStatus) : '';
    $q = is_scalar($rawQ) ? trim((string) $rawQ) : '';
    $tabs = [
        '' => 'Tất cả',
        'pending_payment' => 'Chờ thanh toán',
        'confirmed' => 'Đang xử lý',
        'shipped' => 'Đang giao',
        'completed' => 'Hoàn tất',
        'cancelled' => 'Đã hủy',
    ];
@endphp

@extends('layouts.account', [
    'title' => 'Đơn hàng của tôi | ElecWeb HUIT',
    'activeMenu' => 'orders',
])

@section('account_content')
<div class="space-y-4">
    <h1 class="text-[#003366]">Đơn hàng của tôi</h1>

    <div class="flex flex-wrap gap-1.5 border-b border-[#D0D7DE] pb-2">
        @foreach ($tabs as $val => $lbl)
            <a
                href="/account/orders{{ $val !== '' ? '?status=' . $val : '' }}"
                class="inline-flex min-h-[44px] md:min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $status === $val ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE] text-[#1A202C] hover:bg-[#EBF3FA]' }}"
            >{{ $lbl }}</a>
        @endforeach
    </div>

    <form method="GET" action="/account/orders" class="flex flex-wrap gap-2">
        @if ($status !== '')
            <input type="hidden" name="status" value="{{ $status }}">
        @endif
        <input type="search" name="q" value="{{ $q }}" placeholder="Tìm theo mã đơn hoặc mã linh kiện MPN bên trong đơn..." aria-label="Tìm đơn hàng theo mã đơn hoặc MPN" class="h-[36px] min-w-[220px] flex-1 rounded-[4px] border border-[#D0D7DE] bg-white px-3 text-[13px]">
        <x-button type="submit" variant="primary" size="md">Tìm kiếm</x-button>
    </form>

    @if (is_countable($orders) && count($orders) === 0)
        <x-empty-state icon="package" title="Không có đơn hàng nào phù hợp">
            <x-button href="/search" variant="primary" size="sm">Mua sắm ngay</x-button>
        </x-empty-state>
    @else
        <x-table caption="Danh sách đơn hàng của khách hàng">
            <x-slot:head>
                <tr>
                    <th>Mã đơn</th>
                    <th>Ngày đặt</th>
                    <th>Trạng thái</th>
                    <th>Thanh toán</th>
                    <th class="text-right">Tổng cộng</th>
                    <th class="text-right">Thao tác</th>
                </tr>
            </x-slot:head>
            @foreach ($orders as $ord)
                <tr>
                    <td class="ew-mono font-bold text-[#0070C0] whitespace-nowrap">
                        <a href="/account/orders/{{ rawurlencode((string) $ord->order_code) }}" class="hover:underline">{{ $ord->order_code }}</a>
                    </td>
                    <td class="ew-mono text-[12px] text-[#4A5568] whitespace-nowrap">{{ optional($ord->created_at)->format('d/m/Y H:i') }}</td>
                    <td class="whitespace-nowrap"><x-order-status-badge :status="$ord->status" /></td>
                    <td class="whitespace-nowrap">
                        <span class="ew-mono text-[12px] uppercase">{{ $ord->payment_method }}</span>
                        <x-order-status-badge :status="$ord->payment_status" type="payment" class="ml-1" />
                    </td>
                    <td class="text-right ew-mono font-semibold whitespace-nowrap">{{ number_format(round((float) $ord->grand_total), 0, ',', '.') }} ₫</td>
                    <td class="text-right whitespace-nowrap">
                        <x-button href="/account/orders/{{ rawurlencode((string) $ord->order_code) }}" variant="outline" size="sm">Chi tiết</x-button>
                    </td>
                </tr>
            @endforeach
        </x-table>
        @if (is_object($orders) && method_exists($orders, 'currentPage'))
            <x-pagination :paginator="$orders" base-url="/account/orders" class="rounded-[4px] border border-[#D0D7DE]" />
        @endif
    @endif
</div>
@endsection
