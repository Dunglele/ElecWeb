<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductCrossReference;
use App\Services\Backoffice\AuditLogger;
use App\Services\Backoffice\ProductAdminService;
use App\Services\Catalog\CatalogQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductAdminService $productService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): View
    {
        $q = is_scalar($request->query('q')) ? trim((string) $request->query('q')) : '';
        $lifecycle = is_scalar($request->query('lifecycle_status')) ? trim((string) $request->query('lifecycle_status')) : '';

        $query = Product::query()
            ->with(['brand', 'category', 'inventoryBalance'])
            ->latest('id');

        if ($q !== '') {
            $like = '%'.CatalogQueryService::escapeLike($q).'%';
            $query->where(function ($w) use ($like): void {
                $w->where('mpn', 'like', $like)
                    ->orWhere('elecweb_sku', 'like', $like)
                    ->orWhere('name', 'like', $like);
            });
        }

        if (in_array($lifecycle, ['active', 'nrnd', 'obsolete', 'draft'], true)) {
            $query->where('lifecycle_status', $lifecycle);
        }

        $products = $query->paginate(25)->withQueryString();

        return view('admin.products.index', [
            'products' => $products,
        ]);
    }

    public function create(): View
    {
        return view('admin.products.form', [
            'product' => null,
            'categories' => Category::query()->orderBy('level')->orderBy('name')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
            'attributes' => Attribute::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateProductRequest($request);

        try {
            $product = $this->productService->saveProduct(
                $validated,
                null,
                $request->user(),
                $request->file('image'),
                $request->file('datasheet_pdf'),
                $request
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['attributes' => $e->getMessage()])->withInput();
        } catch (RuntimeException $e) {
            return back()->withErrors(['image' => $e->getMessage()])->withInput();
        }

        return redirect('/admin/products/'.$product->id.'/edit')
            ->with('status', "Đã tạo linh kiện {$product->elecweb_sku} thành công.");
    }

    public function edit(Product $product): View
    {
        $product->load(['priceTiers', 'attributeValues.attribute', 'documents', 'crossReferences.relatedProduct.brand']);

        return view('admin.products.form', [
            'product' => $product,
            'categories' => Category::query()->orderBy('level')->orderBy('name')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
            'attributes' => Attribute::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $this->validateProductRequest($request, $product);

        try {
            $this->productService->saveProduct(
                $validated,
                $product,
                $request->user(),
                $request->file('image'),
                $request->file('datasheet_pdf'),
                $request
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['attributes' => $e->getMessage()])->withInput();
        } catch (RuntimeException $e) {
            return back()->withErrors(['image' => $e->getMessage()])->withInput();
        }

        return redirect('/admin/products/'.$product->id.'/edit')
            ->with('status', "Đã cập nhật linh kiện {$product->elecweb_sku}.");
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $snapshot = $product->only(['elecweb_sku', 'mpn', 'lifecycle_status']);
        $id = (int) $product->id;
        $product->delete();

        $this->auditLogger->record(
            $request->user(),
            'products',
            'product.deleted',
            Product::class,
            $id,
            $snapshot,
            null,
            $request
        );

        return redirect('/admin/products')->with('status', 'Đã xóa mềm linh kiện khỏi danh mục.');
    }

    public function bulkStatus(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'lifecycle_status' => ['required', 'string', Rule::in(['active', 'nrnd', 'obsolete', 'draft'])],
        ]);

        $count = Product::query()
            ->whereIn('id', $validated['product_ids'])
            ->update([
                'lifecycle_status' => $validated['lifecycle_status'],
                'is_active' => $validated['lifecycle_status'] !== 'draft',
            ]);

        $this->auditLogger->record(
            $request->user(),
            'products',
            'product.bulk_status_updated',
            Product::class,
            null,
            null,
            ['product_ids' => $validated['product_ids'], 'lifecycle_status' => $validated['lifecycle_status'], 'count' => $count],
            $request
        );

        return redirect('/admin/products')->with('status', "Đã cập nhật vòng đời cho {$count} linh kiện.");
    }

    public function bulkPrice(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'mode' => ['required', 'string', Rule::in(['percent_increase', 'percent_decrease', 'fixed_delta', 'set_fixed'])],
            'value' => ['required', 'numeric'],
            'apply_to_tiers' => ['nullable', 'boolean'],
        ]);

        try {
            $result = $this->productService->bulkUpdatePrices(
                $validated['product_ids'],
                $validated['mode'],
                (string) $validated['value'],
                array_key_exists('apply_to_tiers', $validated) ? (bool) $validated['apply_to_tiers'] : true,
                $request->user(),
                $request
            );
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/products')->withErrors(['bulk_price' => $e->getMessage()]);
        }

        return redirect('/admin/products')->with('status', "Đã cập nhật giá hàng loạt cho {$result['updated_count']} linh kiện.");
    }

    public function storeCrossReference(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'related_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'relation_type' => ['required', 'string', Rule::in(['direct_replacement', 'functional_equivalent', 'accessory', 'mating_connector', 'upgrade'])],
            'target_brand_name' => ['nullable', 'string', 'max:150'],
            'target_mpn' => ['nullable', 'string', 'max:120'],
            'compatibility_notes' => ['nullable', 'string', 'max:500'],
            'is_verified' => ['nullable', 'boolean'],
        ]);

        try {
            $this->productService->addCrossReference($product, $validated, $request->user(), $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/products/'.$product->id.'/edit')->withErrors(['cross_reference' => $e->getMessage()]);
        }

        return redirect('/admin/products/'.$product->id.'/edit')->with('status', 'Đã thêm linh kiện tham chiếu chéo / thay thế.');
    }

    public function destroyCrossReference(Request $request, Product $product, ProductCrossReference $crossReference): RedirectResponse
    {
        try {
            $this->productService->deleteCrossReference($product, $crossReference, $request->user(), $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/products/'.$product->id.'/edit')->withErrors(['cross_reference' => $e->getMessage()]);
        }

        return redirect('/admin/products/'.$product->id.'/edit')->with('status', 'Đã xóa linh kiện tham chiếu chéo.');
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx'],
        ]);

        try {
            $report = $this->productService->importSpreadsheet($request->file('file'), $request->user(), $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/products')->withErrors(['file' => $e->getMessage()]);
        }

        $redirect = redirect('/admin/products')->with('status', "Import bảng tính hoàn tất: {$report['imported']} SKU được tạo/cập nhật.");
        if ($report['errors'] !== []) {
            $redirect->withErrors(['file' => implode(' | ', array_slice($report['errors'], 0, 5))]);
        }

        return $redirect;
    }

    public function export(Request $request): Response
    {
        $format = strtolower(trim((string) $request->query('format', 'csv')));
        $dateStamp = now()->format('Ymd');

        if ($format === 'xlsx') {
            $binary = $this->productService->exportXlsx();

            return response($binary, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="elecweb-products-'.$dateStamp.'.xlsx"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $csv = $this->productService->exportCsv();

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="elecweb-products-'.$dateStamp.'.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProductRequest(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'mpn' => ['required', 'string', 'max:120'],
            'elecweb_sku' => [
                'required',
                'string',
                'max:64',
                Rule::unique('products', 'elecweb_sku')->ignore($product?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:10000'],
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'lifecycle_status' => ['required', 'string', Rule::in(['active', 'nrnd', 'obsolete', 'draft'])],
            'packaging_type' => ['nullable', 'string', 'max:40'],
            'moq' => ['required', 'integer', 'min:1'],
            'order_multiple' => ['required', 'integer', 'min:1'],
            'base_price' => ['required', 'numeric', 'min:0'],
            'rohs_compliant' => ['nullable', 'boolean'],
            'esd_sensitive' => ['nullable', 'boolean'],
            'is_new' => ['nullable', 'boolean'],
            'tiers' => ['nullable', 'array'],
            'attributes' => ['nullable', 'array'],
            'meta_title' => ['nullable', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:350'],
            'image' => ['nullable', 'file', 'max:5120', 'mimes:webp,png,jpg,jpeg,avif'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'datasheet_pdf' => ['nullable', 'file', 'max:10240', 'mimes:pdf'],
        ]);
    }
}
