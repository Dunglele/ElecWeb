<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryReceipt extends Model
{
    protected $fillable = [
        'receipt_number',
        'supplier_id',
        'received_by',
        'status',
        'currency',
        'total_cost',
        'reference_no',
        'notes',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'total_cost' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryReceiptItem::class, 'receipt_id');
    }
}
