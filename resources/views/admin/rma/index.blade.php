@php
    $rmas = $rmas ?? collect();
    $adminUser = auth()->user();
    $canUpdate = $adminUser !== null && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission('rma.update');
    $canApprove = $adminUser !== null && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission('rma.approve');
@endphp

@extends('layouts.admin', [
    'title' => 'Quản lý Đổi trả & Bảo hành (RMA) | Admin',
    'activeModule' => 'rfq_rma',
])

@section('content')
<div class="space-y-4">
    <div>
        <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Đổi trả (RMA)']]" />
        <h1 class="mt-1 text-[#003366]">Quản lý Đổi trả &amp; Bảo hành (RMA)</h1>
    </div>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">{{ $errors->first() }}</div>
    @endif

    @if (is_countable($rmas) && count($rmas) === 0)
        <x-empty-state icon="rotate-ccw" title="Chưa có yêu cầu RMA nào" />
    @else
        <x-table caption="Danh sách yêu cầu RMA">
            <x-slot:head>
                <tr>
                    <th>Mã RMA</th>
                    <th>Đơn hàng / Khách</th>
                    <th>Lý do</th>
                    <th>Trạng thái</th>
                    <th class="text-right">Phương án xử lý</th>
                </tr>
            </x-slot:head>
            @foreach ($rmas as $rma)
                @php
                    $st = is_object($rma->status) ? $rma->status->value : (string) $rma->status;
                    $transitionLabels = [
                        'under_review' => 'Đang thẩm định',
                        'approved_awaiting_return' => 'Duyệt chờ gửi hàng về',
                        'item_received' => 'Đã nhận hàng hoàn',
                        'inspected' => 'Đã kiểm tra kỹ thuật',
                        'rejected' => 'Từ chối',
                    ];
                    $rawAllowed = is_object($rma->status) && method_exists($rma->status, 'allowedTransitions')
                        ? array_map(static fn ($e) => is_object($e) ? $e->value : (string) $e, $rma->status->allowedTransitions())
                        : [];
                    $allowedSteps = array_values(array_filter(
                        $rawAllowed,
                        static fn (string $v): bool => array_key_exists($v, $transitionLabels)
                    ));
                    $isTerminal = count($rawAllowed) === 0;
                @endphp
                <tr>
                    <td class="ew-mono font-bold text-[#004A85]">{{ $rma->rma_code ?? ('RMA-' . $rma->id) }}</td>
                    <td>
                        <div class="ew-mono font-semibold">{{ $rma->order->order_code ?? '—' }}</div>
                        <div class="text-[12px] text-[#4A5568]">{{ $rma->user->name ?? '' }}</div>
                    </td>
                    <td>{{ $rma->reason }}</td>
                    <td><x-badge variant="warn">{{ $st }}</x-badge></td>
                    <td class="text-right">
                        <div class="flex flex-col items-end gap-1.5">
                            @if ($isTerminal)
                                <span class="text-[12px] text-[#4A5568]">Đã kết thúc ({{ $st }})</span>
                            @else
                                @if ($canUpdate && count($allowedSteps) > 0)
                                    <form method="POST" action="/admin/rma/{{ $rma->id }}/transition" data-submit-lock class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        @csrf
                                        <select name="status" aria-label="Chuyển trạng thái RMA" class="h-[44px] md:h-[32px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-[12px]">
                                            @foreach ($allowedSteps as $stepVal)
                                                <option value="{{ $stepVal }}">{{ $transitionLabels[$stepVal] }}</option>
                                            @endforeach
                                        </select>
                                        <input type="text" name="admin_notes" placeholder="Ghi chú..." aria-label="Ghi chú chuyển trạng thái" class="h-[44px] md:h-[32px] w-28 rounded-[4px] border border-[#D0D7DE] px-2 text-[12px]">
                                        <x-button type="submit" variant="outline" size="sm">Chuyển bước</x-button>
                                    </form>
                                @endif

                                @if ($canApprove && $st === 'inspected')
                                    <form method="POST" action="/admin/rma/{{ $rma->id }}/resolve" data-submit-lock class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        @csrf
                                        <select name="resolution" aria-label="Phương án xử lý RMA" class="h-[44px] md:h-[32px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-[12px]">
                                            <option value="replace">Đổi linh kiện mới</option>
                                            <option value="refund">Hoàn tiền</option>
                                            <option value="reject">Từ chối</option>
                                        </select>
                                        <label class="inline-flex min-h-[44px] md:min-h-0 items-center gap-1 text-[12px]">
                                            <input type="checkbox" name="restock" value="1" class="h-4 w-4 accent-[#004A85]">
                                            <span>Hoàn kho</span>
                                        </label>
                                        <x-button type="submit" variant="primary" size="sm">Chốt xử lý</x-button>
                                    </form>
                                @endif

                                @if (! $canUpdate && ! ($canApprove && $st === 'inspected'))
                                    <span class="text-[12px] text-[#4A5568]">Chỉ xem</span>
                                @endif
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif
</div>
@endsection
