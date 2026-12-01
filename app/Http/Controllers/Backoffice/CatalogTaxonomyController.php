<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Services\Backoffice\AuditLogger;
use App\Services\Backoffice\CatalogTaxonomyAdminService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class CatalogTaxonomyController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CatalogTaxonomyAdminService $taxonomyService,
    ) {}

    public function categories(): View
    {
        $categories = Category::query()
            ->with(['attributes'])
            ->withCount('products')
            ->orderBy('level')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $attributes = Attribute::query()->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.catalog.index', [
            'activeTab' => 'categories',
            'categories' => $categories,
            'attributes' => $attributes,
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'code' => ['required', 'string', 'max:64', 'unique:categories,code'],
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:180', 'unique:categories,slug'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $parent = ! empty($validated['parent_id']) ? Category::find($validated['parent_id']) : null;
        $slug = filled($validated['slug'] ?? null) ? Str::slug((string) $validated['slug']) : Str::slug($validated['name']);

        $category = Category::create([
            'parent_id' => $parent?->id,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'level' => $parent ? ((int) $parent->level + 1) : 0,
            'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : 0,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        $this->auditLogger->record($request->user(), 'categories', 'category.created', Category::class, (int) $category->id, null, $category->only(['code', 'name', 'slug', 'parent_id', 'level', 'is_active']), $request);

        return redirect('/admin/categories')->with('status', "Đã tạo danh mục {$category->name}.");
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'code' => ['required', 'string', 'max:64', Rule::unique('categories', 'code')->ignore($category->id)],
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:180', Rule::unique('categories', 'slug')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        try {
            $updated = $this->taxonomyService->updateCategory($category, $validated, $request->user(), $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/categories')->withErrors(['category' => $e->getMessage()]);
        }

        return redirect('/admin/categories')->with('status', "Đã cập nhật danh mục {$updated->name}.");
    }

    public function syncCategoryAttributes(Request $request, Category $category): RedirectResponse
    {
        $validated = $request->validate([
            'schema' => ['required', 'array'],
            'schema.*.attribute_id' => ['required', 'integer', 'exists:attributes,id'],
            'schema.*.is_filterable' => ['nullable', 'boolean'],
            'schema.*.show_in_table' => ['nullable', 'boolean'],
            'schema.*.is_required' => ['nullable', 'boolean'],
            'schema.*.display_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $this->taxonomyService->syncCategorySchema($category, $validated['schema'], $request->user(), $request);

        return redirect('/admin/categories')->with('status', "Đã cập nhật khuôn mẫu thông số (schema) cho danh mục {$category->name}.");
    }

    public function destroyCategory(Request $request, Category $category): RedirectResponse
    {
        try {
            $name = $category->name;
            $this->taxonomyService->deleteCategory($category, $request->user(), $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/categories')->withErrors(['category' => $e->getMessage()]);
        }

        return redirect('/admin/categories')->with('status', "Đã xóa danh mục {$name}.");
    }

    public function attributes(): View
    {
        $attributes = Attribute::query()
            ->withCount(['categories', 'productValues'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.catalog.index', [
            'activeTab' => 'attributes',
            'attributes' => $attributes,
        ]);
    }

    public function storeAttribute(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/', 'unique:attributes,code'],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['nullable', 'string', 'max:32'],
            'base_unit' => ['nullable', 'string', 'max:32'],
            'data_type' => ['required', 'string', Rule::in(['numeric', 'string', 'boolean', 'range'])],
            'filter_type' => ['required', 'string', Rule::in(['multi_select', 'range', 'toggle'])],
            'is_sortable' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $attribute = Attribute::create([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'unit' => $validated['unit'] ?? null,
            'base_unit' => $validated['base_unit'] ?? ($validated['unit'] ?? null),
            'data_type' => $validated['data_type'],
            'filter_type' => $validated['filter_type'],
            'is_sortable' => $request->boolean('is_sortable'),
            'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : 0,
        ]);

        $this->auditLogger->record($request->user(), 'attributes', 'attribute.created', Attribute::class, (int) $attribute->id, null, $attribute->only(['code', 'name', 'data_type']), $request);

        return redirect('/admin/attributes')->with('status', "Đã tạo thuộc tính {$attribute->code}.");
    }

    public function updateAttribute(Request $request, Attribute $attribute): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/', Rule::unique('attributes', 'code')->ignore($attribute->id)],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['nullable', 'string', 'max:32'],
            'base_unit' => ['nullable', 'string', 'max:32'],
            'data_type' => ['required', 'string', Rule::in(['numeric', 'string', 'boolean', 'range'])],
            'filter_type' => ['required', 'string', Rule::in(['multi_select', 'range', 'toggle'])],
            'is_sortable' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $updated = $this->taxonomyService->updateAttribute($attribute, $validated, $request->user(), $request);

        return redirect('/admin/attributes')->with('status', "Đã cập nhật thuộc tính {$updated->code}.");
    }

    public function destroyAttribute(Request $request, Attribute $attribute): RedirectResponse
    {
        try {
            $code = $attribute->code;
            $this->taxonomyService->deleteAttribute($attribute, $request->user(), $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/attributes')->withErrors(['attribute' => $e->getMessage()]);
        }

        return redirect('/admin/attributes')->with('status', "Đã xóa thuộc tính {$code}.");
    }

    public function brands(): View
    {
        $brands = Brand::query()
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.catalog.index', [
            'activeTab' => 'brands',
            'brands' => $brands,
        ]);
    }

    public function storeBrand(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64', 'unique:brands,code'],
            'name' => ['required', 'string', 'max:150', 'unique:brands,name'],
            'slug' => ['nullable', 'string', 'max:180', 'unique:brands,slug'],
            'country' => ['nullable', 'string', 'max:80'],
            'website_url' => ['nullable', 'url', 'max:300'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_featured' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $brand = Brand::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'slug' => filled($validated['slug'] ?? null) ? Str::slug((string) $validated['slug']) : Str::slug($validated['name']),
            'country' => $validated['country'] ?? null,
            'website_url' => $validated['website_url'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_featured' => $request->boolean('is_featured'),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : 0,
        ]);

        $this->auditLogger->record($request->user(), 'brands', 'brand.created', Brand::class, (int) $brand->id, null, $brand->only(['code', 'name', 'slug', 'is_active']), $request);

        return redirect('/admin/brands')->with('status', "Đã thêm nhà sản xuất {$brand->name}.");
    }

    public function updateBrand(Request $request, Brand $brand): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64', Rule::unique('brands', 'code')->ignore($brand->id)],
            'name' => ['required', 'string', 'max:150', Rule::unique('brands', 'name')->ignore($brand->id)],
            'slug' => ['nullable', 'string', 'max:180', Rule::unique('brands', 'slug')->ignore($brand->id)],
            'country' => ['nullable', 'string', 'max:80'],
            'website_url' => ['nullable', 'url', 'max:300'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_featured' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $updated = $this->taxonomyService->updateBrand($brand, $validated, $request->user(), $request);

        return redirect('/admin/brands')->with('status', "Đã cập nhật nhà sản xuất {$updated->name}.");
    }

    public function destroyBrand(Request $request, Brand $brand): RedirectResponse
    {
        try {
            $name = $brand->name;
            $this->taxonomyService->deleteBrand($brand, $request->user(), $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/brands')->withErrors(['brand' => $e->getMessage()]);
        }

        return redirect('/admin/brands')->with('status', "Đã xóa nhà sản xuất {$name}.");
    }
}
