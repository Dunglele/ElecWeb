@props([
    'id',
    'title' => '',
    'size' => 'md', // sm | md | lg | xl
])

@php
    $widths = [
        'sm' => 'max-w-md',
        'md' => 'max-w-lg',
        'lg' => 'max-w-2xl',
        'xl' => 'max-w-4xl',
    ];
    $widthClass = $widths[$size] ?? $widths['md'];
@endphp

<div
    id="{{ $id }}"
    data-overlay
    data-modal
    aria-hidden="true"
    class="fixed inset-0 z-50 hidden overflow-y-auto"
>
    <div
        data-overlay-backdrop
        class="ew-backdrop flex min-h-full items-center justify-center p-4"
    >
        <div
            data-overlay-panel
            role="dialog"
            aria-modal="true"
            aria-labelledby="{{ $id }}-title"
            tabindex="-1"
            class="w-full {{ $widthClass }} rounded-[6px] border border-[#D0D7DE] bg-white shadow-[0_12px_32px_rgba(0,25,50,0.22)]"
        >
            <div class="flex items-center justify-between gap-3 border-b border-[#D0D7DE] px-4 py-3">
                <h2 id="{{ $id }}-title" class="text-[16px] font-semibold text-[#1A202C]">{{ $title }}</h2>
                <button
                    type="button"
                    data-overlay-close="{{ $id }}"
                    aria-label="{{ __('ui.a11y.close_dialog') }}"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-[4px] text-[#4A5568] hover:bg-[#F4F6F9] hover:text-[#1A202C]"
                >
                    <x-icon name="close" size="18" />
                </button>
            </div>

            <div class="max-h-[75vh] overflow-y-auto px-4 py-4 text-[14px] text-[#1A202C]">
                {{ $slot }}
            </div>

            @isset($footer)
                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[#D0D7DE] bg-[#F4F6F9] px-4 py-3">
                    {{ $footer }}
                </div>
            @endisset
        </div>
    </div>
</div>
