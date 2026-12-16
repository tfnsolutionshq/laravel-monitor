<?php

namespace TfnSolutions\Monitor\Checks;

class SchedulerHeartbeatCheck extends HeartbeatCheck
{
    public function name(): string
    {
        return 'scheduler';
    }

    public function run(): Result
    {
        if (! config('monitor.scheduler.heartbeat', true) || ! config('monitor.schedule', true)) {
            return Result::ok('Scheduler heartbeat disabled');
        }

        return parent::run();
    }

    protected function heartbeatName(): string
    {
        return 'scheduler';
    }

    protected function maxAgeMinutes(): int
    {
        return (int) config('monitor.scheduler.max_heartbeat_age_minutes', 5);
    }

    protected function deadMessage(): string
    {
        return 'Is the cron entry for "php artisan schedule:run" installed?';
    }
}
