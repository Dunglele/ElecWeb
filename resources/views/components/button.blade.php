@props([
    'variant' => 'primary', // primary | cta | secondary | outline | ghost | danger | highlight
    'size' => 'md',         // sm (30px) | md (36px) | lg (44px)
    'type' => 'button',
    'href' => null,
    'loading' => false,
    'disabled' => false,
    'fullWidth' => false,
])

@php
    $variants = [
        'primary' => 'bg-[#004A85] text-white border-[#004A85] hover:bg-[#003366] active:bg-[#00284F]',
        'cta' => 'bg-[#008037] text-white border-[#008037] hover:bg-[#00662C] active:bg-[#005223]',
        'secondary' => 'bg-[#EBF3FA] text-[#004A85] border-[#0070C0]/30 hover:bg-[#DCEBFA] active:bg-[#CCE2F7]',
        'outline' => 'bg-white text-[#1A202C] border-[#D0D7DE] hover:border-[#8C959F] hover:bg-[#F4F6F9] active:bg-[#EBF3FA]',
        'ghost' => 'bg-transparent text-[#004A85] border-transparent hover:bg-[#EBF3FA] active:bg-[#DCEBFA]',
        'danger' => 'bg-[#B91C1C] text-white border-[#B91C1C] hover:bg-[#991B1B] active:bg-[#7F1D1D]',
        'highlight' => 'bg-[#B84C00] text-white border-[#B84C00] hover:bg-[#9A3F00] active:bg-[#853500]',
    ];

    $sizes = [
        'sm' => 'min-h-[44px] md:min-h-0 md:h-[30px] px-2.5 text-[13px] gap-1.5',
        'md' => 'min-h-[44px] md:min-h-0 md:h-[36px] px-3.5 text-[14px] gap-2',
        'lg' => 'h-[44px] px-5 text-[14px] gap-2',
    ];

    $isBlocked = (bool) ($disabled || $loading);

    $commonClass = implode(' ', [
        'inline-flex items-center justify-center rounded-[4px] border font-semibold leading-none transition-colors select-none',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size] ?? $sizes['md'],
        $fullWidth ? 'w-full' : '',
    ]);

    // Buttons use dynamic disabled:* classes so JS setting btn.disabled = false restores clickability immediately
    $buttonClass = $commonClass . ' cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed disabled:pointer-events-none';
    $linkClass = $commonClass . ($isBlocked ? ' opacity-50 cursor-not-allowed pointer-events-none' : ' cursor-pointer');
@endphp

@if ($href)
    @if ($isBlocked)
        <a
            role="link"
            aria-disabled="true"
            @if ($loading) aria-busy="true" @endif
            tabindex="-1"
            {{ $attributes->merge(['class' => $linkClass]) }}
        >
            @if ($loading)
                <span data-btn-spinner class="ew-spinner" aria-hidden="true"></span>
            @endif
            <span>{{ $slot }}</span>
        </a>
    @else
        <a
            href="{{ $href }}"
            {{ $attributes->merge(['class' => $linkClass]) }}
        >
            <span>{{ $slot }}</span>
        </a>
    @endif
@else
    <button
        type="{{ $type }}"
        @disabled($isBlocked)
        @if ($loading) aria-busy="true" @endif
        {{ $attributes->merge(['class' => $buttonClass]) }}
    >
        <span data-btn-spinner class="ew-spinner {{ $loading ? '' : 'hidden' }}" aria-hidden="true"></span>
        <span>{{ $slot }}</span>
    </button>
@endif
