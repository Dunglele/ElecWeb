<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryBalance;
use App\Models\InventoryReceipt;
use App\Models\Product;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminInventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $lowOnly = (bool) $request->query('low_stock');

        $inventory = InventoryBalance::query()
            ->with('product')
            ->when($q !== '', function ($query) use ($q): void {
                $query->where(function ($sub) use ($q): void {
                    $sub->where('bin_location', 'like', "%{$q}%")
                        ->orWhereHas('product', fn ($pq) => $pq
                            ->where('mpn', 'like', "%{$q}%")
                            ->orWhere('elecweb_sku', 'like', "%{$q}%")
                            ->orWhere('name', 'like', "%{$q}%"));
                });
            })
            ->when($lowOnly, fn ($query) => $query->whereRaw([
                '$expr' => [
                    '$lte' => [
                        ['$subtract' => ['$on_hand', '$reserved']],
                        '$low_stock_threshold',
                    ],
                ],
            ]))
            ->orderBy('bin_location')
            ->orderBy('product_id')
            ->paginate(25)
            ->withQueryString();

        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('mpn')->get(['id', 'elecweb_sku', 'mpn', 'name']);
        $recentReceipts = InventoryReceipt::with(['supplier', 'items'])->latest('id')->limit(10)->get();
        $ledgerEntries = StockLedger::with(['product', 'actor'])->latest('id')->limit(25)->get();

        return view('admin.inventory.index', [
            'inventory' => $inventory,
            'suppliers' => $suppliers,
            'products' => $products,
            'recentReceipts' => $recentReceipts,
            'ledgerEntries' => $ledgerEntries,
        ]);
    }

    public function ledger(Request $request): View
    {
        $productId = $request->query('product_id');
        $movementType = trim((string) $request->query('movement_type', ''));

        $ledgerEntries = StockLedger::query()
            ->with(['product', 'actor'])
            ->when(is_numeric($productId), fn ($q) => $q->where('product_id', (int) $productId))
            ->when($movementType !== '', fn ($q) => $q->where('movement_type', $movementType))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.inventory.index', [
            'inventory' => InventoryBalance::with('product')->orderBy('bin_location')->paginate(25),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(),
            'products' => Product::where('is_active', true)->orderBy('mpn')->get(['id', 'elecweb_sku', 'mpn', 'name']),
            'recentReceipts' => InventoryReceipt::with(['supplier', 'items'])->latest('id')->limit(10)->get(),
            'ledgerEntries' => $ledgerEntries,
        ]);
    }

    public function storeReceipt(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'reference_no' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.lot_number' => ['nullable', 'string', 'max:64'],
            'items.*.bin_location' => ['nullable', 'string', 'max:64'],
            'items.*.notes' => ['nullable', 'string', 'max:300'],
        ]);

        $receipt = $this->inventoryService->receiveGoods(
            items: $validated['items'],
            supplierId: isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
            actor: $request->user(),
            referenceNo: $validated['reference_no'] ?? null,
            notes: $validated['notes'] ?? null,
        );

        return redirect('/admin/inventory')->with('status', "Đã nhập kho phiếu {$receipt->receipt_number} ({$receipt->items->count()} dòng).");
    }

    public function adjust(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'delta_on_hand' => ['required', 'integer', 'between:-1000000,1000000'],
            'bin_location' => ['nullable', 'string', 'max:64'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $product = Product::findOrFail((int) $validated['product_id']);

        $this->inventoryService->adjustStock(
            product: $product,
            deltaOnHand: (int) $validated['delta_on_hand'],
            reason: (string) $validated['reason'],
            actor: $request->user(),
            binLocation: array_key_exists('bin_location', $validated) && $validated['bin_location'] !== null
                ? (string) $validated['bin_location']
                : null,
            lowStockThreshold: isset($validated['low_stock_threshold']) ? (int) $validated['low_stock_threshold'] : null,
        );

        return redirect('/admin/inventory')->with('status', "Đã điều chỉnh tồn kho sản phẩm {$product->mpn}.");
    }
}
