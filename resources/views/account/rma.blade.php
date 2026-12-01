@php
    $rmas = $rmas ?? collect();
    $eligibleOrders = $eligibleOrders ?? collect();
@endphp

@extends('layouts.account', [
    'title' => 'Đổi trả & Bảo hành (RMA) | ElecWeb HUIT',
    'activeMenu' => 'rma',
])

@section('account_content')
<div class="space-y-5">
    <h1 class="text-[#003366]">Yêu cầu Đổi trả &amp; Bảo hành (RMA)</h1>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif

    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
        <h2 class="text-[16px] font-semibold text-[#004A85]">Tạo yêu cầu RMA mới</h2>
        <form method="POST" action="/account/rma" enctype="multipart/form-data" data-submit-lock class="space-y-3.5">
            @csrf
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-input name="order_code" label="Mã đơn hàng đã giao" :value="is_scalar($oc = request()->query('order_code', '')) ? (string) $oc : ''" :mono="true" :required="true" />
                <x-select
                    name="reason"
                    label="Lý do đổi trả / bảo hành"
                    :required="true"
                    :options="[
                        'wrong_part' => 'Giao sai mã linh kiện (MPN)',
                        'damaged_shipping' => 'Hư hỏng trong quá trình vận chuyển',
                        'technical_defect' => 'Lỗi kỹ thuật / không đạt thông số',
                        'esd_damage' => 'Nghi ngờ hư hỏng tĩnh điện (ESD)',
                    ]"
                />
            </div>
            <div class="space-y-1">
                <label for="ew-rma-desc" class="block text-[13px] font-semibold text-[#1A202C]">Mô tả chi tiết lỗi &amp; mã MPN bị ảnh hưởng <span class="text-[#B91C1C]">*</span></label>
                <textarea id="ew-rma-desc" name="description" rows="3" required class="w-full rounded-[4px] border border-[#D0D7DE] p-2.5 text-[13px]">{{ old('description') }}</textarea>
            </div>
            <div class="space-y-1">
                <label for="ew-rma-files" class="block text-[13px] font-semibold text-[#1A202C]">Ảnh / Video minh chứng (JPG, PNG, MP4)</label>
                <input id="ew-rma-files" type="file" name="evidence_files[]" multiple accept=".jpg,.jpeg,.png,.mp4" class="block w-full text-[13px] text-[#4A5568]">
            </div>
            <x-button type="submit" variant="primary" size="md">Gửi yêu cầu RMA</x-button>
        </form>
    </section>

    @if (is_countable($rmas) && count($rmas) > 0)
        <x-table caption="Lịch sử yêu cầu RMA">
            <x-slot:head>
                <tr>
                    <th>Mã RMA</th>
                    <th>Đơn hàng</th>
                    <th>Lý do</th>
                    <th>Trạng thái</th>
                    <th>Ngày tạo</th>
                </tr>
            </x-slot:head>
            @foreach ($rmas as $rma)
                @php $st = is_object($rma->status) ? $rma->status->value : (string) $rma->status; @endphp
                <tr>
                    <td class="ew-mono font-bold text-[#004A85]">{{ $rma->rma_code ?? ('RMA-' . $rma->id) }}</td>
                    <td class="ew-mono">{{ $rma->order->order_code ?? '—' }}</td>
                    <td>{{ $rma->reason }}</td>
                    <td><x-badge variant="info">{{ $st }}</x-badge></td>
                    <td class="ew-mono text-[12px] text-[#4A5568]">{{ optional($rma->created_at)->format('d/m/Y') }}</td>
                </tr>
            @endforeach
        </x-table>
    @endif
</div>
@endsection
