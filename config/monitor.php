<?php

use TfnSolutions\Monitor\Checks;

return [

    /*
    |--------------------------------------------------------------------------
    | Master switch
    |--------------------------------------------------------------------------
    |
    | Alerts are only sent when the package is enabled, a webhook is set, and
    | the current APP_ENV is in the "environments" list. Health checks and
    | the health endpoint work in every environment.
    |
    */

    'enabled' => (bool) env('MONITOR_ENABLED', true),

    'environments' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('MONITOR_ENVIRONMENTS', 'production,staging'))
    ))),

    // Shown in every alert header. Defaults to APP_NAME.
    'app_name' => env('MONITOR_APP_NAME', env('APP_NAME', 'Laravel')),

    /*
    |--------------------------------------------------------------------------
    | Google Chat
    |--------------------------------------------------------------------------
    |
    | Create one in Google Chat: Space → Apps & integrations → Webhooks.
    | "critical_webhook_url" is optional: when set, critical alerts (failed
    | health checks, failed jobs) go to that space instead, e.g. an on-call
    | space with notifications turned on.
    |
    */

    'google_chat' => [
        'webhook_url' => env('MONITOR_GOOGLE_CHAT_WEBHOOK'),
        'critical_webhook_url' => env('MONITOR_GOOGLE_CHAT_CRITICAL_WEBHOOK'),
        'timeout' => (int) env('MONITOR_GOOGLE_CHAT_TIMEOUT', 5),

        // Repeats of the same problem are posted as replies in one thread.
        'threaded' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache store
    |--------------------------------------------------------------------------
    |
    | Used for throttling and heartbeats. null = the app's default cache
    | store (CACHE_STORE), which the web server, scheduler and queue workers
    | all share. If that store is unreachable (e.g. the database or Redis is
    | down) monitoring falls back to the "file" store so alerts still go out.
    |
    | Avoid "file" as the main store when PHP-FPM and the workers run as
    | different users: each creates cache folders the other cannot write to.
    |
    */

    'cache_store' => env('MONITOR_CACHE_STORE'),

    /*
    |--------------------------------------------------------------------------
    | Exceptions
    |--------------------------------------------------------------------------
    |
    | Every exception that Laravel reports (anything not in the handler's
    | dontReport list, which already skips 404s and validation errors) is
    | sent to Google Chat. The same exception (class + file + line) is sent at
    | most once per throttle window; later alerts show how many were muted.
    |
    */

    'exceptions' => [
        'enabled' => (bool) env('MONITOR_EXCEPTIONS', true),
        'throttle_minutes' => (int) env('MONITOR_THROTTLE_MINUTES', 10),
        'trace_lines' => 8,

        // Exception classes (and their subclasses) that never alert.
        'ignore' => [
            // \Illuminate\Session\TokenMismatchException::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    */

    'queue' => [
        // Alert when a job permanently fails (all attempts used up).
        'report_failed_jobs' => true,
        'throttle_minutes' => 10,

        // Every minute the scheduler dispatches a tiny job. If no worker has
        // run it within "max_heartbeat_age_minutes", the queue check fails.
        'heartbeat' => (bool) env('MONITOR_QUEUE_HEARTBEAT', true),
        'heartbeat_connection' => env('MONITOR_QUEUE_CONNECTION'),
        'heartbeat_queue' => env('MONITOR_QUEUE_NAME'),
        'max_heartbeat_age_minutes' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduler
    |--------------------------------------------------------------------------
    |
    | Failed scheduled tasks (exceptions and non-zero exit codes) alert. The
    | scheduler also records a heartbeat every minute; the health endpoint
    | reports it, so an external uptime monitor notices a dead cron.
    |
    */

    'scheduler' => [
        'report_failed_tasks' => true,
        'heartbeat' => true,
        'max_heartbeat_age_minutes' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Health checks
    |--------------------------------------------------------------------------
    |
    | Run by `php artisan monitor:check` (scheduled automatically) and by the
    | health endpoint. Alerts fire when a check changes state (ok → failing,
    | failing → recovered), and again every "renotify_after_minutes" while a
    | check stays broken. Add your own checks by extending
    | TfnSolutions\Monitor\Checks\Check and listing them here.
    |
    */

    'checks' => [
        Checks\DatabaseCheck::class => [
            'connections' => [null], // null = default connection
        ],
        Checks\CacheCheck::class => [
            'store' => null, // null = default cache store
        ],
        Checks\StorageCheck::class => [
            'disks' => [null], // null = default filesystem disk
        ],
        Checks\DiskSpaceCheck::class => [
            'path' => null, // null = base_path()
            'warn_percent' => 80,
            'fail_percent' => 90,
        ],
        Checks\QueueHeartbeatCheck::class => [],
        Checks\SchedulerHeartbeatCheck::class => [],
        Checks\SslCertificateCheck::class => [
            'url' => env('APP_URL'),
            'warn_days' => 14,
            'fail_days' => 3,
        ],
    ],

    'check_cron' => env('MONITOR_CHECK_CRON', '*/5 * * * *'),

    'renotify_after_minutes' => 60,

    /*
    |--------------------------------------------------------------------------
    | Scheduling
    |--------------------------------------------------------------------------
    |
    | When true, the package adds its heartbeat and monitor:check tasks to the
    | app's scheduler. The server only needs the usual Laravel cron entry:
    | * * * * * php /path/to/artisan schedule:run
    |
    */

    'schedule' => true,

    /*
    |--------------------------------------------------------------------------
    | Health endpoint
    |--------------------------------------------------------------------------
    |
    | GET /{path} returns 200 when healthy and 503 when a check fails, so it
    | can be watched by UptimeRobot, Better Stack, etc. Without the token only
    | the overall status is returned. With ?token=... or an X-Monitor-Token
    | header, each check's result is included.
    |
    */

    'health' => [
        'enabled' => (bool) env('MONITOR_HEALTH_ENABLED', true),
        'path' => env('MONITOR_HEALTH_PATH', 'monitor/health'),
        'token' => env('MONITOR_HEALTH_TOKEN'),
        'middleware' => [],
        'cache_seconds' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Test endpoint
    |--------------------------------------------------------------------------
    |
    | GET or POST /{path}?token=... sends a test alert to Google Chat, so a
    | deployed app can be verified without SSH. Add &type=exception for a
    | sample exception card. Uses MONITOR_TEST_TOKEN, or MONITOR_HEALTH_TOKEN
    | when that is empty. With no token at all the route returns 404.
    | Limited to one test alert every 30 seconds.
    |
    */

    'test_endpoint' => [
        'enabled' => (bool) env('MONITOR_TEST_ENDPOINT', true),
        'path' => env('MONITOR_TEST_PATH', 'monitor/test'),
        'token' => env('MONITOR_TEST_TOKEN'),
        'middleware' => [],
    ],

];
