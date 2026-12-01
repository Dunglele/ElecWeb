<?php

namespace App\Jobs;

use App\Services\Payments\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ExpirePendingOrdersJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function handle(PaymentService $paymentService): void
    {
        $expired = $paymentService->expirePendingOrders();

        Log::info('[ElecWeb] ExpirePendingOrdersJob completed', [
            'expired_orders' => $expired,
        ]);
    }
}
