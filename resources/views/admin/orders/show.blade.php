@php
    $st = is_object($order->status) ? $order->status->value : (string) $order->status;
    $allowed = $allowedTransitions ?? (is_object($order->status) && method_exists($order->status, 'allowedTransitions')
        ? array_map(fn ($e) => $e->value, $order->status->allowedTransitions())
        : []);
    $orderItems = $order->relationLoaded('items') ? $order->items : collect();
    $history = $order->relationLoaded('statusHistory') ? $order->statusHistory : collect();
    $addr = is_array($order->shipping_address_snapshot_json) ? $order->shipping_address_snapshot_json : [];
    $adminUser = auth()->user();
    $can = static fn (string $perm): bool => $adminUser !== null && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission($perm);
@endphp

@extends('layouts.admin', [
    'title' => 'Đơn hàng ' . $order->order_code . ' | Admin',
    'activeModule' => 'orders',
])

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Đơn hàng', 'url' => '/admin/orders'], ['label' => $order->order_code]]" />
            <h1 class="mt-1 ew-mono text-[#003366]">Đơn hàng {{ $order->order_code }}</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-button href="/admin/orders/{{ $order->id }}/picking-list" target="_blank" variant="outline" size="md">
                In Phiếu nhặt hàng (Picking List)
            </x-button>
            <x-button href="/admin/orders" variant="ghost" size="md">← Danh sách đơn</x-button>
        </div>
    </div>

    @if ($errors->any())
        <div role="alert" class="rounded-[6px] border border-[#B91C1C]/40 bg-[#FEE2E2] p-3 text-[13px] text-[#B91C1C]">
            {{ $errors->first() }}
        </div>
    @endif

    @if ($order->vat_invoice_is_mock)
        <div role="note" class="rounded-[6px] border border-[#B45309]/40 bg-[#FEF3C7] px-3.5 py-2.5 text-[13px] text-[#92400E]">
            <strong>[MOCK / NON-TAX INVOICE]:</strong> Hóa đơn VAT PDF đính kèm (nếu có) là bản mô phỏng, chưa kết nối nhà cung cấp hóa đơn điện tử thuế.
        </div>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 items-start">
        <div class="lg:col-span-8 space-y-4">
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                <h2 class="text-[16px] font-semibold text-[#003366]">Dòng linh kiện &amp; Vị trí kệ kho</h2>
                <x-table caption="Danh sách linh kiện đơn hàng">
                    <x-slot:head>
                        <tr>
                            <th>Kệ (Bin)</th>
                            <th>MPN / SKU</th>
                            <th>Designator</th>
                            <th class="text-right">SL</th>
                            <th class="text-right">Đơn giá</th>
                            <th class="text-right">Thành tiền</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($orderItems as $item)
                        <tr>
                            <td class="ew-mono font-bold text-[#004A85]">{{ $item->bin_location_snapshot ?: '—' }}</td>
                            <td>
                                <div class="ew-mono font-semibold">{{ $item->mpn_snapshot }}</div>
                                <div class="text-[12px] text-[#4A5568]">{{ $item->sku_snapshot }}</div>
                            </td>
                            <td class="ew-mono text-[12px]">{{ $item->customer_reference ?: '—' }}</td>
                            <td class="text-right ew-mono font-semibold">{{ number_format((int) $item->quantity) }}</td>
                            <td class="text-right ew-mono">{{ number_format(round((float) $item->unit_price_snapshot), 0, ',', '.') }} ₫</td>
                            <td class="text-right ew-mono font-semibold">{{ number_format(round((float) $item->line_total), 0, ',', '.') }} ₫</td>
                        </tr>
                    @endforeach
                </x-table>
            </section>

            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-2.5">
                <h2 class="text-[15px] font-semibold text-[#003366]">Lịch sử chuyển trạng thái</h2>
                @if ($history->isEmpty())
                    <p class="text-[13px] text-[#4A5568]">Chưa có lịch sử chuyển trạng thái.</p>
                @else
                    <ul class="divide-y divide-[#D0D7DE] text-[13px]">
                        @foreach ($history as $h)
                            <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="ew-mono font-semibold text-[#004A85]">{{ $h->from_status ?: 'init' }} → {{ $h->to_status }}</span>
                                    @if (filled($h->note))
                                        <span class="ml-2 text-[#4A5568]">— {{ $h->note }}</span>
                                    @endif
                                </div>
                                <span class="ew-mono text-[12px] text-[#4A5568]">{{ optional($h->created_at)->format('d/m/Y H:i:s') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="lg:col-span-4 space-y-4">
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-[15px] font-semibold text-[#003366]">Chuyển trạng thái (State Machine)</h2>
                    <x-order-status-badge :status="$order->status" />
                </div>

                @if (! $can('orders.update'))
                    <p class="text-[13px] text-[#4A5568]">Chế độ chỉ xem (cần quyền <span class="ew-mono">orders.update</span> để chuyển trạng thái).</p>
                @elseif (count($allowed) === 0)
                    <p class="text-[13px] text-[#4A5568]">Đơn hàng đang ở trạng thái kết thúc, không thể chuyển trạng thái tiếp.</p>
                @else
                    <form method="POST" action="/admin/orders/{{ $order->id }}/transition" data-submit-lock class="space-y-3">
                        @csrf
                        <x-select
                            name="status"
                            label="Trạng thái kế tiếp hợp lệ"
                            :required="true"
                            :options="array_combine($allowed, $allowed)"
                        />
                        <x-input
                            name="tracking_number"
                            label="Mã vận đơn (bắt buộc khi bàn giao vận chuyển ngoài)"
                            :value="$order->tracking_number"
                            :mono="true"
                            placeholder="VD: GHN-20260001"
                        />
                        <div class="space-y-1">
                            <label for="ew-admin-note" class="block text-[13px] font-semibold text-[#1A202C]">Ghi chú nội bộ</label>
                            <textarea id="ew-admin-note" name="note" rows="2" class="w-full rounded-[4px] border border-[#D0D7DE] p-2 text-[13px]">{{ old('note') }}</textarea>
                        </div>
                        <x-button type="submit" variant="primary" size="md" full-width>
                            Xác nhận chuyển trạng thái
                        </x-button>
                    </form>
                @endif
            </section>

            @if ($order->payment_method === 'po' || filled($order->po_number))
                <section class="rounded-[6px] border border-[#0070C0]/40 bg-white p-4 space-y-3">
                    <h2 class="text-[15px] font-semibold text-[#004A85]">Xét duyệt &amp; Thanh toán Purchase Order (PO)</h2>
                    <div class="text-[13px] space-y-1">
                        <div><strong>Số PO:</strong> <span class="ew-mono">{{ $order->po_number ?: '—' }}</span></div>
                        <div><strong>Hạn thanh toán:</strong> <span class="ew-mono">{{ optional($order->po_due_date)->format('d/m/Y') ?? '—' }}</span></div>
                    </div>
                    @if ($can('orders.approve_po'))
                        <div class="flex flex-wrap gap-2">
                            <form method="POST" action="/admin/orders/{{ $order->id }}/po/approve" data-submit-lock>
                                @csrf
                                <x-button type="submit" variant="cta" size="sm">Duyệt PO</x-button>
                            </form>
                            <form method="POST" action="/admin/orders/{{ $order->id }}/po/settle" data-submit-lock>
                                @csrf
                                <x-button type="submit" variant="primary" size="sm">Ghi nhận tất toán PO</x-button>
                            </form>
                            <form method="POST" action="/admin/orders/{{ $order->id }}/po/reject" data-submit-lock class="flex items-center gap-1.5 w-full pt-1">
                                @csrf
                                <input type="text" name="note" placeholder="Lý do từ chối PO..." class="h-[32px] flex-1 rounded-[4px] border border-[#D0D7DE] px-2 text-[12px]">
                                <x-button type="submit" variant="danger" size="sm">Từ chối PO</x-button>
                            </form>
                        </div>
                    @else
                        <p class="text-[12px] text-[#4A5568]">Cần quyền <span class="ew-mono">orders.approve_po</span> để duyệt/tất toán PO.</p>
                    @endif
                </section>
            @endif

            {{-- VAT Invoice PDF Download & Upload --}}
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                <h2 class="text-[15px] font-semibold text-[#003366]">Hóa đơn VAT (PDF)</h2>
                <div class="flex flex-wrap gap-2">
                    <x-button href="/admin/orders/{{ $order->id }}/vat-invoice" target="_blank" variant="outline" size="sm">
                        Tải Hóa đơn PDF {{ $order->vat_invoice_is_mock ? '[MOCK]' : '' }}
                    </x-button>
                </div>
                @if ($can('orders.update'))
                    <form method="POST" action="/admin/orders/{{ $order->id }}/vat-invoice" enctype="multipart/form-data" data-submit-lock class="space-y-2 border-t border-[#D0D7DE] pt-2.5">
                        @csrf
                        <label for="ew-vat-pdf" class="block text-[12px] font-semibold text-[#1A202C]">Tải lên tệp Hóa đơn VAT PDF</label>
                        <input id="ew-vat-pdf" type="file" name="vat_invoice_pdf" accept="application/pdf" required class="block w-full text-[12px] text-[#4A5568]">
                        <x-button type="submit" variant="primary" size="sm">Lưu Hóa đơn PDF</x-button>
                    </form>
                @endif
            </section>

            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-2 text-[13px]">
                <h2 class="text-[15px] font-semibold text-[#003366]">Tóm tắt &amp; Giao nhận</h2>
                <div><strong>Người nhận:</strong> {{ $addr['name'] ?? $addr['recipient_name'] ?? $order->guest_name ?? '—' }}</div>
                <div><strong>SĐT:</strong> <span class="ew-mono">{{ $addr['phone'] ?? $order->guest_phone ?? '—' }}</span></div>
                <div><strong>Vận chuyển:</strong> {{ $order->shipping_method }}</div>
                <div><strong>Thanh toán:</strong> <span class="ew-mono uppercase">{{ $order->payment_method }}</span> ({{ $order->payment_status }})</div>
                <div class="border-t border-[#D0D7DE] pt-2 flex justify-between font-bold text-[#004A85]">
                    <span>Tổng đơn:</span>
                    <span class="ew-mono">{{ number_format(round((float) $order->grand_total), 0, ',', '.') }} ₫</span>
                </div>
            </section>
        </aside>
    </div>
</div>
@endsection
