# tfnsolutionshq/laravel-monitor

Drop-in production monitoring for TFN Laravel apps (Laravel 11 and 12, PHP 8.2+).
Install it, paste a Google Chat webhook into `.env`, done. No code changes in the app.

| What | How it's detected | Alert |
|---|---|---|
| Unhandled / reported exceptions | Hooks Laravel's exception handler | 🔴 Error, with URL, route, user ID, IP or command, location, stack trace |
| Queue job permanently failed | `JobFailed` event | 🚨 Critical, with job class, queue, attempts |
| Scheduled task failed (exception or non-zero exit) | `ScheduledTaskFailed` event | 🔴 Error |
| Queue worker not running | Heartbeat job dispatched every minute; check fails if no worker ran it in 10 min | 🚨 Critical |
| Cron / scheduler not running | Heartbeat every minute, shown on the health endpoint for an external uptime monitor | 🚨 Critical (via uptime monitor) |
| Database, cache, storage unreachable | `monitor:check` every 5 min | 🚨 Critical |
| Disk ≥ 80% / ≥ 90% full | `monitor:check` | 🟠 Warning / 🚨 Critical |
| SSL certificate expiring (≤ 14 / ≤ 3 days) | `monitor:check` | 🟠 Warning / 🚨 Critical |
| Anything recovered | Next `monitor:check` | ✅ Resolved |

Noise control is built in:
- The same exception (class + file + line) alerts at most **once per 10 minutes**. The next alert says how many repeats were muted.
- Repeats go into the **same Google Chat thread**.
- Health checks alert only when their **state changes**, with a reminder every 60 minutes while something stays broken.
- 404s, validation errors, etc. never alert: Laravel's `dontReport` list is respected.
- Alerts are sent only in `production` and `staging` by default, so local work is silent.
- Monitoring never breaks the app. If Google Chat is down or slow (5s timeout), the failure is logged and the request carries on. Throttling and heartbeats use the app's own cache store, and fall back to the file cache if that store is down, so a Redis or DB outage doesn't also kill the alerts about it.

## Install (new or existing project)

**1. Add the repository and require the package**

```bash
composer config repositories.tfn-monitor vcs git@github.com:tfnsolutionshq/laravel-monitor.git
composer require tfnsolutionshq/laravel-monitor:dev-main
```

(Once a release is tagged, use `composer require tfnsolutionshq/laravel-monitor:^1.0` instead.)

**2. Create a Google Chat webhook**

Google Chat → open the space for this project (or a shared `#alerts` space) → space name → **Apps & integrations** → **Webhooks** → **Add webhook**. Copy the URL.

**3. Run the installer and send a test alert**

```bash
php artisan monitor:install --webhook="https://chat.googleapis.com/v1/spaces/…"
php artisan config:clear
php artisan monitor:test               # plain "monitoring is connected" message
php artisan monitor:test --exception   # sample exception card
```

`monitor:install` adds `MONITOR_GOOGLE_CHAT_WEBHOOK` and a random `MONITOR_HEALTH_TOKEN` to `.env`, and empty placeholders to `.env.example`. It's safe to run again.

**4. On the server:** these are the usual Laravel requirements. The package only checks that they're actually running.

```cron
* * * * * cd /var/www/app && php artisan schedule:run >> /dev/null 2>&1
```

