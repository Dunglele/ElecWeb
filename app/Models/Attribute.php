<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Attribute extends BaseMongoModel
{
    protected $fillable = [
        'code',
        'name',
        'unit',
        'base_unit',
        'data_type',
        'filter_type',
        'is_sortable',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_sortable' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, null, 'attribute_ids', 'category_ids');
    }

    public function categoryAttributes(): HasMany
    {
        return $this->hasMany(CategoryAttribute::class)->orderBy('display_order');
    }

    public function productValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }
}
