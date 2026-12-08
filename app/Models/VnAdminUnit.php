<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VnAdminUnit extends Model
{
    protected $table = 'vn_admin_units';

    protected $fillable = [
        'code',
        'level',
        'parent_code',
        'name',
        'unit_type',
        'postal_code',
        'search_text',
        'dataset_version',
        'status',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'code' => 'string',
            'parent_code' => 'string',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeProvinces(Builder $query): Builder
    {
        return $query->where('level', 'province');
    }

    public function scopeWards(Builder $query): Builder
    {
        return $query->where('level', 'ward');
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(VnAddressDataset::class, 'dataset_version', 'version');
    }

    public function parentProvince(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_code', 'code')
            ->where('level', 'province');
    }

    public function childWards(): HasMany
    {
        return $this->hasMany(self::class, 'parent_code', 'code')
            ->where('level', 'ward');
    }
}
