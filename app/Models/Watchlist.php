<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Watchlist extends Model
{
    protected $fillable = [
        'user_id',
        'product_id',
        'notify_on_restock',
        'target_price',
        'last_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'notify_on_restock' => 'boolean',
            'target_price' => 'decimal:4',
            'last_notified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
