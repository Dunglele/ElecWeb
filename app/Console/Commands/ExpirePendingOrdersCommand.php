<?php

namespace App\Console\Commands;

use App\Jobs\ExpirePendingOrdersJob;
use App\Services\Payments\PaymentService;
use Illuminate\Console\Command;

class ExpirePendingOrdersCommand extends Command
{
    protected $signature = 'elecweb:expire-orders {--sync : Run expiration immediately instead of queueing a job}';

    protected $description = 'Expire unpaid pending_payment orders past TTL and release unshipped stock reservations.';

    public function handle(PaymentService $paymentService): int
    {
        if ((bool) $this->option('sync')) {
            $count = $paymentService->expirePendingOrders();
            $this->info("Expired {$count} pending order(s) synchronously.");

            return self::SUCCESS;
        }

        ExpirePendingOrdersJob::dispatch();
        $this->info('Dispatched ExpirePendingOrdersJob to queue.');

        return self::SUCCESS;
    }
}
