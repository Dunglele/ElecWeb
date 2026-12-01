@php
    $payment = $payment ?? null;
    $paymentData = $paymentData ?? [];
    $isMock = (bool) ($isMock ?? ($payment->is_mock ?? false));

    $orderStatus = is_object($order->status) ? $order->status->value : (string) $order->status;
    $paymentStatus = $payment && is_object($payment->status)
        ? $payment->status->value
        : (string) ($payment->status ?? $order->payment_status ?? 'pending');

    $isPendingPay = in_array($orderStatus, ['pending_payment'], true) && ! in_array($paymentStatus, ['succeeded', 'failed', 'expired', 'cancelled'], true);
    $isFailedPay = in_array($paymentStatus, ['failed', 'expired', 'cancelled'], true) || in_array($orderStatus, ['expired', 'cancelled'], true);
    $isPaidOrConfirmed = in_array($paymentStatus, ['succeeded'], true) || in_array($orderStatus, ['confirmed', 'picking', 'packed', 'shipped', 'delivered', 'completed'], true);

    $expiresIso = ($payment && $payment->expires_at)
        ? $payment->expires_at->toIso8601String()
        : ($order->payment_expires_at ? $order->payment_expires_at->toIso8601String() : ($paymentData['expires_at'] ?? ''));

    $addr = is_array($order->shipping_address_snapshot_json) ? $order->shipping_address_snapshot_json : [];
    $orderItems = $order->relationLoaded('items') ? $order->items : collect();
@endphp

@extends('layouts.storefront', [
    'title' => 'Đơn hàng ' . $order->order_code . ' | ElecWeb HUIT',
    'noindex' => true,
])

@section('content')
<div
    class="ew-container py-5 space-y-5"
    @if ($isPendingPay)
        data-order-poll-url="/orders/{{ rawurlencode((string) $order->order_code) }}/status"
        data-payment-expires-at="{{ $expiresIso }}"
    @endif
