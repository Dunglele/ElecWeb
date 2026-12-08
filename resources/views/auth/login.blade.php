@extends('layouts.auth', [
    'title' => 'Đăng nhập | ElecWeb HUIT',
    'split' => true,
])

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-[#003366]">Đăng nhập tài khoản ElecWeb HUIT</h1>
        <p class="mt-1 text-[13.5px] text-[#4A5568]">
            Hỗ trợ email cá nhân, doanh nghiệp B2B và email sinh viên/giảng viên <span class="ew-mono">@huit.edu.vn</span>.
        </p>
    </div>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2.5 text-[13px] text-[#157347]">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2.5 text-[13px] text-[#B91C1C]">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="/login" data-submit-lock class="space-y-4">
        @csrf
        @if (is_scalar($redir = request()->query('redirect')) && trim((string) $redir) !== '')
            <input type="hidden" name="redirect" value="{{ trim((string) $redir) }}">
        @endif

        <x-input
            name="email"
            type="email"
            label="Email đăng nhập"
            placeholder="name@huit.edu.vn hoặc email@company.vn"
            autocomplete="username"
            :required="true"
        />

        <x-input
            name="password"
            type="password"
            label="Mật khẩu"
            autocomplete="current-password"
            :required="true"
        />

        <div class="flex flex-wrap items-center justify-between gap-2 text-[13px]">
            <x-checkbox name="remember" value="1" label="Ghi nhớ đăng nhập" />
            <a href="/forgot-password" class="font-medium text-[#0070C0] hover:underline">
                Quên mật khẩu?
            </a>
        </div>

        <x-button type="submit" variant="primary" size="lg" full-width>
            Đăng nhập
        </x-button>
    </form>

    <div class="space-y-2.5 border-t border-[#D0D7DE] pt-4">
        <div class="text-center text-[12px] text-[#4A5568]">Đăng nhập nhanh (OAuth)</div>
        <div data-firebase-status role="alert" class="hidden rounded-[4px] border px-3 py-2 text-[12.5px]"></div>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <x-button
                type="button"
                variant="outline"
                size="md"
                full-width
                :disabled="true"
                data-firebase-google-login
                title="Đang kiểm tra cấu hình Google (Firebase)..."
            >
                <span data-firebase-btn-label>Google [Chưa bật]</span>
            </x-button>
            <x-button variant="outline" size="md" full-width :disabled="true" title="OAuth Microsoft HUIT chưa cấu hình quyền trường">
                Microsoft HUIT [Chưa bật]
            </x-button>
        </div>
        <p data-firebase-reason class="hidden text-center text-[11.5px] text-[#4A5568]"></p>
    </div>

    <div class="border-t border-[#D0D7DE] pt-4 text-center text-[13.5px] text-[#4A5568]">
        Chưa có tài khoản?
        <a href="/register" class="font-semibold text-[#004A85] hover:underline">Tạo tài khoản mới</a>
    </div>
</div>
@endsection
