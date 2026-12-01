@php
    $twoFactorEnabled = (bool) ($twoFactorEnabled ?? false);
    $twoFactorChannel = $twoFactorChannel ?? null;
    $twoFactorSetup = session('two_factor_setup');
    $sessions = $sessions ?? collect();
@endphp

@extends('layouts.account', [
    'title' => 'Đổi mật khẩu & Bảo mật | ElecWeb HUIT',
    'activeMenu' => 'security',
])

@section('account_content')
<div class="space-y-6">
    <h1 class="text-[#003366]">Đổi mật khẩu &amp; Bảo mật tài khoản</h1>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">{{ $errors->first() }}</div>
    @endif

    {{-- 1. Change Password --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
        <h2 class="text-[16px] font-semibold text-[#004A85]">1. Đổi mật khẩu</h2>
        <form method="POST" action="/account/security/password" data-submit-lock class="max-w-md space-y-3.5">
            @csrf
            @method('PUT')
            <x-input name="current_password" type="password" label="Mật khẩu hiện tại" :required="true" />
            <x-input name="password" type="password" label="Mật khẩu mới" :required="true" hint="Tối thiểu 8 ký tự gồm chữ hoa, chữ thường và số." />
            <x-input name="password_confirmation" type="password" label="Xác nhận mật khẩu mới" :required="true" />
            <x-button type="submit" variant="primary" size="md">Cập nhật mật khẩu</x-button>
        </form>
    </section>

    {{-- 2. Two-Factor Authentication (2-step setup + confirm code + current_password) --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-[16px] font-semibold text-[#004A85]">2. Xác thực 2 lớp (2FA)</h2>
                <p class="text-[13px] text-[#4A5568]">
                    Bảo vệ tài khoản bằng mã OTP qua Email hoặc ứng dụng Authenticator.
                    @if ($twoFactorEnabled && $twoFactorChannel)
                        Kênh hiện tại: <strong class="ew-mono uppercase">{{ $twoFactorChannel }}</strong>.
                    @endif
                </p>
            </div>
            <x-badge :variant="$twoFactorEnabled ? 'in-stock' : (is_array($twoFactorSetup) ? 'warn' : 'neutral')">
                {{ $twoFactorEnabled ? 'Đang bật' : (is_array($twoFactorSetup) ? 'Đang chờ xác nhận mã' : 'Đang tắt') }}
            </x-badge>
        </div>

        @if ($twoFactorEnabled)
            <form method="POST" action="/account/security/two-factor" data-submit-lock class="max-w-md space-y-3">
                @csrf
                @method('DELETE')
                <x-input name="current_password" type="password" label="Nhập mật khẩu hiện tại để tắt 2FA" :required="true" />
                <x-button type="submit" variant="danger" size="md">Tắt xác thực 2 lớp</x-button>
            </form>
        @else
            @if (is_array($twoFactorSetup))
                <div class="rounded-[4px] border border-[#0070C0]/40 bg-[#EBF3FA] p-4 space-y-2.5 text-[13px]">
                    <div class="font-semibold text-[#003366]">Bước 2/2 — Xác nhận kích hoạt 2FA</div>
                    @if (! empty($twoFactorSetup['secret']))
                        <div>Khóa bí mật (Authenticator Secret): <code class="ew-mono rounded bg-white px-2 py-0.5 font-bold text-[#004A85]">{{ $twoFactorSetup['secret'] }}</code></div>
                    @endif
                    @if (! empty($twoFactorSetup['otpauth_uri']))
                        <div class="break-all text-[12px] text-[#4A5568]">URI: <code class="ew-mono">{{ $twoFactorSetup['otpauth_uri'] }}</code></div>
                    @endif
                    <form method="POST" action="/account/security/two-factor" data-submit-lock class="max-w-md space-y-3 pt-2">
                        @csrf
                        <x-input name="current_password" type="password" label="Mật khẩu hiện tại" :required="true" />
                        <x-input name="code" label="Mã xác nhận 6 số" placeholder="000000" inputmode="numeric" maxlength="12" :mono="true" :required="true" />
                        <x-button type="submit" variant="cta" size="md">Xác nhận &amp; Bật 2FA</x-button>
                    </form>
                </div>
            @endif

            <form method="POST" action="/account/security/two-factor" data-submit-lock class="max-w-md space-y-3">
                @csrf
                <x-select
                    name="channel"
                    label="Chọn kênh xác thực 2FA"
                    :options="['email' => 'Email OTP (mã 6 số qua email)', 'authenticator' => 'Ứng dụng Authenticator (TOTP)']"
                    selected="email"
                />
                <x-input name="current_password" type="password" label="Mật khẩu hiện tại để khởi tạo 2FA" :required="true" />
                <x-button type="submit" variant="primary" size="md">
                    {{ is_array($twoFactorSetup) ? 'Tạo lại mã khởi tạo 2FA' : 'Khởi tạo thiết lập 2FA' }}
                </x-button>
            </form>
        @endif
    </section>

    {{-- 3. Active Sessions + Logout Other Devices (requires current_password) --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
        <h2 class="text-[16px] font-semibold text-[#004A85]">3. Thiết bị đang đăng nhập</h2>

        @if (is_countable($sessions) && count($sessions) > 0)
            <ul class="divide-y divide-[#D0D7DE] text-[13px]">
                @foreach ($sessions as $s)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <div>
                            <div class="font-medium text-[#1A202C]">{{ $s['user_agent'] ?? 'Trình duyệt' }}</div>
                            <div class="ew-mono text-[12px] text-[#4A5568]">IP: {{ $s['ip_address'] ?? '—' }} · {{ $s['last_active'] ?? '' }}</div>
                        </div>
                        @if (! empty($s['is_current']))
                            <x-badge variant="in-stock">Thiết bị hiện tại</x-badge>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <p class="text-[13px] text-[#4A5568]">Phiên hiện tại đang hoạt động.</p>
        @endif

        <form method="POST" action="/account/security/logout-others" data-submit-lock class="max-w-md space-y-2.5 border-t border-[#D0D7DE] pt-3">
            @csrf
            <x-input name="current_password" type="password" label="Mật khẩu hiện tại để đăng xuất thiết bị khác" :required="true" />
            <x-button type="submit" variant="outline" size="md">Đăng xuất khỏi tất cả thiết bị khác</x-button>
        </form>
    </section>
</div>
@endsection
