<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched after commit whenever a product's available stock (`on_hand - reserved`)
 * transitions from <= 0 to > 0 (e.g. receipt, adjustment, RMA restock, or reservation release).
 * Watchlist alert jobs subscribe to this event.
 */
class ProductStockBecameAvailable
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $productId,
        public readonly int $availableAfter,
        public readonly string $reason,
    ) {}
}
