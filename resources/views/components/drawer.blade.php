@props([
    'id',
    'title' => '',
    'side' => 'right', // left | right
    'widthClass' => 'max-w-[340px]',
])

<div
    id="{{ $id }}"
    data-overlay
    data-drawer
    aria-hidden="true"
    class="fixed inset-0 z-50 hidden"
>
    <div
        data-overlay-backdrop
        class="ew-backdrop flex h-full w-full {{ $side === 'left' ? 'justify-start' : 'justify-end' }}"
    >
        <div
            data-overlay-panel
            role="dialog"
            aria-modal="true"
            aria-labelledby="{{ $id }}-title"
            tabindex="-1"
            class="flex h-full w-[88vw] {{ $widthClass }} flex-col bg-white shadow-[0_12px_32px_rgba(0,25,50,0.22)]"
        >
            <div class="flex items-center justify-between gap-2 border-b border-[#D0D7DE] bg-[#003366] px-4 py-3 text-white">
                <h2 id="{{ $id }}-title" class="text-[15px] font-semibold truncate">{{ $title }}</h2>
                <button
                    type="button"
                    data-overlay-close="{{ $id }}"
                    aria-label="{{ __('ui.a11y.close_drawer') }}"
                    class="inline-flex h-10 w-10 items-center justify-center rounded-[4px] text-white/90 hover:bg-white/15"
                >
                    <x-icon name="close" size="18" />
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-4">
                {{ $slot }}
            </div>

            @isset($footer)
                <div class="border-t border-[#D0D7DE] bg-[#F4F6F9] p-3">
                    {{ $footer }}
                </div>
            @endisset
        </div>
    </div>
</div>
