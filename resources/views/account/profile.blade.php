@php
    $user = $user ?? auth()->user();
    $latestVerification = $latestVerification ?? null;
    $verStatus = $latestVerification->status ?? 'unverified';
    $verVariant = match ($verStatus) {
        'approved' => 'in-stock',
        'pending' => 'warn',
        'rejected' => 'out-of-stock',
        default => 'neutral',
    };
@endphp

@extends('layouts.account', [
    'title' => 'Hồ sơ cá nhân & Xác minh HUIT | ElecWeb HUIT',
    'activeMenu' => 'profile',
])

@section('account_content')
<div class="space-y-5">
    <h1 class="text-[#003366]">Hồ sơ cá nhân &amp; Xác minh HUIT / B2B</h1>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2.5 text-[13px] text-[#157347]">
            {{ session('status') }}
        </div>
    @endif

    {{-- Personal Info Form --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
        <h2 class="text-[16px] font-semibold text-[#004A85]">Thông tin cá nhân</h2>
        <form method="POST" action="/account/profile" data-submit-lock class="space-y-4">
            @csrf
            @method('PATCH')
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <x-input name="name" label="Họ và tên" :value="$user->name ?? ''" :required="true" />
                <x-input name="phone" type="tel" label="Số điện thoại" :value="$user->phone ?? ''" />
                <x-input name="email" type="email" label="Email" :value="$user->email ?? ''" :readonly="true" />
                <x-select
                    name="engineering_specialty"
                    label="Chuyên ngành / Lĩnh vực"
                    :selected="$user->engineering_specialty ?? ''"
                    placeholder="Chọn lĩnh vực..."
                    :options="['embedded' => 'Hệ thống nhúng (Embedded)', 'iot' => 'IoT & Cảm biến', 'automation' => 'Tự động hóa / PLC', 'power' => 'Điện tử công suất', 'other' => 'Khác']"
                />
            </div>
            <x-button type="submit" variant="primary" size="md">Lưu thay đổi hồ sơ</x-button>
        </form>
    </section>

    {{-- HUIT / B2B Verification Section --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-[16px] font-semibold text-[#004A85]">Xác minh Sinh viên/Giảng viên HUIT hoặc Doanh nghiệp B2B</h2>
                <p class="text-[12.5px] text-[#4A5568]">Hồ sơ xác minh sẽ được quản trị viên xét duyệt; hệ thống không tự xác nhận khi chưa có kết nối trường/SSO.</p>
            </div>
            <x-badge :variant="$verVariant">Trạng thái: {{ strtoupper((string) $verStatus) }}</x-badge>
        </div>

        @if ($latestVerification && filled($latestVerification->rejection_reason))
            <div role="alert" class="rounded-[4px] bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">
                Lý do từ chối gần nhất: {{ $latestVerification->rejection_reason }}
            </div>
        @endif

        <form method="POST" action="/account/verifications" enctype="multipart/form-data" data-submit-lock class="space-y-3.5">
            @csrf
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <x-select
                    name="verification_type"
                    label="Loại xác minh"
                    :required="true"
                    :options="['huit_student' => 'Sinh viên / Giảng viên HUIT', 'b2b' => 'Doanh nghiệp / Tổ chức (B2B)']"
                />
                <x-input name="student_or_staff_code" label="MSSV / Mã GV hoặc Mã số thuế (MST)" :mono="true" :required="true" />
            </div>
            <x-input name="organization_name" label="Khoa / Phòng Lab HUIT hoặc Tên Công ty" />
            <div class="space-y-1">
                <label for="ew-ver-doc" class="block text-[13px] font-semibold text-[#1A202C]">Ảnh thẻ Sinh viên / Giấy phép ĐKKD (JPG, PNG, PDF)</label>
                <input id="ew-ver-doc" type="file" name="document_file" accept=".jpg,.jpeg,.png,.pdf" required class="block w-full text-[13px] text-[#4A5568]">
            </div>
            <x-button type="submit" variant="primary" size="md">Gửi hồ sơ chờ duyệt</x-button>
        </form>
    </section>
</div>
@endsection
