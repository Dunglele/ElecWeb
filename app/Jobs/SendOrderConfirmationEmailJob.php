<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\Auth\LaravelMailAdapter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendOrderConfirmationEmailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 120];

    public function __construct(
        public readonly int $orderId,
        public readonly string $recipientEmail,
    ) {}

    public function handle(LaravelMailAdapter $mailAdapter): void
    {
        $order = Order::find($this->orderId);
        if (! $order) {
            return;
        }

        $mailAdapter->sendOrderConfirmationEmail($order, $this->recipientEmail);

        Log::info('[ElecWeb] SendOrderConfirmationEmailJob dispatched email', [
            'order_code' => $order->order_code,
            'is_mock' => $mailAdapter->isMockMode(),
        ]);
    }
}
