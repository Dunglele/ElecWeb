@php
    $selectedType = old('account_type', 'individual');
    if (! in_array($selectedType, ['individual', 'huit_student', 'b2b'], true)) {
        $selectedType = 'individual';
    }
@endphp

@extends('layouts.auth', [
    'title' => 'Đăng ký tài khoản | ElecWeb HUIT',
    'split' => true,
])

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-[#003366]">Tạo tài khoản ElecWeb HUIT</h1>
        <p class="mt-1 text-[13.5px] text-[#4A5568]">
            Chọn loại tài khoản phù hợp để nhận đúng chính sách sinh viên HUIT hoặc xuất hóa đơn VAT B2B.
        </p>
    </div>

    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2.5 text-[13px] text-[#B91C1C]">
            Vui lòng kiểm tra lại các trường thông tin được đánh dấu lỗi bên dưới.
        </div>
    @endif

    <form method="POST" action="/register" data-submit-lock data-register-form class="space-y-4">
        @csrf

        {{-- Account Type Radio Cards --}}
        <fieldset class="space-y-1.5">
            <legend class="text-[13px] font-semibold text-[#1A202C]">
                Phân loại tài khoản <span class="text-[#B91C1C]" aria-hidden="true">*</span>
            </legend>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                @foreach ([
                    'individual' => ['title' => 'Cá nhân / Maker', 'desc' => 'Mua lẻ linh kiện & lưu BOM'],
                    'huit_student' => ['title' => 'SV / GV HUIT', 'desc' => 'Ưu đãi giáo dục @huit.edu.vn'],
                    'b2b' => ['title' => 'Doanh nghiệp B2B', 'desc' => 'Hóa đơn VAT, RFQ & PO'],
                ] as $val => $meta)
                    <label class="flex min-h-[56px] cursor-pointer items-start gap-2 rounded-[4px] border p-2.5 text-[12.5px] transition-colors {{ $selectedType === $val ? 'border-[#004A85] bg-[#EBF3FA]' : 'border-[#D0D7DE] bg-white hover:bg-[#F4F6F9]' }}" data-account-type-card="{{ $val }}">
                        <input
                            type="radio"
                            name="account_type"
                            value="{{ $val }}"
                            @checked($selectedType === $val)
                            data-account-type-radio
                            class="mt-0.5 accent-[#004A85]"
                        >
                        <span>
                            <span class="block font-semibold text-[#1A202C]">{{ $meta['title'] }}</span>
                            <span class="block text-[11.5px] text-[#4A5568]">{{ $meta['desc'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('account_type')
                <p class="text-[12px] text-[#B91C1C]" role="alert">{{ $message }}</p>
            @enderror
        </fieldset>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <x-input name="name" label="Họ và tên" autocomplete="name" :required="true" />
            <x-input name="phone" type="tel" label="Số điện thoại" autocomplete="tel" :required="true" />
        </div>

        <x-input
            name="email"
            type="email"
            label="Email"
            placeholder="Ưu tiên @huit.edu.vn nếu là sinh viên/giảng viên HUIT"
            autocomplete="email"
            :required="true"
        />

        {{-- HUIT Student/Staff Extra Fields --}}
        <div data-account-section="huit_student" class="{{ $selectedType === 'huit_student' ? '' : 'hidden' }} rounded-[4px] border border-[#0070C0]/30 bg-[#EBF3FA]/50 p-3 space-y-3">
            <div class="text-[12.5px] font-semibold text-[#004A85]">Thông tin Sinh viên / Giảng viên HUIT</div>
            <x-input
                name="student_or_staff_code"
                label="MSSV / Mã giảng viên HUIT"
                placeholder="VD: 2001220123"
                :mono="true"
                hint="Hồ sơ sẽ được kiểm tra qua email @huit.edu.vn hoặc duyệt thủ công bởi quản trị viên."
            />
        </div>

        {{-- B2B Extra Fields --}}
        <div data-account-section="b2b" class="{{ $selectedType === 'b2b' ? '' : 'hidden' }} rounded-[4px] border border-[#0070C0]/30 bg-[#EBF3FA]/50 p-3 space-y-3">
            <div class="text-[12.5px] font-semibold text-[#004A85]">Thông tin Doanh nghiệp / Tổ chức (B2B)</div>
            <x-input name="company_name" label="Tên công ty / Đơn vị" placeholder="Công ty TNHH ..." />
            <x-input name="tax_code" label="Mã số thuế (MST)" placeholder="VD: 0312345678" :mono="true" />
        </div>

        <div class="space-y-1.5">
            <x-input
                name="password"
                type="password"
                label="Mật khẩu"
                autocomplete="new-password"
                data-password-strength-input
                :required="true"
                hint="Tối thiểu 8 ký tự gồm chữ hoa, chữ thường và số."
            />
            <div data-password-strength-meter class="space-y-1">
                <div class="grid grid-cols-4 gap-1">
                    <span data-pw-bar="1" class="h-1.5 rounded-full bg-[#D0D7DE]"></span>
                    <span data-pw-bar="2" class="h-1.5 rounded-full bg-[#D0D7DE]"></span>
                    <span data-pw-bar="3" class="h-1.5 rounded-full bg-[#D0D7DE]"></span>
                    <span data-pw-bar="4" class="h-1.5 rounded-full bg-[#D0D7DE]"></span>
                </div>
                <div data-pw-label class="text-[11.5px] text-[#4A5568]">Độ mạnh mật khẩu: Chưa nhập</div>
            </div>
        </div>

        <x-input
            name="password_confirmation"
            type="password"
            label="Xác nhận mật khẩu"
            autocomplete="new-password"
            :required="true"
        />

        <x-checkbox name="terms" value="1" label="Tôi đồng ý với Điều khoản sử dụng và Chính sách bảo mật ElecWeb HUIT." :required="true" />

        <x-button type="submit" variant="primary" size="lg" full-width>
            Tạo tài khoản
        </x-button>
    </form>

    <div class="border-t border-[#D0D7DE] pt-4 text-center text-[13.5px] text-[#4A5568]">
        Đã có tài khoản?
        <a href="/login" class="font-semibold text-[#004A85] hover:underline">Đăng nhập ngay</a>
    </div>
</div>
@endsection
