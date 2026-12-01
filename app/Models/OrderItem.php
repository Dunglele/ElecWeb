<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'product_id',
        'sku_snapshot',
        'mpn_snapshot',
        'product_name_snapshot',
        'packaging_type_snapshot',
        'quantity',
        'unit_price_snapshot',
        'tier_min_qty_snapshot',
        'vat_rate_snapshot',
        'vat_amount_snapshot',
        'line_subtotal',
        'line_total',
        'customer_reference',
        'bin_location_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_snapshot' => 'decimal:4',
            'tier_min_qty_snapshot' => 'integer',
            'vat_rate_snapshot' => 'decimal:4',
            'vat_amount_snapshot' => 'decimal:2',
            'line_subtotal' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function reservation(): HasOne
    {
        return $this->hasOne(StockReservation::class);
    }
}
