<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAttributeValue extends Model
{
    protected $fillable = [
        'product_id',
        'attribute_id',
        'value_text',
        'value_numeric',
        'value_numeric_max',
        'display_unit',
    ];

    protected function casts(): array
    {
        return [
            'value_numeric' => 'decimal:12',
            'value_numeric_max' => 'decimal:12',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }
}
