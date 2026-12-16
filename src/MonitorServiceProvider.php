<?php

namespace TfnSolutions\Monitor;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Bus\Dispatcher as BusDispatcher;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher as Events;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Throwable;
use TfnSolutions\Monitor\Checks\Runner;
use TfnSolutions\Monitor\Http\Controllers\HealthController;
use TfnSolutions\Monitor\Http\Controllers\TestAlertController;
use TfnSolutions\Monitor\Jobs\QueueHeartbeatJob;
use TfnSolutions\Monitor\Notifiers\GoogleChatNotifier;
use TfnSolutions\Monitor\Notifiers\Notifier;
use TfnSolutions\Monitor\Reporters\ExceptionReporter;
use TfnSolutions\Monitor\Reporters\QueueReporter;
use TfnSolutions\Monitor\Reporters\SchedulerReporter;
use TfnSolutions\Monitor\Support\Heartbeat;
use TfnSolutions\Monitor\Support\Store;
use TfnSolutions\Monitor\Support\Throttle;

class MonitorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/monitor.php', 'monitor');

        $this->app->singleton(Store::class, fn ($app) => new Store($app['cache'], $app['config']->get('monitor.cache_store')));
        $this->app->singleton(Throttle::class);
        $this->app->singleton(Heartbeat::class);

        $this->app->singleton(Notifier::class, fn ($app) => new GoogleChatNotifier(
            $app->make(HttpFactory::class),
            (array) $app['config']->get('monitor.google_chat', []),
            (string) $app['config']->get('monitor.app_name', 'Laravel'),
            (string) $app->environment(),
            $app['config']->get('app.url'),
        ));

        $this->app->singleton(Monitor::class, fn ($app) => new Monitor(
            $app->make(Notifier::class),
            $app->make(Throttle::class),
            $app['config'],
            (string) $app->environment(),
        ));

        $this->app->singleton(ExceptionReporter::class);
        $this->app->singleton(QueueReporter::class);
        $this->app->singleton(SchedulerReporter::class);
        $this->app->singleton(Runner::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/monitor.php' => config_path('monitor.php')], 'monitor-config');

            $this->commands([
                Console\InstallCommand::class,
                Console\TestCommand::class,
                Console\CheckCommand::class,
            ]);
        }

        $this->registerExceptionReporting();
        $this->registerEventListeners();
        $this->registerSchedule();
        $this->registerRoutes();
    }

    private function registerExceptionReporting(): void
    {
        $this->callAfterResolving(ExceptionHandler::class, function ($handler) {
            if (! method_exists($handler, 'reportable')) {
                return;
            }

            // Returning nothing lets Laravel continue with its normal logging.
            $handler->reportable(function (Throwable $e): void {
                $this->app->make(ExceptionReporter::class)->report($e);
            });
        });
    }

    private function registerEventListeners(): void
    {
        $events = $this->app->make(Events::class);

        $events->listen(JobFailed::class, fn (JobFailed $event) => $this->app->make(QueueReporter::class)->jobFailed($event));
        $events->listen(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $event) => $this->app->make(SchedulerReporter::class)->taskFailed($event));
    }

    private function registerSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $config = $this->app['config'];

            if (! $config->get('monitor.schedule', true)) {
                return;
            }

            if ($config->get('monitor.scheduler.heartbeat', true)) {
                $schedule->call(fn () => $this->app->make(Heartbeat::class)->beat('scheduler'))
                    ->everyMinute()
                    ->name('monitor:scheduler-heartbeat');
            }

            if ($config->get('monitor.queue.heartbeat', true)) {
                $schedule->call(function () use ($config) {
                    $job = new QueueHeartbeatJob;
                    $job->onConnection($config->get('monitor.queue.heartbeat_connection'));
                    $job->onQueue($config->get('monitor.queue.heartbeat_queue'));
                    $this->app->make(BusDispatcher::class)->dispatch($job);
                })->everyMinute()->name('monitor:queue-heartbeat');
            }

            $schedule->command('monitor:check')->cron((string) $config->get('monitor.check_cron', '*/5 * * * *'));
        });
    }

    private function registerRoutes(): void
    {
        $config = $this->app['config'];

        if (method_exists($this->app, 'routesAreCached') && $this->app->routesAreCached()) {
            return;
        }

        if ($config->get('monitor.health.enabled', true)) {
            Route::middleware((array) $config->get('monitor.health.middleware', []))
                ->get((string) $config->get('monitor.health.path', 'monitor/health'), HealthController::class)
                ->name('monitor.health');
        }

        if ($config->get('monitor.test_endpoint.enabled', true)) {
            Route::middleware((array) $config->get('monitor.test_endpoint.middleware', []))
                ->match(['GET', 'POST'], (string) $config->get('monitor.test_endpoint.path', 'monitor/test'), TestAlertController::class)
                ->name('monitor.test');
        }
    }
}
