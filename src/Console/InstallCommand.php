<?php

namespace TfnSolutions\Monitor\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

class InstallCommand extends Command
{
    protected $signature = 'monitor:install
        {--webhook= : Google Chat webhook URL to write into .env}
        {--publish : Also publish config/monitor.php for customisation}';

    protected $description = 'Add the monitor settings to .env and .env.example';

    public function handle(): int
    {
        $this->addToEnv(base_path('.env.example'), [
            'MONITOR_GOOGLE_CHAT_WEBHOOK' => '',
            'MONITOR_HEALTH_TOKEN' => '',
        ]);

        if (file_exists(base_path('.env'))) {
            $this->addToEnv(base_path('.env'), [
                'MONITOR_GOOGLE_CHAT_WEBHOOK' => (string) $this->option('webhook'),
                'MONITOR_HEALTH_TOKEN' => Str::random(40),
            ]);
        }

        if ($this->option('publish')) {
            $this->call('vendor:publish', ['--tag' => 'monitor-config']);
        }

        $this->newLine();
        $this->components->info('Monitor installed. Remaining steps:');
        $this->components->bulletList([
            'Set MONITOR_GOOGLE_CHAT_WEBHOOK in .env (Google Chat → Space → Apps & integrations → Webhooks)',
            'Run php artisan monitor:test to confirm alerts arrive',
            'Make sure cron runs: * * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1',
            'Make sure a queue worker runs (Supervisor: php artisan queue:work)',
            'Point your uptime monitor at '.$this->url((string) config('monitor.health.path')),
            'After deploying, open '.$this->url((string) config('monitor.test_endpoint.path')).'?token=<MONITOR_HEALTH_TOKEN> to confirm the server can reach Google Chat',
        ]);

        return self::SUCCESS;
    }

    private function url(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    /** @param array<string, string> $values */
    private function addToEnv(string $path, array $values): void
    {
        $contents = file_exists($path) ? (string) file_get_contents($path) : '';
        $missing = array_filter(
            $values,
            fn ($key) => ! preg_match('/^'.preg_quote($key, '/').'=/m', $contents),
            ARRAY_FILTER_USE_KEY,
        );

        if ($missing === []) {
            $this->components->twoColumnDetail(basename($path), '<fg=gray>already configured</>');

            return;
        }

        $block = "\n# Monitoring (tfnsolutionshq/laravel-monitor)\n";
        foreach ($missing as $key => $value) {
            $block .= $key.'='.$value."\n";
        }

        file_put_contents($path, rtrim($contents, "\n")."\n".$block);
        $this->components->twoColumnDetail(basename($path), '<fg=green>added '.implode(', ', array_keys($missing)).'</>');
    }
}
