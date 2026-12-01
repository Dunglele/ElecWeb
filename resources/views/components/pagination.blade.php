@props([
    'paginator' => null,
    'currentPage' => 1,
    'lastPage' => 1,
    'total' => 0,
    'perPage' => 25,
    'perPageOptions' => [25, 50, 100],
    'baseUrl' => '',
])

@php
    $isPaginator = is_object($paginator) && method_exists($paginator, 'currentPage');
    $curr = $isPaginator ? $paginator->currentPage() : max(1, (int) $currentPage);
    $last = $isPaginator ? $paginator->lastPage() : max(1, (int) $lastPage);
    $totalCount = $isPaginator ? $paginator->total() : (int) $total;
    $pp = $isPaginator ? $paginator->perPage() : (int) $perPage;
    $from = $totalCount > 0 ? (($curr - 1) * $pp + 1) : 0;
    $to = min($totalCount, $curr * $pp);

    $pageUrl = function (int $page) use ($isPaginator, $paginator, $baseUrl, $pp) {
        if ($isPaginator) {
            return $paginator->url($page);
        }
        $sep = str_contains($baseUrl, '?') ? '&' : '?';
        return ($baseUrl ?: '#') . ($baseUrl ? "{$sep}page={$page}&per_page={$pp}" : '');
    };

    $start = max(1, $curr - 2);
    $end = min($last, $curr + 2);
@endphp

<nav
    aria-label="{{ __('ui.a11y.pagination') }}"
    {{ $attributes->merge(['class' => 'flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-t border-[#D0D7DE] bg-[#F4F6F9] px-3 py-2.5 text-[13px] text-[#4A5568]']) }}
>
    <div class="flex flex-wrap items-center gap-3">
        <span class="ew-tabular">
            {{ __('ui.table.showing') }}
            <strong class="font-semibold text-[#1A202C]">{{ $from }}–{{ $to }}</strong>
            {{ __('ui.table.of') }}
            <strong class="font-semibold text-[#1A202C]">{{ number_format($totalCount) }}</strong>
            {{ __('ui.table.results') }}
        </span>

        <label class="inline-flex items-center gap-1.5">
            <span>{{ __('ui.table.per_page') }}</span>
            <select
                name="per_page"
                aria-label="{{ __('ui.table.per_page') }}"
                class="h-[30px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-[13px] text-[#1A202C] ew-tabular"
            >
                @foreach ($perPageOptions as $opt)
                    <option value="{{ $opt }}" @selected((int) $pp === (int) $opt)>{{ $opt }}</option>
                @endforeach
            </select>
            <span>{{ __('ui.table.rows') }}</span>
        </label>
    </div>

    <div class="flex items-center gap-1">
        @if ($curr > 1)
            <a
                href="{{ $pageUrl($curr - 1) }}"
                class="inline-flex h-[32px] min-w-[32px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 text-[#1A202C] hover:bg-[#EBF3FA]"
            >
                <x-icon name="chevron-left" size="15" />
                <span class="hidden sm:inline ml-1">{{ __('ui.table.prev') }}</span>
            </a>
        @else
            <span class="inline-flex h-[32px] min-w-[32px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white/60 px-2.5 text-[#8C959F] cursor-not-allowed">
                <x-icon name="chevron-left" size="15" />
                <span class="hidden sm:inline ml-1">{{ __('ui.table.prev') }}</span>
            </span>
        @endif

        @for ($p = $start; $p <= $end; $p++)
            @if ($p === $curr)
                <span
                    aria-current="page"
                    class="inline-flex h-[32px] min-w-[32px] items-center justify-center rounded-[4px] border border-[#004A85] bg-[#004A85] px-2 font-semibold text-white ew-tabular"
                >
                    {{ $p }}
                </span>
            @else
                <a
                    href="{{ $pageUrl($p) }}"
                    class="inline-flex h-[32px] min-w-[32px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-[#1A202C] hover:bg-[#EBF3FA] ew-tabular"
                >
                    {{ $p }}
                </a>
            @endif
        @endfor

        @if ($curr < $last)
            <a
                href="{{ $pageUrl($curr + 1) }}"
                class="inline-flex h-[32px] min-w-[32px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 text-[#1A202C] hover:bg-[#EBF3FA]"
            >
                <span class="hidden sm:inline mr-1">{{ __('ui.table.next') }}</span>
                <x-icon name="chevron-right" size="15" />
            </a>
        @else
            <span class="inline-flex h-[32px] min-w-[32px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white/60 px-2.5 text-[#8C959F] cursor-not-allowed">
                <span class="hidden sm:inline mr-1">{{ __('ui.table.next') }}</span>
                <x-icon name="chevron-right" size="15" />
            </span>
        @endif
    </div>
</nav>
