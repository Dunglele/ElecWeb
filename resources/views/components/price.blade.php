@props([
    'amountExcl' => 0,
    'vatRate' => 0.1,
    'showVatLabel' => false,
    'vatMode' => null,
])

@php
    $mode = $vatMode ?? (request()->cookie('elecweb_vat') === 'incl' ? 'incl' : 'excl');
    $excl = (float) $amountExcl;
    $rate = (float) $vatRate;
    $display = $mode === 'incl' ? $excl * (1 + $rate) : $excl;
    $suffixId = $showVatLabel ? 'ew-vat-sfx-' . uniqid() : null;
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-baseline gap-1 ew-mono']) }}>
    <span
        data-price-excl="{{ $excl }}"
        data-vat-rate="{{ $rate }}"
        @if ($suffixId) data-vat-suffix-target="{{ $suffixId }}" @endif
    >{{ number_format(round($display), 0, ',', '.') }} ₫</span>
    @if ($showVatLabel)
        <span
            id="{{ $suffixId }}"
            data-label-excl="{{ __('ui.utility.vat_excl') }}"
            data-label-incl="{{ __('ui.utility.vat_incl') }}"
            class="font-sans text-[11px] font-normal text-[#4A5568]"
        >{{ $mode === 'incl' ? __('ui.utility.vat_incl') : __('ui.utility.vat_excl') }}</span>
    @endif
</span>
