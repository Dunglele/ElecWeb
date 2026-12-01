@extends('layouts.auth', [
    'title' => 'Xác thực Email | ElecWeb HUIT',
])

@section('content')
<div class="space-y-5">
    <div class="flex items-start gap-3">
        <div class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-[6px] bg-[#EBF3FA] text-[#004A85]">
            <x-icon name="shield" size="22" />
        </div>
        <div>
            <h1 class="text-[#003366]">Xác thực địa chỉ Email</h1>
            <p class="mt-1 text-[13.5px] text-[#4A5568]">
                Vui lòng mở hộp thư và nhấn liên kết xác nhận tài khoản ElecWeb HUIT. Nếu chưa nhận được, bạn có thể yêu cầu gửi lại bên dưới.
            </p>
        </div>
    </div>

    @if (session('status') === 'verification-link-sent' || session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2.5 text-[13px] text-[#157347]">
            {{ session('status') === 'verification-link-sent' ? 'Liên kết xác thực email mới đã được gửi.' : session('status') }}
        </div>
    @endif

    <div class="space-y-2.5">
        <form method="POST" action="/email/verification-notification" data-submit-lock>
            @csrf
            <x-button type="submit" variant="primary" size="lg" full-width>
                Gửi lại email xác thực
            </x-button>
        </form>

        <form method="POST" action="/logout">
            @csrf
            <x-button type="submit" variant="outline" size="md" full-width>
                Đăng xuất
            </x-button>
        </form>
    </div>
</div>
@endsection
