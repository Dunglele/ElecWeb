<?php

namespace Tests\Support\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Testing-only job: fails on attempt 1, succeeds on attempt 2, recording a single audit row
 * so real `queue:work` retry behavior & non-duplication are proven end-to-end on MySQL 8.4.
 */
class FlakyOnceTestJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $markerKey) {}

    public function handle(): void
    {
        $attempt = $this->attempts();

        if ($attempt === 1) {
            throw new RuntimeException('Simulated transient failure on attempt 1');
        }

        DB::table('system_settings')->insert([
            'group' => 'test_queue',
            'key' => $this->markerKey,
            'value' => "succeeded_on_attempt_{$attempt}",
            'value_type' => 'string',
            'is_public' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
