@php
    $customers = $customers ?? collect();
    $verifications = $verifications ?? collect();
    $tab = is_scalar($v = request()->query('tab', 'all')) ? trim((string) $v) : 'all';

    $adminUser = auth()->user();
    $canApproveVerification = $adminUser
        && method_exists($adminUser, 'hasPermission')
        && $adminUser->hasPermission('customers.approve');
    $canManageCredit = $adminUser
        && method_exists($adminUser, 'hasPermission')
        && $adminUser->hasPermission('customers.update')
        && $adminUser->hasPermission('orders.approve_po');

    $accountTypeLabels = [
        'individual' => 'Cá nhân',
        'huit_student' => 'SV / Lab HUIT',
        'b2b' => 'Doanh nghiệp B2B',
    ];

    $creditStatusLabels = [
        'pending' => 'Chờ duyệt',
        'active' => 'Đang hoạt động (PO)',
        'suspended' => 'Tạm khóa',
    ];
@endphp

@extends('layouts.admin', [
    'title' => 'Khách hàng & Duyệt HUIT/B2B | Admin',
    'activeModule' => 'customers',
])

@section('content')
<div class="space-y-5">
    <div>
        <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Khách hàng & Duyệt HUIT/B2B']]" />
        <h1 class="mt-1 text-[#003366]">Quản lý Khách hàng, Hồ sơ HUIT/B2B &amp; Hạn mức Công nợ PO</h1>
    </div>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">{{ $errors->first() }}</div>
    @endif

    <div class="flex flex-wrap gap-2 border-b border-[#D0D7DE] pb-2">
        @foreach (['all' => 'Tất cả', 'huit_student' => 'SV / Lab HUIT', 'b2b' => 'Doanh nghiệp B2B', 'pending' => 'Chờ xác minh'] as $k => $lbl)
            <a href="/admin/customers?tab={{ $k }}" class="inline-flex min-h-[44px] md:min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $tab === $k ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">{{ $lbl }}</a>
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
                            @if ($canApproveVerification)
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    <form method="POST" action="/admin/verifications/{{ $v->id }}/approve" class="inline" data-submit-lock>@csrf<x-button type="submit" variant="cta" size="sm">Duyệt</x-button></form>
                                    <form method="POST" action="/admin/verifications/{{ $v->id }}/reject" class="inline-flex items-center gap-1" data-submit-lock>
                                        @csrf
                                        <input type="text" name="reason" placeholder="Lý do từ chối..." required class="h-[30px] w-36 rounded-[4px] border border-[#D0D7DE] px-2 text-[12px]">
                                        <x-button type="submit" variant="danger" size="sm">Từ chối</x-button>
                                    </form>
                                </div>
                            @else
                                <span class="text-[12px] text-[#4A5568]">Cần quyền duyệt hồ sơ</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-table>
        </section>
    @endif

    <x-table caption="Danh sách khách hàng">
        <x-slot:head>
            <tr>
                <th>Họ tên / Email</th>
                <th>Phân loại</th>
                <th>Xác minh</th>
                <th>Hạn mức công nợ PO</th>
                <th class="text-right">Số đơn</th>
                <th class="text-right">Công nợ B2B</th>
            </tr>
        </x-slot:head>
        @forelse ($customers as $c)
            @php
                $credit = $c->relationLoaded('creditAccount') ? $c->creditAccount : null;
                $creditStatus = $credit ? (string) ($credit->status ?? 'pending') : null;
                $creditFormStatus = in_array($creditStatus, ['pending', 'active', 'suspended'], true) ? $creditStatus : 'pending';
                $creditLimit = (float) ($credit->credit_limit ?? 0);
                $creditUsed = (float) ($credit->credit_used ?? 0);
                $creditTerms = (int) ($credit->payment_terms_days ?? 30);
                $creditNotes = (string) ($credit->notes ?? '');
                $creditVariant = match ($creditStatus) {
                    'active' => 'in-stock',
                    'pending' => 'warn',
                    'suspended' => 'danger',
                    default => 'neutral',
                };
            @endphp
            <tr>
                <td>
                    <div class="font-semibold text-[#1A202C]">{{ $c->name }}</div>
                    <div class="text-[12px] text-[#4A5568]">{{ $c->email }}</div>
                </td>
                <td><x-badge variant="neutral">{{ $accountTypeLabels[$c->account_type ?? 'individual'] ?? ($c->account_type ?? 'Cá nhân') }}</x-badge></td>
                <td><x-badge :variant="($c->verification_status ?? '') === 'verified' ? 'in-stock' : 'warn'">{{ ($c->verification_status ?? '') === 'verified' ? 'Đã xác minh' : 'Chưa xác minh' }}</x-badge></td>
                <td>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <x-badge :variant="$creditVariant">{{ $creditStatus ? ($creditStatusLabels[$creditStatus] ?? $creditStatus) : 'Chưa cấp hạn mức' }}</x-badge>
                        @if ($creditLimit > 0 || $creditUsed > 0)
                            <span class="ew-mono text-[12px] text-[#1A202C]">
                                Đã dùng: {{ number_format(round($creditUsed), 0, ',', '.') }} / {{ number_format(round($creditLimit), 0, ',', '.') }} ₫
                            </span>
                        @endif
                    </div>
                </td>
                <td class="text-right ew-mono">{{ number_format((int) ($c->orders_count ?? 0)) }}</td>
                <td class="text-right whitespace-nowrap">
                    @if ($canManageCredit)
                        <details class="inline-block text-left">
                            <summary class="cursor-pointer rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 py-1 text-[12px] font-semibold text-[#004A85] hover:bg-[#F4F6F9]">
                                Cấu hình PO
                            </summary>
                            <form method="POST" action="/admin/customers/{{ $c->id }}/credit" data-submit-lock class="mt-2 min-w-[290px] rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 space-y-2.5">
                                @csrf
                                @method('PATCH')
                                <div class="rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 py-2 text-[12px]">
                                    <span class="text-[#4A5568]">Đã sử dụng (chỉ đọc):</span>
                                    <strong class="ew-mono ml-1 text-[#003366]">{{ number_format(round($creditUsed), 0, ',', '.') }} ₫</strong>
                                </div>
                                <x-select
                                    name="status"
                                    label="Trạng thái công nợ PO"
                                    :selected="$creditFormStatus"
                                    :options="$creditStatusLabels"
                                    :required="true"
                                />
                                <x-input
                                    name="credit_limit"
                                    type="number"
                                    min="0"
                                    step="1000"
                                    label="Hạn mức công nợ (VND)"
                                    :value="(int) round($creditLimit)"
                                    :mono="true"
                                    :required="true"
                                />
                                <x-input
                                    name="payment_terms_days"
                                    type="number"
                                    min="7"
                                    max="180"
                                    label="Kỳ hạn thanh toán (ngày)"
                                    :value="$creditTerms"
                                    :mono="true"
                                    :required="true"
                                />
                                <div>
                                    <label for="credit-notes-{{ $c->id }}" class="block text-[12px] font-semibold text-[#1A202C] mb-1">Ghi chú phê duyệt</label>
                                    <textarea id="credit-notes-{{ $c->id }}" name="notes" rows="2" maxlength="500" placeholder="VD: Đã đối chiếu GPKD & hợp đồng khung" class="w-full rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 py-1.5 text-[12.5px]">{{ $creditNotes }}</textarea>
                                </div>
                                <x-button type="submit" variant="primary" size="sm" full-width>Lưu hồ sơ công nợ</x-button>
                            </form>
                        </details>
                    @else
                        <span class="text-[12px] text-[#4A5568]">Cần quyền duyệt PO</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-[#4A5568] py-4">Không có khách hàng nào.</td></tr>
        @endforelse
    </x-table>
</div>
@endsection
