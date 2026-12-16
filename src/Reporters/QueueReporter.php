<?php

namespace TfnSolutions\Monitor\Reporters;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Queue\Events\JobFailed;
use Throwable;
use TfnSolutions\Monitor\Level;
use TfnSolutions\Monitor\Monitor;

class QueueReporter
{
    public function __construct(
        private Monitor $monitor,
        private ExceptionReporter $exceptions,
        private Config $config,
    ) {}

    /** A job used up all its attempts and was moved to failed_jobs. */
    public function jobFailed(JobFailed $event): void
    {
        try {
            if (! $this->config->get('monitor.queue.report_failed_jobs', true)) {
                return;
            }

            $name = $event->job->resolveName();

            $alert = $this->exceptions
                ->describe($event->exception, 'Queue job failed: '.class_basename($name), Level::Critical)
                ->field('Job', $name)
                ->field('Connection / queue', $event->connectionName.' / '.$event->job->getQueue())
                ->field('Attempts', $event->job->attempts())
                ->field('Job ID', $event->job->getJobId())
                ->throttle('job:'.$name.':'.get_class($event->exception), (int) $this->config->get('monitor.queue.throttle_minutes', 10))
                ->thread('job-'.sha1($name));

            $this->monitor->send($alert);
            $this->exceptions->markHandled($event->exception);
        } catch (Throwable) {
            // Never break the worker.
        }
    }
}
