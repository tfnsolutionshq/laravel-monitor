<?php

namespace TfnSolutions\Monitor\Reporters;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Str;
use Throwable;
use TfnSolutions\Monitor\Alert;
use TfnSolutions\Monitor\Level;
use TfnSolutions\Monitor\Monitor;
use WeakMap;

class ExceptionReporter
{
    /**
     * Exceptions that already produced a more specific alert (failed job,
     * failed scheduled task). Laravel reports those exceptions through the
     * handler right after, so they are skipped here to avoid duplicates.
     *
     * @var WeakMap<Throwable, true>
     */
    private WeakMap $handled;

    public function __construct(
        private Monitor $monitor,
        private Config $config,
        private Application $app,
    ) {
        $this->handled = new WeakMap;
    }

    public function markHandled(Throwable $e): void
    {
        $this->handled[$e] = true;
    }

    /** Called by Laravel's exception handler for every reportable exception. */
    public function report(Throwable $e): void
    {
        try {
            if (! $this->config->get('monitor.exceptions.enabled', true)
                || isset($this->handled[$e])
                || $this->isIgnored($e)) {
                return;
            }

            $fingerprint = $this->fingerprint($e);

            $alert = $this->describe($e, class_basename($e).' in '.$this->appName())
                ->throttle('exception:'.$fingerprint, (int) $this->config->get('monitor.exceptions.throttle_minutes', 10))
                ->thread('exception-'.$fingerprint);

            $this->monitor->send($alert);
        } catch (Throwable) {
            // Never let monitoring break exception handling.
        }
    }

    /** Build an alert describing an exception and where it happened. */
    public function describe(Throwable $e, string $title, Level $level = Level::Error): Alert
    {
        $alert = Alert::make($title, $level)
            ->message($e->getMessage() !== '' ? $e->getMessage() : '(no message)')
            ->field('Exception', get_class($e))
            ->field('Location', $this->relative($e->getFile()).':'.$e->getLine());

        if ($previous = $e->getPrevious()) {
            $alert->field('Caused by', get_class($previous).': '.Str::limit($previous->getMessage(), 300));
        }

        $this->addContext($alert);

        return $alert->trace($this->formatTrace($e));
    }

    public function fingerprint(Throwable $e): string
    {
        return substr(sha1(get_class($e).'|'.$e->getFile().'|'.$e->getLine()), 0, 16);
    }

    private function addContext(Alert $alert): void
    {
        if ($this->app->runningInConsole()) {
            $argv = $_SERVER['argv'] ?? [];
            $alert->field('Command', $argv ? 'php '.implode(' ', $argv) : null);

            return;
        }

        try {
            $request = $this->app->make('request');
            $alert->field('URL', $request->method().' '.Str::limit($request->fullUrl(), 300))
                ->field('Route', $request->route()?->getName() ?? $request->route()?->getActionName())
                ->field('IP', $request->ip());
        } catch (Throwable) {
            // No request available.
        }

        try {
            $alert->field('User ID', $this->app->make('auth')->user()?->getAuthIdentifier());
        } catch (Throwable) {
            // Auth or session unavailable.
        }
    }

    private function formatTrace(Throwable $e): ?string
    {
        $limit = (int) $this->config->get('monitor.exceptions.trace_lines', 8);

        if ($limit <= 0) {
            return null;
        }

        $lines = [];
        foreach (array_slice($e->getTrace(), 0, $limit) as $i => $frame) {
            $where = isset($frame['file']) ? $this->relative($frame['file']).':'.($frame['line'] ?? '?') : '[internal]';
            $call = ($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '').'()';
            $lines[] = "#{$i} {$where} {$call}";
        }

        return implode("\n", $lines) ?: null;
    }

    private function isIgnored(Throwable $e): bool
    {
        foreach ((array) $this->config->get('monitor.exceptions.ignore', []) as $class) {
            if ($e instanceof $class) {
                return true;
            }
        }

        return false;
    }

    private function relative(string $path): string
    {
        return Str::after($path, rtrim($this->app->basePath(), '/').'/');
    }

    private function appName(): string
    {
        return (string) $this->config->get('monitor.app_name', 'Laravel');
    }
}
