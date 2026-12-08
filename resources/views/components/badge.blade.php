@props([
    'variant' => 'neutral', // in-stock | warn | out-of-stock | rohs | new | info | neutral
    'icon' => null,
])

@php
    $styles = [
        'in-stock' => ['wrap' => 'bg-[#E8F5E9] text-[#157347] border-[#157347]/25', 'dot' => 'bg-[#157347]'],
        'warn' => ['wrap' => 'bg-[#FEF3C7] text-[#B45309] border-[#B45309]/25', 'dot' => 'bg-[#B45309]'],
        'out-of-stock' => ['wrap' => 'bg-[#FEE2E2] text-[#B91C1C] border-[#B91C1C]/25', 'dot' => 'bg-[#B91C1C]'],
        'rohs' => ['wrap' => 'bg-[#CCFBF1] text-[#0F766E] border-[#0F766E]/25', 'dot' => 'bg-[#0F766E]'],
        'new' => ['wrap' => 'bg-[#FFF3E6] text-[#9A3F00] border-[#E66E00]/30', 'dot' => 'bg-[#E66E00]'],
        'info' => ['wrap' => 'bg-[#EBF3FA] text-[#004A85] border-[#0070C0]/25', 'dot' => 'bg-[#0070C0]'],
        'neutral' => ['wrap' => 'bg-[#F4F6F9] text-[#4A5568] border-[#D0D7DE]', 'dot' => 'bg-[#4A5568]'],
    ];
    $cfg = $styles[$variant] ?? $styles['neutral'];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-[2px] border px-2 py-0.5 text-[11.5px] leading-[16px] font-semibold whitespace-nowrap ' . $cfg['wrap']]) }}>
    @if ($icon)
        <x-icon :name="$icon" size="12" />
    @else
        <span class="h-1.5 w-1.5 rounded-full shrink-0 {{ $cfg['dot'] }}" aria-hidden="true"></span>
    @endif
    <span>{{ $slot }}</span>
</span>
