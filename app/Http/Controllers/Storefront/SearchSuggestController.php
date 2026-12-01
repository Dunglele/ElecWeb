<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Catalog\PredictiveSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchSuggestController extends Controller
{
    public function __construct(
        private readonly PredictiveSearchService $predictiveSearch,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $q = is_scalar($request->query('q')) ? (string) $request->query('q') : '';
        $category = is_scalar($request->query('category')) ? (string) $request->query('category') : null;
        $vatMode = (string) $request->attributes->get('storefront_vat_mode', 'excl');

        $payload = $this->predictiveSearch->suggest($q, $category, $vatMode);

        return response()->json($payload);
    }
}
