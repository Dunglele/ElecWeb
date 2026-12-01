<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id',
        'brand_id',
        'elecweb_sku',
        'mpn',
        'mpn_normalized',
        'slug',
        'name',
        'short_description',
        'description',
        'lifecycle_status',
        'packaging_type',
        'moq',
        'order_multiple',
        'rohs_compliant',
        'rohs_status',
        'esd_sensitive',
        'vat_rate',
        'base_price',
        'currency',
        'lead_time_days',
        'weight_grams',
        'image_path',
        'pinout_image_path',
        'is_new',
        'is_featured',
        'is_active',
        'meta_title',
        'meta_description',
    ];

    protected function casts(): array
    {
        return [
            'moq' => 'integer',
            'order_multiple' => 'integer',
            'rohs_compliant' => 'boolean',
            'esd_sensitive' => 'boolean',
            'vat_rate' => 'decimal:4',
            'base_price' => 'decimal:4',
            'lead_time_days' => 'integer',
            'weight_grams' => 'decimal:2',
            'is_new' => 'boolean',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $product): void {
            if (filled($product->mpn)) {
                $product->mpn_normalized = self::normalizeMpn($product->mpn);
            }
        });
    }

    public static function normalizeMpn(string $mpn): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $mpn));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function priceTiers(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class)->orderBy('min_qty');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProductDocument::class)->orderBy('sort_order');
    }

    public function crossReferences(): HasMany
    {
        return $this->hasMany(ProductCrossReference::class);
    }

    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }

    public function inventoryBalance(): HasOne
    {
        return $this->hasOne(InventoryBalance::class);
    }

    public function stockLedgerEntries(): HasMany
    {
        return $this->hasMany(StockLedger::class)->orderByDesc('id');
    }

    public function isValidOrderQuantity(int $quantity): bool
    {
        if ($quantity < $this->moq) {
            return false;
        }

        $multiple = max(1, (int) $this->order_multiple);

        return ($quantity % $multiple) === 0;
    }

    /**
     * Resolve exact unit price (DECIMAL string with 4 decimal places) for a given quantity.
     *
     * @return array{unit_price: string, tier_min_qty: int}
     */
    public function resolveTierPricing(int $quantity): array
    {
        $tiers = $this->relationLoaded('priceTiers')
            ? $this->priceTiers
            : $this->priceTiers()->get();

        $matched = $tiers
            ->filter(fn (ProductPriceTier $tier): bool => $tier->min_qty <= $quantity)
            ->sortByDesc('min_qty')
            ->first();

        if ($matched !== null) {
            return [
                'unit_price' => self::roundDecimalHalfUp((string) $matched->unit_price, 4),
                'tier_min_qty' => (int) $matched->min_qty,
            ];
        }

        return [
            'unit_price' => self::roundDecimalHalfUp((string) $this->base_price, 4),
            'tier_min_qty' => 1,
        ];
    }

    /**
     * Preserve intermediate unit-price precision (default 4 decimal places, HALF_UP)
     * instead of truncating to 2 decimals. Rounding to 2 decimals occurs at line/order totals.
     */
    public function calculatePriceWithVat(string $unitPriceExclVat, int $scale = 4): string
    {
        $rate = (string) ($this->vat_rate ?? '0.1000');
        $raw = bcmul($unitPriceExclVat, bcadd('1', $rate, 6), $scale + 4);

        return self::roundDecimalHalfUp($raw, $scale);
    }

    /**
     * Compute exact line pricing using 4dp unit prices and HALF_UP rounding to 2dp at line total.
     *
     * @return array{
     *   tier_min_qty: int,
     *   unit_price_excl_vat: string,
     *   unit_price_incl_vat: string,
     *   vat_rate: string,
     *   line_subtotal: string,
     *   line_vat: string,
     *   line_total: string
     * }
     */
    public function calculateLinePricing(int $quantity): array
    {
        $resolved = $this->resolveTierPricing($quantity);
        $unitExcl = $resolved['unit_price'];
        $rate = self::roundDecimalHalfUp((string) ($this->vat_rate ?? '0.1000'), 4);
        $unitIncl = $this->calculatePriceWithVat($unitExcl, 4);

        $rawSubtotal = bcmul($unitExcl, (string) $quantity, 6);
        $lineSubtotal = self::roundDecimalHalfUp($rawSubtotal, 2);

        $rawVat = bcmul($rawSubtotal, $rate, 6);
        $lineVat = self::roundDecimalHalfUp($rawVat, 2);

        $lineTotal = bcadd($lineSubtotal, $lineVat, 2);

        return [
            'tier_min_qty' => $resolved['tier_min_qty'],
            'unit_price_excl_vat' => $unitExcl,
            'unit_price_incl_vat' => $unitIncl,
            'vat_rate' => $rate,
            'line_subtotal' => $lineSubtotal,
            'line_vat' => $lineVat,
            'line_total' => $lineTotal,
        ];
    }

    public static function roundDecimalHalfUp(string $value, int $scale): string
    {
        $negative = str_starts_with(trim($value), '-');
        $absValue = $negative ? ltrim(trim($value), '-') : trim($value);
        $factor = '0.'.str_repeat('0', $scale).'5';
        $rounded = bcadd($absValue, $factor, $scale);

        return ($negative && bccomp($rounded, '0', $scale) !== 0) ? '-'.$rounded : $rounded;
    }
}
