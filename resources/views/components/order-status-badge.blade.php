@props([
    'status' => '',
    'type' => 'order', // order | payment
])

@php
    $raw = is_object($status) && property_exists($status, 'value') ? (string) $status->value : (string) $status;
    $key = strtolower(trim($raw));

    $orderMap = [
        'pending_payment' => ['label' => 'Chờ thanh toán', 'variant' => 'warn'],
        'pending_confirmation' => ['label' => 'Chờ xác nhận', 'variant' => 'warn'],
        'pending_po_approval' => ['label' => 'Chờ duyệt PO', 'variant' => 'warn'],
        'confirmed' => ['label' => 'Đã xác nhận', 'variant' => 'info'],
        'picking' => ['label' => 'Đang soạn hàng', 'variant' => 'info'],
        'packed' => ['label' => 'Đã đóng gói', 'variant' => 'info'],
        'shipped' => ['label' => 'Đang vận chuyển', 'variant' => 'info'],
        'delivered' => ['label' => 'Đã giao hàng', 'variant' => 'in-stock'],
        'completed' => ['label' => 'Hoàn tất', 'variant' => 'in-stock'],
        'cancelled' => ['label' => 'Đã hủy', 'variant' => 'out-of-stock'],
        'expired' => ['label' => 'Hết hạn', 'variant' => 'out-of-stock'],
        'refunded' => ['label' => 'Đã hoàn tiền', 'variant' => 'neutral'],
    ];

    $paymentMap = [
        'initiated' => ['label' => 'Khởi tạo', 'variant' => 'neutral'],
        'pending' => ['label' => 'Chờ thanh toán', 'variant' => 'warn'],
        'pending_verification' => ['label' => 'Chờ đối soát', 'variant' => 'warn'],
        'succeeded' => ['label' => 'Đã thanh toán', 'variant' => 'in-stock'],
        'paid' => ['label' => 'Đã thanh toán', 'variant' => 'in-stock'],
        'failed' => ['label' => 'Thất bại', 'variant' => 'out-of-stock'],
        'expired' => ['label' => 'Hết hạn', 'variant' => 'out-of-stock'],
        'cancelled' => ['label' => 'Đã hủy', 'variant' => 'out-of-stock'],
        'late_exception' => ['label' => 'Thanh toán trễ', 'variant' => 'warn'],
        'refund_pending' => ['label' => 'Chờ hoàn tiền', 'variant' => 'warn'],
        'partially_refunded' => ['label' => 'Hoàn tiền một phần', 'variant' => 'neutral'],
        'refunded' => ['label' => 'Đã hoàn tiền', 'variant' => 'neutral'],
    ];

    $map = $type === 'payment' ? $paymentMap : $orderMap;
    $resolved = $map[$key] ?? ['label' => $raw !== '' ? $raw : '—', 'variant' => 'neutral'];
@endphp

<x-badge :variant="$resolved['variant']" :title="$resolved['label']" {{ $attributes }}>
    {{ $resolved['label'] }}
</x-badge>
