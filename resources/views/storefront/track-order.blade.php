@php
    $order = $order ?? null;
    $notFound = (bool) ($notFound ?? false);
    $rawOrderCode = request()->query('order_code', '');
    $rawContact = request()->query('contact', '');
    $orderCode = is_scalar($rawOrderCode) ? trim((string) $rawOrderCode) : '';
    $contact = is_scalar($rawContact) ? trim((string) $rawContact) : '';

    $timelineSteps = [
        'pending_payment' => 'Đặt hàng',
        'confirmed' => 'Đã xác nhận',
        'picking' => 'Đang soạn & đóng gói ESD',
        'shipped' => 'Đang vận chuyển',
        'delivered' => 'Giao thành công',
    ];
    $currentStatus = $order ? (is_object($order->status) ? $order->status->value : (string) $order->status) : '';
    $stepOrder = array_keys($timelineSteps);
    $activeIdx = array_search($currentStatus === 'completed' ? 'delivered' : ($currentStatus === 'packed' ? 'picking' : $currentStatus), $stepOrder, true);
@endphp

@extends('layouts.storefront', [
    'title' => 'Tra cứu Đơn hàng | ElecWeb HUIT',
    'noindex' => true,
])

@section('content')
<div class="ew-container py-5 space-y-5">
    <div class="mx-auto max-w-2xl space-y-5">
        <div>
            <x-breadcrumb :items="[['label' => 'Trang chủ', 'url' => '/'], ['label' => 'Tra cứu đơn hàng']]" />
            <h1 class="mt-1 text-[#003366]">Tra cứu Đơn hàng Khách vãng lai</h1>
            <p class="mt-1 text-[13.5px] text-[#4A5568]">
                Nhập mã đơn hàng cùng email hoặc số điện thoại đặt hàng để xem tiến trình giao nhận (thông tin cá nhân nhạy cảm được che ẩn).
            </p>
        </div>

        <form method="GET" action="/track-order" class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-3.5">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-input name="order_code" label="Mã đơn hàng" :value="$orderCode" placeholder="VD: DH20261201001" :mono="true" :required="true" />
                <x-input name="contact" label="Email hoặc Số điện thoại đặt hàng" :value="$contact" placeholder="email@... hoặc 090..." :required="true" />
            </div>
            <x-button type="submit" variant="primary" size="lg" full-width>
                <x-icon name="search" size="16" />
                Tra cứu trạng thái đơn hàng
            </x-button>
        </form>

        @if ($notFound)
            <x-empty-state
                icon="alert"
                title="Không tìm thấy đơn hàng phù hợp"
                description="Vui lòng kiểm tra lại mã đơn hàng và email/SĐT đã dùng lúc đặt hàng."
            />
        @elseif ($order)
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#D0D7DE] pb-3">
                    <div>
                        <div class="text-[12px] text-[#4A5568]">Mã đơn hàng</div>
                        <div class="ew-mono text-[16px] font-bold text-[#004A85]">{{ $order->order_code }}</div>
                    </div>
                    <x-order-status-badge :status="$order->status" />
                </div>

                {{-- 5-Step Progress Timeline --}}
                <ol class="grid grid-cols-1 gap-2 sm:grid-cols-5 text-[12px]">
                    @foreach ($timelineSteps as $k => $lbl)
                        @php $idx = array_search($k, $stepOrder, true); $done = $activeIdx !== false && $idx <= $activeIdx; @endphp
                        <li class="rounded-[4px] border p-2 text-center {{ $done ? 'border-[#008037] bg-[#E8F5E9] font-semibold text-[#157347]' : 'border-[#D0D7DE] bg-[#F4F6F9] text-[#4A5568]' }}">
                            {{ $lbl }}
                        </li>
                    @endforeach
                </ol>

                <div class="grid grid-cols-1 gap-2 text-[13px] sm:grid-cols-2">
                    <div><strong>Vận chuyển:</strong> {{ $order->shipping_method }}</div>
                    <div><strong>Mã vận đơn:</strong> <span class="ew-mono">{{ $order->tracking_number ?: 'Chưa cập nhật' }}</span></div>
                    <div><strong>Tổng đơn:</strong> <span class="ew-mono font-bold text-[#004A85]">{{ number_format(round((float) $order->grand_total), 0, ',', '.') }} ₫</span></div>
                    <div><strong>Ngày đặt:</strong> <span class="ew-mono">{{ optional($order->created_at)->format('d/m/Y H:i') }}</span></div>
                </div>
            </section>
        @endif
    </div>
</div>
@endsection
