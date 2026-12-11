<?php

namespace App\Services\Catalog;

use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryAttribute;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductPriceTier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as ConcreteLengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

class CatalogQueryService
{
    /** @var list<int> */
    public const ALLOWED_PAGE_SIZES = [25, 50, 100];

    /**
     * Map normalized packaging DB enum => accepted query aliases (case-insensitive).
     *
     * @var array<string, list<string>>
     */
    private const PACKAGING_ALIASES = [
        'cut_tape' => ['cut_tape', 'cut tape', 'cut tape (ct)', 'ct'],
        'tape_reel' => ['tape_reel', 'tape & reel', 'tape and reel', 'tape & reel (tr)', 'tr'],
        'tray' => ['tray'],
        'tube' => ['tube'],
        'bulk' => ['bulk'],
        'box' => ['box'],
    ];

    /**
     * Human-readable labels for packaging types (matches UI options).
     *
     * @var array<string, string>
     */
    private const PACKAGING_LABELS = [
        'cut_tape' => 'Cut Tape',
        'tape_reel' => 'Tape & Reel',
        'tray' => 'Tray',
        'tube' => 'Tube',
        'bulk' => 'Bulk',
        'box' => 'Box',
    ];

    public function __construct(
        private readonly CategoryTreeService $categoryTree,
        private readonly ?EngineeringUnitNormalizer $unitNormalizer = null,
    ) {}

