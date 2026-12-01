@props([
    'id' => null,
    'name' => null,
    'label' => null,
    'options' => [],
    'selected' => null,
    'placeholder' => null,
    'required' => false,
    'disabled' => false,
    'hint' => null,
    'error' => null,
])

@php
    $selectId = $id ?: ($name ? 'ew-select-' . str_replace(['[', ']', '.'], '-', $name) : 'ew-select-' . uniqid());
    $resolvedError = $error;
    if ($resolvedError === null && $name && isset($errors) && $errors->has($name)) {
        $resolvedError = $errors->first($name);
    }
    $currentVal = old($name ?? '', $selected);
    $selectClass = implode(' ', [
        'w-full h-[44px] md:h-[36px] rounded-[4px] border bg-white px-2.5 pr-8 text-[14px] text-[#1A202C] transition-colors',
        $resolvedError ? 'border-[#B91C1C]' : 'border-[#D0D7DE] hover:border-[#8C959F] focus:border-[#0070C0]',
        $disabled ? 'bg-[#F4F6F9] opacity-60 cursor-not-allowed' : '',
    ]);
@endphp

<div class="w-full space-y-1">
    @if ($label)
        <label for="{{ $selectId }}" class="block text-[13px] font-semibold text-[#1A202C]">
            {{ $label }}
            @if ($required)
                <span class="text-[#B91C1C]" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <select
        id="{{ $selectId }}"
        name="{{ $name }}"
        @required($required)
        @disabled($disabled)
        @if ($resolvedError) aria-invalid="true" @endif
        {{ $attributes->merge(['class' => $selectClass]) }}
    >
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optValue => $optLabel)
            <option value="{{ $optValue }}" @selected((string) $currentVal === (string) $optValue)>
                {{ $optLabel }}
            </option>
        @endforeach
        {{ $slot }}
    </select>

    @if ($resolvedError)
        <p class="flex items-start gap-1.5 text-[12px] leading-[16px] text-[#B91C1C]" role="alert">
            <x-icon name="error" size="14" class="mt-0.5 text-[#B91C1C]" />
            <span>{{ $resolvedError }}</span>
        </p>
    @elseif ($hint)
        <p class="text-[12px] leading-[16px] text-[#4A5568]">{{ $hint }}</p>
    @endif
</div>
