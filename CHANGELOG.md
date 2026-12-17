# Changelog

## v1.0.2
- README: add a **Server checklist** covering `.env` readable by the web server, a shared cache store (`database` or `redis`), always rebuilding the config cache, writable `storage/`, scheduler and worker, and uptime monitoring of the homepage plus `/monitor/health`.

## v1.0.1
- Use the app's cache store (`CACHE_STORE`) by default instead of `file`, falling back to `file` only when that store is unreachable. Fixes failing queue heartbeats on servers where PHP-FPM and the workers run as different users.
- `monitor:check` exits 0, so the scheduler no longer sends a duplicate "scheduled task failed" alert. Pass `--fail-on-error` for CI.

## v1.0.0
- Exception, failed job and failed scheduled task alerts to Google Chat, with throttling and threads.
- Queue and scheduler heartbeats; database, cache, storage, disk space and SSL health checks.
- `/monitor/health` uptime endpoint and token-protected `/monitor/test` endpoint.
- `monitor:install`, `monitor:test` and `monitor:check` commands.
