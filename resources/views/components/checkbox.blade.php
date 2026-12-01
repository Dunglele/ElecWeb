@props([
    'id' => null,
    'name' => null,
    'label' => null,
    'value' => '1',
    'checked' => false,
    'disabled' => false,
])

@php
    $cbId = $id ?: ($name ? 'ew-cb-' . str_replace(['[', ']', '.'], '-', $name) : 'ew-cb-' . uniqid());
@endphp

<label for="{{ $cbId }}" class="inline-flex min-h-[44px] lg:min-h-[28px] cursor-pointer items-center gap-2 text-[13px] text-[#1A202C] select-none {{ $disabled ? 'opacity-50 cursor-not-allowed' : '' }}">
    <input
        id="{{ $cbId }}"
        type="checkbox"
        name="{{ $name }}"
        value="{{ $value }}"
        @checked(old($name ?? '', $checked))
        @disabled($disabled)
        {{ $attributes->merge(['class' => 'h-4 w-4 rounded-[2px] border border-[#8C959F] text-[#004A85] accent-[#004A85]']) }}
    />
    @if ($label)
        <span>{{ $label }}</span>
    @else
        <span>{{ $slot }}</span>
    @endif
</label>
