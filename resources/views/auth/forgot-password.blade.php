@extends('layouts.auth', [
    'title' => 'Quên mật khẩu | ElecWeb HUIT',
])

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-[#003366]">Quên mật khẩu</h1>
        <p class="mt-1 text-[13.5px] text-[#4A5568]">
            Nhập địa chỉ email đã đăng ký. Hệ thống sẽ gửi liên kết đặt lại mật khẩu nếu tài khoản tồn tại.
        </p>
    </div>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2.5 text-[13px] text-[#157347]">
            {{ session('status') }}
        </div>
    @endif

    <form method="POST" action="/forgot-password" data-submit-lock class="space-y-4">
        @csrf
        <x-input name="email" type="email" label="Email đăng ký" autocomplete="email" :required="true" />
        <x-button type="submit" variant="primary" size="lg" full-width>
            Gửi liên kết đặt lại mật khẩu
        </x-button>
    </form>

    <div class="border-t border-[#D0D7DE] pt-4 text-center text-[13px]">
        <a href="/login" class="font-semibold text-[#004A85] hover:underline">← Quay lại đăng nhập</a>
    </div>
</div>
@endsection
