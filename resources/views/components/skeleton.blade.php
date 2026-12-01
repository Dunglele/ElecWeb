@props([
    'variant' => 'table-row', // table-row | card | kpi | text | buy-box
    'count' => 3,
])

<div role="status" aria-busy="true" aria-label="Loading" {{ $attributes }}>
    @if ($variant === 'table-row')
        <div class="divide-y divide-[#D0D7DE] rounded-[4px] border border-[#D0D7DE] bg-white">
            @for ($i = 0; $i < $count; $i++)
                <div class="flex h-[56px] items-center gap-3 px-3">
                    <div class="ew-skeleton h-9 w-9 shrink-0"></div>
                    <div class="flex-1 space-y-1.5">
                        <div class="ew-skeleton h-3.5 w-36"></div>
                        <div class="ew-skeleton h-3 w-56 max-w-full"></div>
                    </div>
                    <div class="hidden sm:block ew-skeleton h-5 w-20"></div>
                    <div class="ew-skeleton h-7 w-24"></div>
                </div>
            @endfor
        </div>
    @elseif ($variant === 'kpi')
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @for ($i = 0; $i < $count; $i++)
                <div class="h-[92px] rounded-[6px] border border-[#D0D7DE] bg-white p-3.5 space-y-2.5">
                    <div class="ew-skeleton h-3 w-24"></div>
                    <div class="ew-skeleton h-6 w-28"></div>
                    <div class="ew-skeleton h-3 w-16"></div>
                </div>
            @endfor
        </div>
    @elseif ($variant === 'card')
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @for ($i = 0; $i < $count; $i++)
                <div class="h-[220px] rounded-[6px] border border-[#D0D7DE] bg-white p-3.5 space-y-3">
                    <div class="ew-skeleton h-24 w-full"></div>
                    <div class="ew-skeleton h-4 w-3/4"></div>
                    <div class="ew-skeleton h-3 w-full"></div>
                    <div class="ew-skeleton h-7 w-28"></div>
                </div>
            @endfor
        </div>
    @elseif ($variant === 'buy-box')
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
            <div class="ew-skeleton h-5 w-32"></div>
            <div class="ew-skeleton h-24 w-full"></div>
            <div class="ew-skeleton h-9 w-full"></div>
            <div class="ew-skeleton h-11 w-full"></div>
        </div>
    @else
        <div class="space-y-2">
            @for ($i = 0; $i < $count; $i++)
                <div class="ew-skeleton h-3.5 {{ $i === $count - 1 ? 'w-2/3' : 'w-full' }}"></div>
            @endfor
        </div>
    @endif
</div>
