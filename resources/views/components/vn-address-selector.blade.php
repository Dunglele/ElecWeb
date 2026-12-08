@props([
    'idPrefix' => 'vn-addr',
    'provinceCodeName' => 'province_code',
    'wardCodeName' => 'ward_code',
    'provinceNameField' => 'province',
    'wardNameField' => 'ward',
    'districtNameField' => 'district',
    'provinceCode' => '',
    'wardCode' => '',
    'provinceLabel' => '',
    'wardLabel' => '',
    'districtLabel' => '',
    'addressModel' => null,
    'required' => true,
    'enabled' => null,
    'datasetVersion' => null,
    'showDistrictFallback' => true,
    'provinceApiUrl' => '/api/vn-addresses/provinces',
    'wardApiUrl' => '/api/vn-addresses/wards',
])

@php
    $isEnabled = $enabled !== null ? (bool) $enabled : (bool) config('commerce.vn_address_two_level_enabled', true);

    $oldProvCode = (string) old($provinceCodeName, $provinceCode ?? '');
    $oldWardCode = (string) old($wardCodeName, $wardCode ?? '');
    $oldProvLabel = $provinceNameField ? (string) old($provinceNameField, $provinceLabel ?? '') : (string) ($provinceLabel ?? '');
    $oldWardLabel = $wardNameField ? (string) old($wardNameField, $wardLabel ?? '') : (string) ($wardLabel ?? '');
    $oldDistrictLabel = $districtNameField ? (string) old($districtNameField, $districtLabel ?? '') : (string) ($districtLabel ?? '');

    $isLegacySelected = ($addressModel === 'legacy_3level' || ($oldDistrictLabel !== '' && $oldProvCode === '' && $oldWardCode === ''))
        && ($oldProvLabel !== '' || $oldDistrictLabel !== '' || $oldWardLabel !== '');

    $provError = (isset($errors) && $errors->has($provinceCodeName))
        ? $errors->first($provinceCodeName)
        : (($provinceNameField && isset($errors) && $errors->has($provinceNameField)) ? $errors->first($provinceNameField) : null);
    $wardError = (isset($errors) && $errors->has($wardCodeName))
        ? $errors->first($wardCodeName)
        : (($wardNameField && isset($errors) && $errors->has($wardNameField)) ? $errors->first($wardNameField) : null);

    $provInputId = $idPrefix . '-province-search';
    $provListId = $idPrefix . '-province-listbox';
    $wardInputId = $idPrefix . '-ward-search';
    $wardListId = $idPrefix . '-ward-listbox';
@endphp

