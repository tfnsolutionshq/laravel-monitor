<?php

namespace TfnSolutions\Monitor\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;
use TfnSolutions\Monitor\Monitor;
use TfnSolutions\Monitor\Support\TestAlert;
use TfnSolutions\Monitor\Support\Throttle;
use TfnSolutions\Monitor\Support\Token;

/**
 * GET|POST /monitor/test?token=...           → test message
 * GET|POST /monitor/test?token=...&type=exception → sample exception card
 *
 * Lets anyone with the token confirm that a deployed app can reach its
 * Google Chat space, without SSH access to run `php artisan monitor:test`.
 */
class TestAlertController
{
    private const COOLDOWN_SECONDS = 30;

    public function __invoke(Request $request, Monitor $monitor, TestAlert $testAlert, Throttle $throttle): JsonResponse
    {
        $token = config('monitor.test_endpoint.token') ?: config('monitor.health.token');

        // No token configured: behave as if the route does not exist.
        if (blank($token)) {
            abort(404);
        }

        if (! Token::matches($token, $request)) {
            return $this->respond(403, false, 'Invalid or missing token. Pass ?token=, an X-Monitor-Token header, or a Bearer token.');
        }

        if (! $monitor->notifier()->isConfigured()) {
            return $this->respond(500, false, 'MONITOR_GOOGLE_CHAT_WEBHOOK is not set on this server. Add it to .env, then run php artisan config:clear.');
        }

        try {
            $allowed = $throttle->attemptSeconds('test-endpoint', self::COOLDOWN_SECONDS) !== null;
        } catch (Throwable) {
            $allowed = true;
        }

        if (! $allowed) {
            return $this->respond(429, false, 'A test alert was sent in the last '.self::COOLDOWN_SECONDS.' seconds. Try again shortly.')
                ->header('Retry-After', (string) self::COOLDOWN_SECONDS);
        }

        $exception = $request->query('type', $request->input('type')) === 'exception';
        $alert = $testAlert->make('the test endpoint (IP '.$request->ip().')', $exception);

        if (! $monitor->send($alert, force: true)) {
            return $this->respond(502, false, 'Google Chat rejected the alert. Check the webhook URL; details are in the application log.');
        }

        return $this->respond(200, true, 'Test alert sent. Check your Google Chat space.', [
            'type' => $exception ? 'exception' : 'message',
            'alerts_active_in_this_environment' => $monitor->shouldNotify(),
        ]);
    }

    /** @param array<string, mixed> $extra */
    private function respond(int $status, bool $sent, string $message, array $extra = []): JsonResponse
    {
        return response()
            ->json([
                'sent' => $sent,
                'message' => $message,
                'app' => config('monitor.app_name'),
                'environment' => app()->environment(),
            ] + $extra, $status)
            ->header('Cache-Control', 'no-store');
    }
}