Plus a queue worker under Supervisor (`php artisan queue:work`) if the app uses queues. Then go through the [Server checklist](#server-checklist) below.

**5. Point an uptime monitor at the health endpoint** (UptimeRobot, Better Stack, etc.):

```
https://your-app.com/monitor/health
```

It returns `200 {"status":"ok"}`, `200 {"status":"warning"}` or `503 {"status":"failed"}`. This is what catches a dead server or a dead cron, which no in-app alert can report. Add `?token=YOUR_MONITOR_HEALTH_TOKEN` to see each check's details.

**6. Confirm a deployed app can reach Google Chat** (no SSH needed). Open this in a browser, or call it from a script or CI step:

```
https://your-app.com/monitor/test?token=YOUR_MONITOR_HEALTH_TOKEN
https://your-app.com/monitor/test?token=YOUR_MONITOR_HEALTH_TOKEN&type=exception
```

See [Test endpoint](#test-endpoint) below.

## Server checklist

Run through this on every server before relying on the alerts. Each item is a real failure we hit in production. None of them are caused by this package, but each can take a site down or make alerts unreliable. Commands assume the app lives in `/var/www/app`, PHP-FPM runs as `www-data`, and you deploy as your own user. Adjust the names to match the server.

**1. The web server can read `.env`**

If PHP-FPM can't read `.env`, the site works only while a config cache exists. The first `config:clear` takes it down with `No application encryption key has been specified`.

```bash
sudo -u www-data test -r .env && echo "ok" || echo "NOT readable"
# fix:
sudo chgrp www-data .env && sudo chmod 640 .env
```

**2. The cache is shared by every process: use `database` or `redis`, not `file`**

The website (`www-data`) and the scheduler and workers (your user) each create file-cache folders the other can't write to. Rate limiting, `queue:restart`, scheduler locks and monitoring heartbeats then fail at random. The `cache` check reports this as failed.

```bash
grep ^CACHE_STORE .env        # want: database or redis
# fix: set CACHE_STORE=database in .env, then rebuild the config cache (item 3).
# Laravel 11+ apps already ship the cache table; older apps: php artisan make:cache-table && php artisan migrate
```

**3. Never leave production without a config cache: rebuild right after clearing**

```bash
# deploy order
git pull
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize          # caches config, routes, views, events
php artisan queue:restart     # workers load the new code
```

If you need to clear caches, run both together: `php artisan optimize:clear && php artisan optimize`.

**4. `storage/` and `bootstrap/cache/` are writable by both users**

```bash
sudo chgrp -R www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod g+s {} +   # new folders keep the group
```

**5. The scheduler and queue worker are running**

Use cron (`* * * * * php artisan schedule:run`) or Supervisor (`php artisan schedule:work`), plus a Supervisor queue worker. After about 2 minutes, `queue` and `scheduler` show a recent heartbeat.

**6. Everything is green and alerts arrive**

```bash
grep -E "^APP_ENV|^MONITOR_" .env   # APP_ENV=production, webhook and token set
php artisan monitor:check --no-notify
php artisan monitor:test
```

**7. An uptime monitor watches the homepage *and* `/monitor/health`**

In-app alerts can't report a server that's down, or PHP that can't boot (e.g. a missing `APP_KEY`). The homepage catches those; `/monitor/health` catches a dead database, queue or scheduler.

## Environment variables

Only the webhook is required.

| Variable | Default | Purpose |
|---|---|---|
| `MONITOR_GOOGLE_CHAT_WEBHOOK` | — | Where alerts go |
| `MONITOR_GOOGLE_CHAT_CRITICAL_WEBHOOK` | — | Optional separate space for 🚨 critical alerts (on-call) |
| `MONITOR_ENVIRONMENTS` | `production,staging` | Comma list of `APP_ENV`s that send alerts (`*` for all) |
| `MONITOR_ENABLED` | `true` | Master switch |
| `MONITOR_APP_NAME` | `APP_NAME` | Name shown in alerts |
| `MONITOR_THROTTLE_MINUTES` | `10` | Exception de-duplication window |
| `MONITOR_HEALTH_TOKEN` | — | Unlocks check details on the health endpoint |
| `MONITOR_HEALTH_PATH` | `monitor/health` | Health endpoint path |
| `MONITOR_TEST_TOKEN` | `MONITOR_HEALTH_TOKEN` | Separate token for the test endpoint, if you want one |
| `MONITOR_TEST_PATH` | `monitor/test` | Test endpoint path |
| `MONITOR_TEST_ENDPOINT` | `true` | Set `false` to remove the test endpoint |
| `MONITOR_CACHE_STORE` | app's `CACHE_STORE` | Throttle and heartbeat store. Must be shared by the web server, scheduler and workers. Avoid `file` if PHP-FPM and workers run as different users, or if they run on different servers |
| `MONITOR_QUEUE_CONNECTION` / `MONITOR_QUEUE_NAME` | app default | Where the queue heartbeat job is sent |
| `MONITOR_QUEUE_HEARTBEAT` | `true` | Turn off for apps without a queue worker |
| `MONITOR_CHECK_CRON` | `*/5 * * * *` | How often `monitor:check` runs |

For anything else (thresholds, ignored exceptions, which checks run), publish the config:

```bash
php artisan vendor:publish --tag=monitor-config
```

## Custom alerts from app code

```php
use TfnSolutions\Monitor\Facades\Monitor;
use TfnSolutions\Monitor\Alert;
use TfnSolutions\Monitor\Level;

Monitor::alert('Paystack webhook signature mismatch', Level::Warning, ['IP' => $request->ip()]);

Monitor::send(
    Alert::make('DOI credits running low', Level::Warning)
        ->message("Only {$credits} credits left")
        ->field('Journal', $journal->name)
        ->link(route('admin.doi'), 'Top up')
        ->throttle('doi-credits-'.$journal->id, 60)   // at most hourly
);
```

## Custom health checks

```php
namespace App\Monitoring;

use Illuminate\Support\Facades\Http;
use TfnSolutions\Monitor\Checks\Check;
use TfnSolutions\Monitor\Checks\Result;

class PaystackCheck extends Check
{
    public function run(): Result
    {
        return Http::timeout(5)->get('https://api.paystack.co')->successful()
            ? Result::ok('Paystack reachable')
            : Result::failed('Paystack API unreachable');
    }
}
```

Register it in `config/monitor.php` under `checks` (`App\Monitoring\PaystackCheck::class => []`). To turn off a built-in check, set its options to `false`, for example `SslCertificateCheck::class => false` when Caddy/Certbot already alerts on certificates.

## Test endpoint

`GET` or `POST /monitor/test` sends the same alert as `php artisan monitor:test`, even in environments where real alerts are off. Use it to check a freshly deployed app, or after rotating the webhook.

```bash
# Browser or curl: plain test message
curl "https://your-app.com/monitor/test?token=$MONITOR_HEALTH_TOKEN"

# Sample exception card
curl -X POST https://your-app.com/monitor/test \
     -H "Authorization: Bearer $MONITOR_HEALTH_TOKEN" -d type=exception
```

The token can be sent as `?token=`, an `X-Monitor-Token` header, or a Bearer token. It's `MONITOR_TEST_TOKEN` if set, otherwise `MONITOR_HEALTH_TOKEN` (which `monitor:install` creates).

| Response | Meaning |
|---|---|
| `200 {"sent": true, ...}` | Alert delivered: check the space |
| `403` | Wrong or missing token |
| `404` | No token configured on this server, or endpoint disabled |
| `429` | A test was sent in the last 30 seconds (limit against spam) |
| `500` | `MONITOR_GOOGLE_CHAT_WEBHOOK` not set on the server |
| `502` | Google Chat rejected the webhook (wrong or revoked URL); see the app log |

The response also includes `alerts_active_in_this_environment`, so you can see straight away if `MONITOR_ENVIRONMENTS` excludes this server.

## Commands

| Command | Purpose |
|---|---|
| `monitor:install` | Add env keys; `--publish` also publishes the config |
| `monitor:test` | Send a test alert, even outside the alert environments |
| `monitor:check` | Run checks, print a table, alert on changes; `--no-notify` prints only; `--fail-on-error` exits 1 if a check failed (for CI). Exits 0 otherwise, so the scheduler doesn't send a duplicate "task failed" alert |

## Migrating a project off its hand-rolled Google Chat notifier

1. Install as above, using the same webhook URL the project already uses.
2. Remove the old code: the custom log channel / Monolog handler / `report()` callback in `bootstrap/app.php` or `app/Exceptions/Handler.php`, and its env key.
3. Run `php artisan monitor:test`, deploy, then run `php artisan config:clear` (or `config:cache`) on the server.

## Developing the package

```bash
composer install
composer test
```

Tests use Orchestra Testbench and fake all HTTP, so nothing is posted to Google Chat.
