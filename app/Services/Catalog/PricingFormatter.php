<?php

namespace App\Services\Catalog;

use App\Models\Product;

class PricingFormatter
{
    /**
     * Resolve display unit price string from Product's authoritative tier & VAT pricing logic.
     */
    public function formatStartingPrice(Product $product, string $vatMode = 'excl'): string
    {
        $moq = max(1, (int) ($product->moq ?? 1));
        $tier = $product->resolveTierPricing($moq);
        $unitExcl = $tier['unit_price'];

        $unitAmount = $vatMode === 'incl'
            ? $product->calculatePriceWithVat($unitExcl, 4)
            : $unitExcl;

        return $this->formatVnd($unitAmount);
    }

    public function formatVnd(string $decimalAmount): string
    {
        $rounded = (int) Product::roundDecimalHalfUp($decimalAmount, 0);

        return number_format($rounded, 0, ',', '.').' ₫';
    }

    public function formatStockText(Product $product): string
    {
        $available = (int) ($product->inventoryBalance?->available ?? 0);

        if ($available > 0) {
            return number_format($available).' '.__('ui.status.in_stock');
        }

        return __('ui.status.out_of_stock');
    }
}
