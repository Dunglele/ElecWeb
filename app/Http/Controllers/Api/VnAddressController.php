<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Address\VnAddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VnAddressController extends Controller
{
    public function __construct(
        private readonly VnAddressService $vnAddressService,
    ) {}

    public function provinces(Request $request): JsonResponse
    {
        $q = $request->query('q');
        $queryStr = is_scalar($q) ? trim((string) $q) : null;
        $enabled = $this->vnAddressService->isTwoLevelEnabled();
        $dataset = $this->vnAddressService->activeDataset();

        return response()->json([
            'enabled' => $enabled,
            'dataset_version' => $dataset?->version,
            'effective_date' => $dataset?->effective_date?->toDateString(),
            'items' => $enabled ? $this->vnAddressService->provinces($queryStr) : [],
        ]);
    }

    public function wards(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'province_code' => ['required', 'string', 'max:16'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $provinceCode = trim((string) $validated['province_code']);
        $q = isset($validated['q']) ? trim((string) $validated['q']) : null;
        $enabled = $this->vnAddressService->isTwoLevelEnabled();
        $dataset = $this->vnAddressService->activeDataset();

        return response()->json([
            'enabled' => $enabled,
            'dataset_version' => $dataset?->version,
            'province_code' => $provinceCode,
            'items' => $enabled ? $this->vnAddressService->wards($provinceCode, $q) : [],
        ]);
    }
}
