@extends('layouts.base', [
    'title' => 'Đăng nhập Quản trị | ElecWeb HUIT Admin',
    'noindex' => true,
    'bodyClass' => 'bg-[#003366] text-[#1A202C]',
])

@section('body')
<div class="flex min-h-screen flex-col items-center justify-center px-3 py-8">
    <main id="main-content" tabindex="-1" class="w-full max-w-[440px] rounded-[6px] border border-white/15 bg-white p-6 sm:p-8 shadow-[0_12px_32px_rgba(0,0,0,0.28)] space-y-5">
        <div class="space-y-2 border-b border-[#D0D7DE] pb-4">
            <img src="/images/elecweb-huit-logo.svg" alt="ElecWeb HUIT" width="176" height="32" class="h-[32px] w-auto">
            <div class="flex items-center gap-2">
                <x-badge variant="info" icon="lock">Admin Backoffice</x-badge>
            </div>
            <h1 class="text-[22px] leading-[30px] text-[#003366]">Đăng nhập Cổng Quản trị</h1>
            <p class="text-[13px] text-[#4A5568]">
                Chỉ dành cho nhân sự được cấp quyền quản trị ElecWeb HUIT. Mọi phiên đăng nhập đều được ghi nhận IP và nhật ký hệ thống.
            </p>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2.5 text-[13px] text-[#B91C1C]">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="/admin/login" data-submit-lock class="space-y-4">
            @csrf
            <x-input name="email" type="email" label="Email quản trị viên" autocomplete="username" :required="true" />
            <x-input name="password" type="password" label="Mật khẩu" autocomplete="current-password" :required="true" />
            <x-checkbox name="remember" value="1" label="Ghi nhớ phiên làm việc" />

            <x-button type="submit" variant="primary" size="lg" full-width>
                Đăng nhập Quản trị
            </x-button>
        </form>

        <div class="border-t border-[#D0D7DE] pt-3 text-center text-[12.5px]">
            <a href="/" class="text-[#4A5568] hover:text-[#004A85] hover:underline">← Quay lại Storefront</a>
        </div>
    </main>
</div>
@endsection