    /**
     * Execute full catalog search / category parametric filtering with cross-filtered facets and active chips.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *   products: LengthAwarePaginator,
     *   category: ?Category,
     *   brands: Collection<int, Brand>,
     *   attributeFilters: list<array<string, mixed>>,
     *   activeFilters: list<array{label: string, remove_url: string}>,
     *   appliedSort: string,
     *   pageSize: int
     * }
     */
    public function search(
        array $input,
        ?Category $routeCategory = null,
        ?Brand $routeBrand = null,
        ?string $basePath = null
    ): array {
        $attributesByCode = Attribute::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->keyBy('code');

        $activeBrands = Brand::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $brandsBySlug = $activeBrands->keyBy('slug');

        // Resolve category scope (route category takes precedence over query ?category=)
        $resolvedCategory = $routeCategory;
        $queryCategorySlug = $this->cleanString($input['category'] ?? null);
        if ($resolvedCategory === null && $queryCategorySlug !== '') {
            $resolvedCategory = Category::query()
                ->where('slug', $queryCategorySlug)
                ->where('is_active', true)
                ->with(['parent', 'children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
                ->first();
        }

        $descendantIds = $resolvedCategory !== null
            ? $this->categoryTree->descendantIds($resolvedCategory)
            : null;

        // Parse & whitelist filter inputs
        $q = $this->cleanString($input['q'] ?? null, 120);
        $onlyInStock = $this->isTruthy($input['stock'] ?? $input['in_stock'] ?? null);
        $onlyRohs = $this->isTruthy($input['rohs'] ?? null);
        $onlyNew = $this->isTruthy($input['is_new'] ?? $input['new'] ?? null);
        $packaging = $this->normalizePackaging($input['packaging'] ?? null);

        $selectedBrandSlugs = [];
        if ($routeBrand !== null) {
            $selectedBrandSlugs = [(string) $routeBrand->slug];
        } else {
            $rawBrands = $input['brand'] ?? null;
            $candidates = is_array($rawBrands) ? $rawBrands : (is_scalar($rawBrands) ? [(string) $rawBrands] : []);
            foreach ($candidates as $candidate) {
                $slug = $this->cleanString($candidate, 180);
                if ($slug !== '' && $brandsBySlug->has($slug)) {
                    $selectedBrandSlugs[] = $slug;
                }
            }
            $selectedBrandSlugs = array_values(array_unique($selectedBrandSlugs));
        }

        $selectedBrandIds = array_values(array_filter(array_map(
            static fn (string $slug): ?int => $brandsBySlug->get($slug)?->id,
            $selectedBrandSlugs
        )));

        // Parse attrs[code][] against DB attribute whitelist
        $selectedAttrs = [];
        if (isset($input['attrs']) && is_array($input['attrs'])) {
            foreach ($input['attrs'] as $code => $rawValues) {
                $codeKey = is_string($code) ? trim($code) : '';
                if ($codeKey === '' || ! $attributesByCode->has($codeKey)) {
                    continue;
                }
                $vals = is_array($rawValues) ? $rawValues : (is_scalar($rawValues) ? [(string) $rawValues] : []);
                $cleanVals = [];
                foreach ($vals as $v) {
                    if (! is_scalar($v)) {
                        continue;
                    }
                    $trimmed = trim((string) $v);
                    if ($trimmed !== '' && mb_strlen($trimmed) <= 200) {
                        $cleanVals[] = $trimmed;
                    }
                }
                $cleanVals = array_slice(array_values(array_unique($cleanVals)), 0, 50);
                if ($cleanVals !== []) {
                    $selectedAttrs[$codeKey] = $cleanVals;
                }
            }
        }

        // Parse numeric min[code] / max[code] against numeric DB attributes
        $selectedMin = $this->parseNumericBounds($input['min'] ?? null, $attributesByCode);
        $selectedMax = $this->parseNumericBounds($input['max'] ?? null, $attributesByCode);

        $filterState = [
            'descendantIds' => $descendantIds,
            'q' => $q,
            'brandIds' => $selectedBrandIds,
            'onlyInStock' => $onlyInStock,
            'onlyRohs' => $onlyRohs,
            'onlyNew' => $onlyNew,
            'packaging' => $packaging,
            'selectedAttrs' => $selectedAttrs,
            'selectedMin' => $selectedMin,
            'selectedMax' => $selectedMax,
        ];

        // Brand facet counts: apply ALL active filters EXCEPT 'brand' so (N) excludes filtered-out SKUs
        $brandFacetQuery = $this->buildFilteredQuery($filterState, $attributesByCode, excludeFacet: 'brand');
        $brandCounts = [];
        foreach ($brandFacetQuery->get(['brand_id']) as $row) {
            $bid = (int) $row->brand_id;
            $brandCounts[$bid] = ($brandCounts[$bid] ?? 0) + 1;
        }

        $brandsWithCounts = $activeBrands->map(function (Brand $brand) use ($brandCounts): Brand {
            $cloned = clone $brand;
            $cloned->setAttribute('products_count', $brandCounts[(int) $brand->id] ?? 0);

            return $cloned;
        });

        // Main filtered query (ALL active filters applied)
        $query = $this->buildFilteredQuery($filterState, $attributesByCode);

        // Whitelist page_size / per_page to 25 / 50 / 100
        $pageSize = $this->resolvePageSize($input['page_size'] ?? $input['per_page'] ?? null);

        // Apply strict whitelisted sorting & paginate (handles MongoDB native sorts + cross-collection sorts)
        [$appliedSort, $products] = $this->applySortAndPaginate(
            $query,
            $this->cleanString($input['sort'] ?? null, 80),
            $attributesByCode,
            $pageSize
        );

        // Build parametric attribute filter boxes + cross-filtered option counts (no N+1)
        $attributeFilters = $this->buildAttributeFilters(
            $filterState,
            $descendantIds,
            $attributesByCode
        );

        // Build active filter chips with remove URLs
        $resolvedBasePath = $basePath
            ?? ($routeCategory !== null
                ? CatalogUrl::categoryPath($routeCategory, $routeCategory->relationLoaded('parent') ? $routeCategory->parent : null)
                : ($routeBrand !== null ? CatalogUrl::brandPath($routeBrand) : '/search'));

        $activeFilters = $this->buildActiveFilterChips(
            $resolvedBasePath,
            $input,
            $q,
            $routeCategory,
            $resolvedCategory,
            $routeBrand,
            $selectedBrandSlugs,
            $brandsBySlug,
            $onlyInStock,
            $onlyRohs,
            $onlyNew,
            $packaging,
            $selectedAttrs,
            $selectedMin,
            $selectedMax,
            $attributesByCode
        );

        return [
            'products' => $products,
            'category' => $routeCategory ?? $resolvedCategory,
            'brands' => $brandsWithCounts,
            'attributeFilters' => $attributeFilters,
            'activeFilters' => $activeFilters,
            'appliedSort' => $appliedSort,
            'pageSize' => $pageSize,
        ];
    }

    /**
     * Authoritative active storefront product scope: active product, non-draft lifecycle, active brand.
     */
    public function baseActiveProductQuery(): Builder
    {
        return Product::query()
            ->where('is_active', true)
            ->where('lifecycle_status', '!=', 'draft')
            ->whereHas('brand', static function (Builder $b): void {
                $b->where('is_active', true);
            });
    }

    public function applyKeywordFilter(Builder $query, string $keyword): void
    {
        $escaped = self::escapeLike($keyword);
        $like = "%{$escaped}%";
        $normalized = Product::normalizeMpn($keyword);
        $normalizedLike = $normalized !== '' ? '%'.self::escapeLike($normalized).'%' : null;

        $matchingBrandIds = Brand::query()
            ->where('is_active', true)
            ->where('name', 'like', $like)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $query->where(function (Builder $w) use ($like, $normalizedLike, $matchingBrandIds): void {
            if ($normalizedLike !== null) {
                $w->where('mpn_normalized', 'like', $normalizedLike)
                    ->orWhere('mpn', 'like', $like);
            } else {
                $w->where('mpn', 'like', $like);
            }

            $w->orWhere('elecweb_sku', 'like', $like)
                ->orWhere('name', 'like', $like)
                ->orWhere('short_description', 'like', $like);

            if ($matchingBrandIds !== []) {
                $w->orWhereIn('brand_id', $matchingBrandIds);
            }
        });
    }

    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    public function normalizePackaging(mixed $raw): ?string
    {
        $clean = strtolower($this->cleanString($raw, 64));
        if ($clean === '') {
            return null;
        }

        foreach (self::PACKAGING_ALIASES as $canonical => $aliases) {
            if (in_array($clean, $aliases, true)) {
                return $canonical;
            }
        }

        return null;
    }

    public function resolvePageSize(mixed $raw): int
    {
        $size = is_numeric($raw) ? (int) $raw : 25;

        return in_array($size, self::ALLOWED_PAGE_SIZES, true) ? $size : 25;
    }

    /**
     * Build a filtered product query, optionally excluding one facet (`brand` or `attr:{code}`)
     * for disjunctive facet count computation.
     *
     * @param  array<string, mixed>  $state
     * @param  Collection<string, Attribute>  $attributesByCode
     */
    private function buildFilteredQuery(
        array $state,
        Collection $attributesByCode,
        ?string $excludeFacet = null
    ): Builder {
        $query = $this->baseActiveProductQuery();

        if ($state['descendantIds'] !== null) {
            $query->whereIn('category_id', $state['descendantIds']);
        }

        if ($state['q'] !== '') {
            $this->applyKeywordFilter($query, $state['q']);
        }

        if ($excludeFacet !== 'brand' && $state['brandIds'] !== []) {
            $query->whereIn('brand_id', $state['brandIds']);
        }

        if ($state['onlyInStock']) {
            $inStockProductIds = InventoryBalance::query()
                ->where('on_hand', '>', 0)
                ->whereRaw([
                    '$expr' => [
                        '$gt' => ['$on_hand', '$reserved'],
                    ],
                ])
                ->pluck('product_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $query->whereIn('id', $inStockProductIds);
        }

        if ($state['onlyRohs']) {
            $query->where('rohs_compliant', true);
        }

        if ($state['onlyNew']) {
            $query->where('is_new', true);
        }

        if ($state['packaging'] !== null) {
            $query->where('packaging_type', $state['packaging']);
        }

        foreach ($state['selectedAttrs'] as $code => $values) {
            if ($excludeFacet === 'attr:'.$code) {
                continue;
            }
            /** @var Attribute $attr */
            $attr = $attributesByCode->get($code);
            $query->whereHas('attributeValues', function (Builder $av) use ($attr, $values): void {
                $av->where('attribute_id', $attr->id)
                    ->whereIn('value_text', $values);
            });
        }

        $numericCodes = array_values(array_unique(array_merge(
            array_keys($state['selectedMin']),
            array_keys($state['selectedMax'])
        )));
        foreach ($numericCodes as $code) {
            /** @var Attribute $attr */
            $attr = $attributesByCode->get($code);
            $minVal = $state['selectedMin'][$code] ?? null;
            $maxVal = $state['selectedMax'][$code] ?? null;

            $query->whereHas('attributeValues', function (Builder $av) use ($attr, $minVal, $maxVal): void {
                $av->where('attribute_id', $attr->id)
                    ->whereNotNull('value_numeric');

                if ($minVal !== null) {
                    $minFloat = (float) $minVal;
                    $av->where(function (Builder $range) use ($minFloat): void {
                        $range->where('value_numeric', '>=', $minFloat)
                            ->orWhere(function (Builder $upper) use ($minFloat): void {
                                $upper->whereNotNull('value_numeric_max')
                                    ->where('value_numeric_max', '>=', $minFloat);
                            });
                    });
                }

                if ($maxVal !== null) {
                    $maxFloat = (float) $maxVal;
                    $av->where('value_numeric', '<=', $maxFloat);
                }
            });
        }

        return $query;
    }

    /**
     * @param  Collection<string, Attribute>  $attributesByCode
     * @return array{0: string, 1: LengthAwarePaginator}
     */
    private function applySortAndPaginate(
        Builder $query,
        string $rawSort,
        Collection $attributesByCode,
        int $pageSize
    ): array {
        $eagerLoads = [
            'brand',
            'category.parent',
            'inventoryBalance',
            'priceTiers',
            'documents',
            'attributeValues.attribute',
        ];

        if ($rawSort === '' || $rawSort === 'newest') {
            $paginator = (clone $query)
                ->orderByDesc('is_new')
                ->orderByDesc('id')
                ->with($eagerLoads)
                ->paginate($pageSize)
                ->withQueryString();

            return ['newest', $paginator];
        }

        if ($rawSort === 'mpn') {
            $paginator = (clone $query)
                ->orderBy('mpn', 'asc')
                ->orderBy('id', 'asc')
                ->with($eagerLoads)
                ->paginate($pageSize)
                ->withQueryString();

            return ['mpn', $paginator];
        }

        if ($rawSort === 'price_asc' || $rawSort === 'price_desc') {
            $rows = (clone $query)->get(['id', 'moq', 'base_price']);
            $productIds = $rows->pluck('id')->map(static fn ($id): int => (int) $id)->all();

            $tiersByProduct = $productIds !== []
                ? ProductPriceTier::query()
                    ->whereIn('product_id', $productIds)
                    ->orderByDesc('min_qty')
                    ->get(['product_id', 'min_qty', 'unit_price'])
                    ->groupBy('product_id')
                : collect();

            $effectivePrices = [];
            foreach ($rows as $row) {
                $pid = (int) $row->id;
                $moq = max(1, (int) ($row->moq ?? 1));
                $price = (float) $row->base_price;

                foreach ($tiersByProduct->get($pid, collect()) as $tier) {
                    if ((int) $tier->min_qty <= $moq) {
                        $price = (float) $tier->unit_price;
                        break;
                    }
                }
                $effectivePrices[$pid] = $price;
            }

            $desc = $rawSort === 'price_desc';
            usort($productIds, static function (int $a, int $b) use ($effectivePrices, $desc): int {
                $cmp = $effectivePrices[$a] <=> $effectivePrices[$b];
                if ($cmp !== 0) {
                    return $desc ? -$cmp : $cmp;
                }

                return $a <=> $b;
            });

            return [$rawSort, $this->paginateOrderedIds($productIds, $pageSize, $eagerLoads)];
        }

        // Dynamic sortable numeric attribute: `{code}`, `{code}_asc`, `{code}_desc`
        $direction = 'asc';
        $attrCode = $rawSort;
        if (str_ends_with($rawSort, '_desc')) {
            $direction = 'desc';
            $attrCode = substr($rawSort, 0, -5);
        } elseif (str_ends_with($rawSort, '_asc')) {
            $direction = 'asc';
            $attrCode = substr($rawSort, 0, -4);
        }

        /** @var ?Attribute $sortAttr */
        $sortAttr = $attributesByCode->get($attrCode);
        if (
            $sortAttr !== null
            && $sortAttr->is_sortable
            && in_array($sortAttr->data_type, ['numeric', 'range'], true)
        ) {
            $attributeId = (int) $sortAttr->id;
            $productIds = (clone $query)->pluck('id')->map(static fn ($id): int => (int) $id)->all();

            $numericByProduct = [];
            if ($productIds !== []) {
                $attrRows = ProductAttributeValue::query()
                    ->where('attribute_id', $attributeId)
                    ->whereIn('product_id', $productIds)
                    ->whereNotNull('value_numeric')
                    ->get(['product_id', 'value_numeric']);

                foreach ($attrRows as $attrRow) {
                    $pid = (int) $attrRow->product_id;
                    if (! array_key_exists($pid, $numericByProduct)) {
                        $numericByProduct[$pid] = (float) $attrRow->value_numeric;
                    }
                }
            }

            $desc = $direction === 'desc';
            usort($productIds, static function (int $a, int $b) use ($numericByProduct, $desc): int {
                $hasA = array_key_exists($a, $numericByProduct);
                $hasB = array_key_exists($b, $numericByProduct);

                if ($hasA !== $hasB) {
                    return $hasA ? -1 : 1;
                }

                if ($hasA) {
                    $cmp = $numericByProduct[$a] <=> $numericByProduct[$b];
                    if ($cmp !== 0) {
                        return $desc ? -$cmp : $cmp;
                    }
                }

                return $a <=> $b;
            });

            return [$rawSort, $this->paginateOrderedIds($productIds, $pageSize, $eagerLoads)];
        }

        // Fallback safely for any unrecognized sort token
        $paginator = (clone $query)
            ->orderByDesc('is_new')
            ->orderByDesc('id')
            ->with($eagerLoads)
            ->paginate($pageSize)
            ->withQueryString();

        return ['newest', $paginator];
    }

    /**
     * @param  list<int>  $orderedIds
     * @param  list<string>  $eagerLoads
     */
    private function paginateOrderedIds(array $orderedIds, int $pageSize, array $eagerLoads): LengthAwarePaginator
    {
        $total = count($orderedIds);
        $currentPage = max(1, (int) Paginator::resolveCurrentPage('page'));
        $pageIds = array_slice($orderedIds, ($currentPage - 1) * $pageSize, $pageSize);

        $items = collect();
        if ($pageIds !== []) {
            $loaded = Product::query()
                ->whereIn('id', $pageIds)
                ->with($eagerLoads)
                ->get()
                ->keyBy('id');

            foreach ($pageIds as $pid) {
                if ($loaded->has($pid)) {
                    $items->push($loaded->get($pid));
                }
            }
        }

        $paginator = new ConcreteLengthAwarePaginator(
            $items,
            $total,
            $pageSize,
            $currentPage,
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );

        return $paginator->withQueryString();
    }

    /**
     * Compute parametric facet boxes and disjunctive option counts without N+1 queries.
     *
     * @param  array<string, mixed>  $filterState
     * @param  list<int>|null  $descendantIds
     * @param  Collection<string, Attribute>  $attributesByCode
     * @return list<array<string, mixed>>
     */
    private function buildAttributeFilters(
        array $filterState,
        ?array $descendantIds,
        Collection $attributesByCode
    ): array {
        if ($descendantIds !== null && $descendantIds !== []) {
            $catAttrRows = CategoryAttribute::query()
                ->whereIn('category_id', $descendantIds)
                ->where('is_filterable', true)
                ->get(['attribute_id', 'display_order']);

            $minOrderByAttr = [];
            foreach ($catAttrRows as $row) {
                $aid = (int) $row->attribute_id;
                $ord = (int) $row->display_order;
                if (! isset($minOrderByAttr[$aid]) || $ord < $minOrderByAttr[$aid]) {
                    $minOrderByAttr[$aid] = $ord;
                }
            }
            asort($minOrderByAttr);
            $orderedIds = array_keys($minOrderByAttr);

            $attributesById = $attributesByCode->keyBy('id');
            $candidateAttributes = [];
            foreach ($orderedIds as $attrId) {
                $attr = $attributesById->get($attrId);
                if ($attr !== null) {
                    $candidateAttributes[] = $attr;
                }
            }
        } else {
            $candidateAttributes = $attributesByCode->values()->all();
        }

        if ($candidateAttributes === []) {
            return [];
        }

        $selectedAttrCodes = array_keys($filterState['selectedAttrs']);
        $unselectedMultiIds = [];
        $selectedMultiAttrs = [];

        foreach ($candidateAttributes as $attr) {
            if ($attr->filter_type === 'range') {
                continue;
            }
            if (in_array((string) $attr->code, $selectedAttrCodes, true)) {
                $selectedMultiAttrs[] = $attr;
            } else {
                $unselectedMultiIds[] = (int) $attr->id;
            }
        }

        $optionsByAttrId = [];

        // 1. Batch-count all unselected multi-select attributes in ONE query against full filtered scope
        if ($unselectedMultiIds !== []) {
            $fullProductIds = $this->buildFilteredQuery($filterState, $attributesByCode)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($fullProductIds !== []) {
                $rows = ProductAttributeValue::query()
                    ->whereIn('attribute_id', $unselectedMultiIds)
                    ->whereIn('product_id', $fullProductIds)
                    ->get(['attribute_id', 'value_text', 'product_id']);

                $distinctByAttrAndVal = [];
                foreach ($rows as $row) {
                    $aid = (int) $row->attribute_id;
                    $val = (string) $row->value_text;
                    $distinctByAttrAndVal[$aid][$val][(int) $row->product_id] = true;
                }

                foreach ($distinctByAttrAndVal as $aid => $valMap) {
                    $opts = [];
                    foreach ($valMap as $val => $pids) {
                        $opts[] = [
                            'value' => $val,
                            'label' => $val,
                            'count' => count($pids),
                        ];
                    }
                    usort($opts, static fn (array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcmp($a['value'], $b['value']));
                    $optionsByAttrId[$aid] = $opts;
                }
            }
        }

        // 2. For each actively filtered multi-select attribute, apply ALL other filters EXCEPT itself (disjunctive count)
        foreach ($selectedMultiAttrs as $attr) {
            $disjunctiveProductIds = $this->buildFilteredQuery(
                $filterState,
                $attributesByCode,
                excludeFacet: 'attr:'.$attr->code
            )
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($disjunctiveProductIds === []) {
                continue;
            }

            $rows = ProductAttributeValue::query()
                ->where('attribute_id', (int) $attr->id)
                ->whereIn('product_id', $disjunctiveProductIds)
                ->get(['value_text', 'product_id']);

            $distinctByVal = [];
            foreach ($rows as $row) {
                $val = (string) $row->value_text;
                $distinctByVal[$val][(int) $row->product_id] = true;
            }

            $opts = [];
            foreach ($distinctByVal as $val => $pids) {
                $opts[] = [
                    'value' => $val,
                    'label' => $val,
                    'count' => count($pids),
                ];
            }
            usort($opts, static fn (array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcmp($a['value'], $b['value']));
            $optionsByAttrId[(int) $attr->id] = $opts;
        }

        $filters = [];
        foreach ($candidateAttributes as $attr) {
            $filters[] = [
                'code' => (string) $attr->code,
                'name' => (string) $attr->name,
                'unit' => $attr->unit !== null ? (string) $attr->unit : null,
                'filter_type' => (string) ($attr->filter_type ?: 'multi_select'),
                'is_sortable' => (bool) $attr->is_sortable,
                'options' => $attr->filter_type === 'range'
                    ? []
                    : ($optionsByAttrId[(int) $attr->id] ?? []),
            ];
        }

        return $filters;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $selectedBrandSlugs
     * @param  Collection<string, Brand>  $brandsBySlug
     * @param  array<string, list<string>>  $selectedAttrs
     * @param  array<string, string>  $selectedMin
     * @param  array<string, string>  $selectedMax
     * @param  Collection<string, Attribute>  $attributesByCode
     * @return list<array{label: string, remove_url: string}>
     */
    private function buildActiveFilterChips(
        string $basePath,
        array $input,
        string $q,
        ?Category $routeCategory,
        ?Category $resolvedCategory,
        ?Brand $routeBrand,
        array $selectedBrandSlugs,
        Collection $brandsBySlug,
        bool $onlyInStock,
        bool $onlyRohs,
        bool $onlyNew,
        ?string $packaging,
        array $selectedAttrs,
        array $selectedMin,
        array $selectedMax,
        Collection $attributesByCode
    ): array {
        $chips = [];

        if ($q !== '') {
            $chips[] = [
                'label' => 'Từ khóa: '.$q,
                'remove_url' => CatalogUrl::withoutQueryParam($basePath, $input, 'q'),
            ];
        }

        if ($routeCategory === null && $resolvedCategory !== null) {
            $chips[] = [
                'label' => 'Danh mục: '.$resolvedCategory->name,
                'remove_url' => CatalogUrl::withoutQueryParam($basePath, $input, 'category'),
            ];
        }

        if ($routeBrand === null) {
            foreach ($selectedBrandSlugs as $slug) {
                $brandName = $brandsBySlug->get($slug)?->name ?? $slug;
                $chips[] = [
                    'label' => 'Hãng: '.$brandName,
                    'remove_url' => CatalogUrl::withoutQueryParam($basePath, $input, 'brand'),
                ];
            }
        }

        if ($onlyInStock) {
            $stockKey = array_key_exists('stock', $input) ? 'stock' : 'in_stock';
            $chips[] = [
                'label' => 'Chỉ hiện còn hàng',
                'remove_url' => CatalogUrl::withoutQueryParam($basePath, $input, $stockKey),
            ];
        }

        if ($onlyRohs) {
            $chips[] = [
                'label' => 'Tuân thủ RoHS',
                'remove_url' => CatalogUrl::withoutQueryParam($basePath, $input, 'rohs'),
            ];
        }

        if ($onlyNew) {
            $newKey = array_key_exists('is_new', $input) ? 'is_new' : 'new';
            $chips[] = [
                'label' => 'Sản phẩm mới',
                'remove_url' => CatalogUrl::withoutQueryParam($basePath, $input, $newKey),
            ];
        }

        if ($packaging !== null) {
            $chips[] = [
                'label' => 'Đóng gói: '.(self::PACKAGING_LABELS[$packaging] ?? $packaging),
                'remove_url' => CatalogUrl::withoutQueryParam($basePath, $input, 'packaging'),
            ];
        }

        foreach ($selectedAttrs as $code => $vals) {
            /** @var Attribute $attr */
            $attr = $attributesByCode->get($code);
            $attrLabel = $attr->name ?: $code;
            foreach ($vals as $val) {
                $chips[] = [
                    'label' => "{$attrLabel}: {$val}",
                    'remove_url' => CatalogUrl::withoutQueryParam($basePath, $input, 'attrs', $code, $val),
                ];
            }
        }

        foreach ($selectedMin as $code => $val) {
            /** @var Attribute $attr */
            $attr = $attributesByCode->get($code);
            $attrLabel = $attr->name ?: $code;
            $unitSuffix = filled($attr->base_unit) ? ' '.$attr->base_unit : (filled($attr->unit) ? ' '.$attr->unit : '');
            $chips[] = [
                'label' => "{$attrLabel} >= {$val}{$unitSuffix}",
                'remove_url' => CatalogUrl::withoutQueryParam($basePath, $input, 'min', $code),
            ];
        }

        foreach ($selectedMax as $code => $val) {
            /** @var Attribute $attr */
            $attr = $attributesByCode->get($code);
            $attrLabel = $attr->name ?: $code;
            $unitSuffix = filled($attr->base_unit) ? ' '.$attr->base_unit : (filled($attr->unit) ? ' '.$attr->unit : '');
            $chips[] = [
                'label' => "{$attrLabel} <= {$val}{$unitSuffix}",
                'remove_url' => CatalogUrl::withoutQueryParam($basePath, $input, 'max', $code),
            ];
        }

        return $chips;
    }

    /**
     * @param  Collection<string, Attribute>  $attributesByCode
     * @return array<string, string>
     */
    private function parseNumericBounds(mixed $rawMap, Collection $attributesByCode): array
    {
        if (! is_array($rawMap)) {
            return [];
        }

        $parsed = [];
        foreach ($rawMap as $code => $rawVal) {
            $codeKey = is_string($code) ? trim($code) : '';
            if ($codeKey === '' || ! $attributesByCode->has($codeKey)) {
                continue;
            }
            /** @var Attribute $attr */
            $attr = $attributesByCode->get($codeKey);
            if (! in_array($attr->data_type, ['numeric', 'range'], true)) {
                continue;
            }
            if (! is_scalar($rawVal)) {
                continue;
            }
            $str = trim((string) $rawVal);
            if ($str === '') {
                continue;
            }
            $normalizer = $this->unitNormalizer ?? new EngineeringUnitNormalizer;
            $normalized = $normalizer->tryNormalize($str, $attr->base_unit, $attr->unit);
            if ($normalized === null) {
                continue;
            }
            $parsed[$codeKey] = $normalized;
        }

        return $parsed;
    }

    private function cleanString(mixed $raw, int $maxLength = 180): string
    {
        if (! is_scalar($raw)) {
            return '';
        }

        $trimmed = trim((string) $raw);
        if (mb_strlen($trimmed) > $maxLength) {
            return mb_substr($trimmed, 0, $maxLength);
        }

        return $trimmed;
    }

    private function isTruthy(mixed $raw): bool
    {
        if (is_bool($raw)) {
            return $raw;
        }
        if (! is_scalar($raw)) {
            return false;
        }

        return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'on', 'yes'], true);
    }
}
