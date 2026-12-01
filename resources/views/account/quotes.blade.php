@php
    $quotes = $quotes ?? collect();
    $prefillMpn = is_scalar($m = request()->query('mpn', '')) ? trim((string) $m) : '';
    $rawPrefillQty = request()->query('quantity', 100);
    $prefillQty = (is_scalar($rawPrefillQty) && is_numeric($rawPrefillQty) && (int) $rawPrefillQty >= 1) ? (int) $rawPrefillQty : 100;
@endphp

@extends('layouts.account', [
    'title' => 'Yêu cầu Báo giá (RFQ) | ElecWeb HUIT',
    'activeMenu' => 'quotes',
])

@section('account_content')
<div class="space-y-5">
    <h1 class="text-[#003366]">Yêu cầu Báo giá (RFQ)</h1>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif

    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
        <h2 class="text-[15px] font-semibold text-[#004A85]">Gửi yêu cầu báo giá mới</h2>
        <form method="POST" action="/account/quotes" data-submit-lock class="grid grid-cols-1 gap-3 sm:grid-cols-12 items-end">
            @csrf
            <div class="sm:col-span-4"><x-input name="mpn" label="Mã linh kiện (MPN / SKU)" :value="$prefillMpn" :mono="true" :required="true" /></div>
            <div class="sm:col-span-2"><x-input name="quantity" type="number" min="1" :value="$prefillQty" label="Số lượng" :mono="true" :required="true" /></div>
            <div class="sm:col-span-4"><x-input name="notes" label="Ghi chú / Giá mục tiêu" /></div>
            <div class="sm:col-span-2"><x-button type="submit" variant="primary" size="md" full-width>Gửi RFQ</x-button></div>
        </form>
    </section>

    @if (is_countable($quotes) && count($quotes) === 0)
        <x-empty-state icon="file-text" title="Chưa có yêu cầu báo giá nào" />
    @else
        <x-table caption="Danh sách yêu cầu báo giá RFQ">
            <x-slot:head>
                <tr>
                    <th>Mã RFQ</th>
                    <th>Trạng thái</th>
                    <th>Hiệu lực đến</th>
                    <th class="text-right">Tổng giá duyệt</th>
                    <th class="text-right">Thao tác</th>
                </tr>
            </x-slot:head>
            @foreach ($quotes as $q)
                @php $st = is_object($q->status) ? $q->status->value : (string) $q->status; @endphp
                <tr>
                    <td class="ew-mono font-bold text-[#004A85]">{{ $q->rfq_code ?? ('RFQ-' . $q->id) }}</td>
                    <td><x-badge variant="{{ $st === 'quoted' ? 'in-stock' : 'warn' }}">{{ $st }}</x-badge></td>
                    <td class="ew-mono text-[12px] text-[#4A5568]">{{ optional($q->valid_until)->format('d/m/Y') ?? '—' }}</td>
                    <td class="text-right ew-mono font-semibold">{{ $q->quoted_total ? number_format(round((float) $q->quoted_total), 0, ',', '.') . ' ₫' : 'Chờ báo giá' }}</td>
                    <td class="text-right whitespace-nowrap">
                        @if ($st === 'quoted')
                            <form method="POST" action="/account/quotes/{{ $q->id }}/convert" class="inline" data-submit-lock>
                                @csrf
                                <x-button type="submit" variant="cta" size="sm">Chuyển thành đơn hàng</x-button>
                            </form>
                        @else
                            <span class="text-[12px] text-[#4A5568]">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif
</div>
@endsection
