@php
    $customers = $customers ?? collect();
    $verifications = $verifications ?? collect();
    $tab = is_scalar($v = request()->query('tab', 'all')) ? trim((string) $v) : 'all';
@endphp

@extends('layouts.admin', [
    'title' => 'Khách hàng & Duyệt HUIT/B2B | Admin',
    'activeModule' => 'customers',
])

@section('content')
<div class="space-y-5">
    <div>
        <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Khách hàng & Duyệt HUIT/B2B']]" />
        <h1 class="mt-1 text-[#003366]">Quản lý Khách hàng &amp; Xét duyệt Hồ sơ HUIT / B2B</h1>
    </div>

    <div class="flex flex-wrap gap-2 border-b border-[#D0D7DE] pb-2">
        @foreach (['all' => 'Tất cả', 'huit_student' => 'SV / Lab HUIT', 'b2b' => 'Doanh nghiệp B2B', 'pending' => 'Chờ xác minh'] as $k => $lbl)
            <a href="/admin/customers?tab={{ $k }}" class="inline-flex min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $tab === $k ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">{{ $lbl }}</a>
        @endforeach
    </div>

    @if ($verifications->isNotEmpty())
        <section class="rounded-[6px] border border-[#0070C0]/40 bg-white p-4 space-y-3">
            <h2 class="text-[15px] font-semibold text-[#004A85]">Hồ sơ HUIT / B2B chờ xét duyệt</h2>
            <x-table caption="Hồ sơ chờ xác minh">
                <x-slot:head>
                    <tr><th>Khách hàng</th><th>Loại</th><th>MSSV / MST</th><th>Chứng từ</th><th class="text-right">Duyệt / Từ chối</th></tr>
                </x-slot:head>
                @foreach ($verifications as $v)
                    <tr>
                        <td>
                            <div class="font-semibold">{{ $v->user->name ?? '—' }}</div>
                            <div class="text-[12px] text-[#4A5568]">{{ $v->user->email ?? '' }}</div>
                        </td>
                        <td><x-badge variant="info">{{ $v->verification_type }}</x-badge></td>
                        <td class="ew-mono font-semibold">{{ $v->student_or_staff_code ?? $v->tax_code ?? '—' }}</td>
                        <td>
                            @if (filled($v->document_path))
                                <a href="{{ $v->document_path }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-[#0070C0] hover:underline">Xem thẻ / ĐKKD ↗</a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-right">
                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                <form method="POST" action="/admin/verifications/{{ $v->id }}/approve" class="inline" data-submit-lock>@csrf<x-button type="submit" variant="cta" size="sm">Duyệt</x-button></form>
                                <form method="POST" action="/admin/verifications/{{ $v->id }}/reject" class="inline-flex items-center gap-1" data-submit-lock>
                                    @csrf
                                    <input type="text" name="reason" placeholder="Lý do từ chối..." required class="h-[30px] w-36 rounded-[4px] border border-[#D0D7DE] px-2 text-[12px]">
                                    <x-button type="submit" variant="danger" size="sm">Từ chối</x-button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>
        </section>
    @endif

    <x-table caption="Danh sách khách hàng">
        <x-slot:head>
            <tr><th>Họ tên / Email</th><th>Phân loại</th><th>Trạng thái xác minh</th><th class="text-right">Số đơn</th></tr>
        </x-slot:head>
        @forelse ($customers as $c)
            <tr>
                <td>
                    <div class="font-semibold text-[#1A202C]">{{ $c->name }}</div>
                    <div class="text-[12px] text-[#4A5568]">{{ $c->email }}</div>
                </td>
                <td><x-badge variant="neutral">{{ $c->account_type ?? 'individual' }}</x-badge></td>
                <td><x-badge :variant="($c->verification_status ?? '') === 'verified' ? 'in-stock' : 'warn'">{{ $c->verification_status ?? 'unverified' }}</x-badge></td>
                <td class="text-right ew-mono">{{ number_format((int) ($c->orders_count ?? 0)) }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-center text-[#4A5568] py-4">Không có khách hàng nào.</td></tr>
        @endforelse
    </x-table>
</div>
@endsection
