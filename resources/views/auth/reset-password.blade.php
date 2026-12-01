@php
    $rawToken = $token ?? request()->route('token') ?? request()->query('token', '');
    $resetToken = is_scalar($rawToken) ? (string) $rawToken : '';
    $rawEmail = $email ?? request()->query('email', '');
    $resetEmail = old('email', is_scalar($rawEmail) ? (string) $rawEmail : '');
@endphp

@extends('layouts.auth', [
    'title' => 'Đặt lại mật khẩu | ElecWeb HUIT',
])

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-[#003366]">Đặt lại mật khẩu mới</h1>
        <p class="mt-1 text-[13.5px] text-[#4A5568]">
            Nhập mật khẩu mới an toàn cho tài khoản ElecWeb HUIT của bạn.
        </p>
    </div>

    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2.5 text-[13px] text-[#B91C1C]">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="/reset-password" data-submit-lock class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $resetToken }}">

        <x-input name="email" type="email" label="Email" :value="$resetEmail" autocomplete="email" :required="true" />
        <x-input name="password" type="password" label="Mật khẩu mới" autocomplete="new-password" :required="true" />
        <x-input name="password_confirmation" type="password" label="Xác nhận mật khẩu mới" autocomplete="new-password" :required="true" />

        <x-button type="submit" variant="primary" size="lg" full-width>
            Cập nhật mật khẩu
        </x-button>
    </form>
</div>
@endsection
