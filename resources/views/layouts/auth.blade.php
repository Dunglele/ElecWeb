@php
    $split = $split ?? false;
    $pageTitle = $title ?? trim($__env->yieldContent('title', 'Đăng nhập | ElecWeb HUIT'));
@endphp

@extends('layouts.base', [
    'title' => $pageTitle,
    'noindex' => true,
    'bodyClass' => 'bg-[#F4F6F9] text-[#1A202C]',
])

@section('body')
<div class="flex min-h-screen flex-col">
    <header class="border-b border-[#D0D7DE] bg-white">
        <div class="ew-container flex h-[60px] items-center justify-between gap-3">
            <a href="/" class="inline-flex items-center" aria-label="ElecWeb HUIT">
                <img src="/images/elecweb-huit-logo.svg" alt="ElecWeb HUIT" width="176" height="32" class="h-[32px] w-auto">
            </a>

            <div class="flex items-center gap-3 text-[13px]">
                <a href="/" class="font-medium text-[#004A85] hover:underline">← {{ __('ui.actions.back_home') }}</a>
                <a href="/support" class="hidden sm:inline text-[#4A5568] hover:text-[#004A85]">{{ __('ui.utility.support') }}</a>
            </div>
        </div>
    </header>

    <main id="main-content" tabindex="-1" class="flex flex-1 items-center justify-center px-3 py-8 sm:px-6">
        @if ($split)
            <div class="grid w-full max-w-[920px] grid-cols-1 overflow-hidden rounded-[6px] border border-[#D0D7DE] bg-white lg:grid-cols-12">
                <div class="p-6 sm:p-8 lg:col-span-7">
                    @if (isset($slot))
                        {{ $slot }}
                    @else
                        @yield('content')
                    @endif
                </div>
                <aside class="hidden border-l border-[#D0D7DE] bg-[#003366] p-8 text-white lg:col-span-5 lg:flex lg:flex-col lg:justify-between">
                    <div class="space-y-4">
                        <span class="inline-block rounded-[2px] bg-[#0070C0] px-2 py-0.5 text-[11.5px] font-semibold uppercase tracking-wide">ElecWeb HUIT</span>
                        <h2 class="text-[20px] font-semibold text-white">Tài khoản Kỹ thuật & Giáo dục HUIT</h2>
                        <ul class="space-y-2.5 text-[13.5px] text-white/85">
                            <li class="flex items-start gap-2"><x-icon name="check" size="16" class="mt-0.5 text-[#86EFAC]" /><span>Lưu và chia sẻ danh sách BOM cho đồ án, phòng Lab.</span></li>
                            <li class="flex items-start gap-2"><x-icon name="check" size="16" class="mt-0.5 text-[#86EFAC]" /><span>Quản lý hồ sơ MST VAT & yêu cầu báo giá RFQ B2B.</span></li>
                            <li class="flex items-start gap-2"><x-icon name="check" size="16" class="mt-0.5 text-[#86EFAC]" /><span>Ưu đãi dành riêng cho Sinh viên & Giảng viên HUIT.</span></li>
                            <li class="flex items-start gap-2"><x-icon name="check" size="16" class="mt-0.5 text-[#86EFAC]" /><span>Theo dõi vận đơn, hóa đơn và lịch sử mua hàng nhanh.</span></li>
                        </ul>
                    </div>
                    <p class="text-[12px] text-white/65">{{ __('ui.brand.hotline') }}</p>
                </aside>
            </div>
        @else
            <div class="w-full max-w-[480px] rounded-[6px] border border-[#D0D7DE] bg-white p-6 sm:p-8">
                @if (isset($slot))
                    {{ $slot }}
                @else
                    @yield('content')
                @endif
            </div>
        @endif
    </main>

    <footer class="border-t border-[#D0D7DE] bg-white py-3 text-center text-[12px] text-[#4A5568]">
        © {{ date('Y') }} {{ __('ui.footer.copyright') }}
    </footer>
</div>
@endsection
