@php
    $category = $category ?? null;
    $brands = $brands ?? collect();
    $attributeFilters = $attributeFilters ?? [];
    $activeFilters = $activeFilters ?? [];
    $normalizedFilters = is_array($filters ?? null) ? $filters : (is_array($activeFilters) && ! array_is_list($activeFilters) ? $activeFilters : []);

    // Safe scalar extractors so malformed array query params (?q[]=1, ?attrs[x][][]=1) NEVER throw Array-to-string 500
    $scalarFrom = static function ($value, string $default = ''): string {
        return is_scalar($value) ? trim((string) $value) : $default;
    };
    $scalarQuery = static function (string $key, string $default = '') use ($normalizedFilters, $scalarFrom): string {
        if (array_key_exists($key, $normalizedFilters)) {
            return $scalarFrom($normalizedFilters[$key], $default);
        }
        return $scalarFrom(request()->query($key, $default), $default);
    };
    $boolQuery = static function (string $key) use ($normalizedFilters): bool {
        $raw = array_key_exists($key, $normalizedFilters) ? $normalizedFilters[$key] : request()->query($key);
        if (is_bool($raw)) {
            return $raw;
        }
        return is_scalar($raw) && in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
    };

    $q = $scalarQuery('q', '');
    $selectedBrand = $scalarQuery('brand', isset($brand) && is_object($brand) ? (string) ($brand->slug ?? '') : '');
    $selectedCategory = $scalarQuery('category', $category ? (string) ($category->slug ?? '') : '');
    $onlyInStock = $boolQuery('stock');
    $onlyRohs = $boolQuery('rohs');
    $selectedPackaging = $scalarQuery('packaging', '');

    // Sortable attributes whitelist from $attributeFilters
    $sortableAttrs = [];
    foreach ($attributeFilters as $af) {
        $isSort = is_array($af) ? ($af['is_sortable'] ?? false) : ($af->is_sortable ?? false);
        $code = is_array($af) ? ($af['code'] ?? '') : ($af->code ?? '');
        $name = is_array($af) ? ($af['name'] ?? $code) : ($af->name ?? $code);
        if ($isSort && is_string($code) && $code !== '') {
            $sortableAttrs[$code] = (string) $name;
        }
    }

    $allowedSorts = array_merge(['newest', 'price_asc', 'price_desc', 'mpn'], array_keys($sortableAttrs));
    $rawSort = $scalarQuery('sort', 'newest');
    $selectedSort = in_array($rawSort, $allowedSorts, true) ? $rawSort : 'newest';

    $defaultPageSize = is_object($products ?? null) && method_exists($products, 'perPage') ? (int) $products->perPage() : 25;
    $rawPageSize = array_key_exists('page_size', $normalizedFilters) ? $normalizedFilters['page_size'] : request()->query('page_size', $defaultPageSize);
    $pageSize = (is_scalar($rawPageSize) && is_numeric($rawPageSize)) ? (int) $rawPageSize : $defaultPageSize;
    if (! in_array($pageSize, [25, 50, 100], true)) {
        $pageSize = 25;
    }

    // Nested-array-safe normalization for attrs[code][], min[code], max[code]
    $rawAttrs = array_key_exists('attrs', $normalizedFilters) ? $normalizedFilters['attrs'] : request()->query('attrs', []);
    $selectedAttrs = [];
    if (is_array($rawAttrs)) {
        foreach ($rawAttrs as $attrCode => $vals) {
            if (! is_string($attrCode) || $attrCode === '') {
                continue;
            }
            $list = is_array($vals) ? $vals : [$vals];
            $cleanVals = [];
            foreach ($list as $v) {
                if (is_scalar($v)) {
                    $sv = trim((string) $v);
                    if ($sv !== '') {
                        $cleanVals[] = $sv;
                    }
                }
            }
            if (count($cleanVals) > 0) {
                $selectedAttrs[$attrCode] = array_values(array_unique($cleanVals));
            }
        }
    }

    $rawMin = array_key_exists('min', $normalizedFilters) ? $normalizedFilters['min'] : request()->query('min', []);
    $selectedMin = [];
    if (is_array($rawMin)) {
        foreach ($rawMin as $attrCode => $v) {
            if (is_string($attrCode) && $attrCode !== '' && is_scalar($v) && trim((string) $v) !== '') {
                $selectedMin[$attrCode] = trim((string) $v);
            }
        }
    }

    $rawMax = array_key_exists('max', $normalizedFilters) ? $normalizedFilters['max'] : request()->query('max', []);
    $selectedMax = [];
    if (is_array($rawMax)) {
        foreach ($rawMax as $attrCode => $v) {
            if (is_string($attrCode) && $attrCode !== '' && is_scalar($v) && trim((string) $v) !== '') {
                $selectedMax[$attrCode] = trim((string) $v);
            }
        }
    }

    $categoryUrl = function ($cat, $parent = null): string {
        if ($parent && filled($parent->slug)) {
            return '/c/' . rawurlencode((string) $parent->slug) . '/' . rawurlencode((string) $cat->slug);
        }
        return '/c/' . rawurlencode((string) $cat->slug);
    };

    $productUrl = function ($product): string {
        $brandSlug = $product->brand->slug ?? 'generic';
        return '/p/' . rawurlencode((string) $brandSlug)
            . '/' . rawurlencode((string) $product->mpn)
            . '/' . rawurlencode((string) $product->elecweb_sku);
    };

    $resolveDatasheet = function ($product): ?string {
        $docs = $product->relationLoaded('documents') ? $product->documents : collect();
        $ds = $docs->first(fn ($d) => strtolower((string) ($d->doc_type ?? '')) === 'datasheet') ?? $docs->first();
        if (! $ds) {
            return null;
        }
        return filled($ds->external_url) ? $ds->external_url : (filled($ds->file_path) ? $ds->file_path : null);
    };

    $currentPath = '/' . ltrim((string) request()->path(), '/');
    $formAction = $category
        ? $categoryUrl($category, $category->relationLoaded('parent') ? $category->parent : null)
        : (str_starts_with($currentPath, '/brands/') ? $currentPath : '/search');

    // Preserve controller-provided $seo['canonical'] or $canonical (e.g. /brands/{slug}) without overwriting
    $resolvedCanonical = (is_array($seo ?? null) && ! empty($seo['canonical']) && is_string($seo['canonical']))
        ? $seo['canonical']
        : ((isset($canonical) && is_string($canonical) && $canonical !== '') ? $canonical : url($formAction));

    // Breadcrumb items
    $breadcrumbs = [['label' => 'Trang chủ', 'url' => '/']];
    if ($category) {
        if ($category->relationLoaded('parent') && $category->parent) {
            $breadcrumbs[] = ['label' => $category->parent->name, 'url' => $categoryUrl($category->parent)];
        }
        $breadcrumbs[] = ['label' => $category->name];
    } else {
        $breadcrumbs[] = ['label' => $q !== '' ? 'Tìm kiếm: ' . $q : 'Danh mục & Tìm kiếm linh kiện'];
    }

    // Build clean normalized base query array for safe chip/toggle URLs
    $cleanQueryParams = array_filter([
        'q' => $q !== '' ? $q : null,
        'brand' => $selectedBrand !== '' ? $selectedBrand : null,
        'category' => (! $category && $selectedCategory !== '') ? $selectedCategory : null,
        'stock' => $onlyInStock ? '1' : null,
        'rohs' => $onlyRohs ? '1' : null,
        'packaging' => $selectedPackaging !== '' ? $selectedPackaging : null,
        'sort' => $selectedSort !== 'newest' ? $selectedSort : null,
        'page_size' => $pageSize !== 25 ? (string) $pageSize : null,
        'attrs' => count($selectedAttrs) > 0 ? $selectedAttrs : null,
        'min' => count($selectedMin) > 0 ? $selectedMin : null,
        'max' => count($selectedMax) > 0 ? $selectedMax : null,
    ], static fn ($v) => $v !== null);

    $queryWithout = function (string $key, ?string $subKey = null, ?string $subValue = null) use ($formAction, $cleanQueryParams): string {
        $params = $cleanQueryParams;
        if ($subKey === null) {
            unset($params[$key]);
        } elseif ($subValue === null) {
            if (isset($params[$key]) && is_array($params[$key])) {
                unset($params[$key][$subKey]);
                if (count($params[$key]) === 0) {
                    unset($params[$key]);
                }
            }
        } else {
            if (isset($params[$key][$subKey]) && is_array($params[$key][$subKey])) {
                $params[$key][$subKey] = array_values(array_filter(
                    $params[$key][$subKey],
                    static fn ($v) => is_scalar($v) && (string) $v !== $subValue
                ));
                if (count($params[$key][$subKey]) === 0) {
                    unset($params[$key][$subKey]);
                }
                if (count($params[$key]) === 0) {
                    unset($params[$key]);
                }
            }
        }
        $qs = http_build_query($params);
        return $qs !== '' ? $formAction . '?' . $qs : $formAction;
    };

    $queryToggle = function (string $key, string $val) use ($formAction, $cleanQueryParams): string {
        $params = $cleanQueryParams;
        if (isset($params[$key]) && is_scalar($params[$key]) && (string) $params[$key] === $val) {
            unset($params[$key]);
        } else {
            $params[$key] = $val;
        }
        $qs = http_build_query($params);
        return $qs !== '' ? $formAction . '?' . $qs : $formAction;
    };

    // Normalize active filter chips if controller didn't pass pre-formatted chips
    $chips = [];
    if (is_array($activeFilters) && count($activeFilters) > 0 && isset($activeFilters[0]['label'])) {
        $chips = $activeFilters;
    } else {
        if ($q !== '') {
            $chips[] = ['label' => 'Từ khóa: ' . $q, 'remove_url' => $queryWithout('q')];
        }
        if ($selectedBrand !== '') {
            $bName = optional($brands->firstWhere('slug', $selectedBrand))->name ?? $selectedBrand;
            $chips[] = ['label' => 'Hãng: ' . $bName, 'remove_url' => $queryWithout('brand')];
        }
        if ($onlyInStock) {
            $chips[] = ['label' => 'Chỉ hiện còn hàng', 'remove_url' => $queryWithout('stock')];
        }
        if ($onlyRohs) {
            $chips[] = ['label' => 'Tuân thủ RoHS', 'remove_url' => $queryWithout('rohs')];
        }
        if ($selectedPackaging !== '') {
            $chips[] = ['label' => 'Đóng gói: ' . $selectedPackaging, 'remove_url' => $queryWithout('packaging')];
        }
        foreach ($selectedAttrs as $code => $vals) {
            foreach ($vals as $v) {
                $chips[] = ['label' => "{$code}: {$v}", 'remove_url' => $queryWithout('attrs', $code, $v)];
            }
        }
        foreach ($selectedMin as $code => $v) {
            $chips[] = ['label' => "{$code} >= {$v}", 'remove_url' => $queryWithout('min', $code)];
        }
        foreach ($selectedMax as $code => $v) {
            $chips[] = ['label' => "{$code} <= {$v}", 'remove_url' => $queryWithout('max', $code)];
        }
    }

    $totalResults = is_object($products ?? null) && method_exists($products, 'total')
        ? (int) $products->total()
        : (is_countable($products ?? []) ? count($products) : 0);

    $pageTitle = $category
        ? ($category->meta_title ?: $category->name . ' | ElecWeb HUIT')
        : ($q !== '' ? 'Tìm kiếm "' . $q . '" | ElecWeb HUIT' : 'Tra cứu Linh kiện | ElecWeb HUIT');

    $packagingOptions = ['Cut Tape', 'Tape & Reel', 'Tray', 'Tube', 'Bulk', 'Box'];
