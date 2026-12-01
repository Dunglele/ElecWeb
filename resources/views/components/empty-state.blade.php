@props([
    'icon' => 'cpu',
    'title' => 'Không có dữ liệu hiển thị',
    'description' => null,
    'hint' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-[6px] border border-dashed border-[#8C959F] bg-[#F4F6F9] px-6 py-10 text-center']) }}>
    <div class="mb-3 inline-flex h-12 w-12 items-center justify-center rounded-[6px] border border-[#D0D7DE] bg-white text-[#004A85]">
        <x-icon :name="$icon" size="24" />
    </div>

    <h3 class="text-[16px] font-semibold text-[#1A202C]">{{ $title }}</h3>

    @if ($description)
        <p class="mt-1.5 max-w-md text-[14px] text-[#4A5568]">{{ $description }}</p>
    @endif

    @if ($hint)
        <p class="mt-2 rounded-[4px] border border-[#D0D7DE] bg-white px-3 py-1.5 text-[12.5px] text-[#004A85]">
            {{ $hint }}
        </p>
    @endif

    @if (trim((string) $slot) !== '')
        <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
            {{ $slot }}
        </div>
    @endif
</div>
