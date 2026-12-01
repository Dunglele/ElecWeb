<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class ProductCrossReference extends Model
{
    protected $fillable = [
        'product_id',
        'related_product_id',
        'relation_type',
        'target_brand_name',
        'target_mpn',
        'compatibility_notes',
        'is_verified',
    ];

    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $reference): void {
            if ($reference->related_product_id !== null && (int) $reference->related_product_id === (int) $reference->product_id) {
                throw new InvalidArgumentException('A product cannot cross-reference itself.');
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function relatedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'related_product_id');
    }
}