@endphp

@extends('layouts.storefront', [
    'title' => $pageTitle,
    'canonical' => $resolvedCanonical,
    'seo' => $seo ?? null,
    'jsonLd' => $jsonLd ?? null,
    'searchQuery' => $q,
])

@section('content')
<div class="ew-container py-4 lg:py-5 space-y-4">
    {{-- Breadcrumb & Header --}}
    <div class="space-y-2">
        <x-breadcrumb :items="$breadcrumbs" />

        <div class="flex flex-col gap-2 sm:flex-row sm:items-baseline sm:justify-between">
            <div>
                <h1 class="text-[#003366]">
                    {{ $category ? $category->name : ($q !== '' ? 'Kết quả tìm kiếm: "' . $q . '"' : 'Tra cứu & Lọc thông số Linh kiện') }}
                </h1>
                @if ($category && filled($category->description))
                    <p class="mt-0.5 text-[13.5px] text-[#4A5568]">{{ $category->description }}</p>
                @endif
            </div>
            <div class="ew-mono shrink-0 text-[13px] font-semibold text-[#004A85]">
                {{ number_format($totalResults) }} kết quả
            </div>
        </div>

        {{-- Child category pills when viewing a parent category --}}
        @if ($category && $category->relationLoaded('children') && $category->children->isNotEmpty())
            <div class="flex flex-wrap gap-1.5 pt-1">
                @foreach ($category->children as $child)
                    <a
                        href="{{ $categoryUrl($child, $category) }}"
                        class="inline-flex min-h-[36px] items-center rounded-[4px] border border-[#D0D7DE] bg-white px-3 text-[13px] font-medium text-[#004A85] hover:border-[#0070C0] hover:bg-[#EBF3FA]"
                    >
                        {{ $child->name }}
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Quick Toggles + Sort + Page Size Toolbar --}}
    <div class="flex flex-col gap-3 rounded-[6px] border border-[#D0D7DE] bg-white p-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap items-center gap-2">
            {{-- Mobile Filter Drawer Trigger (< 768px) --}}
            <button
                type="button"
                data-drawer-open="ew-catalog-filter-drawer"
                aria-controls="ew-catalog-filter-drawer"
                aria-expanded="false"
                class="inline-flex min-h-[44px] items-center gap-1.5 rounded-[4px] border border-[#004A85] bg-[#004A85] px-3 text-[13px] font-semibold text-white md:hidden"
            >
                <x-icon name="filter" size="15" />
                <span>{{ __('ui.actions.filter') }} @if (count($chips) > 0) ({{ count($chips) }}) @endif</span>
            </button>

            <a
                href="{{ $queryToggle('stock', '1') }}"
                class="inline-flex min-h-[44px] md:min-h-[36px] items-center gap-1.5 rounded-[4px] border px-2.5 text-[12.5px] font-semibold {{ $onlyInStock ? 'border-[#157347] bg-[#E8F5E9] text-[#157347]' : 'border-[#D0D7DE] bg-[#F4F6F9] text-[#1A202C] hover:bg-[#EBF3FA]' }}"
            >
                <span>Chỉ hiện còn hàng</span>
            </a>

            <a
                href="{{ $queryToggle('rohs', '1') }}"
                class="inline-flex min-h-[44px] md:min-h-[36px] items-center gap-1.5 rounded-[4px] border px-2.5 text-[12.5px] font-semibold {{ $onlyRohs ? 'border-[#0F766E] bg-[#CCFBF1] text-[#0F766E]' : 'border-[#D0D7DE] bg-[#F4F6F9] text-[#1A202C] hover:bg-[#EBF3FA]' }}"
            >
                <span>RoHS</span>
            </a>

            <a
                href="{{ $queryToggle('packaging', 'Cut Tape') }}"
                class="inline-flex min-h-[44px] md:min-h-[36px] items-center gap-1.5 rounded-[4px] border px-2.5 text-[12.5px] font-semibold {{ $selectedPackaging === 'Cut Tape' ? 'border-[#004A85] bg-[#EBF3FA] text-[#004A85]' : 'border-[#D0D7DE] bg-[#F4F6F9] text-[#1A202C] hover:bg-[#EBF3FA]' }}"
            >
                <span>Cut Tape</span>
            </a>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-[13px]">
            <label class="inline-flex min-h-[44px] md:min-h-[36px] items-center gap-1.5">
                <span class="text-[#4A5568]">Sắp xếp:</span>
                <select
                    name="sort"
                    form="ew-catalog-filter-form"
                    data-auto-submit
                    aria-label="Sắp xếp kết quả"
                    class="h-[44px] md:h-[36px] rounded-[4px] border border-[#D0D7DE] bg-white px-2.5 text-[13px] text-[#1A202C]"
                >
                    <option value="newest" @selected($selectedSort === 'newest')>Mới nhất</option>
                    <option value="price_asc" @selected($selectedSort === 'price_asc')>Giá tăng dần</option>
                    <option value="price_desc" @selected($selectedSort === 'price_desc')>Giá giảm dần</option>
                    <option value="mpn" @selected($selectedSort === 'mpn')>Mã MPN (A–Z)</option>
                    @foreach ($sortableAttrs as $code => $name)
                        <option value="{{ $code }}" @selected($selectedSort === $code)>Thông số: {{ $name }}</option>
                    @endforeach
                </select>
            </label>

            <label class="inline-flex min-h-[44px] md:min-h-[36px] items-center gap-1.5">
                <span class="text-[#4A5568]">Hiển thị:</span>
                <select
                    name="page_size"
                    form="ew-catalog-filter-form"
                    data-auto-submit
                    aria-label="Số dòng mỗi trang"
                    class="h-[44px] md:h-[36px] rounded-[4px] border border-[#D0D7DE] bg-white px-2 ew-mono text-[13px] text-[#1A202C]"
                >
                    @foreach ([25, 50, 100] as $sz)
                        <option value="{{ $sz }}" @selected($pageSize === $sz)>{{ $sz }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>

    {{-- Desktop/Tablet Parametric Filter Matrix (>= 768px) --}}
    <form id="ew-catalog-filter-form" method="GET" action="{{ $formAction }}" class="hidden md:block rounded-[6px] border border-[#D0D7DE] bg-[#F4F6F9] p-3.5 space-y-3">
        @if ($q !== '')
            <input type="hidden" name="q" value="{{ $q }}">
        @endif
        @if (! $category && $selectedCategory !== '')
            <input type="hidden" name="category" value="{{ $selectedCategory }}">
        @endif
        @if ($onlyInStock)
            <input type="hidden" name="stock" value="1">
        @endif
        @if ($onlyRohs)
            <input type="hidden" name="rohs" value="1">
        @endif

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4 xl:grid-cols-5">
            {{-- Brand Filter Box --}}
            <div data-filter-box class="flex flex-col rounded-[4px] border border-[#D0D7DE] bg-white">
                <div class="border-b border-[#D0D7DE] bg-[#F4F6F9] px-2.5 py-1.5 text-[12px] font-semibold text-[#1A202C]">
                    Nhà sản xuất
                </div>
                <div class="p-2 border-b border-[#D0D7DE]/60">
                    <input type="search" data-filter-search placeholder="Tìm hãng..." aria-label="Tìm hãng sản xuất" class="h-[28px] w-full rounded-[2px] border border-[#D0D7DE] px-2 text-[12px]">
                </div>
                <div class="max-h-[150px] overflow-y-auto p-1.5 space-y-0.5 text-[12.5px]">
                    <label data-filter-option="tất cả hãng" class="flex items-center gap-1.5 rounded-[2px] px-1.5 py-1 hover:bg-[#EBF3FA] cursor-pointer">
                        <input type="radio" name="brand" value="" @checked($selectedBrand === '') class="accent-[#004A85]">
                        <span>Tất cả hãng</span>
                    </label>
                    @foreach ($brands as $brand)
                        <label data-filter-option="{{ $brand->name }}" class="flex items-center justify-between gap-1.5 rounded-[2px] px-1.5 py-1 hover:bg-[#EBF3FA] cursor-pointer">
                            <span class="flex items-center gap-1.5 min-w-0">
                                <input type="radio" name="brand" value="{{ $brand->slug }}" @checked($selectedBrand === $brand->slug) class="accent-[#004A85]">
                                <span class="truncate">{{ $brand->name }}</span>
                            </span>
                            @if (isset($brand->products_count))
                                <span class="ew-mono text-[11px] text-[#4A5568]">({{ $brand->products_count }})</span>
                            @endif
                        </label>
                    @endforeach
                </div>
            </div>

            {{-- Packaging Filter Box --}}
            <div data-filter-box class="flex flex-col rounded-[4px] border border-[#D0D7DE] bg-white">
                <div class="border-b border-[#D0D7DE] bg-[#F4F6F9] px-2.5 py-1.5 text-[12px] font-semibold text-[#1A202C]">
                    Quy cách đóng gói
                </div>
                <div class="max-h-[192px] overflow-y-auto p-1.5 space-y-0.5 text-[12.5px]">
                    <label class="flex items-center gap-1.5 rounded-[2px] px-1.5 py-1 hover:bg-[#EBF3FA] cursor-pointer">
                        <input type="radio" name="packaging" value="" @checked($selectedPackaging === '') class="accent-[#004A85]">
                        <span>Tất cả</span>
                    </label>
                    @foreach ($packagingOptions as $pack)
                        <label class="flex items-center gap-1.5 rounded-[2px] px-1.5 py-1 hover:bg-[#EBF3FA] cursor-pointer">
                            <input type="radio" name="packaging" value="{{ $pack }}" @checked($selectedPackaging === $pack) class="accent-[#004A85]">
                            <span>{{ $pack }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            {{-- Dynamic Parametric Attribute Boxes --}}
            @foreach ($attributeFilters as $af)
                @php
                    $code = is_array($af) ? ($af['code'] ?? '') : ($af->code ?? '');
                    $name = is_array($af) ? ($af['name'] ?? $code) : ($af->name ?? $code);
                    $unit = is_array($af) ? ($af['unit'] ?? null) : ($af->unit ?? null);
                    $filterType = is_array($af) ? ($af['filter_type'] ?? 'multi_select') : ($af->filter_type ?? 'multi_select');
                    $options = is_array($af) ? ($af['options'] ?? []) : ($af->options ?? []);
                    $checkedVals = array_map('strval', (array) ($selectedAttrs[$code] ?? []));
                    $minVal = $selectedMin[$code] ?? '';
                    $maxVal = $selectedMax[$code] ?? '';
                @endphp
                @if ($code !== '')
                    <div data-filter-box class="flex flex-col rounded-[4px] border border-[#D0D7DE] bg-white">
                        <div class="border-b border-[#D0D7DE] bg-[#F4F6F9] px-2.5 py-1.5 text-[12px] font-semibold text-[#1A202C] truncate" title="{{ $name }}">
                            {{ $name }} @if ($unit) <span class="ew-mono text-[#4A5568]">({{ $unit }})</span> @endif
                        </div>

                        @if ($filterType === 'range')
                            <div class="p-2.5 space-y-2 text-[12px]">
                                <div>
                                    <label class="block text-[#4A5568] mb-0.5" for="ew-min-{{ $code }}">Từ (Min{{ $unit ? ' ' . $unit : '' }})</label>
                                    <input
                                        id="ew-min-{{ $code }}"
                                        type="number"
                                        step="any"
                                        name="min[{{ $code }}]"
                                        value="{{ $minVal }}"
                                        placeholder="Min"
                                        class="h-[32px] w-full rounded-[4px] border border-[#D0D7DE] px-2 ew-mono text-[12.5px]"
                                    >
                                </div>
                                <div>
                                    <label class="block text-[#4A5568] mb-0.5" for="ew-max-{{ $code }}">Đến (Max{{ $unit ? ' ' . $unit : '' }})</label>
                                    <input
                                        id="ew-max-{{ $code }}"
                                        type="number"
                                        step="any"
                                        name="max[{{ $code }}]"
                                        value="{{ $maxVal }}"
                                        placeholder="Max"
                                        class="h-[32px] w-full rounded-[4px] border border-[#D0D7DE] px-2 ew-mono text-[12.5px]"
                                    >
                                </div>
                            </div>
                        @else
                            <div class="p-2 border-b border-[#D0D7DE]/60">
                                <input type="search" data-filter-search placeholder="Lọc nhanh..." aria-label="Lọc nhanh {{ $name }}" class="h-[28px] w-full rounded-[2px] border border-[#D0D7DE] px-2 text-[12px]">
                            </div>
                            <div class="max-h-[150px] overflow-y-auto p-1.5 space-y-0.5 text-[12.5px]">
                                @forelse ($options as $opt)
                                    @php
                                        $oVal = is_array($opt) ? (string) ($opt['value'] ?? '') : (string) ($opt->value ?? $opt);
                                        $oLbl = is_array($opt) ? (string) ($opt['label'] ?? $oVal) : (string) ($opt->label ?? $oVal);
                                        $oCnt = is_array($opt) ? ($opt['count'] ?? null) : ($opt->count ?? null);
                                    @endphp
                                    <label data-filter-option="{{ $oLbl }}" class="flex items-center justify-between gap-1.5 rounded-[2px] px-1.5 py-1 hover:bg-[#EBF3FA] cursor-pointer">
                                        <span class="flex items-center gap-1.5 min-w-0">
                                            <input
                                                type="checkbox"
                                                name="attrs[{{ $code }}][]"
                                                value="{{ $oVal }}"
                                                @checked(in_array($oVal, $checkedVals, true))
                                                class="accent-[#004A85]"
                                            >
                                            <span class="truncate ew-mono">{{ $oLbl }}</span>
                                        </span>
                                        @if ($oCnt !== null)
                                            <span class="ew-mono text-[11px] text-[#4A5568]">({{ $oCnt }})</span>
                                        @endif
                                    </label>
                                @empty
                                    <div class="px-1.5 py-2 text-[12px] text-[#4A5568]">Không có giá trị lọc</div>
                                @endforelse
                            </div>
                        @endif
                    </div>
                @endif
            @endforeach
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#D0D7DE] pt-2.5">
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach ($chips as $chip)
                    <a
                        href="{{ $chip['remove_url'] ?? $formAction }}"
                        class="inline-flex items-center gap-1 rounded-[2px] border border-[#0070C0]/35 bg-[#EBF3FA] px-2 py-1 text-[12px] font-medium text-[#004A85] hover:bg-[#DCEBFA]"
                    >
                        <span>{{ $chip['label'] }}</span>
                        <span aria-hidden="true" class="font-bold">×</span>
                    </a>
                @endforeach
            </div>

            <div class="flex items-center gap-2">
                <x-button :href="$formAction" variant="outline" size="sm">{{ __('ui.actions.reset_filters') }}</x-button>
                <x-button type="submit" variant="primary" size="sm">
                    {{ __('ui.actions.apply_filters') }} ({{ number_format($totalResults) }})
                </x-button>
            </div>
        </div>
    </form>

    {{-- Mobile Active Filter Chips (< 768px) --}}
    @if (count($chips) > 0)
        <div class="flex flex-wrap items-center gap-1.5 md:hidden">
            @foreach ($chips as $chip)
                <a
                    href="{{ $chip['remove_url'] ?? $formAction }}"
                    class="inline-flex min-h-[34px] items-center gap-1.5 rounded-[4px] border border-[#0070C0]/35 bg-[#EBF3FA] px-2.5 py-1 text-[12px] font-medium text-[#004A85]"
                >
                    <span>{{ $chip['label'] }}</span>
                    <span aria-hidden="true" class="font-bold">×</span>
                </a>
            @endforeach
            <a href="{{ $formAction }}" class="inline-flex min-h-[34px] items-center px-2 text-[12px] font-semibold text-[#B91C1C] underline">
                Xóa tất cả
            </a>
        </div>
    @endif

    {{-- Product Results --}}
    @if ($totalResults === 0)
        <x-empty-state
            icon="search"
            title="Không tìm thấy linh kiện phù hợp"
            description="Không có mã linh kiện nào khớp đồng thời các tiêu chí tìm kiếm và bộ lọc hiện tại."
            hint="Gợi ý: thử bỏ bớt một số bộ lọc tham số hoặc tìm kiếm theo một phần mã MPN."
        >
            <x-button :href="$formAction" variant="primary" size="md">{{ __('ui.actions.reset_filters') }}</x-button>
            <x-button href="/search" variant="outline" size="md">Xem tất cả linh kiện</x-button>
        </x-empty-state>
    @else
        {{-- Mobile Compact Engineering Cards (< 768px) --}}
        <div class="space-y-3 md:hidden">
            @foreach ($products as $product)
                @php
                    $avail = (int) ($product->inventoryBalance->available ?? 0);
                    $tiers = $product->relationLoaded('priceTiers') ? $product->priceTiers : collect();
                    $unitPriceExcl = (float) ($tiers->first()->unit_price ?? $product->base_price ?? 0);
                    $specMap = [];
                    if ($product->relationLoaded('attributeValues')) {
                        foreach ($product->attributeValues->take(3) as $av) {
                            $aName = $av->attribute->name ?? $av->attribute->code ?? null;
                            if ($aName) {
                                $specMap[$aName] = trim((string) $av->value_text . ($av->display_unit ? ' ' . $av->display_unit : ''));
                            }
                        }
                    }
                @endphp
                <x-compact-product-card
                    :product-id="$product->id"
                    :mpn="$product->mpn"
                    :sku="$product->elecweb_sku"
                    :brand="$product->brand->name ?? '—'"
                    :description="$product->short_description ?: $product->name"
                    :stock="$avail"
                    :price-excl="$unitPriceExcl"
                    :vat-rate="(float) ($product->vat_rate ?? 0.1)"
                    :moq="(int) ($product->moq ?? 1)"
                    :multiple="(int) ($product->order_multiple ?? 1)"
                    :specs="$specMap"
                    :url="$productUrl($product)"
                    :image-url="$product->image_path"
                    :datasheet-url="$resolveDatasheet($product)"
                    :rohs="(bool) $product->rohs_compliant"
                    :show-compare="true"
                />
            @endforeach
        </div>

        {{-- Desktop/Tablet High-Density Parametric Table (>= 768px) --}}
        <div class="hidden md:block">
            <x-table :sticky-first-col="true" caption="Bảng kết quả linh kiện ElecWeb HUIT">
                <x-slot:head>
                    <tr>
                        <th class="min-w-[260px]">Linh kiện (MPN / SKU / Hãng)</th>
                        <th>Datasheet</th>
                        <th class="min-w-[210px]">Mô tả &amp; Thông số chính</th>
                        <th>Tồn kho</th>
                        <th class="min-w-[160px] text-right">Giá bậc thang</th>
                        <th class="min-w-[180px] text-right">Đặt mua nhanh</th>
                    </tr>
                </x-slot:head>

                @foreach ($products as $product)
                    @php
                        $pUrl = $productUrl($product);
                        $img = filled($product->image_path) ? $product->image_path : '/images/component-placeholder.svg';
                        $avail = (int) ($product->inventoryBalance->available ?? 0);
                        $sv = $avail > 50 ? 'in-stock' : ($avail > 0 ? 'warn' : 'out-of-stock');
                        $tiers = $product->relationLoaded('priceTiers') ? $product->priceTiers : collect();
                        $vatRate = (float) ($product->vat_rate ?? 0.1);
                        $moq = max(1, (int) ($product->moq ?? 1));
                        $multiple = max(1, (int) ($product->order_multiple ?? 1));
                        $defaultQty = (int) (ceil($moq / $multiple) * $multiple);
                        $dsUrl = $resolveDatasheet($product);
                    @endphp
                    <tr>
                        <td>
                            <div class="flex items-start gap-2">
                                <input
                                    type="checkbox"
                                    value="{{ $product->id }}"
                                    data-compare-checkbox
                                    aria-label="Chọn so sánh {{ $product->mpn }}"
                                    class="mt-1 h-4 w-4 shrink-0 rounded-[2px] border-[#8C959F] accent-[#004A85]"
                                >
                                <a href="{{ $pUrl }}" class="shrink-0 overflow-hidden rounded-[2px] border border-[#D0D7DE] bg-white">
                                    <img src="{{ $img }}" alt="{{ $product->mpn }}" width="44" height="44" loading="lazy" class="h-[44px] w-[44px] object-contain">
                                </a>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1">
                                        <a href="{{ $pUrl }}" class="ew-mono font-bold text-[#0070C0] hover:underline break-all">{{ $product->mpn }}</a>
                                        <button
                                            type="button"
                                            data-copy="{{ $product->mpn }}"
                                            data-copied-label="{{ __('ui.actions.copied') }}"
                                            aria-label="Sao chép {{ $product->mpn }}"
                                            class="inline-flex h-6 w-6 items-center justify-center rounded-[2px] text-[#4A5568] hover:bg-[#F4F6F9]"
                                        >
                                            <x-icon name="copy" size="13" />
                                        </button>
                                    </div>
                                    <div class="ew-mono text-[11.5px] text-[#4A5568]">{{ $product->elecweb_sku }}</div>
                                    <div class="text-[12px] font-medium text-[#1A202C]">{{ $product->brand->name ?? '—' }}</div>
                                </div>
                            </div>
                        </td>

                        <td class="whitespace-nowrap">
                            @if ($dsUrl)
                                <a href="{{ $dsUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 font-semibold text-[#B91C1C] hover:underline">
                                    <x-icon name="pdf" size="15" />
                                    <span>PDF</span>
                                </a>
                            @else
                                <span class="text-[12px] text-[#4A5568]">Chưa có</span>
                            @endif
                        </td>

                        <td>
                            <div class="text-[#1A202C] line-clamp-2">{{ $product->short_description ?: $product->name }}</div>
                            <div class="mt-1 flex flex-wrap gap-1">
                                @if ($product->rohs_compliant)
                                    <x-badge variant="rohs">RoHS</x-badge>
                                @endif
                                @if (filled($product->packaging_type))
                                    <x-badge variant="neutral">{{ $product->packaging_type }}</x-badge>
                                @endif
                                @if ($product->relationLoaded('attributeValues'))
                                    @foreach ($product->attributeValues->take(3) as $av)
                                        <span class="rounded-[2px] bg-[#F4F6F9] px-1.5 py-0.5 ew-mono text-[11px] text-[#4A5568]">
                                            {{ $av->attribute->name ?? '' }}: {{ $av->value_text }}
                                        </span>
                                    @endforeach
                                @endif
                            </div>
                        </td>

                        <td class="whitespace-nowrap">
                            <x-badge :variant="$sv">
                                {{ $avail > 0 ? number_format($avail) : 'Hết hàng' }}
                            </x-badge>
                            <div class="mt-0.5 ew-mono text-[11px] text-[#4A5568]">MOQ {{ $moq }}</div>
                        </td>

                        <td class="text-right whitespace-nowrap">
                            @if ($tiers->isNotEmpty())
                                <div class="space-y-0.5 text-[12px]">
                                    @foreach ($tiers->take(3) as $tier)
                                        <div class="flex items-center justify-end gap-2">
                                            <span class="ew-mono text-[#4A5568]">{{ number_format($tier->min_qty) }}+:</span>
                                            <x-price :amount-excl="(float) $tier->unit_price" :vat-rate="$vatRate" class="font-semibold text-[#1A202C]" />
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <x-price :amount-excl="(float) ($product->base_price ?? 0)" :vat-rate="$vatRate" class="font-semibold text-[#1A202C]" />
                            @endif
                        </td>

                        <td class="text-right whitespace-nowrap">
                            <form method="POST" action="/cart/items" data-submit-lock class="inline-flex items-center justify-end gap-1.5">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $product->id }}">
                                <input type="hidden" name="customer_reference" value="">
                                <input
                                    type="number"
                                    name="quantity"
                                    min="{{ $defaultQty }}"
                                    step="{{ $multiple }}"
                                    value="{{ $defaultQty }}"
                                    required
                                    aria-label="Số lượng {{ $product->mpn }}"
                                    class="h-[30px] w-[62px] rounded-[4px] border border-[#D0D7DE] bg-white px-1.5 text-right ew-mono text-[12.5px]"
                                >
                                <x-button type="submit" variant="cta" size="sm" :disabled="$avail <= 0">
                                    Mua
                                </x-button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </x-table>
        </div>

        {{-- Pagination --}}
        <x-pagination
            :paginator="$products"
            :per-page="$pageSize"
            :base-url="$formAction"
            class="rounded-[4px] border border-[#D0D7DE]"
        />
    @endif
