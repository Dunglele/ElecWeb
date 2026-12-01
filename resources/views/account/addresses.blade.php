@php
    $addresses = $addresses ?? collect();
    $vatProfiles = $vatProfiles ?? collect();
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

    {{-- Tab 1: Shipping Addresses --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
        <h2 class="text-[16px] font-semibold text-[#004A85]">1. Địa chỉ giao hàng</h2>

        @if ($addresses->isNotEmpty())
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ($addresses as $addr)
                    <div class="rounded-[4px] border {{ $addr->is_default ? 'border-[#004A85] bg-[#EBF3FA]/40' : 'border-[#D0D7DE]' }} p-3.5 text-[13px] space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-[#1A202C]">{{ $addr->recipient_name }} · {{ $addr->phone }}</span>
                            @if ($addr->is_default)
                                <x-badge variant="info">Mặc định</x-badge>
                            @endif
                        </div>
                        <p class="text-[#4A5568]">{{ $addr->street_address }}, {{ $addr->ward }}, {{ $addr->district }}, {{ $addr->province }}</p>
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
                <x-input name="province" label="Tỉnh / Thành phố" :required="true" />
                <x-input name="district" label="Quận / Huyện" :required="true" />
                <x-input name="ward" label="Phường / Xã" :required="true" />
            </div>
            <x-input name="street_address" label="Địa chỉ chi tiết" :required="true" />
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
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-[#1A202C]">{{ $vp->company_name }}</span>
                            @if ($vp->is_default)
                                <x-badge variant="info">Mặc định</x-badge>
                            @endif
                        </div>
                        <div class="ew-mono text-[12.5px] text-[#004A85]">MST: {{ $vp->tax_code }}</div>
                        <p class="text-[#4A5568]">{{ $vp->registered_address }} · {{ $vp->invoice_email }}</p>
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
                <x-input name="registered_address" label="Địa chỉ đăng ký thuế" :required="true" />
                <x-input name="invoice_email" type="email" label="Email nhận hóa đơn điện tử" :required="true" />
            </div>
            <x-checkbox name="is_default" value="1" label="Đặt làm hồ sơ VAT mặc định" />
            <x-button type="submit" variant="primary" size="md">Lưu hồ sơ VAT</x-button>
        </form>
    </section>
</div>
@endsection
