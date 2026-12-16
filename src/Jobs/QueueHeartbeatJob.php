<?php

namespace TfnSolutions\Monitor\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use TfnSolutions\Monitor\Support\Heartbeat;

/** Dispatched every minute; proves a worker is consuming the queue. */
class QueueHeartbeatJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(Heartbeat $heartbeat): void
    {
        $heartbeat->beat('queue');
    }
}
