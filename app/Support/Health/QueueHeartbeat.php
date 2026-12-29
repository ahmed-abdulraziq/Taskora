<?php

namespace App\Support\Health;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sent every minute by the scheduler; the queue worker running it shows
 * /up that the worker is alive (H15).
 */
class QueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(Health $health): void
    {
        $health->beat('queue');
    }
}