@if ($isEnabled)
    <div
        data-vn-address-selector
        data-province-api="{{ $provinceApiUrl }}"
        data-ward-api="{{ $wardApiUrl }}"
        data-required="{{ $required ? '1' : '0' }}"
        data-legacy-active="{{ $isLegacySelected ? '1' : '0' }}"
        class="space-y-2.5"
    >
        {{-- Legacy 3-level preservation notice (shown untouched when user picks a legacy saved address) --}}
        <div
            data-vn-legacy-banner
            class="{{ $isLegacySelected ? '' : 'hidden' }} rounded-[4px] border border-[#B45309]/40 bg-[#FEF3C7]/65 p-3 text-[12.5px] text-[#92400E] space-y-1.5"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center rounded-[3px] bg-[#B45309] px-1.5 py-0.5 text-[11px] font-semibold text-white">Địa chỉ cũ 3 cấp</span>
                    <span class="font-semibold">Giữ nguyên thông tin cũ (không tự ánh xạ sang 2 cấp)</span>
                </div>
                <button
                    type="button"
                    data-vn-switch-two-level
                    class="min-h-[36px] rounded-[4px] border border-[#92400E]/40 bg-white px-2.5 text-[12px] font-semibold text-[#92400E] hover:bg-[#FEF3C7] cursor-pointer"
                >
                    Chọn lại theo 2 cấp 2026
                </button>
            </div>
            <div data-vn-legacy-summary class="text-[12px] text-[#78350F]">
                {{ implode(', ', array_filter([$oldWardLabel, $oldDistrictLabel, $oldProvLabel])) }}
            </div>
        </div>

        {{-- Hidden canonical fields submitted to server --}}
        <input type="hidden" name="{{ $provinceCodeName }}" value="{{ $oldProvCode }}" data-vn-province-code>
        <input type="hidden" name="{{ $wardCodeName }}" value="{{ $oldWardCode }}" data-vn-ward-code>
        @if ($provinceNameField)
            <input type="hidden" name="{{ $provinceNameField }}" value="{{ $oldProvLabel }}" data-vn-province-name>
        @endif
        @if ($wardNameField)
            <input type="hidden" name="{{ $wardNameField }}" value="{{ $oldWardLabel }}" data-vn-ward-name>
        @endif
        @if ($districtNameField)
            <input type="hidden" name="{{ $districtNameField }}" value="{{ $isLegacySelected ? $oldDistrictLabel : '' }}" data-vn-district-name>
        @endif

        <div data-vn-two-level-fields class="{{ $isLegacySelected ? 'hidden' : '' }} grid grid-cols-1 gap-3.5 sm:grid-cols-2">
            {{-- Level 1: Tỉnh / Thành phố --}}
            <div class="relative w-full space-y-1" data-vn-combo="province">
                <label for="{{ $provInputId }}" class="block text-[13px] font-semibold text-[#1A202C]">
                    Tỉnh / Thành phố
                    @if ($required)
                        <span class="text-[#B91C1C]" aria-hidden="true">*</span>
                    @endif
                </label>

                <div class="relative flex items-center">
                    <input
                        id="{{ $provInputId }}"
                        type="text"
                        value="{{ $oldProvLabel }}"
                        placeholder="Gõ tìm Tỉnh / Thành phố (VD: Ha Noi, Ho Chi Minh)..."
                        autocomplete="off"
                        role="combobox"
                        aria-autocomplete="list"
                        aria-expanded="false"
                        aria-controls="{{ $provListId }}"
                        aria-haspopup="listbox"
                        data-vn-province-input
                        @if ($provError) aria-invalid="true" @endif
                        class="w-full min-h-[44px] rounded-[4px] border bg-white pl-3 pr-11 text-[14px] text-[#1A202C] placeholder:text-[#4A5568]/70 transition-colors {{ $provError ? 'border-[#B91C1C] focus:border-[#B91C1C]' : 'border-[#D0D7DE] hover:border-[#8C959F] focus:border-[#0070C0]' }}"
                    />
                    <button
                        type="button"
                        data-vn-province-clear
                        aria-label="Xóa Tỉnh/Thành phố đã chọn"
                        class="{{ $oldProvCode !== '' ? '' : 'hidden' }} absolute right-0 inline-flex min-h-[44px] min-w-[44px] items-center justify-center text-[#4A5568] hover:text-[#1A202C] cursor-pointer"
                    >
                        <span aria-hidden="true" class="text-[16px] leading-none">&times;</span>
                    </button>
                </div>

                <div
                    id="{{ $provListId }}"
                    role="listbox"
                    aria-label="Danh sách Tỉnh/Thành phố"
                    data-vn-province-listbox
                    class="hidden absolute left-0 right-0 z-30 mt-1 max-h-64 overflow-y-auto rounded-[4px] border border-[#D0D7DE] bg-white shadow-lg"
                ></div>

                <div data-vn-province-status class="hidden text-[12px] text-[#4A5568]" role="status" aria-live="polite"></div>

                @if ($provError)
                    <p class="flex items-start gap-1.5 text-[12px] leading-[16px] text-[#B91C1C]" role="alert">
                        <x-icon name="error" size="14" class="mt-0.5 text-[#B91C1C]" />
                        <span>{{ $provError }}</span>
                    </p>
                @endif
            </div>

            {{-- Level 2: Xã / Phường / Đặc khu --}}
            <div class="relative w-full space-y-1" data-vn-combo="ward">
                <label for="{{ $wardInputId }}" class="block text-[13px] font-semibold text-[#1A202C]">
                    Xã / Phường / Đặc khu
                    @if ($required)
                        <span class="text-[#B91C1C]" aria-hidden="true">*</span>
                    @endif
                </label>

                <div class="relative flex items-center">
                    <input
                        id="{{ $wardInputId }}"
                        type="text"
                        value="{{ $oldWardLabel }}"
                        placeholder="{{ $oldProvCode !== '' ? 'Gõ tìm Xã / Phường / Đặc khu...' : 'Chọn Tỉnh / Thành phố trước' }}"
                        autocomplete="off"
                        role="combobox"
                        aria-autocomplete="list"
                        aria-expanded="false"
                        aria-controls="{{ $wardListId }}"
                        aria-haspopup="listbox"
                        data-vn-ward-input
                        @disabled($oldProvCode === '')
                        @if ($wardError) aria-invalid="true" @endif
                        class="w-full min-h-[44px] rounded-[4px] border bg-white pl-3 pr-11 text-[14px] text-[#1A202C] placeholder:text-[#4A5568]/70 transition-colors disabled:bg-[#F4F6F9] disabled:opacity-65 disabled:cursor-not-allowed {{ $wardError ? 'border-[#B91C1C] focus:border-[#B91C1C]' : 'border-[#D0D7DE] hover:border-[#8C959F] focus:border-[#0070C0]' }}"
                    />
                    <button
                        type="button"
                        data-vn-ward-clear
                        aria-label="Xóa Xã/Phường/Đặc khu đã chọn"
                        class="{{ $oldWardCode !== '' ? '' : 'hidden' }} absolute right-0 inline-flex min-h-[44px] min-w-[44px] items-center justify-center text-[#4A5568] hover:text-[#1A202C] cursor-pointer"
                    >
                        <span aria-hidden="true" class="text-[16px] leading-none">&times;</span>
                    </button>
                </div>

                <div
                    id="{{ $wardListId }}"
                    role="listbox"
                    aria-label="Danh sách Xã/Phường/Đặc khu"
                    data-vn-ward-listbox
                    class="hidden absolute left-0 right-0 z-30 mt-1 max-h-64 overflow-y-auto rounded-[4px] border border-[#D0D7DE] bg-white shadow-lg"
                ></div>

                <div data-vn-ward-status class="hidden text-[12px] text-[#4A5568]" role="status" aria-live="polite"></div>

                @if ($wardError)
                    <p class="flex items-start gap-1.5 text-[12px] leading-[16px] text-[#B91C1C]" role="alert">
                        <x-icon name="error" size="14" class="mt-0.5 text-[#B91C1C]" />
                        <span>{{ $wardError }}</span>
                    </p>
                @endif
            </div>
        </div>

        <p class="text-[11.5px] text-[#4A5568]">
            Chuẩn hành chính 2 cấp Việt Nam 2026 (Tỉnh/TP &rarr; Xã/Phường/Đặc khu, không cần Quận/Huyện)@if ($datasetVersion) · Dữ liệu <span class="ew-mono">{{ $datasetVersion }}</span>@endif.
        </p>
    </div>
@else
    {{-- Graceful fallback when VN_ADDRESS_TWO_LEVEL_ENABLED=false --}}
    <div class="space-y-2" data-vn-address-fallback>
        <div class="grid grid-cols-1 gap-3.5 {{ $showDistrictFallback && $districtNameField ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }}">
            @if ($provinceNameField)
                <x-input
                    :id="$idPrefix . '-province-fallback'"
                    :name="$provinceNameField"
                    label="Tỉnh / Thành phố"
                    :value="$oldProvLabel"
                    :required="$required"
                />
            @endif
            @if ($showDistrictFallback && $districtNameField)
                <x-input
                    :id="$idPrefix . '-district-fallback'"
                    :name="$districtNameField"
                    label="Quận / Huyện (tùy chọn)"
                    :value="$oldDistrictLabel"
                    :required="false"
                />
            @endif
            @if ($wardNameField)
                <x-input
                    :id="$idPrefix . '-ward-fallback'"
                    :name="$wardNameField"
                    label="Phường / Xã / Đặc khu"
                    :value="$oldWardLabel"
                    :required="$required"
                />
            @endif
        </div>
    </div>
@endif
