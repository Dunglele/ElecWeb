@extends('layouts.auth', [
    'title' => 'Xác thực 2 lớp (2FA) | ElecWeb HUIT',
])

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-[#003366]">Xác thực 2 lớp (2FA)</h1>
        <p class="mt-1 text-[13.5px] text-[#4A5568]">
            Nhập mã xác thực 6 chữ số từ ứng dụng Authenticator hoặc email bảo mật của bạn.
        </p>
    </div>

    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2.5 text-[13px] text-[#B91C1C]">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="/two-factor-challenge" data-submit-lock class="space-y-4">
        @csrf
        <x-input
            name="code"
            label="Mã xác thực 6 số"
            placeholder="000000"
            inputmode="numeric"
            autocomplete="one-time-code"
            maxlength="12"
            :mono="true"
            :required="true"
        />

        <x-button type="submit" variant="primary" size="lg" full-width>
            Xác nhận đăng nhập
        </x-button>
    </form>

    <div class="border-t border-[#D0D7DE] pt-4 text-center text-[13px]">
        <a href="/login" class="font-semibold text-[#004A85] hover:underline">← Quay lại trang đăng nhập</a>
    </div>
</div>
@endsection
