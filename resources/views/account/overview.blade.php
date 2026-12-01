@php
    $stats = $stats ?? [];
    $recentOrders = $recentOrders ?? collect();
    $recentBoms = $recentBoms ?? collect();
    $user = $user ?? auth()->user();
    $tierLabel = $tierLabel ?? 'Thành viên ElecWeb HUIT';
@endphp

@extends('layouts.account', [
    'title' => 'Tổng quan Tài khoản | ElecWeb HUIT',
    'activeMenu' => 'overview',
    'accountTier' => $tierLabel,
])

@section('account_content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-[#003366]">Tổng quan Tài khoản</h1>
            <p class="mt-0.5 text-[13.5px] text-[#4A5568]">
                Xin chào <strong>{{ $user->name ?? 'Khách hàng' }}</strong> · Phân hạng: <x-badge variant="info">{{ $tierLabel }}</x-badge>
            </p>
        </div>
        <x-button href="/account/profile" variant="outline" size="sm">Hồ sơ &amp; Xác minh HUIT</x-button>
    </div>

    {{-- 4 KPI Cards --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
            <div class="text-[12px] text-[#4A5568]">Đơn đang giao / xử lý</div>
            <div class="mt-1 ew-mono text-[22px] font-bold text-[#004A85]">{{ number_format((int) ($stats['active_orders'] ?? 0)) }}</div>
        </div>
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
            <div class="text-[12px] text-[#4A5568]">Tổng đơn đã mua</div>
            <div class="mt-1 ew-mono text-[22px] font-bold text-[#1A202C]">{{ number_format((int) ($stats['total_orders'] ?? 0)) }}</div>
        </div>
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
            <div class="text-[12px] text-[#4A5568]">Dự án BOM đang lưu</div>
            <div class="mt-1 ew-mono text-[22px] font-bold text-[#E66E00]">{{ number_format((int) ($stats['saved_boms'] ?? 0)) }}</div>
        </div>
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
            <div class="text-[12px] text-[#4A5568]">Báo giá (RFQ) chờ duyệt</div>
            <div class="mt-1 ew-mono text-[22px] font-bold text-[#0F766E]">{{ number_format((int) ($stats['pending_quotes'] ?? 0)) }}</div>
        </div>
    </div>

    {{-- 5 Recent Orders --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-[16px] font-semibold text-[#003366]">Đơn hàng gần nhất</h2>
            <a href="/account/orders" class="text-[13px] font-semibold text-[#0070C0] hover:underline">Xem tất cả →</a>
        </div>

        @if ($recentOrders->isEmpty())
            <x-empty-state icon="package" title="Bạn chưa có đơn hàng nào">
                <x-button href="/search" variant="primary" size="sm">Tra cứu linh kiện</x-button>
            </x-empty-state>
        @else
            <x-table caption="5 đơn hàng gần nhất">
                <x-slot:head>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Ngày đặt</th>
                        <th>Trạng thái</th>
                        <th class="text-right">Tổng cộng</th>
                        <th class="text-right">Chi tiết</th>
                    </tr>
                </x-slot:head>
                @foreach ($recentOrders->take(5) as $ord)
                    <tr>
                        <td class="ew-mono font-semibold text-[#004A85] whitespace-nowrap">{{ $ord->order_code }}</td>
                        <td class="ew-mono text-[12px] text-[#4A5568] whitespace-nowrap">{{ optional($ord->created_at)->format('d/m/Y') }}</td>
                        <td class="whitespace-nowrap"><x-order-status-badge :status="$ord->status" /></td>
                        <td class="text-right ew-mono font-semibold whitespace-nowrap">{{ number_format(round((float) $ord->grand_total), 0, ',', '.') }} ₫</td>
                        <td class="text-right whitespace-nowrap"><a href="/account/orders/{{ rawurlencode((string) $ord->order_code) }}" class="font-semibold text-[#0070C0] hover:underline">Xem</a></td>
                    </tr>
                @endforeach
            </x-table>
        @endif
    </section>

    {{-- 3 Recent BOMs --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-[16px] font-semibold text-[#003366]">Danh sách BOM truy cập gần đây</h2>
            <a href="/account/boms" class="text-[13px] font-semibold text-[#0070C0] hover:underline">Quản lý BOM →</a>
        </div>
        @if ($recentBoms->isEmpty())
            <p class="text-[13px] text-[#4A5568]">Chưa có dự án BOM nào được lưu. <a href="/bom" class="font-semibold text-[#0070C0] hover:underline">Tạo BOM mới →</a></p>
        @else
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach ($recentBoms->take(3) as $bom)
                    <div class="rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-1.5">
                        <div class="font-semibold text-[#004A85] truncate">{{ $bom->name }}</div>
                        <div class="ew-mono text-[12px] text-[#4A5568]">{{ $bom->items_count ?? 0 }} dòng · ×{{ $bom->board_multiplier ?? 1 }} mạch</div>
                        <a href="/bom?bom_id={{ $bom->id }}" class="inline-block text-[12.5px] font-semibold text-[#0070C0] hover:underline">Mở chỉnh sửa →</a>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
@endsection
