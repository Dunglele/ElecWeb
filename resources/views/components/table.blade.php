@props([
    'stickyFirstCol' => false,
    'caption' => null,
])

<div {{ $attributes->merge(['class' => 'ew-table-wrap']) }}>
    <table class="ew-table {{ $stickyFirstCol ? 'ew-table-sticky-col' : '' }}">
        @if ($caption)
            <caption class="sr-only">{{ $caption }}</caption>
        @endif

        @isset($head)
            <thead>
                {{ $head }}
            </thead>
        @endisset

        <tbody>
            {{ $slot }}
        </tbody>
    </table>
</div>