</div>

{{-- Mobile Slide-Over Filter Drawer (< 768px) --}}
<x-drawer id="ew-catalog-filter-drawer" title="Bộ lọc thông số (Parametric)" side="right">
    <form id="ew-mobile-filter-form" method="GET" action="{{ $formAction }}" class="space-y-4">
        @if ($q !== '')
            <input type="hidden" name="q" value="{{ $q }}">
        @endif
        @if (! $category && $selectedCategory !== '')
            <input type="hidden" name="category" value="{{ $selectedCategory }}">
        @endif
        <input type="hidden" name="sort" value="{{ $selectedSort }}">
        <input type="hidden" name="page_size" value="{{ $pageSize }}">

        <div class="space-y-1">
            <div class="text-[13px] font-semibold text-[#1A202C]">Trạng thái</div>
            <x-checkbox name="stock" value="1" label="Chỉ hiện còn hàng" :checked="$onlyInStock" />
            <x-checkbox name="rohs" value="1" label="Tuân thủ RoHS" :checked="$onlyRohs" />
        </div>

        <x-select
            name="brand"
            label="Nhà sản xuất"
            placeholder="Tất cả nhà sản xuất"
            :options="$brands->pluck('name', 'slug')->all()"
            :selected="$selectedBrand"
        />

        <x-select
            name="packaging"
            label="Quy cách đóng gói"
            placeholder="Tất cả quy cách"
            :options="array_combine($packagingOptions, $packagingOptions)"
            :selected="$selectedPackaging"
        />

        @foreach ($attributeFilters as $af)
            @php
                $code = is_array($af) ? ($af['code'] ?? '') : ($af->code ?? '');
                $name = is_array($af) ? ($af['name'] ?? $code) : ($af->name ?? $code);
                $unit = is_array($af) ? ($af['unit'] ?? null) : ($af->unit ?? null);
                $filterType = is_array($af) ? ($af['filter_type'] ?? 'multi_select') : ($af->filter_type ?? 'multi_select');
                $options = is_array($af) ? ($af['options'] ?? []) : ($af->options ?? []);
                $checkedVals = array_map('strval', (array) ($selectedAttrs[$code] ?? []));
                $minVal = $selectedMin[$code] ?? '';
                $maxVal = $selectedMax[$code] ?? '';
            @endphp
            @if ($code !== '')
                <div class="border-t border-[#D0D7DE] pt-3 space-y-2">
                    <div class="text-[13px] font-semibold text-[#1A202C]">
                        {{ $name }} @if ($unit) <span class="ew-mono text-[#4A5568]">({{ $unit }})</span> @endif
                    </div>

                    @if ($filterType === 'range')
                        <div class="grid grid-cols-2 gap-2">
                            <input type="number" step="any" name="min[{{ $code }}]" value="{{ $minVal }}" placeholder="Min" aria-label="Min {{ $name }}" class="h-[40px] rounded-[4px] border border-[#D0D7DE] px-2.5 ew-mono text-[13px]">
                            <input type="number" step="any" name="max[{{ $code }}]" value="{{ $maxVal }}" placeholder="Max" aria-label="Max {{ $name }}" class="h-[40px] rounded-[4px] border border-[#D0D7DE] px-2.5 ew-mono text-[13px]">
                        </div>
                    @else
                        <div class="max-h-[160px] overflow-y-auto space-y-1">
                            @foreach ($options as $opt)
                                @php
                                    $oVal = is_array($opt) ? (string) ($opt['value'] ?? '') : (string) ($opt->value ?? $opt);
                                    $oLbl = is_array($opt) ? (string) ($opt['label'] ?? $oVal) : (string) ($opt->label ?? $oVal);
                                @endphp
                                <label class="flex min-h-[44px] items-center gap-2 text-[13px]">
                                    <input type="checkbox" name="attrs[{{ $code }}][]" value="{{ $oVal }}" @checked(in_array($oVal, $checkedVals, true)) class="h-4 w-4 accent-[#004A85]">
                                    <span class="ew-mono">{{ $oLbl }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        @endforeach
    </form>

    <x-slot:footer>
        <div class="flex gap-2">
            <x-button :href="$formAction" variant="outline" size="lg" full-width>{{ __('ui.actions.reset_filters') }}</x-button>
            <x-button type="submit" form="ew-mobile-filter-form" variant="primary" size="lg" full-width>{{ __('ui.actions.apply_filters') }}</x-button>
        </div>
    </x-slot:footer>
</x-drawer>

{{-- Floating Bottom Compare Tray (2..5 items -> GET /compare?ids[]=...) --}}
<div
    data-compare-tray
    data-compare-min="2"
    data-compare-max="5"
    class="hidden fixed bottom-3 left-1/2 z-40 w-[calc(100%-1.5rem)] max-w-xl -translate-x-1/2 rounded-[6px] border border-[#004A85] bg-[#003366] px-4 py-2.5 text-white shadow-[0_8px_24px_rgba(0,25,50,0.28)]"
>
    <form method="GET" action="/compare" class="flex flex-wrap items-center justify-between gap-2">
        <div data-compare-ids></div>
        <div class="text-[13px]">
            Đã chọn <strong data-compare-count class="ew-mono text-[#93C5FD]">0</strong>/5 linh kiện để so sánh <span class="text-white/75">(tối thiểu 2)</span>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" data-compare-clear class="min-h-[36px] px-2 text-[12.5px] text-white/80 hover:text-white underline cursor-pointer">
                Bỏ chọn
            </button>
            <x-button type="submit" variant="cta" size="sm" data-compare-submit :disabled="true">
                So sánh ngay
            </x-button>
        </div>
    </form>
</div>
@endsection
