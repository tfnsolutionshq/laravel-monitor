<?php

namespace TfnSolutions\Monitor\Console;

use Illuminate\Console\Command;
use TfnSolutions\Monitor\Monitor;
use TfnSolutions\Monitor\Support\TestAlert;

class TestCommand extends Command
{
    protected $signature = 'monitor:test
        {--exception : Send a sample exception alert instead of a plain test message}';

    protected $description = 'Send a test alert to the configured Google Chat webhook';

    public function handle(Monitor $monitor, TestAlert $testAlert): int
    {
        if (! $monitor->notifier()->isConfigured()) {
            $this->error('MONITOR_GOOGLE_CHAT_WEBHOOK is not set. Add it to .env, then run php artisan config:clear.');

            return self::FAILURE;
        }

        $alert = $testAlert->make('php artisan monitor:test', (bool) $this->option('exception'));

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
