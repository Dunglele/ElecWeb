<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Controller;
use App\Services\Tools\CompareService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CompareController extends Controller
{
    public function __construct(
        private readonly CompareService $compareService,
    ) {}

    public function index(Request $request): View
    {
        $products = $this->compareService->resolveProducts($request->query('ids'));

        return view('storefront.compare', [
            'products' => $products,
        ]);
    }
}
