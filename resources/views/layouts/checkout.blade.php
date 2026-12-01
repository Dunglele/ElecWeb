@php
    $currentStep = (int) ($step ?? 1);
    $steps = [
        1 => __('ui.checkout.step_1'),
        2 => __('ui.checkout.step_2'),
        3 => __('ui.checkout.step_3'),
    ];
    $pageTitle = $title ?? trim($__env->yieldContent('title', 'Thanh toán | ElecWeb HUIT'));
@endphp

@extends('layouts.base', [
    'title' => $pageTitle,
    'noindex' => true,
    'bodyClass' => 'bg-[#F4F6F9] text-[#1A202C]',
])

@section('body')
<div class="flex min-h-screen flex-col">
    {{-- Distraction-free Checkout Header with 3-Step Progress Stepper --}}
    <header class="border-b border-[#D0D7DE] bg-white">
        <div class="ew-container flex flex-wrap items-center justify-between gap-3 py-3">
            <a href="/" class="inline-flex items-center shrink-0" aria-label="ElecWeb HUIT">
                <img src="/images/elecweb-huit-logo.svg" alt="ElecWeb HUIT" width="168" height="32" class="h-[30px] w-auto">
            </a>

            <nav aria-label="Tiến trình thanh toán" class="order-3 w-full lg:order-2 lg:w-auto">
                <ol class="flex items-center justify-between gap-1.5 sm:gap-3 text-[12.5px]">
                    @foreach ($steps as $num => $label)
                        @php
                            $isDone = $num < $currentStep;
                            $isActive = $num === $currentStep;
                        @endphp
                        <li class="flex items-center gap-1.5 {{ $num < 3 ? 'flex-1 lg:flex-initial' : '' }}">
                            <span
                                @if ($isActive) aria-current="step" @endif
                                class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full ew-mono text-[12px] font-bold
                                {{ $isDone ? 'bg-[#008037] text-white' : ($isActive ? 'bg-[#004A85] text-white' : 'border border-[#8C959F] bg-white text-[#4A5568]') }}"
                            >
                                @if ($isDone)
                                    <x-icon name="check" size="13" />
                                @else
                                    {{ $num }}
                                @endif
                            </span>
                            <span class="{{ $isActive ? 'font-semibold text-[#004A85]' : ($isDone ? 'font-medium text-[#157347]' : 'text-[#4A5568]') }} hidden sm:inline whitespace-nowrap">
                                {{ $label }}
                            </span>
                            @if ($num < 3)
                                <span class="h-[1px] flex-1 bg-[#D0D7DE] lg:w-8" aria-hidden="true"></span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>

            <div class="order-2 flex items-center gap-3 text-[12.5px] text-[#4A5568] lg:order-3">
                <a href="/cart" class="font-medium text-[#004A85] hover:underline">← Giỏ hàng</a>
                <span class="hidden xl:inline border-l border-[#D0D7DE] pl-3">{{ __('ui.brand.hotline') }}</span>
            </div>
        </div>
    </header>

    <main id="main-content" tabindex="-1" class="flex-1 py-5">
        <div class="ew-container">
            @if (isset($slot))
                {{ $slot }}
            @else
                @yield('content')
            @endif
        </div>
    </main>

    <footer class="border-t border-[#D0D7DE] bg-white py-3 text-center text-[12px] text-[#4A5568]">
        © {{ date('Y') }} {{ __('ui.footer.copyright') }} · {{ __('ui.checkout.esd_note') }}
    </footer>
</div>
@endsection
