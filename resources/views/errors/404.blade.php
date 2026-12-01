@extends('layouts.storefront', [
    'title' => '404 — ' . __('ui.errors.404_title'),
    'noindex' => true,
])

@section('content')
<div class="ew-container py-12">
    <section class="mx-auto max-w-2xl rounded-[6px] border border-[#D0D7DE] bg-white p-6 sm:p-8 text-center">
        <div class="mx-auto mb-4 inline-flex h-14 w-14 items-center justify-center rounded-[6px] bg-[#EBF3FA] text-[#004A85]">
            <x-icon name="cpu" size="28" />
        </div>

        <p class="ew-mono text-[13px] font-bold uppercase tracking-wider text-[#0070C0]">HTTP 404</p>
        <h1 class="mt-1 text-[#1A202C]">{{ __('ui.errors.404_title') }}</h1>
        <p class="mt-2 text-[14px] text-[#4A5568]">{{ __('ui.errors.404_message') }}</p>

        {{-- Direct MPN Search Box per design.md Section 8.4 --}}
        <form action="/search" method="GET" role="search" class="mx-auto mt-6 flex max-w-lg gap-2">
            <input
                type="search"
                name="q"
                aria-label="{{ __('ui.a11y.search_label') }}"
                placeholder="Nhập mã MPN (VD: STM32F103C8T6, LM2596S, 0805 10k)..."
                class="h-[40px] min-w-0 flex-1 rounded-[4px] border border-[#8C959F] bg-white px-3 text-[14px] ew-mono text-[#1A202C]"
            >
            <x-button type="submit" variant="primary" size="md" class="h-[40px]">
                <x-icon name="search" size="16" />
                {{ __('ui.header.search_button') }}
            </x-button>
        </form>

        <div class="mt-6 flex flex-wrap items-center justify-center gap-2 text-[13px]">
            <x-button href="/" variant="outline" size="md">{{ __('ui.actions.back_home') }}</x-button>
            <x-button href="/c/ban-dan-mcu" variant="ghost" size="md">Bán dẫn & MCU</x-button>
            <x-button href="/c/linh-kien-thu-dong" variant="ghost" size="md">Linh kiện thụ động</x-button>
            <x-button href="/bom" variant="ghost" size="md">{{ __('ui.nav.bom_tool') }}</x-button>
        </div>
    </section>
</div>
@endsection
