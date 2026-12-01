@php
    $flashMap = [
        'success' => session('success'),
        'warning' => session('warning'),
        'error' => session('error'),
        'info' => session('info') ?? session('status'),
    ];
@endphp

<div
    id="ew-toast-container"
    aria-live="polite"
    aria-atomic="false"
    data-dismiss-label="{{ __('ui.a11y.dismiss_notification') }}"
    class="pointer-events-none fixed top-4 right-4 z-[70] flex w-[calc(100vw-2rem)] max-w-sm flex-col gap-2"
>
    @foreach ($flashMap as $type => $message)
        @if (is_string($message) && $message !== '')
            <div
                data-initial-toast
                data-toast-type="{{ $type }}"
                data-toast-message="{{ $message }}"
                class="hidden"
            ></div>
        @endif
    @endforeach
</div>
