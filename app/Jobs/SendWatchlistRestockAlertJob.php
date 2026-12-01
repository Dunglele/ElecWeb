<?php

namespace App\Jobs;

use App\Mail\WatchlistRestockAlertMail;
use App\Models\Product;
use App\Models\UserNotificationPreference;
use App\Models\Watchlist;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class SendWatchlistRestockAlertJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $uniqueFor = 300;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(
        public readonly int $watchlistId,
        public readonly int $productId,
    ) {}

    public function uniqueId(): string
    {
        return "watchlist:{$this->watchlistId}:product:{$this->productId}";
    }

    public function handle(): void
    {
        // Atomic cache lock prevents 2 concurrent workers from sending duplicate restock alerts
        // for the same watchlist item simultaneously.
        $lock = Cache::lock("watchlist_restock_send:{$this->watchlistId}", 30);
        if (! $lock->get()) {
            return;
        }

        try {
            $watch = Watchlist::query()
                ->with(['user', 'product.inventoryBalance'])
                ->find($this->watchlistId);

            if ($watch === null || ! $watch->notify_on_restock || $watch->user === null) {
                return;
            }

            // Respect explicit user notification opt-out
            $notifPref = UserNotificationPreference::query()
                ->where('user_id', $watch->user_id)
                ->first();
            if ($notifPref !== null && ! $notifPref->email_stock_alerts) {
                return;
            }

            // Re-check 24h dedup window strictly inside the exclusive lock
            if ($watch->last_notified_at !== null && $watch->last_notified_at->gt(now()->subDay())) {
                return;
            }

            $product = $watch->product instanceof Product
                ? $watch->product
                : Product::with('inventoryBalance')->find($this->productId);

            if ($product === null || ! $product->is_active) {
                return;
            }

            $available = (int) ($product->inventoryBalance?->available ?? 0);
            if ($available <= 0) {
                return;
            }

            // Deliver via Laravel Mail (honors real SMTP or MAIL_MAILER=log mock).
            // ONLY mark `last_notified_at` AFTER Mail::send() succeeds so transport failures remain retry-safe!
            Mail::to((string) $watch->user->email)
                ->send(new WatchlistRestockAlertMail($watch->user, $product, $available));

            $watch->update(['last_notified_at' => now()]);
        } finally {
            $lock->release();
        }
    }
}
