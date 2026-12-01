@php
    $kpis = $kpis ?? [];
    $recentOrders = $recentOrders ?? collect();
    $lowStockItems = $lowStockItems ?? collect();
@endphp

@extends('layouts.admin', [
    'title' => 'Dashboard Tổng quan | ElecWeb HUIT Admin',
    'activeModule' => 'dashboard',
])

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-[#003366]">Dashboard Quản trị ElecWeb HUIT</h1>
            <p class="mt-0.5 text-[13px] text-[#4A5568]">Tổng hợp chỉ số vận hành, đơn chờ xử lý và cảnh báo tồn kho thời gian thực.</p>
        </div>
        <div class="flex gap-2">
            <x-button href="/admin/products/create" variant="primary" size="md">+ Thêm SKU mới</x-button>
            <x-button href="/admin/orders" variant="outline" size="md">Xem đơn hàng</x-button>
        </div>
    </div>

    {{-- 6 KPI Cards --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6">
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
            <div class="text-[11.5px] text-[#4A5568]">Doanh thu tháng</div>
            <div class="mt-1 ew-mono text-[18px] font-bold text-[#004A85]">{{ number_format(round((float) ($kpis['revenue_month'] ?? 0)), 0, ',', '.') }} ₫</div>
        </div>
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
            <div class="text-[11.5px] text-[#4A5568]">Đơn chờ xử lý</div>
            <div class="mt-1 ew-mono text-[20px] font-bold text-[#B45309]">{{ number_format((int) ($kpis['pending_orders'] ?? 0)) }}</div>
        </div>
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
            <div class="text-[11.5px] text-[#4A5568]">SKU sắp hết kho</div>
            <div class="mt-1 ew-mono text-[20px] font-bold text-[#B91C1C]">{{ number_format((int) ($kpis['low_stock_count'] ?? 0)) }}</div>
        </div>
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
            <div class="text-[11.5px] text-[#4A5568]">Báo giá RFQ mới</div>
            <div class="mt-1 ew-mono text-[20px] font-bold text-[#0070C0]">{{ number_format((int) ($kpis['open_rfqs'] ?? 0)) }}</div>
        </div>
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
            <div class="text-[11.5px] text-[#4A5568]">Yêu cầu RMA mới</div>
            <div class="mt-1 ew-mono text-[20px] font-bold text-[#E66E00]">{{ number_format((int) ($kpis['open_rmas'] ?? 0)) }}</div>
        </div>
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
            <div class="text-[11.5px] text-[#4A5568]">HUIT / B2B chờ duyệt</div>
            <div class="mt-1 ew-mono text-[20px] font-bold text-[#0F766E]">{{ number_format((int) ($kpis['pending_verifications'] ?? 0)) }}</div>
        </div>
    </div>

    {{-- Action Queues --}}
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        <section class="lg:col-span-7 rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-[16px] font-semibold text-[#003366]">10 đơn hàng mới nhất</h2>
                <a href="/admin/orders" class="text-[13px] font-semibold text-[#0070C0] hover:underline">Tất cả →</a>
            </div>
            @if ($recentOrders->isEmpty())
                <p class="text-[13px] text-[#4A5568]">Chưa có đơn hàng nào.</p>
            @else
                <x-table caption="10 đơn hàng mới nhất">
                    <x-slot:head>
                        <tr>
                            <th>Mã đơn</th>
                            <th>Trạng thái</th>
                            <th class="text-right">Tổng</th>
                            <th class="text-right">Xử lý</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($recentOrders->take(10) as $ord)
                        <tr>
                            <td class="ew-mono font-semibold text-[#004A85] whitespace-nowrap">{{ $ord->order_code }}</td>
                            <td class="whitespace-nowrap"><x-order-status-badge :status="$ord->status" /></td>
                            <td class="text-right ew-mono font-semibold whitespace-nowrap">{{ number_format(round((float) $ord->grand_total), 0, ',', '.') }} ₫</td>
                            <td class="text-right whitespace-nowrap"><a href="/admin/orders/{{ $ord->id }}" class="font-semibold text-[#0070C0] hover:underline">Mở</a></td>
                        </tr>
                    @endforeach
                </x-table>
            @endif
        </section>

        <section class="lg:col-span-5 rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-[16px] font-semibold text-[#003366]">SKU dưới ngưỡng tồn kho</h2>
                <a href="/admin/inventory?low_stock=1" class="text-[13px] font-semibold text-[#0070C0] hover:underline">Kho hàng →</a>
            </div>
            @if ($lowStockItems->isEmpty())
                <p class="text-[13px] text-[#4A5568]">Hiện chưa có SKU nào dưới ngưỡng cảnh báo.</p>
            @else
                <x-table caption="SKU dưới ngưỡng tồn kho">
                    <x-slot:head>
                        <tr>
                            <th>MPN / Bin</th>
                            <th class="text-right">Khả dụng</th>
                            <th class="text-right">Ngưỡng</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($lowStockItems->take(10) as $inv)
                        <tr>
                            <td>
                                <div class="ew-mono font-semibold text-[#004A85]">{{ $inv->product->mpn ?? ('#' . $inv->product_id) }}</div>
                                <div class="ew-mono text-[11.5px] text-[#4A5568]">{{ $inv->bin_location ?: '—' }}</div>
                            </td>
                            <td class="text-right ew-mono font-bold text-[#B91C1C]">{{ number_format((int) $inv->available) }}</td>
                            <td class="text-right ew-mono text-[#4A5568]">{{ number_format((int) $inv->low_stock_threshold) }}</td>
                        </tr>
                    @endforeach
                </x-table>
            @endif
        </section>
    </div>
</div>
@endsection
