<?php

namespace TfnSolutions\Monitor\Reporters;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Contracts\Config\Repository as Config;
use Throwable;
use TfnSolutions\Monitor\Level;
use TfnSolutions\Monitor\Monitor;

class SchedulerReporter
{
    public function __construct(
        private Monitor $monitor,
        private ExceptionReporter $exceptions,
        private Config $config,
    ) {}

    /**
     * Fired for scheduled tasks that throw, and for commands that exit with a
     * non-zero code (Laravel wraps those in an exception before reporting).
     */
    public function taskFailed(ScheduledTaskFailed $event): void
    {
        try {
            if (! $this->config->get('monitor.scheduler.report_failed_tasks', true)) {
                return;
            }

            $task = $event->task;
            $name = $task->description ?: $task->getSummaryForDisplay();

            $alert = $this->exceptions
                ->describe($event->exception, 'Scheduled task failed: '.$name, Level::Error)
                ->field('Task', $task->getSummaryForDisplay())
                ->field('Schedule', $task->expression)
                ->field('Exit code', $task->exitCode)
                ->throttle('schedule:'.$name, (int) $this->config->get('monitor.exceptions.throttle_minutes', 10))
                ->thread('schedule-'.sha1($name));

            $this->monitor->send($alert);
            $this->exceptions->markHandled($event->exception);
        } catch (Throwable) {
            // Never break the scheduler.
        }
    }
}
