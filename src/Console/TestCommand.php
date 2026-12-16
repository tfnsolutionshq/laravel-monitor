<?php

namespace TfnSolutions\Monitor\Console;

use Illuminate\Console\Command;
use RuntimeException;
use TfnSolutions\Monitor\Alert;
use TfnSolutions\Monitor\Level;
use TfnSolutions\Monitor\Monitor;
use TfnSolutions\Monitor\Reporters\ExceptionReporter;

class TestCommand extends Command
{
    protected $signature = 'monitor:test
        {--exception : Send a sample exception alert instead of a plain test message}';

    protected $description = 'Send a test alert to the configured Google Chat webhook';

    public function handle(Monitor $monitor, ExceptionReporter $exceptions): int
    {
        if (! $monitor->notifier()->isConfigured()) {
            $this->error('MONITOR_GOOGLE_CHAT_WEBHOOK is not set. Add it to .env, then run php artisan config:clear.');

            return self::FAILURE;
        }

        $alert = $this->option('exception')
            ? $exceptions->describe(new RuntimeException('This is a test exception from monitor:test.'), 'Test exception from '.config('monitor.app_name'))
            : Alert::make('Monitoring is connected', Level::Info)
                ->message('Test alert from php artisan monitor:test. Exceptions, failed jobs, failed scheduled tasks and health checks for this app will be posted here.')
                ->field('Alerts enabled in', implode(', ', (array) config('monitor.environments')))
                ->field('Alerts active here', $monitor->shouldNotify() ? 'yes' : 'no (APP_ENV='.app()->environment().')');

        // force: deliver even when this environment does not normally send alerts.
        if (! $monitor->send($alert, force: true)) {
            $this->error('Google Chat rejected the alert. Check the webhook URL; details are in the application log.');

            return self::FAILURE;
        }

        $this->info('Test alert sent. Check your Google Chat space.');

        if (! $monitor->shouldNotify()) {
            $this->warn('Note: real alerts are OFF in this environment ('.app()->environment().'). They are sent in: '.implode(', ', (array) config('monitor.environments')).'.');
        }

        return self::SUCCESS;
    }
}
