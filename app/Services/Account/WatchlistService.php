<?php

namespace App\Services\Account;

use App\Jobs\SendWatchlistRestockAlertJob;
use App\Models\Product;
use App\Models\UserNotificationPreference;
use App\Models\Watchlist;

class WatchlistService
{
    /**
     * Queue restock alerts for opt-in watchers when a product's available stock > 0.
     * Never marks `last_notified_at` synchronously before the queued delivery job succeeds.
     *
     * @return int number of queued restock alert jobs dispatched
     */
    public function dispatchRestockAlertsForProduct(Product $product): int
    {
        $product->loadMissing('inventoryBalance');
        $available = (int) ($product->inventoryBalance?->available ?? 0);
        if ($available <= 0) {
            return 0;
        }

        $watchers = Watchlist::query()
            ->where('product_id', $product->id)
            ->where('notify_on_restock', true)
            ->where(function ($q): void {
                $q->whereNull('last_notified_at')
                    ->orWhere('last_notified_at', '<', now()->subDay());
            })
            ->with('user:id,email,name')
            ->get();

        if ($watchers->isEmpty()) {
            return 0;
        }

        $optedOutUserIds = UserNotificationPreference::query()
            ->whereIn('user_id', $watchers->pluck('user_id')->all())
            ->where('email_stock_alerts', false)
            ->pluck('user_id')
            ->all();

        $dispatched = 0;
        foreach ($watchers as $watch) {
            if ($watch->user === null || in_array($watch->user_id, $optedOutUserIds, true)) {
                continue;
            }

            SendWatchlistRestockAlertJob::dispatch((int) $watch->id, (int) $product->id)->afterCommit();
            $dispatched++;
        }

        return $dispatched;
    }
}
