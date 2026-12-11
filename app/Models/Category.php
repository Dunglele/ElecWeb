<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends BaseMongoModel
{
    protected $fillable = [
        'parent_id',
        'code',
        'name',
        'slug',
        'description',
        'icon_name',
        'image_path',
        'level',
        'sort_order',
        'is_active',
        'meta_title',
        'meta_description',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function attributes(): BelongsToMany
    {
        return $this->belongsToMany(Attribute::class, null, 'category_ids', 'attribute_ids');
    }

    public function categoryAttributes(): HasMany
    {
        return $this->hasMany(CategoryAttribute::class)->orderBy('display_order');
    }

    /**
     * Sync both the MongoDB `category_attributes` metadata collection and the `attributes` relation.
     *
     * @param  array<int, array{is_filterable?: bool, show_in_table?: bool, is_required?: bool, display_order?: int}>  $syncPayload
     */
    public function syncCategoryAttributes(array $syncPayload): void
    {
        $categoryId = (int) $this->id;
        $attributeIds = array_values(array_unique(array_map('intval', array_keys($syncPayload))));

        CategoryAttribute::query()->where('category_id', $categoryId)->delete();

        $order = 0;
        foreach ($syncPayload as $attributeId => $meta) {
            $order++;
            CategoryAttribute::create([
                'category_id' => $categoryId,
                'attribute_id' => (int) $attributeId,
                'is_filterable' => (bool) ($meta['is_filterable'] ?? true),
                'show_in_table' => (bool) ($meta['show_in_table'] ?? true),
                'is_required' => (bool) ($meta['is_required'] ?? false),
                'display_order' => (int) ($meta['display_order'] ?? $order),
            ]);
        }

        $this->attributes()->sync($attributeIds);
    }
}
