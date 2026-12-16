<?php

namespace TfnSolutions\Monitor\Checks;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Throwable;
use TfnSolutions\Monitor\Alert;
use TfnSolutions\Monitor\Level;
use TfnSolutions\Monitor\Monitor;
use TfnSolutions\Monitor\Support\Store;

class Runner
{
    public function __construct(
        private Container $container,
        private Config $config,
        private Monitor $monitor,
        private Store $store,
    ) {}

    /** @return array<string, Result> keyed by check name */
    public function run(): array
    {
        $results = [];

        foreach ($this->checks() as $check) {
            $start = microtime(true);

            try {
                $result = $check->run();
            } catch (Throwable $e) {
                $result = Result::failed('Check threw '.class_basename($e).': '.$e->getMessage());
            }

            $result->name = $check->name();
            $result->durationMs = (microtime(true) - $start) * 1000;
            $results[$result->name] = $result;
        }

        return $results;
    }

    /** @param array<string, Result> $results */
    public static function overall(array $results): Status
    {
        $worst = Status::Ok;

        foreach ($results as $result) {
            if ($result->status->severity() > $worst->severity()) {
                $worst = $result->status;
            }
        }

        return $worst;
    }

    /**
     * Alert on state changes since the last run: a check started failing,
     * got worse, recovered, or has stayed broken past the renotify window.
     *
     * @param  array<string, Result>  $results
     * @return int number of alerts sent
     */
    public function notifyChanges(array $results): int
    {
        $sent = 0;
        $renotifyAfter = (int) $this->config->get('monitor.renotify_after_minutes', 60) * 60;

        foreach ($results as $name => $result) {
            $key = 'monitor:check-state:'.$name;
            $previous = $this->store->get($key) ?: ['status' => Status::Ok->value, 'notified_at' => null];
            $previousStatus = Status::tryFrom($previous['status']) ?? Status::Ok;
            $state = ['status' => $result->status->value, 'notified_at' => $previous['notified_at']];

            $alert = null;

            if ($result->status !== Status::Ok && $result->status !== $previousStatus) {
                $alert = $this->problemAlert($result);
            } elseif ($result->status !== Status::Ok
                && $previous['notified_at']
                && now()->getTimestamp() - $previous['notified_at'] >= $renotifyAfter) {
                $alert = $this->problemAlert($result, still: true);
            } elseif ($result->status === Status::Ok && $previousStatus !== Status::Ok) {
                $alert = Alert::make("Recovered: {$name}", Level::Resolved)
                    ->message($result->message)
                    ->thread('check-'.$name);
            }

            if ($alert && $this->monitor->send($alert)) {
                $sent++;
                $state['notified_at'] = $result->status === Status::Ok ? null : now()->getTimestamp();
            } elseif ($alert && $result->status !== Status::Ok && ! $state['notified_at']) {
                // Not delivered (e.g. alerts off in this env): still start the renotify clock.
                $state['notified_at'] = now()->getTimestamp();
            }

            $this->store->put($key, $state);
        }

        return $sent;
    }

    /** @return iterable<Check> */
    private function checks(): iterable
    {
        foreach ((array) $this->config->get('monitor.checks', []) as $class => $options) {
            if (is_int($class)) {
                [$class, $options] = [$options, []];
            }

            if ($options === false) {
                continue;
            }

            yield $this->container->make($class, ['options' => (array) $options]);
        }
    }

    private function problemAlert(Result $result, bool $still = false): Alert
    {
        $failed = $result->status === Status::Failed;
        $prefix = $still ? 'Still failing' : ($failed ? 'Health check failed' : 'Health check warning');

        return Alert::make("{$prefix}: {$result->name}", $failed ? Level::Critical : Level::Warning)
            ->message($result->message)
            ->fields(collect($result->meta)->mapWithKeys(fn ($v, $k) => [str_replace('_', ' ', ucfirst((string) $k)) => $v])->all())
            ->thread('check-'.$result->name);
    }
}
