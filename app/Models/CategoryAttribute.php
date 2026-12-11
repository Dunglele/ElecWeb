<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Explicit MongoDB collection model replacing the SQL `category_attributes` pivot table
 * so parametric filter/table metadata (`is_filterable`, `show_in_table`, `is_required`, `display_order`)
 * is preserved faithfully in MongoDB.
 */
class CategoryAttribute extends BaseMongoModel
{
    protected $table = 'category_attributes';

    protected $fillable = [
        'category_id',
        'attribute_id',
        'is_filterable',
        'show_in_table',
        'is_required',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'attribute_id' => 'integer',
            'is_filterable' => 'boolean',
            'show_in_table' => 'boolean',
            'is_required' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }
}
