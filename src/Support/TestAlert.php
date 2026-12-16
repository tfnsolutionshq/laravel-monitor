<?php

namespace TfnSolutions\Monitor\Support;

use RuntimeException;
use TfnSolutions\Monitor\Alert;
use TfnSolutions\Monitor\Level;
use TfnSolutions\Monitor\Monitor;
use TfnSolutions\Monitor\Reporters\ExceptionReporter;

/** Builds the alert sent by `monitor:test` and the test endpoint. */
class TestAlert
{
    public function __construct(
        private Monitor $monitor,
        private ExceptionReporter $exceptions,
    ) {}

    /** @param string $source where the test was triggered, e.g. "php artisan monitor:test" */
    public function make(string $source, bool $exception = false): Alert
    {
        $appName = (string) config('monitor.app_name');

        if ($exception) {
            return $this->exceptions
                ->describe(new RuntimeException("This is a test exception from {$source}."), "Test exception from {$appName}")
                ->field('Triggered by', $source);
        }

        return Alert::make('Monitoring is connected', Level::Info)
            ->message("Test alert from {$source}. Exceptions, failed jobs, failed scheduled tasks and health checks for {$appName} will be posted here.")
            ->field('Triggered by', $source)
            ->field('Alerts enabled in', implode(', ', (array) config('monitor.environments')))
            ->field('Alerts active here', $this->monitor->shouldNotify() ? 'yes' : 'no (APP_ENV='.app()->environment().')');
    }
}
