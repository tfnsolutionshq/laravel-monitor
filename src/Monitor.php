<?php

namespace TfnSolutions\Monitor;

use Illuminate\Contracts\Config\Repository as Config;
use Throwable;
use TfnSolutions\Monitor\Notifiers\Notifier;
use TfnSolutions\Monitor\Support\Throttle;

class Monitor
{
    public function __construct(
        private Notifier $notifier,
        private Throttle $throttle,
        private Config $config,
        private string $environment,
    ) {}

    /**
     * Send a custom alert from anywhere in the app:
     *
     *     Monitor::alert('Paystack webhook signature mismatch', Level::Warning, ['IP' => $ip]);
     *
     * @param  array<string, mixed>  $fields
     */
    public function alert(Alert|string $alert, Level $level = Level::Error, array $fields = []): bool
    {
        if (is_string($alert)) {
            $alert = Alert::make($alert, $level)->fields($fields);
        }

        return $this->send($alert);
    }

    /**
     * Deliver an alert, applying the environment gate and throttling.
     * $force skips the environment gate (used by monitor:test).
     */
    public function send(Alert $alert, bool $force = false): bool
    {
        if (! $force && ! $this->shouldNotify()) {
            return false;
        }

        if (! $this->notifier->isConfigured()) {
            return false;
        }

        if ($alert->throttleKey) {
            try {
                $muted = $this->throttle->attempt(
                    $alert->throttleKey,
                    $alert->throttleMinutes ?? (int) $this->config->get('monitor.exceptions.throttle_minutes', 10),
                );
            } catch (Throwable) {
                $muted = 0; // Throttling unavailable: better to send than to drop.
            }

            if ($muted === null) {
                return false;
            }

            $alert->suppressed = $muted;
        }

        return $this->notifier->send($alert);
    }

    /** Whether alerts are sent in this environment. */
    public function shouldNotify(): bool
    {
        if (! $this->config->get('monitor.enabled', true)) {
            return false;
        }

        $environments = (array) $this->config->get('monitor.environments', []);

        return in_array('*', $environments, true) || in_array($this->environment, $environments, true);
    }

    public function notifier(): Notifier
    {
        return $this->notifier;
    }
}
