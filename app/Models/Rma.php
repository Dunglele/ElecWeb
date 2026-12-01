<?php

namespace App\Models;

use App\Enums\RmaStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rma extends Model
{
    protected $fillable = [
        'rma_code',
        'order_id',
        'user_id',
        'status',
        'reason_category',
        'description',
        'resolution_type',
        'refund_amount',
        'restocked',
        'replacement_order_id',
        'evidence_paths_json',
        'reviewed_by',
        'reviewed_at',
        'admin_notes',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => RmaStatus::class,
            'refund_amount' => 'decimal:2',
            'restocked' => 'boolean',
            'evidence_paths_json' => 'array',
            'reviewed_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RmaItem::class);
    }

    public function replacementOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'replacement_order_id');
    }
}
