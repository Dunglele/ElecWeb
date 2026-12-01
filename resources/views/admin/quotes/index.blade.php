@php
    $quotes = $quotes ?? collect();
    $adminUser = auth()->user();
    $canApprove = $adminUser !== null && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission('quotes.approve');
@endphp

@extends('layouts.admin', [
    'title' => 'Quản lý Báo giá (RFQ) | Admin',
    'activeModule' => 'rfq_rma',
])

@section('content')
<div class="space-y-4">
    <div>
        <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Báo giá (RFQ)']]" />
        <h1 class="mt-1 text-[#003366]">Quản lý Yêu cầu Báo giá (RFQ)</h1>
    </div>

    @if (is_countable($quotes) && count($quotes) === 0)
        <x-empty-state icon="file-text" title="Chưa có yêu cầu báo giá nào" />
    @else
        <x-table caption="Danh sách yêu cầu báo giá RFQ">
            <x-slot:head>
                <tr>
                    <th>Mã RFQ</th>
                    <th>Khách hàng</th>
                    <th>Trạng thái</th>
                    <th>Hiệu lực đến</th>
                    <th class="text-right">Duyệt giá (VND)</th>
                </tr>
            </x-slot:head>
            @foreach ($quotes as $q)
                @php $st = is_object($q->status) ? $q->status->value : (string) $q->status; @endphp
                <tr>
                    <td class="ew-mono font-bold text-[#004A85]">{{ $q->rfq_code ?? ('RFQ-' . $q->id) }}</td>
                    <td>{{ $q->user->name ?? $q->contact_email ?? '—' }}</td>
                    <td><x-badge variant="info">{{ $st }}</x-badge></td>
                    <td class="ew-mono text-[12px]">{{ optional($q->valid_until)->format('d/m/Y') ?? '—' }}</td>
                    <td class="text-right">
                        @if ($canApprove)
                            <form method="POST" action="/admin/quotes/{{ $q->id }}/quote" data-submit-lock class="inline-flex items-center gap-1.5">
                                @csrf
                                <input type="number" name="quoted_total" value="{{ $q->quoted_total }}" placeholder="Tổng giá" aria-label="Tổng giá duyệt" required class="h-[30px] w-28 rounded-[4px] border border-[#D0D7DE] px-2 text-right ew-mono text-[12px]">
                                <input type="date" name="valid_until" value="{{ optional($q->valid_until)->format('Y-m-d') }}" aria-label="Ngày hết hạn" class="h-[30px] rounded-[4px] border border-[#D0D7DE] px-1.5 text-[12px]">
                                <x-button type="submit" variant="primary" size="sm">Gửi báo giá</x-button>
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
