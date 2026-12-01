<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BomItem extends Model
{
    protected $fillable = [
        'bom_id',
        'line_number',
        'raw_mpn',
        'raw_description',
        'designator',
        'quantity_per_board',
        'matched_product_id',
        'match_status',
        'suggested_product_id',
        'unit_price_cached',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'line_number' => 'integer',
            'quantity_per_board' => 'integer',
            'unit_price_cached' => 'decimal:4',
        ];
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class);
    }

    public function matchedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'matched_product_id');
    }

    public function suggestedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'suggested_product_id');
    }
}
