<?php

namespace TfnSolutions\Monitor\Checks;

class QueueHeartbeatCheck extends HeartbeatCheck
{
    public function name(): string
    {
        return 'queue';
    }

    public function run(): Result
    {
        if (! config('monitor.queue.heartbeat', true)) {
            return Result::ok('Queue heartbeat disabled');
        }

        $connection = config('monitor.queue.heartbeat_connection') ?? config('queue.default');

        if (in_array(config("queue.connections.{$connection}.driver"), ['sync', 'null'], true)) {
            return Result::ok("Queue connection [{$connection}] runs jobs inline; no worker needed");
        }

        return parent::run();
    }

    protected function heartbeatName(): string
    {
        return 'queue';
    }

    protected function maxAgeMinutes(): int
    {
        return (int) config('monitor.queue.max_heartbeat_age_minutes', 10);
    }

    protected function deadMessage(): string
    {
        return 'Is a queue worker running (php artisan queue:work / Supervisor)?';
    }
}
