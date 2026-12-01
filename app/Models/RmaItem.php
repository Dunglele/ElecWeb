<?php

namespace App\Models;

use App\Enums\RmaStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RmaItem extends Model
{
    protected $fillable = [
        'rma_id',
        'order_item_id',
        'product_id',
        'quantity',
        'condition_status',
        'restockable',
        'restocked_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'restockable' => 'boolean',
            'restocked_at' => 'datetime',
        ];
    }

    public function rma(): BelongsTo
    {
        return $this->belongsTo(Rma::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public static function cumulativeRequestedQuantity(int $orderItemId): int
    {
        return (int) self::query()
            ->where('order_item_id', $orderItemId)
            ->whereHas('rma', fn ($q) => $q->whereNotIn('status', [
                RmaStatus::Rejected->value,
                RmaStatus::Cancelled->value,
            ]))
            ->sum('quantity');
    }

    public static function remainingReturnableQuantity(OrderItem $orderItem): int
    {
        return max(0, (int) $orderItem->quantity - self::cumulativeRequestedQuantity($orderItem->id));
    }
}
