<?php

namespace TfnSolutions\Monitor\Notifiers;

use TfnSolutions\Monitor\Alert;

interface Notifier
{
    /**
     * Deliver the alert. Must never throw: monitoring that crashes the app
     * is worse than no monitoring. Return false when delivery failed.
     */
    public function send(Alert $alert): bool;

    /** Whether this notifier has what it needs (e.g. a webhook URL). */
    public function isConfigured(): bool;
}
