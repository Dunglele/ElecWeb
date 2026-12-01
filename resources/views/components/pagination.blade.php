@props([
    'paginator' => null,
    'currentPage' => 1,
    'lastPage' => 1,
    'total' => 0,
    'perPage' => 25,
    'perPageOptions' => [25, 50, 100],
    'pageSizeParam' => 'page_size',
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

    $formAction = $baseUrl !== '' ? $baseUrl : ('/' . ltrim((string) request()->path(), '/'));

    // Collect safe preserved query params (excluding page & page_size / per_page) to keep filters & sort when changing page_size
    $preservedHidden = [];
    $rawQuery = request()->query();
    if (is_array($rawQuery)) {
        foreach ($rawQuery as $k => $v) {
            if (! is_string($k) || in_array($k, ['page', $pageSizeParam, 'per_page'], true)) {
                continue;
            }
            if (is_scalar($v) && trim((string) $v) !== '') {
                $preservedHidden[] = ['name' => $k, 'value' => (string) $v];
            } elseif (is_array($v)) {
                foreach ($v as $subK => $subV) {
                    if (! is_string($subK) && ! is_int($subK)) {
                        continue;
                    }
                    if (is_scalar($subV) && trim((string) $subV) !== '') {
                        $preservedHidden[] = ['name' => "{$k}[{$subK}]", 'value' => (string) $subV];
                    } elseif (is_array($subV)) {
                        foreach ($subV as $item) {
                            if (is_scalar($item) && trim((string) $item) !== '') {
                                $preservedHidden[] = ['name' => "{$k}[{$subK}][]", 'value' => (string) $item];
                            }
                        }
                    }
                }
            }
        }
    }

    $pageUrl = function (int $page) use ($isPaginator, $paginator, $formAction, $pp, $pageSizeParam) {
        if ($isPaginator) {
            return $paginator->url($page);
        }
        $sep = str_contains($formAction, '?') ? '&' : '?';
        return "{$formAction}{$sep}page={$page}&{$pageSizeParam}={$pp}";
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

        <form method="GET" action="{{ $formAction }}" class="inline-flex items-center gap-1.5">
            @foreach ($preservedHidden as $hidden)
                <input type="hidden" name="{{ $hidden['name'] }}" value="{{ $hidden['value'] }}">
            @endforeach
            <label class="inline-flex items-center gap-1.5">
                <span>{{ __('ui.table.per_page') }}</span>
                <select
                    name="{{ $pageSizeParam }}"
                    data-auto-submit
                    aria-label="{{ __('ui.table.per_page') }}"
                    class="h-[44px] md:h-[32px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-[13px] text-[#1A202C] ew-tabular"
                >
                    @foreach ($perPageOptions as $opt)
                        <option value="{{ $opt }}" @selected((int) $pp === (int) $opt)>{{ $opt }}</option>
                    @endforeach
                </select>
                <span>{{ __('ui.table.rows') }}</span>
            </label>
        </form>
    </div>

    <div class="flex flex-wrap items-center gap-1">
        @if ($curr > 1)
            <a
                href="{{ $pageUrl($curr - 1) }}"
                class="inline-flex h-[44px] md:h-[32px] min-w-[44px] md:min-w-[32px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 text-[#1A202C] hover:bg-[#EBF3FA]"
            >
                <x-icon name="chevron-left" size="15" />
                <span class="hidden sm:inline ml-1">{{ __('ui.table.prev') }}</span>
            </a>
        @else
            <span class="inline-flex h-[44px] md:h-[32px] min-w-[44px] md:min-w-[32px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white/60 px-2.5 text-[#8C959F] cursor-not-allowed">
                <x-icon name="chevron-left" size="15" />
                <span class="hidden sm:inline ml-1">{{ __('ui.table.prev') }}</span>
            </span>
        @endif

        @for ($p = $start; $p <= $end; $p++)
            @if ($p === $curr)
                <span
                    aria-current="page"
                    class="inline-flex h-[44px] md:h-[32px] min-w-[44px] md:min-w-[32px] items-center justify-center rounded-[4px] border border-[#004A85] bg-[#004A85] px-2 font-semibold text-white ew-tabular"
                >
                    {{ $p }}
                </span>
            @else
                <a
                    href="{{ $pageUrl($p) }}"
                    class="inline-flex h-[44px] md:h-[32px] min-w-[44px] md:min-w-[32px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white px-2 text-[#1A202C] hover:bg-[#EBF3FA] ew-tabular"
                >
                    {{ $p }}
                </a>
            @endif
        @endfor

        @if ($curr < $last)
            <a
                href="{{ $pageUrl($curr + 1) }}"
                class="inline-flex h-[44px] md:h-[32px] min-w-[44px] md:min-w-[32px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 text-[#1A202C] hover:bg-[#EBF3FA]"
            >
                <span class="hidden sm:inline mr-1">{{ __('ui.table.next') }}</span>
                <x-icon name="chevron-right" size="15" />
            </a>
        @else
            <span class="inline-flex h-[44px] md:h-[32px] min-w-[44px] md:min-w-[32px] items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-white/60 px-2.5 text-[#8C959F] cursor-not-allowed">
                <span class="hidden sm:inline mr-1">{{ __('ui.table.next') }}</span>
                <x-icon name="chevron-right" size="15" />
            </span>
        @endif
    </div>
</nav>
