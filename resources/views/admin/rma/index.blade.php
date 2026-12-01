@php
    $rmas = $rmas ?? collect();
    $adminUser = auth()->user();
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
                @php $st = is_object($rma->status) ? $rma->status->value : (string) $rma->status; @endphp
                <tr>
                    <td class="ew-mono font-bold text-[#004A85]">{{ $rma->rma_code ?? ('RMA-' . $rma->id) }}</td>
                    <td>
                        <div class="ew-mono font-semibold">{{ $rma->order->order_code ?? '—' }}</div>
                        <div class="text-[12px] text-[#4A5568]">{{ $rma->user->name ?? '' }}</div>
                    </td>
                    <td>{{ $rma->reason }}</td>
                    <td><x-badge variant="warn">{{ $st }}</x-badge></td>
                    <td class="text-right">
                        @if ($canApprove)
                            <form method="POST" action="/admin/rma/{{ $rma->id }}/resolve" data-submit-lock class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                @csrf
                                <select name="resolution" aria-label="Phương án xử lý RMA" class="h-[30px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-[12px]">
                                    <option value="replace">Đổi linh kiện mới</option>
                                    <option value="refund">Hoàn tiền</option>
                                    <option value="reject">Từ chối</option>
                                </select>
                                <label class="inline-flex items-center gap-1 text-[12px]">
                                    <input type="checkbox" name="restock" value="1" class="accent-[#004A85]">
                                    <span>Hoàn kho</span>
                                </label>
                                <x-button type="submit" variant="primary" size="sm">Xác nhận</x-button>
                            </form>
                        @else
                            <span class="text-[12px] text-[#4A5568]">Chỉ xem</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif
</div>
@endsection
