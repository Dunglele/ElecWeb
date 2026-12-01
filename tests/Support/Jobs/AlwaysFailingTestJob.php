<?php

namespace Tests\Support\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Testing-only job: always fails so real `queue:work --tries=2` exhausts retries
 * and inserts the failure into `failed_jobs` automatically.
 */
class AlwaysFailingTestJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public readonly string $reason = 'Simulated permanent failure') {}

    public function handle(): void
    {
        throw new RuntimeException($this->reason);
    }
}
