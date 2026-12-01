<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Watchlist;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WatchlistController extends Controller
{
    public function index(Request $request): View
    {
        $watchlist = Watchlist::query()
            ->where('user_id', $request->user()->id)
            ->with(['product.brand', 'product.inventoryBalance'])
            ->latest('id')
            ->get();

        return view('account.watchlist', [
            'watchlist' => $watchlist,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'notify_on_restock' => ['nullable', 'boolean'],
            'target_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $product = Product::where('id', (int) $validated['product_id'])
            ->where('is_active', true)
            ->firstOrFail();

        Watchlist::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'product_id' => $product->id,
            ],
            [
                'notify_on_restock' => $request->boolean('notify_on_restock', true),
                'target_price' => $validated['target_price'] ?? null,
            ]
        );

        return redirect('/account/watchlist')->with('status', "Đã thêm {$product->mpn} vào danh sách theo dõi tồn kho.");
    }

    public function destroy(Request $request, Watchlist $watchlist): RedirectResponse
    {
        if ((int) $watchlist->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $watchlist->delete();

        return redirect('/account/watchlist')->with('status', 'Đã bỏ theo dõi sản phẩm.');
    }
}
