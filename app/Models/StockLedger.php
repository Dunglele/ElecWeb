<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLedger extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'stock_ledger';

    protected $fillable = [
        'product_id',
        'movement_type',
        'delta_on_hand',
        'delta_reserved',
        'balance_on_hand_after',
        'balance_reserved_after',
        'reference_type',
        'reference_id',
        'idempotency_guard_key',
        'actor_id',
        'note',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'movement_type' => StockMovementType::class,
            'delta_on_hand' => 'integer',
            'delta_reserved' => 'integer',
            'balance_on_hand_after' => 'integer',
            'balance_reserved_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
