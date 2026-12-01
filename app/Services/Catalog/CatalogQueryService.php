<?php

namespace App\Services\Catalog;

use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductPriceTier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        $brandCounts = $brandFacetQuery
            ->select('products.brand_id', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('products.brand_id')
            ->pluck('aggregate', 'brand_id')
            ->map(static fn ($c): int => (int) $c)
            ->all();

        $brandsWithCounts = $activeBrands->map(function (Brand $brand) use ($brandCounts): Brand {
            $cloned = clone $brand;
            $cloned->setAttribute('products_count', $brandCounts[(int) $brand->id] ?? 0);

            return $cloned;
        });

        // Main filtered query (ALL active filters applied)
        $query = $this->buildFilteredQuery($filterState, $attributesByCode);

        // Apply strict whitelisted sorting
        $appliedSort = $this->applySort($query, $this->cleanString($input['sort'] ?? null, 80), $attributesByCode);

        // Whitelist page_size / per_page to 25 / 50 / 100
        $pageSize = $this->resolvePageSize($input['page_size'] ?? $input['per_page'] ?? null);

        // Eager load all relations needed by storefront.catalog without N+1
        $products = (clone $query)
            ->with([
                'brand',
                'category.parent',
                'inventoryBalance',
                'priceTiers',
                'documents',
                'attributeValues.attribute',
            ])
            ->paginate($pageSize)
            ->withQueryString();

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
            ->where('products.is_active', true)
            ->where('products.lifecycle_status', '!=', 'draft')
            ->whereHas('brand', static function (Builder $b): void {
                $b->where('brands.is_active', true);
            });
    }

    public function applyKeywordFilter(Builder $query, string $keyword): void
    {
        $escaped = self::escapeLike($keyword);
        $like = "%{$escaped}%";
        $normalized = Product::normalizeMpn($keyword);
        $normalizedLike = $normalized !== '' ? '%'.self::escapeLike($normalized).'%' : null;

        $query->where(function (Builder $w) use ($like, $normalizedLike): void {
            if ($normalizedLike !== null) {
                $w->where('products.mpn_normalized', 'like', $normalizedLike)
                    ->orWhere('products.mpn', 'like', $like);
            } else {
                $w->where('products.mpn', 'like', $like);
            }

            $w->orWhere('products.elecweb_sku', 'like', $like)
                ->orWhere('products.name', 'like', $like)
                ->orWhere('products.short_description', 'like', $like)
                ->orWhereHas('brand', function (Builder $b) use ($like): void {
                    $b->where('brands.is_active', true)
                        ->where('brands.name', 'like', $like);
                });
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
            $query->whereIn('products.category_id', $state['descendantIds']);
        }

        if ($state['q'] !== '') {
            $this->applyKeywordFilter($query, $state['q']);
        }

        if ($excludeFacet !== 'brand' && $state['brandIds'] !== []) {
            $query->whereIn('products.brand_id', $state['brandIds']);
        }

        if ($state['onlyInStock']) {
            $query->whereHas('inventoryBalance', function (Builder $inv): void {
                $inv->where('on_hand', '>', 0)
                    ->whereColumn('on_hand', '>', 'reserved');
            });
        }

        if ($state['onlyRohs']) {
            $query->where('products.rohs_compliant', true);
        }

        if ($state['onlyNew']) {
            $query->where('products.is_new', true);
        }

        if ($state['packaging'] !== null) {
            $query->where('products.packaging_type', $state['packaging']);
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
     */
    private function applySort(Builder $query, string $rawSort, Collection $attributesByCode): string
    {
        if ($rawSort === '' || $rawSort === 'newest') {
            $query->orderByDesc('products.is_new')->orderByDesc('products.id');

            return 'newest';
        }

        if ($rawSort === 'price_asc' || $rawSort === 'price_desc') {
            // Sort by the authoritative starting tier unit_price (for default qty = MOQ), falling back to base_price.
            // Matches Product::resolveTierPricing(max(1, moq)) & catalog display price 100%.
            $effectivePriceSub = ProductPriceTier::query()
                ->select('unit_price')
                ->whereColumn('product_price_tiers.product_id', 'products.id')
                ->whereColumn('product_price_tiers.min_qty', '<=', 'products.moq')
                ->orderByDesc('min_qty')
                ->limit(1);

            $dirSql = $rawSort === 'price_desc' ? 'DESC' : 'ASC';
            $query->orderByRaw(
                'COALESCE(('.$effectivePriceSub->toSql().'), products.base_price) '.$dirSql,
                $effectivePriceSub->getBindings()
            )->orderBy('products.id', 'asc');

            return $rawSort;
        }

        if ($rawSort === 'mpn') {
            $query->orderBy('products.mpn', 'asc')->orderBy('products.id', 'asc');

            return 'mpn';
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

            $valueSubquery = ProductAttributeValue::query()
                ->select('value_numeric')
                ->whereColumn('product_attribute_values.product_id', 'products.id')
                ->where('attribute_id', $attributeId)
                ->limit(1);

            $existsSubquery = ProductAttributeValue::query()
                ->selectRaw('1')
                ->whereColumn('product_attribute_values.product_id', 'products.id')
                ->where('attribute_id', $attributeId)
                ->whereNotNull('value_numeric')
                ->limit(1);

            $query->orderByRaw(
                'CASE WHEN EXISTS ('.$existsSubquery->toSql().') THEN 0 ELSE 1 END ASC',
                $existsSubquery->getBindings()
            )
                ->orderBy($valueSubquery, $direction)
                ->orderBy('products.id', 'asc');

            return $rawSort;
        }

        // Fallback safely for any unrecognized sort token
        $query->orderByDesc('products.is_new')->orderByDesc('products.id');

        return 'newest';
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
            $orderedIds = DB::table('category_attributes')
                ->whereIn('category_id', $descendantIds)
                ->where('is_filterable', true)
                ->select('attribute_id', DB::raw('MIN(display_order) as min_order'))
                ->groupBy('attribute_id')
                ->orderBy('min_order')
                ->pluck('attribute_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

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
            $fullProductIdsSubquery = $this->buildFilteredQuery($filterState, $attributesByCode)->select('products.id');

            $rows = ProductAttributeValue::query()
                ->whereIn('attribute_id', $unselectedMultiIds)
                ->whereIn('product_id', $fullProductIdsSubquery)
                ->select('attribute_id', 'value_text', DB::raw('COUNT(DISTINCT product_id) as aggregate'))
                ->groupBy('attribute_id', 'value_text')
                ->orderByDesc('aggregate')
                ->orderBy('value_text')
                ->get();

            foreach ($rows as $row) {
                $optionsByAttrId[(int) $row->attribute_id][] = [
                    'value' => (string) $row->value_text,
                    'label' => (string) $row->value_text,
                    'count' => (int) $row->aggregate,
                ];
            }
        }

        // 2. For each actively filtered multi-select attribute, apply ALL other filters EXCEPT itself (disjunctive count)
        foreach ($selectedMultiAttrs as $attr) {
            $disjunctiveSubquery = $this->buildFilteredQuery(
                $filterState,
                $attributesByCode,
                excludeFacet: 'attr:'.$attr->code
            )->select('products.id');

            $rows = ProductAttributeValue::query()
                ->where('attribute_id', (int) $attr->id)
                ->whereIn('product_id', $disjunctiveSubquery)
                ->select('value_text', DB::raw('COUNT(DISTINCT product_id) as aggregate'))
                ->groupBy('value_text')
                ->orderByDesc('aggregate')
                ->orderBy('value_text')
                ->get();

            foreach ($rows as $row) {
                $optionsByAttrId[(int) $attr->id][] = [
                    'value' => (string) $row->value_text,
                    'label' => (string) $row->value_text,
                    'count' => (int) $row->aggregate,
                ];
            }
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
