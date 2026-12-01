@props([
    'id' => null,
    'name' => null,
    'label' => null,
    'type' => 'text',
    'value' => null,
    'placeholder' => '',
    'required' => false,
    'disabled' => false,
    'readonly' => false,
    'hint' => null,
    'error' => null,
    'mono' => false,
])

@php
    $inputId = $id ?: ($name ? 'ew-field-' . str_replace(['[', ']', '.'], '-', $name) : 'ew-field-' . uniqid());
    $resolvedError = $error;
    if ($resolvedError === null && $name && isset($errors) && $errors->has($name)) {
        $resolvedError = $errors->first($name);
    }
    $errorId = $resolvedError ? $inputId . '-error' : null;
    $hintId = $hint ? $inputId . '-hint' : null;
    $describedBy = trim(($errorId ? $errorId . ' ' : '') . ($hintId ?? ''));
    $isPassword = $type === 'password';
    $inputClass = implode(' ', [
        'w-full h-[44px] md:h-[36px] rounded-[4px] border bg-white px-3 text-[14px] text-[#1A202C] placeholder:text-[#4A5568]/70 transition-colors',
        $resolvedError
            ? 'border-[#B91C1C] focus:border-[#B91C1C]'
            : 'border-[#D0D7DE] hover:border-[#8C959F] focus:border-[#0070C0]',
        $disabled ? 'bg-[#F4F6F9] opacity-60 cursor-not-allowed' : '',
        $mono ? 'ew-mono' : '',
        $isPassword ? 'pr-10' : '',
    ]);
@endphp

<div class="w-full space-y-1">
    @if ($label)
        <label for="{{ $inputId }}" class="block text-[13px] font-semibold text-[#1A202C]">
            {{ $label }}
            @if ($required)
                <span class="text-[#B91C1C]" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <div class="relative flex items-center">
        <input
            id="{{ $inputId }}"
            name="{{ $name }}"
            type="{{ $type }}"
            value="{{ old($name ?? '', $value) }}"
            placeholder="{{ $placeholder }}"
            @required($required)
            @disabled($disabled)
            @readonly($readonly)
            @if ($resolvedError) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => $inputClass]) }}
        />

        @if ($isPassword)
            <button
                type="button"
                data-password-toggle="{{ $inputId }}"
                aria-label="{{ __('ui.a11y.toggle_password') }}"
                aria-pressed="false"
                class="absolute right-1 inline-flex h-[32px] w-[32px] items-center justify-center rounded-[2px] text-[#4A5568] hover:bg-[#F4F6F9] hover:text-[#1A202C]"
            >
                <span data-eye-show><x-icon name="eye" size="16" /></span>
                <span data-eye-hide class="hidden"><x-icon name="eye-off" size="16" /></span>
            </button>
        @endif
    </div>

    @if ($resolvedError)
        <p id="{{ $errorId }}" class="flex items-start gap-1.5 text-[12px] leading-[16px] text-[#B91C1C]" role="alert">
            <x-icon name="error" size="14" class="mt-0.5 text-[#B91C1C]" />
            <span>{{ $resolvedError }}</span>
        </p>
    @elseif ($hint)
        <p id="{{ $hintId }}" class="text-[12px] leading-[16px] text-[#4A5568]">{{ $hint }}</p>
    @endif
</div>
