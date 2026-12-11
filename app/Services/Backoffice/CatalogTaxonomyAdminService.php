<?php

namespace App\Services\Backoffice;

use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CatalogTaxonomyAdminService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateCategory(Category $category, array $data, User $actor, ?Request $request = null): Category
    {
        $newParentId = array_key_exists('parent_id', $data) && $data['parent_id'] !== null && $data['parent_id'] !== ''
            ? (int) $data['parent_id']
            : null;

        if ($newParentId !== null) {
            if ($newParentId === (int) $category->id) {
                throw new InvalidArgumentException('Danh mục không thể chọn chính nó làm danh mục cha.');
            }

            $descendantIds = $this->collectDescendantIds((int) $category->id);
            if (in_array($newParentId, $descendantIds, true)) {
                throw new InvalidArgumentException('Không thể chuyển danh mục vào bên dưới danh mục con/cháu của chính nó (phát hiện vòng lặp phân cấp).');
            }
        }

        $oldSnapshot = $category->only(['parent_id', 'code', 'name', 'slug', 'level', 'sort_order', 'is_active']);

        return DB::transaction(function () use ($category, $data, $newParentId, $actor, $request, $oldSnapshot): Category {
            $parent = $newParentId !== null ? Category::query()->findOrFail($newParentId) : null;
            $newLevel = $parent ? ((int) $parent->level + 1) : 0;

            $slug = filled($data['slug'] ?? null)
                ? Str::slug((string) $data['slug'])
                : ($category->slug ?: Str::slug((string) $data['name']));

            $category->update([
                'parent_id' => $parent?->id,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'slug' => $slug,
                'description' => array_key_exists('description', $data) ? $data['description'] : $category->description,
                'level' => $newLevel,
                'sort_order' => array_key_exists('sort_order', $data) && $data['sort_order'] !== null
                    ? (int) $data['sort_order']
                    : (int) $category->sort_order,
                'is_active' => array_key_exists('is_active', $data)
                    ? (bool) $data['is_active']
                    : (bool) $category->is_active,
            ]);

            $this->recomputeSubtreeLevels($category);

            $this->auditLogger->record(
                $actor,
                'categories',
                'category.updated',
                Category::class,
                (int) $category->id,
                $oldSnapshot,
                $category->only(['parent_id', 'code', 'name', 'slug', 'level', 'sort_order', 'is_active']),
                $request
            );

            return $category->fresh();
        });
    }

    /**
     * Sync parametric schema attributes for a category (`category_attributes` pivot).
     *
     * @param  array<int, array<string, mixed>>  $schemaRows
     */
    public function syncCategorySchema(Category $category, array $schemaRows, User $actor, ?Request $request = null): Category
    {
        $oldSchema = $category->categoryAttributes()
            ->get()
            ->mapWithKeys(static fn ($row): array => [
                (int) $row->attribute_id => [
                    'is_filterable' => (bool) $row->is_filterable,
                    'show_in_table' => (bool) $row->show_in_table,
                    'is_required' => (bool) $row->is_required,
                    'display_order' => (int) $row->display_order,
                ],
            ])
            ->all();

        $syncPayload = [];
        $order = 1;
        foreach ($schemaRows as $row) {
            if (! is_array($row) || empty($row['attribute_id'])) {
                continue;
            }
            $attrId = (int) $row['attribute_id'];
            $syncPayload[$attrId] = [
                'is_filterable' => array_key_exists('is_filterable', $row) ? (bool) $row['is_filterable'] : true,
                'show_in_table' => array_key_exists('show_in_table', $row) ? (bool) $row['show_in_table'] : true,
                'is_required' => array_key_exists('is_required', $row) ? (bool) $row['is_required'] : false,
                'display_order' => isset($row['display_order']) && is_numeric($row['display_order'])
                    ? max(0, (int) $row['display_order'])
                    : $order,
            ];
            $order++;
        }

        if ($syncPayload !== []) {
            $validIds = Attribute::query()->whereIn('id', array_keys($syncPayload))->pluck('id')->all();
            $syncPayload = array_intersect_key($syncPayload, array_flip($validIds));
        }

        DB::transaction(function () use ($category, $syncPayload, $actor, $request, $oldSchema): void {
            $category->syncCategoryAttributes($syncPayload);

            $this->auditLogger->record(
                $actor,
                'categories',
                'category.schema_updated',
                Category::class,
                (int) $category->id,
                $oldSchema,
                $syncPayload,
                $request
            );
        });

        return $category->fresh('attributes');
    }

    public function deleteCategory(Category $category, User $actor, ?Request $request = null): void
    {
        if ($category->children()->exists()) {
            throw new InvalidArgumentException('Không thể xóa danh mục đang có danh mục con. Hãy di chuyển danh mục con hoặc chuyển sang trạng thái ngừng hoạt động (is_active = 0).');
        }

        if (Product::withTrashed()->where('category_id', $category->id)->exists()) {
            throw new InvalidArgumentException('Không thể xóa danh mục đang gắn với sản phẩm. Hãy chuyển sản phẩm sang danh mục khác hoặc ẩn danh mục (is_active = 0).');
        }

        $snapshot = $category->only(['id', 'code', 'name', 'slug', 'parent_id']);

        DB::transaction(function () use ($category, $actor, $request, $snapshot): void {
            $id = (int) $category->id;
            $category->categoryAttributes()->delete();
            $category->attributes()->detach();
            $category->delete();

            $this->auditLogger->record(
                $actor,
                'categories',
                'category.deleted',
                Category::class,
                $id,
                $snapshot,
                null,
                $request
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAttribute(Attribute $attribute, array $data, User $actor, ?Request $request = null): Attribute
    {
        $oldSnapshot = $attribute->only(['code', 'name', 'unit', 'base_unit', 'data_type', 'filter_type', 'is_sortable', 'sort_order']);

        $attribute->update([
            'code' => trim((string) $data['code']),
            'name' => trim((string) $data['name']),
            'unit' => $data['unit'] ?? null,
            'base_unit' => $data['base_unit'] ?? ($data['unit'] ?? null),
            'data_type' => (string) $data['data_type'],
            'filter_type' => (string) $data['filter_type'],
            'is_sortable' => (bool) ($data['is_sortable'] ?? false),
            'sort_order' => array_key_exists('sort_order', $data) && $data['sort_order'] !== null
                ? (int) $data['sort_order']
                : (int) $attribute->sort_order,
        ]);

        $this->auditLogger->record(
            $actor,
            'attributes',
            'attribute.updated',
            Attribute::class,
            (int) $attribute->id,
            $oldSnapshot,
            $attribute->only(['code', 'name', 'unit', 'base_unit', 'data_type', 'filter_type', 'is_sortable', 'sort_order']),
            $request
        );

        return $attribute->fresh();
    }

    public function deleteAttribute(Attribute $attribute, User $actor, ?Request $request = null): void
    {
        if ($attribute->productValues()->exists()) {
            throw new InvalidArgumentException('Không thể xóa thuộc tính đang có giá trị thông số gắn trên sản phẩm.');
        }

        if ($attribute->categories()->exists()) {
            throw new InvalidArgumentException('Không thể xóa thuộc tính đang nằm trong schema của danh mục. Hãy gỡ khỏi danh mục trước.');
        }

        $snapshot = $attribute->only(['id', 'code', 'name', 'data_type']);
        $id = (int) $attribute->id;
        $attribute->delete();

        $this->auditLogger->record(
            $actor,
            'attributes',
            'attribute.deleted',
            Attribute::class,
            $id,
            $snapshot,
            null,
            $request
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBrand(Brand $brand, array $data, User $actor, ?Request $request = null): Brand
    {
        $oldSnapshot = $brand->only(['code', 'name', 'slug', 'country', 'website_url', 'is_featured', 'is_active', 'sort_order']);

        $slug = filled($data['slug'] ?? null)
            ? Str::slug((string) $data['slug'])
            : ($brand->slug ?: Str::slug((string) $data['name']));

        $brand->update([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'slug' => $slug,
            'country' => $data['country'] ?? null,
            'website_url' => $data['website_url'] ?? null,
            'description' => array_key_exists('description', $data) ? $data['description'] : $brand->description,
            'is_featured' => array_key_exists('is_featured', $data) ? (bool) $data['is_featured'] : (bool) $brand->is_featured,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $brand->is_active,
            'sort_order' => array_key_exists('sort_order', $data) && $data['sort_order'] !== null
                ? (int) $data['sort_order']
                : (int) $brand->sort_order,
        ]);

        $this->auditLogger->record(
            $actor,
            'brands',
            'brand.updated',
            Brand::class,
            (int) $brand->id,
            $oldSnapshot,
            $brand->only(['code', 'name', 'slug', 'country', 'website_url', 'is_featured', 'is_active', 'sort_order']),
            $request
        );

        return $brand->fresh();
    }

    public function deleteBrand(Brand $brand, User $actor, ?Request $request = null): void
    {
        if (Product::withTrashed()->where('brand_id', $brand->id)->exists()) {
            throw new InvalidArgumentException('Không thể xóa nhà sản xuất đang có sản phẩm trong hệ thống. Hãy vô hiệu hóa hãng (is_active = 0) để ẩn an toàn khỏi Storefront.');
        }

        $snapshot = $brand->only(['id', 'code', 'name', 'slug']);
        $id = (int) $brand->id;
        $brand->delete();

        $this->auditLogger->record(
            $actor,
            'brands',
            'brand.deleted',
            Brand::class,
            $id,
            $snapshot,
            null,
            $request
        );
    }

    /**
     * @return list<int>
     */
    private function collectDescendantIds(int $rootId): array
    {
        $all = Category::query()->select(['id', 'parent_id'])->get();
        $childrenByParent = [];
        foreach ($all as $cat) {
            if ($cat->parent_id !== null) {
                $childrenByParent[(int) $cat->parent_id][] = (int) $cat->id;
            }
        }

        $descendants = [];
        $queue = $childrenByParent[$rootId] ?? [];
        $visited = [$rootId => true];

        while ($queue !== []) {
            $current = array_shift($queue);
            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;
            $descendants[] = $current;
            foreach ($childrenByParent[$current] ?? [] as $childId) {
                $queue[] = $childId;
            }
        }

        return $descendants;
    }

    private function recomputeSubtreeLevels(Category $parent): void
    {
        $children = Category::query()->where('parent_id', $parent->id)->get();
        foreach ($children as $child) {
            $expectedLevel = (int) $parent->level + 1;
            if ((int) $child->level !== $expectedLevel) {
                $child->update(['level' => $expectedLevel]);
            }
            $this->recomputeSubtreeLevels($child);
        }
    }
}
