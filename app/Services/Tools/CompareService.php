<?php

namespace App\Services\Tools;

use App\Models\Product;
use Illuminate\Support\Collection;

class CompareService
{
    public const MAX_COMPARE_ITEMS = 5;

    /**
     * Load 0..5 unique active products in requested order with all relations required by storefront.compare.
     *
     * @return Collection<int, Product>
     */
    public function resolveProducts(mixed $rawIds): Collection
    {
        $ids = $this->parseIds($rawIds);
        if ($ids === []) {
            return collect();
        }

        $productsById = Product::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->where('lifecycle_status', '!=', 'draft')
            ->with([
                'brand',
                'priceTiers',
                'inventoryBalance',
                'documents',
                'attributeValues.attribute',
            ])
            ->get()
            ->keyBy('id');

        $ordered = collect();
        foreach ($ids as $id) {
            if ($productsById->has($id)) {
                $ordered->push($productsById->get($id));
            }
        }

        return $ordered;
    }

    /**
     * @return list<int>
     */
    private function parseIds(mixed $rawIds): array
    {
        $candidates = [];

        if (is_array($rawIds)) {
            $candidates = $rawIds;
        } elseif (is_string($rawIds) && trim($rawIds) !== '') {
            $candidates = explode(',', $rawIds);
        } elseif (is_int($rawIds)) {
            $candidates = [$rawIds];
        }

        $ids = [];
        foreach ($candidates as $val) {
            if (is_numeric($val)) {
                $intVal = (int) $val;
                if ($intVal > 0 && ! in_array($intVal, $ids, true)) {
                    $ids[] = $intVal;
                }
            }
            if (count($ids) >= self::MAX_COMPARE_ITEMS) {
                break;
            }
        }

        return $ids;
    }
}
