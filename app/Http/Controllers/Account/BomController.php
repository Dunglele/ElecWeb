<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Bom;
use App\Services\Tools\BomService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BomController extends Controller
{
    public function __construct(
        private readonly BomService $bomService,
    ) {}

    public function index(Request $request): View
    {
        $boms = Bom::query()
            ->where('user_id', $request->user()->id)
            ->withCount('items')
            ->latest('updated_at')
            ->get();

        return view('account.boms', [
            'boms' => $boms,
        ]);
    }

    public function duplicate(Request $request, Bom $bom): RedirectResponse
    {
        if ((int) $bom->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $copy = $this->bomService->duplicateForUser($bom, $request->user());

        return redirect('/account/boms')->with('status', 'Đã nhân bản dự án BOM "'.$copy->name.'".');
    }

    public function destroy(Request $request, Bom $bom): RedirectResponse
    {
        if ((int) $bom->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $name = (string) $bom->name;
        $bom->delete();

        return redirect('/account/boms')->with('status', 'Đã xóa dự án BOM "'.$name.'".');
    }
}
