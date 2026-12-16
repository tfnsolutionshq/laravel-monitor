<?php

namespace TfnSolutions\Monitor\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use TfnSolutions\Monitor\Checks\Result;
use TfnSolutions\Monitor\Checks\Runner;
use TfnSolutions\Monitor\Checks\Status;
use TfnSolutions\Monitor\Support\Store;

class HealthController
{
    public function __invoke(Request $request, Runner $runner, Store $store): JsonResponse
    {
        $seconds = (int) config('monitor.health.cache_seconds', 30);

        // Cache results briefly so a busy uptime monitor cannot hammer the DB/SSL checks.
        $payload = $seconds > 0
            ? $store->using(fn ($cache) => $cache->remember('monitor:health', $seconds, fn () => $this->evaluate($runner)))
            : $this->evaluate($runner);

        $body = ['status' => $payload['status'], 'checked_at' => $payload['checked_at']];

        if ($this->authorized($request)) {
            $body['app'] = config('monitor.app_name');
            $body['environment'] = app()->environment();
            $body['checks'] = $payload['checks'];
        }

        return response()
            ->json($body, $payload['status'] === Status::Failed->value ? 503 : 200)
            ->header('Cache-Control', 'no-store');
    }

    /** @return array{status: string, checked_at: string, checks: array<string, mixed>} */
    private function evaluate(Runner $runner): array
    {
        $results = $runner->run();

        return [
            'status' => Runner::overall($results)->value,
            'checked_at' => now()->toIso8601String(),
            'checks' => array_map(fn (Result $r) => $r->toArray(), $results),
        ];
    }

    private function authorized(Request $request): bool
    {
        $token = (string) config('monitor.health.token');

        if ($token === '') {
            return false;
        }

        $given = (string) ($request->header('X-Monitor-Token') ?? $request->query('token', ''));

        return hash_equals($token, $given);
    }
}
