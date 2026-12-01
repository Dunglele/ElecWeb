<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryBalance extends Model
{
    protected $fillable = [
        'product_id',
        'on_hand',
        'reserved',
        'bin_location',
        'low_stock_threshold',
        'reorder_qty',
        'last_counted_at',
    ];

    protected function casts(): array
    {
        return [
            'on_hand' => 'integer',
            'reserved' => 'integer',
            'low_stock_threshold' => 'integer',
            'reorder_qty' => 'integer',
            'last_counted_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getAvailableAttribute(): int
    {
        return max(0, (int) $this->on_hand - (int) $this->reserved);
    }

    public function isLowStock(): bool
    {
        return $this->available <= (int) $this->low_stock_threshold;
    }

    public function satisfiesInvariant(): bool
    {
        return $this->on_hand >= 0
            && $this->reserved >= 0
            && $this->reserved <= $this->on_hand;
    }
}