>
    {{-- Explicit Mock Banner when running payment mock/sandbox --}}
    @if ($isMock)
        <div role="note" class="rounded-[6px] border border-[#B45309]/50 bg-[#FEF3C7] px-4 py-3 text-[13px] text-[#92400E]">
            <strong>[MOCK / SANDBOX PAYMENT]:</strong> Cổng thanh toán đang chạy chế độ mô phỏng. Việc hiển thị mã VietQR hoặc liên kết cổng không đồng nghĩa hệ thống đã thu tiền; trạng thái chỉ cập nhật khi có callback/đối soát hợp lệ ở máy chủ.
        </div>
    @endif

    {{-- Top Status Banner --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3">
                <div class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-[6px] {{ $isFailedPay ? 'bg-[#FEE2E2] text-[#B91C1C]' : ($isPaidOrConfirmed ? 'bg-[#E8F5E9] text-[#157347]' : 'bg-[#EBF3FA] text-[#004A85]') }}">
                    <x-icon :name="$isFailedPay ? 'error' : ($isPaidOrConfirmed ? 'check' : 'info')" size="24" />
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[12.5px] font-semibold uppercase tracking-wide text-[#4A5568]">Mã đơn hàng</span>
                        <code class="ew-mono text-[15px] font-bold text-[#004A85]">{{ $order->order_code }}</code>
                        <button type="button" data-copy="{{ $order->order_code }}" aria-label="Sao chép mã đơn {{ $order->order_code }}" class="inline-flex h-7 w-7 items-center justify-center rounded-[2px] border border-[#D0D7DE] text-[#004A85] hover:bg-[#F4F6F9] cursor-pointer">
                            <x-icon name="copy" size="13" />
                        </button>
                    </div>
                    <h1 class="mt-1 text-[22px] leading-[30px] text-[#1A202C]">
                        @if ($isFailedPay)
                            Thanh toán chưa hoàn tất hoặc đơn đã hết hạn
                        @elseif ($isPaidOrConfirmed)
                            Đặt hàng thành công — Đơn hàng đã được tiếp nhận
                        @else
                            Đơn hàng đã tạo — Đang chờ xác nhận thanh toán
                        @endif
                    </h1>
                    <div class="mt-1.5 flex flex-wrap items-center gap-2 text-[13px] text-[#4A5568]" data-order-status-text>
                        <span>Trạng thái đơn:</span>
                        <x-order-status-badge :status="$order->status" />
                        <span>· Thanh toán:</span>
                        <x-order-status-badge :status="$paymentStatus" type="payment" />
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <x-button href="/track-order?order_code={{ rawurlencode((string) $order->order_code) }}" variant="outline" size="md">
                    Theo dõi đơn hàng
                </x-button>
                <x-button href="/" variant="primary" size="md">
                    Tiếp tục mua sắm
                </x-button>
            </div>
        </div>
    </section>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 items-start">
        {{-- Left Column: Payment Instructions / QR / Retry --}}
        <div class="lg:col-span-5 space-y-4">
            @if ($isPendingPay && ($order->payment_method === 'vietqr' || ! empty($paymentData['qr_url']) || ! empty($paymentData['transfer_reference'])))
                <section class="rounded-[6px] border border-[#004A85]/40 bg-white p-5 space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-[16px] font-semibold text-[#003366]">Hướng dẫn chuyển khoản VietQR</h2>
                        @if ($expiresIso !== '')
                            <span data-payment-countdown class="ew-mono rounded-[2px] bg-[#FEF3C7] px-2 py-0.5 text-[12px] font-bold text-[#B45309]">
                                15:00
                            </span>
                        @endif
                    </div>

                    @if (! empty($paymentData['qr_url']))
                        <div class="flex justify-center rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-4">
                            <img src="{{ $paymentData['qr_url'] }}" alt="Mã VietQR đơn {{ $order->order_code }}" width="220" height="220" class="h-[220px] w-[220px] object-contain">
                        </div>
                    @endif

                    <dl class="divide-y divide-[#D0D7DE] rounded-[4px] border border-[#D0D7DE] text-[13px]">
                        @if (! empty($paymentData['bank_name']))
                            <div class="flex justify-between gap-2 px-3 py-2"><dt class="text-[#4A5568]">Ngân hàng</dt><dd class="font-semibold">{{ $paymentData['bank_name'] }}</dd></div>
                        @endif
                        @if (! empty($paymentData['account_number']))
                            <div class="flex items-center justify-between gap-2 px-3 py-2">
                                <dt class="text-[#4A5568]">Số tài khoản</dt>
                                <dd class="flex items-center gap-1.5 ew-mono font-bold">
                                    <span>{{ $paymentData['account_number'] }}</span>
                                    <button type="button" data-copy="{{ $paymentData['account_number'] }}" class="text-[#0070C0] hover:underline text-[12px] cursor-pointer">Copy</button>
                                </dd>
                            </div>
                        @endif
                        <div class="flex items-center justify-between gap-2 px-3 py-2">
                            <dt class="text-[#4A5568]">Số tiền chính xác</dt>
                            <dd class="ew-mono font-bold text-[#004A85]">{{ number_format(round((float) $order->grand_total), 0, ',', '.') }} ₫</dd>
                        </div>
                        <div class="flex items-center justify-between gap-2 px-3 py-2">
                            <dt class="text-[#4A5568]">Nội dung chuyển khoản</dt>
                            <dd class="flex items-center gap-1.5 ew-mono font-bold text-[#B91C1C]">
                                <span>{{ $paymentData['transfer_reference'] ?? ($payment->transfer_reference ?? $order->order_code) }}</span>
                                <button type="button" data-copy="{{ $paymentData['transfer_reference'] ?? ($payment->transfer_reference ?? $order->order_code) }}" class="text-[#0070C0] hover:underline text-[12px] cursor-pointer">Copy</button>
                            </dd>
                        </div>
                    </dl>

                    <p class="text-[12px] text-[#4A5568]" aria-live="polite" data-poll-status>
                        Hệ thống đang tự động kiểm tra trạng thái thanh toán từ máy chủ...
                    </p>
                </section>
            @endif

            @if ($isFailedPay || ($isPendingPay && ! empty($paymentData['gateway_redirect_url'])))
                <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-3">
                    <h2 class="text-[15px] font-semibold text-[#003366]">Thao tác thanh toán</h2>

                    @if (! empty($paymentData['failure_reason']))
                        <p class="rounded-[4px] bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">
                            Lý do: {{ $paymentData['failure_reason'] }}
                        </p>
                    @endif

                    @if (! empty($paymentData['gateway_redirect_url']) && $isPendingPay)
                        <x-button :href="$paymentData['gateway_redirect_url']" variant="cta" size="lg" full-width>
                            Chuyển tới cổng thanh toán →
                        </x-button>
                    @endif

                    @if (! in_array($orderStatus, ['cancelled', 'expired', 'completed', 'refunded'], true))
                        <form method="POST" action="/orders/{{ rawurlencode((string) $order->order_code) }}/payment" data-submit-lock class="space-y-2.5">
                            @csrf
                            <x-select
                                name="payment_method"
                                label="Thử thanh toán lại hoặc đổi phương thức"
                                :options="['vietqr' => 'VietQR', 'vnpay' => 'VNPAY', 'momo' => 'MoMo', 'cod' => 'COD']"
                                :selected="$order->payment_method"
                            />
                            <x-button type="submit" variant="primary" size="md" full-width>
                                Tạo lại phiên thanh toán
                            </x-button>
                        </form>
                    @endif
                </section>
            @endif

            {{-- Shipping & VAT Snapshot --}}
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-3 text-[13px]">
                <h2 class="text-[15px] font-semibold text-[#003366]">Thông tin giao nhận &amp; Hóa đơn</h2>
                <div class="space-y-1 text-[#1A202C]">
                    <div class="font-semibold">{{ $addr['name'] ?? $addr['recipient_name'] ?? $order->guest_name ?? '—' }} · {{ $addr['phone'] ?? $order->guest_phone ?? '' }}</div>
                    <div class="text-[#4A5568]">
                        {{ implode(', ', array_filter([$addr['line1'] ?? $addr['street_address'] ?? null, $addr['ward'] ?? null, $addr['district'] ?? null, $addr['province'] ?? null])) ?: 'Nhận tại Quầy HUIT' }}
                    </div>
                    <div class="text-[#4A5568]">Vận chuyển: <strong class="text-[#1A202C]">{{ $order->shipping_method }}</strong></div>
                </div>

                @if ($order->requires_vat_invoice)
                    <div class="rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-2.5 text-[12px] text-[#4A5568]">
                        <div class="font-semibold text-[#1A202C]">Yêu cầu hóa đơn VAT: Có</div>
                        @if ($order->vat_invoice_is_mock)
                            <div class="mt-1 text-[#B45309]">Bản chứng từ PDF (nếu có) hiện là <strong>[MOCK / Không phải hóa đơn thuế hợp lệ]</strong>.</div>
                        @endif
                    </div>
                @endif
            </section>
        </div>

        {{-- Right Column: Order Line Items & Totals --}}
        <div class="lg:col-span-7 space-y-4">
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-3">
                <h2 class="text-[16px] font-semibold text-[#003366]">Danh sách linh kiện đã đặt ({{ $orderItems->count() }} dòng)</h2>
                <x-table caption="Chi tiết sản phẩm đơn hàng {{ $order->order_code }}">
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
                                <div class="text-[12px] text-[#4A5568]">{{ $item->sku_snapshot }} · {{ $item->product_name_snapshot }}</div>
                            </td>
                            <td class="ew-mono text-[12px] text-[#4A5568]">{{ $item->customer_reference ?: '—' }}</td>
                            <td class="text-right ew-mono font-semibold">{{ number_format((int) $item->quantity) }}</td>
                            <td class="text-right ew-mono">{{ number_format(round((float) $item->unit_price_snapshot), 0, ',', '.') }} ₫</td>
                            <td class="text-right ew-mono font-semibold text-[#1A202C]">{{ number_format(round((float) $item->line_total), 0, ',', '.') }} ₫</td>
                        </tr>
                    @endforeach
                </x-table>

                <dl class="ml-auto max-w-xs space-y-1.5 pt-2 text-[13px]">
                    <div class="flex justify-between text-[#4A5568]"><dt>Tạm tính</dt><dd class="ew-mono">{{ number_format(round((float) $order->subtotal_amount), 0, ',', '.') }} ₫</dd></div>
                    @if ((float) $order->discount_amount > 0)
                        <div class="flex justify-between text-[#157347]"><dt>Chiết khấu</dt><dd class="ew-mono">-{{ number_format(round((float) $order->discount_amount), 0, ',', '.') }} ₫</dd></div>
                    @endif
                    <div class="flex justify-between text-[#4A5568]"><dt>Thuế VAT</dt><dd class="ew-mono">{{ number_format(round((float) $order->vat_amount), 0, ',', '.') }} ₫</dd></div>
                    <div class="flex justify-between text-[#4A5568]"><dt>Phí vận chuyển &amp; ESD</dt><dd class="ew-mono">{{ number_format(round((float) $order->shipping_fee + (float) $order->esd_packaging_fee), 0, ',', '.') }} ₫</dd></div>
                    <div class="flex justify-between border-t border-[#D0D7DE] pt-2 text-[15px] font-bold text-[#004A85]"><dt>Tổng thanh toán</dt><dd class="ew-mono">{{ number_format(round((float) $order->grand_total), 0, ',', '.') }} ₫</dd></div>
                </dl>
            </section>
        </div>
    </div>
</div>
@endsection
