@php
    $addresses = $addresses ?? collect();
    $vatProfiles = $vatProfiles ?? collect();
    $vnTwoLevelEnabled = $vnTwoLevelEnabled ?? (bool) config('commerce.vn_address_two_level_enabled', true);
    $vnDatasetVersion = isset($vnDataset) && $vnDataset ? $vnDataset->version : null;
@endphp

@extends('layouts.account', [
    'title' => 'Sổ địa chỉ & Hồ sơ VAT | ElecWeb HUIT',
    'activeMenu' => 'addresses',
])

@section('account_content')
<div class="space-y-6">
    <h1 class="text-[#003366]">Sổ địa chỉ Giao hàng &amp; Hồ sơ xuất Hóa đơn VAT</h1>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">{{ $errors->first() }}</div>
    @endif

    {{-- Tab 1: Shipping Addresses --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
        <h2 class="text-[16px] font-semibold text-[#004A85]">1. Địa chỉ giao hàng</h2>

        @if ($addresses->isNotEmpty())
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ($addresses as $addr)
                    <div class="rounded-[4px] border {{ $addr->is_default ? 'border-[#004A85] bg-[#EBF3FA]/40' : 'border-[#D0D7DE]' }} p-3.5 text-[13px] space-y-1.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-[#1A202C]">{{ $addr->recipient_name }} · {{ $addr->phone }}</span>
                            <div class="flex items-center gap-1.5">
                                @if ($addr->isLegacy())
                                    <span class="rounded-[3px] bg-[#FEF3C7] px-1.5 py-0.5 text-[11px] font-semibold text-[#92400E]">Địa chỉ cũ 3 cấp</span>
                                @else
                                    <span class="rounded-[3px] bg-[#EBF3FA] px-1.5 py-0.5 text-[11px] font-semibold text-[#004A85]">2 cấp 2026</span>
                                @endif
                                @if ($addr->is_default)
                                    <x-badge variant="info">Mặc định</x-badge>
                                @endif
                            </div>
                        </div>
                        <p class="text-[#4A5568]">{{ $addr->formattedAddress() }}</p>
                        @if ($addr->isTwoLevel() && $addr->province_code && $addr->ward_code)
                            <div class="ew-mono text-[11px] text-[#4A5568]">
                                Mã ĐVHC: {{ $addr->province_code }} / {{ $addr->ward_code }}@if ($addr->address_dataset_version) · {{ $addr->address_dataset_version }}@endif
                            </div>
                        @endif
                        <div class="flex items-center gap-2 pt-1">
                            @if (! $addr->is_default)
                                <form method="POST" action="/account/addresses/{{ $addr->id }}/default">@csrf @method('PATCH')<x-button type="submit" variant="outline" size="sm">Đặt mặc định</x-button></form>
                            @endif
                            <form method="POST" action="/account/addresses/{{ $addr->id }}">@csrf @method('DELETE')<x-button type="submit" variant="ghost" size="sm" class="text-[#B91C1C]">Xóa</x-button></form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="/account/addresses" data-submit-lock class="border-t border-[#D0D7DE] pt-4 space-y-3">
            @csrf
            <div class="text-[13.5px] font-semibold text-[#1A202C]">+ Thêm địa chỉ mới</div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <x-input name="recipient_name" label="Người nhận" :required="true" />
                <x-input name="phone" label="Số điện thoại" :required="true" />
                <x-input name="email" type="email" label="Email" />
            </div>

            <x-vn-address-selector
                id-prefix="account-addr"
                province-code-name="province_code"
                ward-code-name="ward_code"
                province-name-field="province"
                ward-name-field="ward"
                district-name-field="district"
                :enabled="$vnTwoLevelEnabled"
                :dataset-version="$vnDatasetVersion"
                :required="true"
            />

            <x-input name="street_address" label="Địa chỉ chi tiết (Số nhà, tên đường / Phòng Lab HUIT)" :required="true" />
            <x-checkbox name="is_default" value="1" label="Đặt làm địa chỉ giao hàng mặc định" />
            <x-button type="submit" variant="primary" size="md">Lưu địa chỉ</x-button>
        </form>
    </section>

    {{-- Tab 2: VAT Profiles --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
        <h2 class="text-[16px] font-semibold text-[#004A85]">2. Hồ sơ xuất Hóa đơn VAT (MST)</h2>

        @if ($vatProfiles->isNotEmpty())
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ($vatProfiles as $vp)
                    <div class="rounded-[4px] border {{ $vp->is_default ? 'border-[#004A85] bg-[#EBF3FA]/40' : 'border-[#D0D7DE]' }} p-3.5 text-[13px] space-y-1.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-[#1A202C]">{{ $vp->company_name }}</span>
                            <div class="flex items-center gap-1.5">
                                @if ($vp->hasTwoLevelCodes())
                                    <span class="rounded-[3px] bg-[#EBF3FA] px-1.5 py-0.5 text-[11px] font-semibold text-[#004A85]">2 cấp 2026</span>
                                @endif
                                @if ($vp->is_default)
                                    <x-badge variant="info">Mặc định</x-badge>
                                @endif
                            </div>
                        </div>
                        <div class="ew-mono text-[12.5px] text-[#004A85]">MST: {{ $vp->tax_code }}</div>
                        <p class="text-[#4A5568]">{{ $vp->formattedRegisteredAddress() }} · {{ $vp->invoice_email }}</p>
                        @if ($vp->hasTwoLevelCodes())
                            <div class="ew-mono text-[11px] text-[#4A5568]">
                                Mã ĐVHC: {{ $vp->province_code }} / {{ $vp->ward_code }}@if ($vp->address_dataset_version) · {{ $vp->address_dataset_version }}@endif
                            </div>
                        @endif
                        <div class="flex items-center gap-2 pt-1">
                            @if (! $vp->is_default)
                                <form method="POST" action="/account/vat-profiles/{{ $vp->id }}/default">@csrf @method('PATCH')<x-button type="submit" variant="outline" size="sm">Đặt mặc định</x-button></form>
                            @endif
                            <form method="POST" action="/account/vat-profiles/{{ $vp->id }}">@csrf @method('DELETE')<x-button type="submit" variant="ghost" size="sm" class="text-[#B91C1C]">Xóa</x-button></form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="/account/vat-profiles" data-submit-lock class="border-t border-[#D0D7DE] pt-4 space-y-3">
            @csrf
            <div class="text-[13.5px] font-semibold text-[#1A202C]">+ Thêm hồ sơ VAT mới</div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-input name="company_name" label="Tên công ty / Đơn vị" :required="true" />
                <x-input name="tax_code" label="Mã số thuế (MST)" :mono="true" :required="true" />
                <x-input name="registered_address" label="Địa chỉ đăng ký thuế (Số nhà, đường)" :required="true" />
                <x-input name="invoice_email" type="email" label="Email nhận hóa đơn điện tử" :required="true" />
            </div>

            @if ($vnTwoLevelEnabled)
                <x-vn-address-selector
                    id-prefix="account-vat"
                    province-code-name="province_code"
                    ward-code-name="ward_code"
                    :province-name-field="null"
                    :ward-name-field="null"
                    :district-name-field="null"
                    :enabled="$vnTwoLevelEnabled"
                    :dataset-version="$vnDatasetVersion"
                    :required="false"
                    :show-district-fallback="false"
                />
            @endif

            <x-checkbox name="is_default" value="1" label="Đặt làm hồ sơ VAT mặc định" />
            <x-button type="submit" variant="primary" size="md">Lưu hồ sơ VAT</x-button>
        </form>
    </section>
</div>
@endsection
