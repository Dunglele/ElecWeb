<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bom extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'description',
        'board_multiplier',
        'share_token',
        'is_public_readonly',
        'source_filename',
        'estimated_total',
        'last_matched_at',
    ];

    protected function casts(): array
    {
        return [
            'board_multiplier' => 'integer',
            'is_public_readonly' => 'boolean',
            'estimated_total' => 'decimal:2',
            'last_matched_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BomItem::class)->orderBy('line_number');
    }
}
