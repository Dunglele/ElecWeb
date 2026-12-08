<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VnAddressDataset extends Model
{
    protected $table = 'vn_address_datasets';

    protected $fillable = [
        'version',
        'latest_decree',
        'source_url',
        'effective_date',
        'retrieved_at',
        'checksum',
        'province_count',
        'ward_count',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'effective_date' => 'date',
            'retrieved_at' => 'datetime',
            'province_count' => 'integer',
            'ward_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function units(): HasMany
    {
        return $this->hasMany(VnAdminUnit::class, 'dataset_version', 'version');
    }
}
